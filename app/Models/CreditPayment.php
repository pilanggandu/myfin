<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'space_id',
        'credit_account_id',
        'installment_id',
        'source_account_id',
        'transaction_id',
        'principal_amount',
        'interest_amount',
        'fee_amount',
        'late_interest_amount',
        'total_amount',
        'payment_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'principal_amount' => 'float',
            'interest_amount' => 'float',
            'fee_amount' => 'float',
            'late_interest_amount' => 'float',
            'total_amount' => 'float',
            'payment_date' => 'date',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function creditAccount(): BelongsTo
    {
        return $this->belongsTo(CreditAccount::class);
    }

    public function installment(): BelongsTo
    {
        return $this->belongsTo(Installment::class);
    }

    public function sourceAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'source_account_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class);
    }

    public function getFormattedTotalAmountAttribute(): string
    {
        $amt = (float) $this->total_amount;
        $decimals = fmod($amt, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($amt, $decimals, ',', '.');
    }
}
