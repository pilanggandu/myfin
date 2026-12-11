<?php

namespace App\Models;

use App\Services\LateInterestService;
use App\Services\SubscriptionAnalyticsService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class RecurringSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'space_id',
        'type',
        'name',
        'member_id',
        'category_id',
        'source_account_id',
        'destination_account_id',
        'credit_account_id',
        'frequency',
        'anchor_day',
        'start_date',
        'end_date',
        'next_due_date',
        'amount',
        'is_variable_amount',
        'late_interest_type',
        'late_interest_rate',
        'late_grace_days',
        'description',
        'status',
        'archived_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'next_due_date' => 'date',
            'anchor_day' => 'integer',
            'amount' => 'integer',
            'is_variable_amount' => 'boolean',
            'late_interest_rate' => 'float',
            'late_grace_days' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function sourceAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'source_account_id');
    }

    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'destination_account_id');
    }

    public function creditAccount(): BelongsTo
    {
        return $this->belongsTo(CreditAccount::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(RecurringOccurrence::class)->orderBy('due_date', 'desc');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reminders(): MorphMany
    {
        return $this->morphMany(Reminder::class, 'remindable');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->where('status', 'active');
    }

    public function scopePaused(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->where('status', 'paused');
    }

    public function scopeActiveOrPaused(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->whereIn('status', ['active', 'paused']);
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNotNull('archived_at')
                ->orWhereIn('status', ['archived', 'cancelled', 'completed']);
        });
    }

    public function scopeExpense(Builder $query): Builder
    {
        return $query->where('type', 'expense');
    }

    public function scopeTransfer(Builder $query): Builder
    {
        return $query->where('type', 'transfer');
    }

    public function scopeCreditPayment(Builder $query): Builder
    {
        return $query->where('type', 'credit_payment');
    }

    public function isExpense(): bool
    {
        return $this->type === 'expense';
    }

    public function isTransfer(): bool
    {
        return $this->type === 'transfer';
    }

    public function isCreditPayment(): bool
    {
        return $this->type === 'credit_payment';
    }

    public function usesCreditAccount(): bool
    {
        return $this->isExpense() && ($this->credit_account_id !== null || ($this->sourceAccount?->creditAccount !== null));
    }

    public function isActive(): bool
    {
        return $this->archived_at === null && $this->status === 'active';
    }

    public function isPaused(): bool
    {
        return $this->archived_at === null && $this->status === 'paused';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null || in_array($this->status, ['archived', 'cancelled', 'completed'], true);
    }

    public function archive(): void
    {
        $this->update([
            'archived_at' => now(),
            'status' => 'archived',
        ]);
    }

    public function unarchive(): void
    {
        $this->update([
            'archived_at' => null,
            'status' => 'active',
        ]);
    }

    public function setStartDateAttribute($value): void
    {
        $this->attributes['start_date'] = $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d')
            : Carbon::parse($value)->format('Y-m-d');
    }

    public function setNextDueDateAttribute($value): void
    {
        $this->attributes['next_due_date'] = $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d')
            : Carbon::parse($value)->format('Y-m-d');
    }

    public function setEndDateAttribute($value): void
    {
        $this->attributes['end_date'] = empty($value) ? null : (
            $value instanceof \DateTimeInterface
                ? $value->format('Y-m-d')
                : Carbon::parse($value)->format('Y-m-d')
        );
    }

    public function dueStatus(string $spaceTimezone = 'Asia/Jakarta'): string
    {
        $todayStr = Carbon::now($spaceTimezone)->toDateString();
        $dueStr = Carbon::parse($this->next_due_date)->toDateString();

        if ($dueStr < $todayStr) {
            return 'overdue';
        }

        if ($dueStr === $todayStr) {
            return 'due';
        }

        return 'upcoming';
    }

    public function dueStatusLabel(string $spaceTimezone = 'Asia/Jakarta'): string
    {
        return match ($this->dueStatus($spaceTimezone)) {
            'overdue' => 'Terlambat',
            'due' => 'Jatuh Tempo Hari Ini',
            default => 'Mendatang',
        };
    }

    public function frequencyLabel(): string
    {
        return match ($this->frequency) {
            'weekly' => 'Mingguan',
            'yearly' => 'Tahunan',
            default => 'Bulanan',
        };
    }

    public function calculateNextDueDate(Carbon $fromDate): Carbon
    {
        if ($this->frequency === 'weekly') {
            return $fromDate->copy()->addWeek();
        }

        if ($this->frequency === 'yearly') {
            $target = $fromDate->copy()->startOfYear()->addYearsNoOverflow(1)->month($fromDate->month);
            $day = min((int) $this->anchor_day, (int) $target->daysInMonth);

            return $target->day($day);
        }

        $target = $fromDate->copy()->startOfMonth()->addMonthsNoOverflow(1);
        $day = min((int) $this->anchor_day, (int) $target->daysInMonth);

        return $target->day($day);
    }

    public function advanceNextDueDate(): void
    {
        $next = $this->calculateNextDueDate(Carbon::parse($this->next_due_date));
        $this->update(['next_due_date' => $next->toDateString()]);
    }

    public function normalizedMonthlyCost(): float
    {
        $amount = (float) ($this->amount ?? 0);

        return match ($this->frequency) {
            'weekly' => round(($amount * 52) / 12, 2),
            'yearly' => round($amount / 12, 2),
            default => $amount,
        };
    }

    public function annualCost(): float
    {
        return round($this->normalizedMonthlyCost() * 12, 2);
    }

    public function subscriptionAnalysis(?Carbon $today = null): array
    {
        return app(SubscriptionAnalyticsService::class)->analyzeSchedule($this, $today);
    }

    public function hasLateInterest(): bool
    {
        return in_array($this->late_interest_type, LateInterestService::VALID_TYPES, true)
            && $this->late_interest_type !== 'none'
            && (float) $this->late_interest_rate > 0;
    }

    /**
     * Kembalikan aturan bunga efektif (milik jadwal sendiri, atau warisan dari akun kredit untuk jadwal bayar tagihan kredit).
     *
     * @return array{type: string, rate: float, grace_days: int}
     */
    public function effectiveLateInterestConfig(): array
    {
        if ($this->hasLateInterest()) {
            return [
                'type' => (string) $this->late_interest_type,
                'rate' => (float) ($this->late_interest_rate ?? 0),
                'grace_days' => (int) ($this->late_grace_days ?? 0),
            ];
        }

        if ($this->isCreditPayment() && $this->creditAccount && $this->creditAccount->hasLateInterest()) {
            return [
                'type' => (string) $this->creditAccount->late_interest_type,
                'rate' => (float) ($this->creditAccount->late_interest_rate ?? 0),
                'grace_days' => (int) ($this->creditAccount->late_grace_days ?? 0),
            ];
        }

        return [
            'type' => 'none',
            'rate' => 0.0,
            'grace_days' => 0,
        ];
    }

    public function lateInterestRuleLabel(): ?string
    {
        $cfg = $this->effectiveLateInterestConfig();

        return app(LateInterestService::class)->describeRule($cfg['type'], $cfg['rate'], $cfg['grace_days']);
    }

    /**
     * @return array{days_overdue: int, chargeable_days: int, months_charged: int, late_interest_amount: float, type: string, rate: float, grace_days: int}
     */
    public function calculateLateInterestFor(float $baseAmount, Carbon|string $dueDate, Carbon|string $paymentDate): array
    {
        $cfg = $this->effectiveLateInterestConfig();

        return app(LateInterestService::class)->calculate(
            $baseAmount,
            $dueDate,
            $paymentDate,
            $cfg['type'],
            $cfg['rate'],
            $cfg['grace_days']
        );
    }
}
