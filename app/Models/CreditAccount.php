<?php

namespace App\Models;

use App\Models\Concerns\HasTemporaryLimit;
use App\Services\LateInterestService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

class CreditAccount extends Model
{
    use HasFactory;
    use HasTemporaryLimit;

    protected $fillable = [
        'space_id',
        'account_id',
        'credit_facility_id',
        'name',
        'type',
        'has_limit',
        'credit_limit',
        'sub_limit',
        'temporary_limit',
        'temporary_limit_starts_at',
        'temporary_limit_expires_at',
        'temporary_limit_notes',
        'billing_cycle_day',
        'due_day',
        'late_interest_type',
        'late_interest_rate',
        'late_grace_days',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'has_limit' => 'boolean',
            'credit_limit' => 'float',
            'sub_limit' => 'float',
            'temporary_limit' => 'float',
            'temporary_limit_starts_at' => 'date',
            'temporary_limit_expires_at' => 'date',
            'billing_cycle_day' => 'integer',
            'due_day' => 'integer',
            'late_interest_rate' => 'float',
            'late_grace_days' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function creditFacility(): BelongsTo
    {
        return $this->belongsTo(CreditFacility::class, 'credit_facility_id');
    }

    public function isSharedFacility(): bool
    {
        return $this->usesCreditLimit() && $this->credit_facility_id !== null;
    }

    public function isLoan(): bool
    {
        return $this->type === 'loan';
    }

    public function usesCreditLimit(): bool
    {
        if (! $this->isLoan()) {
            return true;
        }

        return (bool) $this->has_limit;
    }

    public function isNonLimitLoan(): bool
    {
        return $this->isLoan() && ! $this->usesCreditLimit();
    }

    public function isRevolving(): bool
    {
        return in_array($this->type, ['credit_card', 'paylater'], true);
    }

    public function hasTemporaryLimitConfigured(): bool
    {
        return $this->usesCreditLimit() && (float) ($this->temporary_limit ?? 0) > 0;
    }

    public function permanentLimit(): float
    {
        if (! $this->usesCreditLimit()) {
            return 0.0;
        }

        if ($this->isSharedFacility() && $this->creditFacility) {
            if ($this->sub_limit !== null && $this->sub_limit > 0) {
                return (float) $this->sub_limit;
            }

            return (float) $this->creditFacility->total_limit;
        }

        return (float) $this->credit_limit;
    }

    public function effectiveLimit(): float
    {
        if (! $this->usesCreditLimit()) {
            return 0.0;
        }

        if ($this->isSharedFacility() && $this->creditFacility) {
            if ($this->sub_limit !== null && $this->sub_limit > 0) {
                return round((float) $this->sub_limit + $this->activeTemporaryLimit(), 2);
            }

            return round((float) $this->creditFacility->total_limit + $this->creditFacility->activeTemporaryLimit() + $this->activeTemporaryLimit(), 2);
        }

        return round((float) $this->credit_limit + $this->activeTemporaryLimit(), 2);
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function installmentPlans(): HasMany
    {
        return $this->hasMany(InstallmentPlan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CreditPayment::class);
    }

    public function creditDebitNotes(): HasMany
    {
        return $this->hasMany(CreditDebitNote::class)->orderBy('note_date', 'desc')->orderBy('id', 'desc');
    }

    public function recurringSchedules(): HasMany
    {
        return $this->hasMany(RecurringSchedule::class);
    }

    public function limitHistories(): HasMany
    {
        return $this->hasMany(CreditLimitHistory::class)->orderByDesc('effective_date')->orderByDesc('id');
    }

    public function reminders(): MorphMany
    {
        return $this->morphMany(Reminder::class, 'remindable');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->whereNotNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function archive(): void
    {
        $this->update(['archived_at' => now()]);
        if ($this->ledgerAccount) {
            $this->ledgerAccount->update(['archived_at' => now()]);
        }
    }

    public function unarchive(): void
    {
        $this->update(['archived_at' => null]);
        if ($this->ledgerAccount) {
            $this->ledgerAccount->update(['archived_at' => null]);
        }
    }

    public function currentLiability(): float
    {
        $pendingPrincipal = (float) Installment::query()
            ->active()
            ->whereHas('installmentPlan', function ($q) {
                $q->where('credit_account_id', $this->id);
            })
            ->where('status', 'pending')
            ->sum('principal_amount');

        if ($this->ledgerAccount) {
            $ledgerDebt = max(0.0, -$this->ledgerAccount->currentBalance());
            $nonInstallmentDebt = max(0.0, $ledgerDebt - $pendingPrincipal);

            return round($pendingPrincipal + $nonInstallmentDebt, 2);
        }

        return round($pendingPrincipal, 2);
    }

    public function installmentLiability(): float
    {
        return $this->installmentPrincipalLiability();
    }

    public function installmentPrincipalLiability(): float
    {
        return round((float) Installment::query()
            ->active()
            ->whereHas('installmentPlan', function ($q) {
                $q->where('credit_account_id', $this->id);
            })
            ->where('status', 'pending')
            ->sum('principal_amount'), 2);
    }

    public function installmentTotalLiability(): float
    {
        return round((float) Installment::query()
            ->active()
            ->whereHas('installmentPlan', function ($q) {
                $q->where('credit_account_id', $this->id);
            })
            ->where('status', 'pending')
            ->sum('total_amount'), 2);
    }

    public function installmentInterestAndFeeLiability(): float
    {
        $interestAndFee = (float) Installment::query()
            ->active()
            ->whereHas('installmentPlan', function ($q) {
                $q->where('credit_account_id', $this->id);
            })
            ->where('status', 'pending')
            ->sum(DB::raw('interest_amount + fee_amount'));

        return round($interestAndFee, 2);
    }

    public function nonInstallmentLiability(): float
    {
        if ($this->ledgerAccount) {
            $ledgerDebt = max(0.0, -$this->ledgerAccount->currentBalance());
            $pendingPrincipal = $this->installmentPrincipalLiability();

            return round(max(0.0, $ledgerDebt - $pendingPrincipal), 2);
        }

        return 0.0;
    }

    public function availableLimit(): float
    {
        if (! $this->usesCreditLimit()) {
            return 0.0;
        }

        if ($this->isSharedFacility() && $this->creditFacility) {
            $facilityAvailable = $this->creditFacility->availableLimit();
            if ($this->sub_limit !== null && $this->sub_limit > 0) {
                $subAvailable = max(0.0, ((float) $this->sub_limit + $this->activeTemporaryLimit()) - $this->currentLiability());

                return min($subAvailable, $facilityAvailable);
            }

            if ($this->activeTemporaryLimit() > 0) {
                return max(0.0, round(((float) $this->creditFacility->total_limit + $this->creditFacility->activeTemporaryLimit() + $this->activeTemporaryLimit()) - $this->creditFacility->currentLiability(), 2));
            }

            return $facilityAvailable;
        }

        $available = $this->effectiveLimit() - $this->currentLiability();

        return max(0.0, round($available, 2));
    }

    /**
     * Ringkasan pokok pinjaman (total pokok, sudah dibayar, dan persentase pelunasan).
     *
     * @return array{total_borrowed: float, paid_principal: float, remaining_principal: float, progress_percentage: float}
     */
    public function loanProgressSummary(): array
    {
        $installments = Installment::query()
            ->active()
            ->whereHas('installmentPlan', fn ($q) => $q->where('credit_account_id', $this->id))
            ->get(['principal_amount', 'status']);

        $planBorrowed = round((float) $installments->sum('principal_amount'), 2);
        $paidPrincipal = round((float) $installments->where('status', 'paid')->sum('principal_amount'), 2);
        $remainingPrincipal = $this->currentLiability();
        $totalBorrowed = max($planBorrowed, $remainingPrincipal);

        $progressPct = $totalBorrowed > 0
            ? min(100.0, round(($paidPrincipal / $totalBorrowed) * 100, 1))
            : ($remainingPrincipal <= 0 ? 100.0 : 0.0);

        return [
            'total_borrowed' => $totalBorrowed,
            'paid_principal' => $paidPrincipal,
            'remaining_principal' => $remainingPrincipal,
            'progress_percentage' => $progressPct,
        ];
    }

    public function totalPayableLiability(): float
    {
        return round($this->currentLiability() + $this->installmentInterestAndFeeLiability(), 2);
    }

    public function utilizationRate(): float
    {
        if (! $this->usesCreditLimit()) {
            return 0.0;
        }

        if ($this->isSharedFacility() && $this->creditFacility) {
            if ($this->sub_limit !== null && $this->sub_limit > 0) {
                $subCap = (float) $this->sub_limit + $this->activeTemporaryLimit();

                return $subCap > 0 ? round(($this->currentLiability() / $subCap) * 100, 1) : 0.0;
            }

            if ($this->activeTemporaryLimit() > 0 || $this->creditFacility->activeTemporaryLimit() > 0) {
                $cap = $this->effectiveLimit();

                return $cap > 0 ? round(($this->creditFacility->currentLiability() / $cap) * 100, 1) : 0.0;
            }

            return $this->creditFacility->utilizationRate();
        }

        $limit = $this->effectiveLimit();
        if ($limit <= 0) {
            return 0.0;
        }

        return round(($this->currentLiability() / $limit) * 100, 1);
    }

    public function utilizationStatus(): string
    {
        $rate = $this->utilizationRate();
        if ($rate <= 30.0) {
            return 'safe';
        }
        if ($rate <= 70.0) {
            return 'moderate';
        }

        return 'high';
    }

    public function getFormattedUtilizationRateAttribute(): string
    {
        return $this->utilizationRate().'%';
    }

    public function getFormattedLimitAttribute(): string
    {
        $limit = $this->effectiveLimit();
        $decimals = fmod($limit, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($limit, $decimals, ',', '.');
    }

    public function getFormattedPermanentLimitAttribute(): string
    {
        $limit = $this->permanentLimit();
        $decimals = fmod($limit, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($limit, $decimals, ',', '.');
    }

    public function getFormattedTemporaryLimitAttribute(): ?string
    {
        $temp = $this->activeTemporaryLimit();
        if ($temp <= 0) {
            return null;
        }

        $decimals = fmod($temp, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($temp, $decimals, ',', '.');
    }

    public function getFormattedSubLimitAttribute(): ?string
    {
        if ($this->sub_limit === null || $this->sub_limit <= 0) {
            return null;
        }

        $decimals = fmod($this->sub_limit, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($this->sub_limit, $decimals, ',', '.');
    }

    public function getFormattedLiabilityAttribute(): string
    {
        $amt = $this->currentLiability();
        $decimals = fmod($amt, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($amt, $decimals, ',', '.');
    }

    public function getFormattedPayableLiabilityAttribute(): string
    {
        $amt = $this->totalPayableLiability();
        $decimals = fmod($amt, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($amt, $decimals, ',', '.');
    }

    public function getFormattedAvailableLimitAttribute(): string
    {
        $amt = $this->availableLimit();
        $decimals = fmod($amt, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($amt, $decimals, ',', '.');
    }

    public function getStatementBill(?string $monthYear = null): array
    {
        $spaceNow = $this->space?->now() ?? now();

        try {
            $date = $monthYear ? Carbon::createFromFormat('Y-m', $monthYear)->startOfMonth() : $spaceNow->copy()->startOfMonth();
        } catch (\Throwable) {
            $date = $spaceNow->copy()->startOfMonth();
        }

        $startOfMonth = $date->copy()->startOfMonth()->toDateString();
        $endOfMonth = $date->copy()->endOfMonth()->toDateString();

        $installments = Installment::query()
            ->whereHas('installmentPlan', function ($q) {
                $q->where('credit_account_id', $this->id)
                    ->where('status', 'active');
            })
            ->where(function ($query) use ($startOfMonth, $endOfMonth) {
                $query->where(function ($sub) use ($startOfMonth) {
                    $sub->where('status', 'pending')
                        ->where('due_date', '<', $startOfMonth);
                })->orWhereBetween('due_date', [$startOfMonth, $endOfMonth]);
            })
            ->with(['installmentPlan.category', 'installmentPlan.member', 'payments'])
            ->orderBy('due_date', 'asc')
            ->orderBy('installment_number', 'asc')
            ->get();

        $totalBilled = round((float) $installments->sum('total_amount'), 2);
        $totalPending = round((float) $installments->where('status', 'pending')->sum('total_amount'), 2);
        $totalPaid = round((float) $installments->where('status', 'paid')->sum('total_amount'), 2);

        $cycleDate = null;
        if (! empty($this->billing_cycle_day)) {
            $prevMonth = $date->copy()->subMonth();
            $maxDay = $prevMonth->daysInMonth;
            $cycleDate = $prevMonth->day(min($this->billing_cycle_day, $maxDay));
        }

        $dueDate = null;
        if (! empty($this->due_day)) {
            $maxDay = $date->daysInMonth;
            $dueDate = $date->copy()->day(min($this->due_day, $maxDay));
        } else {
            $dueDate = $date->copy()->endOfMonth();
        }

        $pendingCount = $installments->where('status', 'pending')->count();
        $isFullyPaid = $installments->isNotEmpty() && $pendingCount === 0;
        $estimatedLateInterest = $this->calculateLateInterestForInstallments(
            $installments->where('status', 'pending'),
            $spaceNow->toDateString()
        )['total'];
        $totalPendingWithLate = round($totalPending + $estimatedLateInterest, 2);

        return [
            'month_year' => $date->format('Y-m'),
            'month_name' => $date->translatedFormat('F Y'),
            'date' => $date,
            'cycle_date' => $cycleDate,
            'due_date' => $dueDate,
            'total_billed' => $totalBilled,
            'total_pending' => $totalPending,
            'total_paid' => $totalPaid,
            'estimated_late_interest' => $estimatedLateInterest,
            'total_pending_with_late_interest' => $totalPendingWithLate,
            'formatted_total_billed' => 'Rp '.number_format($totalBilled, fmod($totalBilled, 1.0) == 0.0 ? 0 : 2, ',', '.'),
            'formatted_total_pending' => 'Rp '.number_format($totalPending, fmod($totalPending, 1.0) == 0.0 ? 0 : 2, ',', '.'),
            'formatted_total_paid' => 'Rp '.number_format($totalPaid, fmod($totalPaid, 1.0) == 0.0 ? 0 : 2, ',', '.'),
            'formatted_estimated_late_interest' => 'Rp '.number_format($estimatedLateInterest, fmod($estimatedLateInterest, 1.0) == 0.0 ? 0 : 2, ',', '.'),
            'formatted_total_pending_with_late_interest' => 'Rp '.number_format($totalPendingWithLate, fmod($totalPendingWithLate, 1.0) == 0.0 ? 0 : 2, ',', '.'),
            'is_fully_paid' => $isFullyPaid,
            'item_count' => $installments->count(),
            'pending_count' => $pendingCount,
            'installments' => $installments,
        ];
    }

    public function getStatementDueAmountAttribute(): float
    {
        return $this->getStatementBill()['total_pending'];
    }

    public function getFormattedStatementDueAttribute(): string
    {
        $amt = $this->statement_due_amount;
        $decimals = fmod($amt, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($amt, $decimals, ',', '.');
    }

    public function getStatementPendingCountAttribute(): int
    {
        return $this->getStatementBill()['pending_count'];
    }

    public function calculateFirstDueDate(Carbon|string $transactionDate): Carbon
    {
        $txDate = $transactionDate instanceof Carbon ? $transactionDate->copy() : Carbon::parse($transactionDate);

        if (! empty($this->billing_cycle_day)) {
            $maxDayThisMonth = $txDate->daysInMonth;
            $cycleDayThisMonth = min($this->billing_cycle_day, $maxDayThisMonth);

            if ($txDate->day <= $cycleDayThisMonth) {
                $statementDate = $txDate->copy()->setDay($cycleDayThisMonth);
            } else {
                $nextMonth = $txDate->copy()->addMonthNoOverflow();
                $statementDate = $nextMonth->setDay(min($this->billing_cycle_day, $nextMonth->daysInMonth));
            }

            if (! empty($this->due_day)) {
                if ($this->due_day > $this->billing_cycle_day) {
                    return $statementDate->copy()->setDay(min($this->due_day, $statementDate->daysInMonth));
                }

                $dueMonth = $statementDate->copy()->addMonthNoOverflow();

                return $dueMonth->setDay(min($this->due_day, $dueMonth->daysInMonth));
            }

            return $statementDate->copy()->addMonthNoOverflow();
        }

        if (! empty($this->due_day)) {
            $nextMonth = $txDate->copy()->addMonthNoOverflow();

            return $nextMonth->setDay(min($this->due_day, $nextMonth->daysInMonth));
        }

        return $txDate->copy()->addMonthNoOverflow();
    }

    public function hasLateInterest(): bool
    {
        return in_array($this->late_interest_type, LateInterestService::VALID_TYPES, true)
            && $this->late_interest_type !== 'none'
            && (float) $this->late_interest_rate > 0;
    }

    public function lateInterestRuleLabel(): ?string
    {
        return app(LateInterestService::class)->describeRule(
            $this->late_interest_type,
            (float) ($this->late_interest_rate ?? 0),
            (int) ($this->late_grace_days ?? 0)
        );
    }

    /**
     * @param  iterable<int, Installment>  $installments
     * @param  callable(Installment): float|null  $baseAmountResolver
     * @return array{total: float, per_installment: array<int, float>, overdue_count: int}
     */
    public function calculateLateInterestForInstallments(
        iterable $installments,
        Carbon|string $paymentDate,
        ?callable $baseAmountResolver = null
    ): array {
        return app(LateInterestService::class)->calculateForInstallments(
            $installments,
            $paymentDate,
            $this->late_interest_type,
            (float) ($this->late_interest_rate ?? 0),
            (int) ($this->late_grace_days ?? 0),
            $baseAmountResolver
        );
    }

    /**
     * @return array{days_overdue: int, chargeable_days: int, months_charged: int, late_interest_amount: float, type: string, rate: float, grace_days: int}
     */
    public function calculateLateInterestFor(float $baseAmount, Carbon|string $dueDate, Carbon|string $paymentDate): array
    {
        return app(LateInterestService::class)->calculate(
            $baseAmount,
            $dueDate,
            $paymentDate,
            $this->late_interest_type,
            (float) ($this->late_interest_rate ?? 0),
            (int) ($this->late_grace_days ?? 0)
        );
    }
}
