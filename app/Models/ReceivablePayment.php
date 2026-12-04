<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceivablePayment extends Model
{
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'repayment',
        'interest_amount' => 0,
        'status' => 'posted',
    ];

    protected $fillable = [
        'space_id',
        'receivable_id',
        'type',
        'destination_account_id',
        'transaction_id',
        'interest_transaction_id',
        'principal_amount',
        'interest_amount',
        'total_received',
        'payment_date',
        'status',
        'notes',
        'request_key',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'principal_amount' => 'float',
            'interest_amount' => 'float',
            'total_received' => 'float',
            'payment_date' => 'date',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function receivable(): BelongsTo
    {
        return $this->belongsTo(Receivable::class);
    }

    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'destination_account_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'transaction_id');
    }

    public function interestTransaction(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'interest_transaction_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where('status', 'posted');
    }

    public function scopeVoid(Builder $query): Builder
    {
        return $query->where('status', 'void');
    }

    public function scopeRepayments(Builder $query): Builder
    {
        return $query->where('type', 'repayment');
    }

    public function scopeWriteOffs(Builder $query): Builder
    {
        return $query->where('type', 'write_off');
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function isVoid(): bool
    {
        return $this->status === 'void';
    }

    public function isRepayment(): bool
    {
        return $this->type === 'repayment';
    }

    public function isWriteOff(): bool
    {
        return $this->type === 'write_off';
    }

    public function typeLabel(): string
    {
        return $this->isWriteOff() ? 'Hapus Buku / Ikhlaskan' : 'Pelunasan Piutang';
    }
}
