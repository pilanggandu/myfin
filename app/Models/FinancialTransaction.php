<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class FinancialTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'space_id',
        'refunded_transaction_id',
        'type',
        'transaction_date',
        'transaction_time',
        'description',
        'notes',
        'category_id',
        'fee_amount',
        'fee_category_id',
        'member_id',
        'status',
        'is_split',
        'is_split_payment',
        'request_key',
        'created_by',
        'updated_by',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'fee_amount' => 'decimal:2',
            'is_split' => 'boolean',
            'is_split_payment' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function feeCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'fee_category_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function refundedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refunded_transaction_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'refunded_transaction_id')
            ->orderBy('transaction_date', 'desc')
            ->orderBy('transaction_time', 'desc')
            ->orderBy('id', 'desc');
    }

    public function postedRefunds(): HasMany
    {
        return $this->refunds()->where('status', 'posted');
    }

    public function recurringOccurrence(): HasOne
    {
        return $this->hasOne(RecurringOccurrence::class, 'transaction_id');
    }

    public function installmentPlan(): HasOne
    {
        return $this->hasOne(InstallmentPlan::class, 'financial_transaction_id');
    }

    public function creditPayment(): HasOne
    {
        return $this->hasOne(CreditPayment::class, 'transaction_id');
    }

    public function receivableDisbursement(): HasOne
    {
        return $this->hasOne(Receivable::class, 'disbursement_transaction_id');
    }

    public function receivablePersonalExpense(): HasOne
    {
        return $this->hasOne(Receivable::class, 'personal_expense_transaction_id');
    }

    public function receivablePayment(): HasOne
    {
        return $this->hasOne(ReceivablePayment::class, 'transaction_id');
    }

    public function receivableInterestPayment(): HasOne
    {
        return $this->hasOne(ReceivablePayment::class, 'interest_transaction_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TransactionEntry::class, 'transaction_id');
    }

    public function splits(): HasMany
    {
        return $this->hasMany(TransactionSplit::class, 'transaction_id');
    }

    public function isSplit(): bool
    {
        return (bool) $this->is_split;
    }

    public function splitTotal(): float
    {
        return (float) $this->splits->sum('amount');
    }

    public function isSplitBalanced(): bool
    {
        return abs($this->totalAmount() - $this->splitTotal()) < 0.01;
    }

    public function isSplitPayment(): bool
    {
        if ($this->is_split_payment) {
            return true;
        }

        return $this->isExpense()
            ? $this->sourceEntries()->count() > 1
            : ($this->isIncome() ? $this->destinationEntries()->count() > 1 : false);
    }

    public function splitPaymentTotal(): float
    {
        return (float) ($this->isExpense()
            ? abs($this->sourceEntries()->sum('amount_signed'))
            : $this->destinationEntries()->sum('amount_signed'));
    }

    public function isSplitPaymentBalanced(): bool
    {
        return abs($this->totalAmount() - $this->splitPaymentTotal()) < 0.01;
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(TransactionRevision::class, 'transaction_id')->orderBy('created_at', 'desc');
    }

    public function anomalyResolutions(): HasMany
    {
        return $this->hasMany(TransactionAnomalyResolution::class, 'transaction_id')->orderByDesc('resolved_at');
    }

    public function formattedTime(): ?string
    {
        return $this->transaction_time ? substr($this->transaction_time, 0, 5) : null;
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where('status', 'posted');
    }

    public function scopeVoid(Builder $query): Builder
    {
        return $query->where('status', 'void');
    }

    public function scopeIncome(Builder $query): Builder
    {
        return $query->where('type', 'income');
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

    public function scopeRefund(Builder $query): Builder
    {
        return $query->where('type', 'refund');
    }

    public function scopeReceivableDisbursement(Builder $query): Builder
    {
        return $query->where('type', 'receivable_disbursement');
    }

    public function scopeReceivableRepayment(Builder $query): Builder
    {
        return $query->where('type', 'receivable_repayment');
    }

    public function scopePastOrToday(Builder $query, ?string $date = null): Builder
    {
        return $query->whereDate('transaction_date', '<=', $date ?? now()->toDateString());
    }

    public function scopeRecent(Builder $query, ?string $date = null): Builder
    {
        return $query->posted()
            ->pastOrToday($date)
            ->latestFirst();
    }

    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderBy('transaction_date', 'desc')
            ->orderBy('transaction_time', 'desc')
            ->orderBy('id', 'desc');
    }

    public function scopeOldestFirst(Builder $query): Builder
    {
        return $query->orderBy('transaction_date', 'asc')
            ->orderBy('transaction_time', 'asc')
            ->orderBy('id', 'asc');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $trimmed = trim((string) $term);

        if ($trimmed === '') {
            return $query;
        }

        $like = "%{$trimmed}%";
        $amount = self::parseSearchableAmount($trimmed);

        return $query->where(function (Builder $searchQuery) use ($like, $amount): void {
            $searchQuery->where('description', 'like', $like)
                ->orWhereHas('category', fn (Builder $q) => $q->where('name', 'like', $like))
                ->orWhereHas('feeCategory', fn (Builder $q) => $q->where('name', 'like', $like))
                ->orWhereHas('member', fn (Builder $q) => $q->where('name', 'like', $like))
                ->orWhereHas('entries.account', fn (Builder $q) => $q->where('name', 'like', $like))
                ->orWhereHas('splits.category', fn (Builder $q) => $q->where('name', 'like', $like))
                ->orWhereHas('splits.member', fn (Builder $q) => $q->where('name', 'like', $like))
                ->orWhereHas('splits', fn (Builder $q) => $q->where('notes', 'like', $like));

            if ($amount !== null) {
                $searchQuery->orWhere('fee_amount', $amount)
                    ->orWhereHas('entries', fn (Builder $q) => $q->whereIn('amount_signed', [$amount, -$amount]));
            }
        });
    }

    public static function parseSearchableAmount(string $term): ?float
    {
        $trimmed = trim($term);

        if ($trimmed === '' || ! preg_match('/^(?:rp\.?\s*)?[\d.,]+$/i', $trimmed)) {
            return null;
        }

        $cleaned = preg_replace('/^rp\.?\s*/i', '', $trimmed);
        if ($cleaned === null || $cleaned === '') {
            return null;
        }

        if (str_contains($cleaned, ',')) {
            $normalized = str_replace('.', '', $cleaned);
            $normalized = str_replace(',', '.', $normalized);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $cleaned)) {
            $normalized = str_replace('.', '', $cleaned);
        } elseif (substr_count($cleaned, '.') > 1) {
            $normalized = str_replace('.', '', $cleaned);
        } else {
            $normalized = $cleaned;
        }

        if (! is_numeric($normalized)) {
            return null;
        }

        $value = round((float) $normalized, 2);

        return $value > 0 ? $value : null;
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function isVoid(): bool
    {
        return $this->status === 'void';
    }

    public function isVoided(): bool
    {
        return $this->isVoid();
    }

    public function isIncome(): bool
    {
        return $this->type === 'income';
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

    public function isRefund(): bool
    {
        return $this->type === 'refund';
    }

    public function isReceivableDisbursement(): bool
    {
        return $this->type === 'receivable_disbursement';
    }

    public function isReceivableRepayment(): bool
    {
        return $this->type === 'receivable_repayment';
    }

    public function isReceivableFlow(): bool
    {
        return in_array($this->type, ['receivable_disbursement', 'receivable_repayment'], true);
    }

    public function isExpenseRefund(): bool
    {
        if (! $this->isRefund()) {
            return false;
        }

        if ($this->entries->isNotEmpty()) {
            return (int) $this->entries->sum('amount_signed') >= 0;
        }

        return $this->refundedTransaction?->isExpense() ?? true;
    }

    public function isIncomeRefund(): bool
    {
        if (! $this->isRefund()) {
            return false;
        }

        if ($this->entries->isNotEmpty()) {
            return (int) $this->entries->sum('amount_signed') < 0;
        }

        return $this->refundedTransaction?->isIncome() ?? false;
    }

    public function refundedAmount(): int
    {
        if (! in_array($this->type, ['expense', 'income'], true)) {
            return 0;
        }

        $refunds = $this->relationLoaded('refunds')
            ? $this->refunds->where('status', 'posted')
            : $this->postedRefunds()->with('entries')->get();

        return (int) $refunds->sum(fn (self $refund): int => $refund->totalAmount());
    }

    public function remainingRefundableAmount(): int
    {
        if (! $this->isPosted() || ! in_array($this->type, ['expense', 'income'], true)) {
            return 0;
        }

        return max(0, $this->totalAmount() - $this->refundedAmount());
    }

    public function canBeRefunded(): bool
    {
        return $this->isPosted()
            && in_array($this->type, ['expense', 'income'], true)
            && $this->installmentPlan === null
            && $this->remainingRefundableAmount() > 0;
    }

    public function totalAmount(): int
    {
        if ($this->isRefund()) {
            return (int) $this->entries->sum(fn (TransactionEntry $entry): int => abs((int) $entry->amount_signed));
        }

        if ($this->isExpense() || $this->isReceivableDisbursement()) {
            $entries = $this->entries->where('amount_signed', '<', 0);

            return $entries->isNotEmpty() ? abs((int) $entries->sum('amount_signed')) : 0;
        }

        $entries = $this->entries->where('amount_signed', '>', 0);

        return $entries->isNotEmpty() ? (int) $entries->sum('amount_signed') : 0;
    }

    public function totalDeductedFromSource(): int|float
    {
        if ($this->isTransfer() || $this->isCreditPayment()) {
            return $this->totalAmount() + (float) ($this->fee_amount ?? 0);
        }

        return $this->totalAmount();
    }

    public function sourceAccount(): ?Account
    {
        return $this->entries->firstWhere('amount_signed', '<', 0)?->account;
    }

    /**
     * @return Collection<int, Account>
     */
    public function sourceAccounts(): Collection
    {
        return $this->sourceEntries()
            ->map(fn (TransactionEntry $entry): ?Account => $entry->account)
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, TransactionEntry>
     */
    public function sourceEntries(): Collection
    {
        return $this->entries->where('amount_signed', '<', 0)->values();
    }

    public function destinationAccount(): ?Account
    {
        return $this->entries->firstWhere('amount_signed', '>', 0)?->account;
    }

    /**
     * @return Collection<int, Account>
     */
    public function destinationAccounts(): Collection
    {
        return $this->destinationEntries()
            ->map(fn (TransactionEntry $entry): ?Account => $entry->account)
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, TransactionEntry>
     */
    public function destinationEntries(): Collection
    {
        return $this->entries->where('amount_signed', '>', 0)->values();
    }

    public function getFormattedAmountAttribute(): string
    {
        return 'Rp '.number_format($this->totalAmount(), 0, ',', '.');
    }
}
