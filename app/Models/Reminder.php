<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Reminder extends Model
{
    use HasFactory;

    protected $fillable = [
        'space_id',
        'user_id',
        'title',
        'type',
        'channel',
        'target_phone',
        'remindable_type',
        'remindable_id',
        'amount',
        'due_date',
        'reminder_time',
        'frequency',
        'notes',
        'is_active',
        'last_sent_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'due_date' => 'date',
        'is_active' => 'boolean',
        'last_sent_at' => 'datetime',
    ];

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function remindable(): MorphTo
    {
        return $this->morphTo();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ReminderLog::class);
    }

    /**
     * Map linked morph class back to front-end source type key.
     */
    public function sourceTypeKey(): ?string
    {
        return match ($this->remindable_type) {
            CreditAccount::class => 'credit_statement',
            Installment::class => 'installment',
            RecurringSchedule::class => 'recurring_schedule',
            default => null,
        };
    }

    public function sourceBadgeLabel(): ?string
    {
        return match ($this->remindable_type) {
            CreditAccount::class => 'Tagihan Kredit',
            Installment::class => 'Cicilan',
            RecurringSchedule::class => 'Pembayaran Jadwal',
            default => null,
        };
    }

    /**
     * Resolve the best destination URL for emails and reminder source badges.
     */
    public function actionUrl(): string
    {
        $source = $this->remindable;

        if ($source instanceof CreditAccount) {
            return route('credit.accounts.statement', $source);
        }

        if ($source instanceof Installment) {
            if ($source->installment_plan_id) {
                return route('credit.plans.show', $source->installment_plan_id);
            }

            return route('credit.index', ['tab' => 'plans']);
        }

        if ($source instanceof RecurringSchedule) {
            return route('recurring.show', $source);
        }

        return route('reminders.index');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'bill_payment' => 'Tagihan & Pembayaran',
            'daily_bookkeeping' => 'Catat Transaksi Harian',
            'budget_alert' => 'Peringatan Anggaran',
            'custom' => 'Pengingat Kustom',
            default => ucfirst(str_replace('_', ' ', $this->type)),
        };
    }

    public function channelLabel(): string
    {
        return match ($this->channel) {
            'email' => 'Email',
            'whatsapp' => 'WhatsApp',
            'both' => 'Email & WhatsApp',
            default => ucfirst($this->channel),
        };
    }

    public function frequencyLabel(): string
    {
        return match ($this->frequency) {
            'once' => 'Satu Kali',
            'daily' => 'Harian (Setiap Hari)',
            'weekly' => 'Mingguan (Tiap Pekan)',
            'monthly' => 'Bulanan',
            default => ucfirst($this->frequency),
        };
    }
}
