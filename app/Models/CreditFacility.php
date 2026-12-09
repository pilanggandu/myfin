<?php

namespace App\Models;

use App\Models\Concerns\HasTemporaryLimit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditFacility extends Model
{
    use HasFactory;
    use HasTemporaryLimit;

    protected $fillable = [
        'space_id',
        'name',
        'total_limit',
        'temporary_limit',
        'temporary_limit_starts_at',
        'temporary_limit_expires_at',
        'temporary_limit_notes',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_limit' => 'float',
            'temporary_limit' => 'float',
            'temporary_limit_starts_at' => 'date',
            'temporary_limit_expires_at' => 'date',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function creditAccounts(): HasMany
    {
        return $this->hasMany(CreditAccount::class);
    }

    public function limitHistories(): HasMany
    {
        return $this->hasMany(CreditLimitHistory::class)->orderByDesc('effective_date')->orderByDesc('id');
    }

    public function permanentLimit(): float
    {
        return (float) $this->total_limit;
    }

    public function effectiveLimit(): float
    {
        $cardExtraTemporaryLimit = (float) ($this->creditAccounts()
            ->active()
            ->where(function ($query): void {
                $query->whereNull('sub_limit')->orWhere('sub_limit', '<=', 0);
            })
            ->with('space')
            ->get()
            ->max(fn (CreditAccount $account): float => $account->activeTemporaryLimit()) ?? 0.0);

        return round($this->permanentLimit() + $this->activeTemporaryLimit() + $cardExtraTemporaryLimit, 2);
    }

    public function currentLiability(): float
    {
        return round($this->creditAccounts()
            ->active()
            ->with('ledgerAccount')
            ->get()
            ->sum(fn (CreditAccount $account) => $account->currentLiability()), 2);
    }

    public function availableLimit(): float
    {
        return max(0.0, round($this->effectiveLimit() - $this->currentLiability(), 2));
    }

    public function utilizationRate(): float
    {
        $effectiveLimit = $this->effectiveLimit();
        if ($effectiveLimit <= 0) {
            return 0.0;
        }

        return round(($this->currentLiability() / $effectiveLimit) * 100, 1);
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

    public function getFormattedTotalLimitAttribute(): string
    {
        $decimals = fmod($this->total_limit, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($this->total_limit, $decimals, ',', '.');
    }

    public function getFormattedEffectiveLimitAttribute(): string
    {
        $limit = $this->effectiveLimit();
        $decimals = fmod($limit, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($limit, $decimals, ',', '.');
    }

    public function getFormattedLiabilityAttribute(): string
    {
        $amt = $this->currentLiability();
        $decimals = fmod($amt, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($amt, $decimals, ',', '.');
    }

    public function getFormattedAvailableLimitAttribute(): string
    {
        $amt = $this->availableLimit();
        $decimals = fmod($amt, 1.0) == 0.0 ? 0 : 2;

        return 'Rp '.number_format($amt, $decimals, ',', '.');
    }

    public function getFormattedUtilizationRateAttribute(): string
    {
        return $this->utilizationRate().'%';
    }
}
