<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receivable extends Model
{
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'paid_amount' => 0,
        'written_off_amount' => 0,
        'personal_expense_amount' => 0,
        'status' => 'unpaid',
    ];

    protected $fillable = [
        'space_id',
        'member_id',
        'borrower_name',
        'borrower_contact',
        'title',
        'notes',
        'principal_amount',
        'paid_amount',
        'written_off_amount',
        'source_account_id',
        'disbursement_transaction_id',
        'personal_expense_transaction_id',
        'personal_expense_amount',
        'lent_date',
        'due_date',
        'status',
        'settled_at',
        'request_key',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'principal_amount' => 'float',
            'paid_amount' => 'float',
            'written_off_amount' => 'float',
            'personal_expense_amount' => 'float',
            'lent_date' => 'date',
            'due_date' => 'date',
            'settled_at' => 'datetime',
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

    public function sourceAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'source_account_id');
    }

    public function disbursementTransaction(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'disbursement_transaction_id');
    }

    public function personalExpenseTransaction(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'personal_expense_transaction_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ReceivablePayment::class)
            ->orderBy('payment_date', 'desc')
            ->orderBy('id', 'desc');
    }

    public function postedPayments(): HasMany
    {
        return $this->payments()->where('status', 'posted');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', ['unpaid', 'partial']);
    }

    public function scopeSettled(Builder $query): Builder
    {
        return $query->whereIn('status', ['paid', 'written_off']);
    }

    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->where('status', 'unpaid');
    }

    public function scopePartial(Builder $query): Builder
    {
        return $query->where('status', 'partial');
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', 'paid');
    }

    public function scopeWrittenOff(Builder $query): Builder
    {
        return $query->where('status', 'written_off');
    }

    public function scopeCancelled(Builder $query): Builder
    {
        return $query->where('status', 'cancelled');
    }

    public function scopeOverdue(Builder $query, ?Carbon $now = null): Builder
    {
        $today = ($now ?? $this->space?->now() ?? Carbon::now('Asia/Jakarta'))->toDateString();

        return $query->active()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today);
    }

    public function remainingAmount(): float
    {
        if (in_array($this->status, ['paid', 'written_off', 'cancelled'], true)) {
            return 0.0;
        }

        return max(0.0, round((float) $this->principal_amount - (float) $this->paid_amount - (float) $this->written_off_amount, 2));
    }

    public function settledPrincipalAmount(): float
    {
        return round((float) $this->paid_amount + (float) $this->written_off_amount, 2);
    }

    public function progressPercentage(): float
    {
        $principal = (float) $this->principal_amount;
        if ($principal <= 0) {
            return 0.0;
        }

        return min(100.0, round(($this->settledPrincipalAmount() / $principal) * 100, 1));
    }

    public function totalInterestReceived(): float
    {
        $payments = $this->relationLoaded('payments')
            ? $this->payments->where('status', 'posted')->where('type', 'repayment')
            : $this->postedPayments()->where('type', 'repayment')->get();

        return round((float) $payments->sum('interest_amount'), 2);
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['unpaid', 'partial'], true);
    }

    public function isUnpaid(): bool
    {
        return $this->status === 'unpaid';
    }

    public function isPartial(): bool
    {
        return $this->status === 'partial';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isWrittenOff(): bool
    {
        return $this->status === 'written_off';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function canReceivePayment(): bool
    {
        return $this->isActive() && $this->remainingAmount() > 0;
    }

    public function canBeCancelled(): bool
    {
        if ($this->isCancelled()) {
            return false;
        }

        if ((float) $this->paid_amount > 0 || (float) $this->written_off_amount > 0) {
            return false;
        }

        return ! $this->postedPayments()->exists();
    }

    public function isOverdue(?Carbon $now = null): bool
    {
        if (! $this->isActive() || ! $this->due_date) {
            return false;
        }

        $today = ($now ?? $this->space?->now() ?? Carbon::now('Asia/Jakarta'))->copy()->startOfDay();

        return $this->due_date->copy()->startOfDay()->lt($today);
    }

    public function daysUntilDue(?Carbon $now = null): ?int
    {
        if (! $this->due_date) {
            return null;
        }

        $today = ($now ?? $this->space?->now() ?? Carbon::now('Asia/Jakarta'))->copy()->startOfDay();

        return (int) $today->diffInDays($this->due_date->copy()->startOfDay(), false);
    }

    public function dueStatusLabel(?Carbon $now = null): string
    {
        if (! $this->due_date) {
            return 'Fleksibel';
        }

        if (! $this->isActive()) {
            return $this->due_date->translatedFormat('d M Y');
        }

        $days = $this->daysUntilDue($now);
        if ($days < 0) {
            return 'Telat '.abs($days).' hari';
        }

        if ($days === 0) {
            return 'Jatuh Tempo Hari Ini';
        }

        if ($days <= 7) {
            return $days.' hari lagi';
        }

        return $this->due_date->translatedFormat('d M Y');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'unpaid' => 'Belum Dibayar',
            'partial' => 'Dibayar Sebagian',
            'paid' => 'Lunas',
            'written_off' => 'Diikhlaskan',
            'cancelled' => 'Dibatalkan',
            default => ucfirst((string) $this->status),
        };
    }

    public function recalculateTotals(): void
    {
        $postedRepayments = (float) $this->payments()
            ->where('status', 'posted')
            ->where('type', 'repayment')
            ->sum('principal_amount');

        $postedWriteOffs = (float) $this->payments()
            ->where('status', 'posted')
            ->where('type', 'write_off')
            ->sum('principal_amount');

        $paidAmount = round($postedRepayments, 2);
        $writtenOffAmount = round($postedWriteOffs, 2);
        $principal = round((float) $this->principal_amount, 2);
        $settledTotal = round($paidAmount + $writtenOffAmount, 2);

        $status = $this->status;
        $settledAt = $this->settled_at;

        if ($status !== 'cancelled') {
            if ($principal > 0 && $settledTotal >= ($principal - 0.005)) {
                $status = ($paidAmount <= 0 && $writtenOffAmount > 0) ? 'written_off' : 'paid';
                $settledAt = $settledAt ?? now();
            } elseif ($settledTotal > 0) {
                $status = 'partial';
                $settledAt = null;
            } else {
                $status = 'unpaid';
                $settledAt = null;
            }
        }

        $this->update([
            'paid_amount' => $paidAmount,
            'written_off_amount' => $writtenOffAmount,
            'status' => $status,
            'settled_at' => $settledAt,
        ]);
    }
}
