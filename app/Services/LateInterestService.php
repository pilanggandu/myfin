<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Space;
use Carbon\Carbon;

class LateInterestService
{
    public const VALID_TYPES = ['none', 'daily', 'monthly', 'fixed_once'];

    public const TYPE_LABELS = [
        'none' => 'Tanpa Bunga Keterlambatan',
        'daily' => '% per Hari Keterlambatan',
        'monthly' => '% per Bulan Keterlambatan',
        'fixed_once' => '% Flat Sekali Telat',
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
     * Deskripsi singkat aturan bunga keterlambatan untuk ditampilkan di antarmuka.
     */
    public function describeRule(?string $type, float $rate, int $graceDays = 0): ?string
    {
        if (! in_array($type, ['daily', 'monthly', 'fixed_once'], true) || $rate <= 0) {
            return null;
        }

        $rateLabel = $this->formatRate($rate);
        $unitLabel = match ($type) {
            'daily' => 'per hari',
            'monthly' => 'per bulan',
            'fixed_once' => 'flat sekali telat',
        };

        $graceLabel = $graceDays > 0 ? " (tenggang {$graceDays} hr)" : '';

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
