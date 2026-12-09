<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Space;
use Carbon\Carbon;

class LateInterestService
{
    public const VALID_TYPES = ['none', 'daily', 'monthly', 'fixed_once', 'fixed_amount'];

    public const TYPE_LABELS = [
        'none' => 'Tanpa Bunga Keterlambatan',
        'daily' => '% per Hari Keterlambatan',
        'monthly' => '% per Bulan Keterlambatan',
        'fixed_once' => '% Flat Sekali Telat',
        'fixed_amount' => 'Rp Tetap Sekali Telat',
    ];

    /**
     * Hitung rincian bunga keterlambatan berdasarkan nominal dasar, jatuh tempo, tanggal bayar, dan aturan bunga.
     *
     * @return array{
     *     days_overdue: int,
     *     chargeable_days: int,
     *     months_charged: int,
     *     late_interest_amount: float,
     *     type: string,
     *     rate: float,
     *     grace_days: int
     * }
     */
    public function calculate(
        float $baseAmount,
        Carbon|string $dueDate,
        Carbon|string $paymentDate,
        ?string $type,
        float $rate,
        int $graceDays = 0
    ): array {
        $normalizedType = in_array($type, self::VALID_TYPES, true) ? $type : 'none';
        $normalizedRate = max(0.0, round($rate, 5));
        $normalizedGrace = max(0, $graceDays);

        $due = ($dueDate instanceof Carbon ? $dueDate->copy() : Carbon::parse($dueDate))->startOfDay();
        $paid = ($paymentDate instanceof Carbon ? $paymentDate->copy() : Carbon::parse($paymentDate))->startOfDay();

        $daysOverdue = $paid->gt($due) ? (int) $due->diffInDays($paid) : 0;
        $chargeableDays = max(0, $daysOverdue - $normalizedGrace);

        if (
            $baseAmount <= 0
            || $normalizedType === 'none'
            || $normalizedRate <= 0
            || $chargeableDays <= 0
        ) {
            return [
                'days_overdue' => $daysOverdue,
                'chargeable_days' => $chargeableDays,
                'months_charged' => 0,
                'late_interest_amount' => 0.0,
                'type' => $normalizedType,
                'rate' => $normalizedRate,
                'grace_days' => $normalizedGrace,
            ];
        }

        $monthsCharged = 0;
        $amount = 0.0;

        if ($normalizedType === 'daily') {
            $amount = round($baseAmount * ($normalizedRate / 100) * $chargeableDays, 2);
        } elseif ($normalizedType === 'monthly') {
            $monthsCharged = (int) ceil($chargeableDays / 30);
            $amount = round($baseAmount * ($normalizedRate / 100) * $monthsCharged, 2);
        } elseif ($normalizedType === 'fixed_once') {
            $amount = round($baseAmount * ($normalizedRate / 100), 2);
        } elseif ($normalizedType === 'fixed_amount') {
            $amount = round($normalizedRate, 2);
        }

        return [
            'days_overdue' => $daysOverdue,
            'chargeable_days' => $chargeableDays,
            'months_charged' => $monthsCharged,
            'late_interest_amount' => max(0.0, $amount),
            'type' => $normalizedType,
            'rate' => $normalizedRate,
            'grace_days' => $normalizedGrace,
        ];
    }

