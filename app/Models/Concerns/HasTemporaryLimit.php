<?php

namespace App\Models\Concerns;

use Carbon\Carbon;

trait HasTemporaryLimit
{
    public function hasTemporaryLimitConfigured(): bool
    {
        return (float) ($this->temporary_limit ?? 0) > 0;
    }

    public function isTemporaryLimitScheduled(?Carbon $asOf = null): bool
    {
        if (! $this->hasTemporaryLimitConfigured() || $this->temporary_limit_starts_at === null) {
            return false;
        }

        $today = ($asOf ?? $this->space?->now() ?? now())->copy()->startOfDay();

        return $this->temporary_limit_starts_at->copy()->startOfDay()->gt($today);
    }

    public function hasActiveTemporaryLimit(?Carbon $asOf = null): bool
    {
        if (! $this->hasTemporaryLimitConfigured()) {
            return false;
        }

        $today = ($asOf ?? $this->space?->now() ?? now())->copy()->startOfDay();

        if ($this->temporary_limit_starts_at !== null && $this->temporary_limit_starts_at->copy()->startOfDay()->gt($today)) {
            return false;
        }

        if ($this->temporary_limit_expires_at !== null && $this->temporary_limit_expires_at->copy()->startOfDay()->lt($today)) {
            return false;
        }

        return true;
    }

    public function activeTemporaryLimit(?Carbon $asOf = null): float
    {
        return $this->hasActiveTemporaryLimit($asOf) ? round((float) $this->temporary_limit, 2) : 0.0;
    }

    public function isTemporaryLimitExpired(?Carbon $asOf = null): bool
    {
        if (! $this->hasTemporaryLimitConfigured() || $this->temporary_limit_expires_at === null) {
            return false;
        }

        $today = ($asOf ?? $this->space?->now() ?? now())->copy()->startOfDay();

        return $this->temporary_limit_expires_at->copy()->startOfDay()->lt($today);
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
}
