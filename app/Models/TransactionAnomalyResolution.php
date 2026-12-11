<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionAnomalyResolution extends Model
{
    use HasFactory;

    public const TYPE_DUPLICATE = 'duplicate';

    public const TYPE_OUTLIER = 'outlier';

    public const TYPE_SPIKE = 'spike';

    public const SCOPE_TRANSACTION = 'transaction';

    public const SCOPE_CATEGORY_PERIOD = 'category_period';

    protected $fillable = [
        'space_id',
        'anomaly_type',
        'scope',
        'transaction_id',
        'category_id',
        'period_start',
        'period_end',
        'peer_transaction_ids',
        'snapshot',
        'reason',
        'resolved_by',
        'resolved_at',
        'reopened_by',
        'reopened_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'peer_transaction_ids' => 'array',
            'snapshot' => 'array',
            'resolved_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'transaction_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('reopened_at');
    }

    public function isActive(): bool
    {
        return $this->reopened_at === null;
    }

    public function isCategoryPeriodScope(): bool
    {
        return $this->scope === self::SCOPE_CATEGORY_PERIOD;
    }

    public function typeLabel(): string
    {
        return match ($this->anomaly_type) {
            self::TYPE_DUPLICATE => 'Potensi Ganda',
            self::TYPE_OUTLIER => 'Nominal Ekstrem',
            self::TYPE_SPIKE => 'Lonjakan Kategori',
            default => ucfirst((string) $this->anomaly_type),
        };
    }

    public function scopeLabel(): string
    {
        if ($this->isCategoryPeriodScope()) {
            $categoryName = $this->category?->name ?? ($this->snapshot['category_name'] ?? 'Kategori');
            $periodText = $this->period_start && $this->period_end
                ? $this->period_start->format('d M Y').' - '.$this->period_end->format('d M Y')
                : 'Periode aktif';

            return "Kategori {$categoryName} ({$periodText})";
        }

        return 'Transaksi spesifik';
    }
}