    /**
     * Hitung total estimasi bunga/denda keterlambatan untuk kumpulan cicilan/tagihan sekaligus.
     * Skema nominal tetap rupiah (fixed_amount) hanya dikenakan satu kali per pembayaran jika
     * minimal terdapat satu item yang melewati jatuh tempo dan masa tenggang.
     *
     * @param  iterable<int, mixed>  $installments
     * @param  callable(mixed): float|null  $baseAmountResolver
     * @return array{total: float, per_installment: array<int, float>, overdue_count: int}
     */
    public function calculateForInstallments(
        iterable $installments,
        Carbon|string $paymentDate,
        ?string $type,
        float $rate,
        int $graceDays = 0,
        ?callable $baseAmountResolver = null
    ): array {
        $perInstallment = [];
        $total = 0.0;
        $overdueCount = 0;

        foreach ($installments as $inst) {
            $baseAmount = $baseAmountResolver
                ? (float) $baseAmountResolver($inst)
                : (float) $inst->principal_amount;

            $calc = $this->calculate($baseAmount, $inst->due_date, $paymentDate, $type, $rate, $graceDays);
            $instId = (int) $inst->id;

            if ($calc['late_interest_amount'] > 0) {
                $overdueCount++;
                if ($type === 'fixed_amount') {
                    if ($total <= 0.0) {
                        $perInstallment[$instId] = $calc['late_interest_amount'];
                        $total = $calc['late_interest_amount'];
                    } else {
                        $perInstallment[$instId] = 0.0;
                    }
                } else {
                    $perInstallment[$instId] = $calc['late_interest_amount'];
                    $total += $calc['late_interest_amount'];
                }
            } else {
                $perInstallment[$instId] = 0.0;
            }
        }

        return [
            'total' => round($total, 2),
            'per_installment' => $perInstallment,
            'overdue_count' => $overdueCount,
        ];
    }

    /**
     * Tentukan nominal bunga keterlambatan final (mendukung pembebasan/waive atau penyesuaian manual).
     *
     * @param  array<string, mixed>  $input
     */
    public function resolveEffectiveAmount(array $input, float $autoCalculatedAmount): float
    {
        if (! empty($input['waive_late_interest'])) {
            return 0.0;
        }

        if (array_key_exists('late_interest_amount', $input) && $input['late_interest_amount'] !== null && $input['late_interest_amount'] !== '') {
            return max(0.0, round((float) $input['late_interest_amount'], 2));
        }

        return max(0.0, round($autoCalculatedAmount, 2));
    }

    /**
     * Format persentase bunga dengan pemisah desimal koma tanpa nol berlebih di akhir.
     */
    public function formatRate(float $rate): string
    {
        $formatted = rtrim(rtrim(number_format($rate, 5, ',', '.'), '0'), ',');

        return ($formatted === '' ? '0' : $formatted).'%';
    }

    /**
     * Deskripsi singkat aturan bunga/denda keterlambatan untuk ditampilkan di antarmuka.
     */
    public function describeRule(?string $type, float $rate, int $graceDays = 0): ?string
    {
        if (! in_array($type, ['daily', 'monthly', 'fixed_once', 'fixed_amount'], true) || $rate <= 0) {
            return null;
        }

        $graceLabel = $graceDays > 0 ? " (tenggang {$graceDays} hr)" : '';

        if ($type === 'fixed_amount') {
            $decimals = fmod($rate, 1.0) == 0.0 ? 0 : 2;
            $amountLabel = 'Rp '.number_format($rate, $decimals, ',', '.');

            return "Denda telat {$amountLabel} sekali telat{$graceLabel}";
        }

        $rateLabel = $this->formatRate($rate);
        $unitLabel = match ($type) {
            'daily' => 'per hari',
            'monthly' => 'per bulan',
            'fixed_once' => 'flat sekali telat',
        };

        return "Bunga telat {$rateLabel} {$unitLabel}{$graceLabel}";
    }

    /**
     * Cari kategori pengeluaran yang sesuai untuk mencatat beban bunga keterlambatan.
     */
    public function resolveFeeCategoryId(Space $space, ?int $requestedCategoryId = null): ?int
    {
        if ($requestedCategoryId) {
            $requested = Category::where('space_id', $space->id)
                ->where('id', $requestedCategoryId)
                ->expense()
                ->active()
                ->first();

            if ($requested) {
                return $requested->id;
            }
        }

        $preferred = Category::where('space_id', $space->id)
            ->expense()
            ->active()
            ->where(function ($q) {
                $q->where('name', 'like', '%Bunga%')
                    ->orWhere('name', 'like', '%Denda%')
                    ->orWhere('name', 'like', '%Admin%')
                    ->orWhere('name', 'like', '%Layanan%');
            })
            ->first();

        if ($preferred) {
            return $preferred->id;
        }

        return Category::where('space_id', $space->id)
            ->expense()
            ->active()
            ->first()?->id;
    }
}
