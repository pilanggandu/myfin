<?php

namespace App\Models;

use App\Services\BudgetRolloverService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Budget extends Model
{
    use HasFactory;

    protected $fillable = [
        'space_id',
        'category_id',
        'year',
        'month',
        'limit_amount',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'limit_amount' => 'integer',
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

    public function spentAmount(): int
    {
        $start = sprintf('%04d-%02d-01', $this->year, $this->month);
        $end = Carbon::createFromDate($this->year, $this->month, 1)->endOfMonth()->toDateString();

        $directExpense = (int) FinancialTransaction::query()
            ->where('financial_transactions.space_id', $this->space_id)
            ->where('financial_transactions.category_id', $this->category_id)
            ->where('financial_transactions.is_split', false)
            ->posted()
            ->expense()
            ->whereBetween('financial_transactions.transaction_date', [$start, $end])
            ->join('transaction_entries', 'financial_transactions.id', '=', 'transaction_entries.transaction_id')
            ->sum(DB::raw('ABS(transaction_entries.amount_signed)'));

        $splitExpense = (int) TransactionSplit::query()
            ->where('transaction_splits.space_id', $this->space_id)
            ->where('transaction_splits.category_id', $this->category_id)
            ->whereHas('transaction', function ($query) use ($start, $end): void {
                $query->posted()
                    ->expense()
                    ->whereBetween('transaction_date', [$start, $end]);
            })
            ->sum('amount');

        $transferFees = (int) FinancialTransaction::query()
            ->where('space_id', $this->space_id)
            ->where('fee_category_id', $this->category_id)
            ->posted()
            ->transfer()
            ->whereBetween('transaction_date', [$start, $end])
            ->sum('fee_amount');

        $directRefund = (int) FinancialTransaction::query()
            ->where('financial_transactions.space_id', $this->space_id)
            ->where('financial_transactions.category_id', $this->category_id)
            ->where('financial_transactions.is_split', false)
            ->posted()
            ->refund()
            ->whereBetween('financial_transactions.transaction_date', [$start, $end])
            ->join('transaction_entries', 'financial_transactions.id', '=', 'transaction_entries.transaction_id')
            ->where('transaction_entries.amount_signed', '>', 0)
            ->sum('transaction_entries.amount_signed');

        $splitRefund = (int) TransactionSplit::query()
            ->where('transaction_splits.space_id', $this->space_id)
            ->where('transaction_splits.category_id', $this->category_id)
            ->whereHas('transaction', function ($query) use ($start, $end): void {
                $query->posted()
                    ->refund()
                    ->whereBetween('transaction_date', [$start, $end])
                    ->whereHas('entries', fn ($eq) => $eq->where('amount_signed', '>', 0));
            })
            ->sum('amount');

        return max(0, $directExpense + $splitExpense + $transferFees - $directRefund - $splitRefund);
    }

    public function rolloverAmount(): int
    {
        if (isset($this->rollover_amount)) {
            return (int) $this->rollover_amount;
        }

        if (! $this->category || ! $this->category->isRolloverEnabled()) {
            return 0;
        }

        $service = app(BudgetRolloverService::class);
        $res = $service->calculateRollover($this->space, $this->category, $this->year, $this->month);

        return $this->rollover_amount = (int) $res['rollover_amount'];
    }

    public function effectiveLimitAmount(): int
    {
        if (isset($this->effective_limit_amount)) {
            return (int) $this->effective_limit_amount;
        }

        return $this->effective_limit_amount = max(0, (int) ($this->limit_amount + $this->rolloverAmount()));
    }

    public function isRolloverEnabled(): bool
    {
        return (bool) ($this->category?->isRolloverEnabled());
    }

    public function remainingAmount(): int
    {
        return (int) ($this->effectiveLimitAmount() - $this->spentAmount());
    }

    public function percentageSpent(): float
    {
        $limit = $this->effectiveLimitAmount();
        if ($limit <= 0) {
            return $this->spentAmount() > 0 ? 100.0 : 0.0;
        }

        return round(($this->spentAmount() / $limit) * 100, 1);
    }

    public function isOverBudget(): bool
    {
        return $this->spentAmount() > $this->effectiveLimitAmount();
    }

    public function periodLabel(): string
    {
        return Carbon::createFromDate($this->year, $this->month, 1)->translatedFormat('F Y');
    }

    public function scopePeriod($query, int $year, int $month)
    {
        return $query->where('year', $year)->where('month', $month);
    }
}
