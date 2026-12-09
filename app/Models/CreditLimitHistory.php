<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditLimitHistory extends Model
{
    use HasFactory;

    public const CHANGE_TYPE_LABELS = [
        'upgrade' => 'Upgrade Limit',
        'downgrade' => 'Downgrade Limit',
        'extra_limit' => 'Extra Limit',
        'extra_limit_removed' => 'Hapus Extra Limit',
    ];

    protected $fillable = [
        'space_id',
        'credit_account_id',
        'credit_facility_id',
        'change_type',
        'previous_limit',
        'new_limit',
        'delta_amount',
        'starts_at',
        'expires_at',
        'effective_date',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'previous_limit' => 'float',
            'new_limit' => 'float',
            'delta_amount' => 'float',
            'starts_at' => 'date',
            'expires_at' => 'date',
            'effective_date' => 'date',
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

    public function creditFacility(): BelongsTo
    {
        return $this->belongsTo(CreditFacility::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('effective_date')->orderByDesc('id');
    }

    public function changeTypeLabel(): string
    {
        return self::CHANGE_TYPE_LABELS[$this->change_type] ?? $this->change_type;
    }

    public function targetName(): string
    {
        if ($this->creditAccount) {
            return $this->creditAccount->name;
        }

        if ($this->creditFacility) {
            return $this->creditFacility->name;
        }

        return 'Akun / Fasilitas Dihapus';
    }

    public function getFormattedPreviousLimitAttribute(): string
    {
        return self::formatRupiah($this->previous_limit);
    }

    public function getFormattedNewLimitAttribute(): string
    {
        return self::formatRupiah($this->new_limit);
    }

    public function getFormattedDeltaAmountAttribute(): string
    {
        $prefix = $this->delta_amount >= 0 ? '+' : '-';

        return $prefix.self::formatRupiah(abs($this->delta_amount));
    }

    private static function formatRupiah(float $value): string
    {
        $decimals = fmod($value, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($value, $decimals, ',', '.');
    }
}
