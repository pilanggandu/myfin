<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Space extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'owner_id',
        'timezone',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'space_members')
            ->withPivot(['role', 'status'])
            ->withTimestamps();
    }

    public function activeMembers(): BelongsToMany
    {
        return $this->members()->wherePivot('status', 'active');
    }

    public function spaceMembers(): HasMany
    {
        return $this->hasMany(SpaceMember::class);
    }

    public function isPersonal(): bool
    {
        return $this->type === 'personal';
    }

    public function isShared(): bool
    {
        return $this->type === 'shared';
    }

    public function isOwner(User|int $user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return (int) $this->owner_id === (int) $userId;
    }

    public function hasMember(User|int $user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->activeMembers()->where('users.id', $userId)->exists();
    }

    public function hasActiveMember(User|int $user): bool
    {
        return $this->hasMember($user);
    }

    public function now(): Carbon
    {
        return Carbon::now($this->timezone ?: config('app.timezone', 'Asia/Jakarta'));
    }

    public function getRoleOf(User|int $user): ?string
    {
        $userId = $user instanceof User ? $user->id : $user;
        $member = $this->spaceMembers()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first();

        return $member?->role;
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function activeAccounts(): HasMany
    {
        return $this->accounts()->whereNull('archived_at');
    }

    public function defaultAccount(): ?Account
    {
        return $this->activeAccounts()->where('is_default', true)->first()
            ?? $this->activeAccounts()->first();
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function activeCategories(): HasMany
    {
        return $this->categories()->whereNull('archived_at');
    }

    /**
     * Get IDs of the most recently used categories for transactions in this space.
     *
     * @return list<int>
     */
    public function recentCategoryIds(?string $type = null, int $limit = 5, bool $activeOnly = true): array
    {
        $allowedCategoryIds = $activeOnly
            ? $this->activeCategories()
            : $this->categories();

        if ($type !== null) {
            $allowedCategoryIds->where('type', $type);
        }

        return $this->financialTransactions()
            ->where('status', 'posted')
            ->when(
                $type !== null,
                fn ($query) => $query->where('type', $type),
                fn ($query) => $query->whereIn('type', ['income', 'expense'])
            )
            ->whereNotNull('category_id')
            ->whereIn('category_id', $allowedCategoryIds->select('id'))
            ->select('category_id')
            ->selectRaw('MAX(updated_at) as last_used_at, MAX(id) as last_transaction_id')
            ->groupBy('category_id')
            ->orderByDesc('last_used_at')
            ->orderByDesc('last_transaction_id')
            ->limit($limit)
            ->pluck('category_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Get IDs of the most recently used accounts for transactions in this space.
     *
     * @return list<int>
     */
    public function recentAccountIds(?string $type = null, int $limit = 5, bool $activeOnly = true): array
    {
        $allowedAccountIds = $activeOnly
            ? $this->activeAccounts()
            : $this->accounts();

        return TransactionEntry::query()
            ->join('financial_transactions', 'financial_transactions.id', '=', 'transaction_entries.transaction_id')
            ->where('financial_transactions.space_id', $this->id)
            ->where('financial_transactions.status', 'posted')
            ->when(
                $type !== null,
                fn ($query) => $query->where('financial_transactions.type', $type)
            )
            ->whereIn('transaction_entries.account_id', $allowedAccountIds->select('id'))
            ->select('transaction_entries.account_id')
            ->selectRaw('MAX(financial_transactions.updated_at) as last_used_at, MAX(financial_transactions.id) as last_transaction_id, MAX(transaction_entries.id) as last_entry_id')
            ->groupBy('transaction_entries.account_id')
            ->orderByDesc('last_used_at')
            ->orderByDesc('last_transaction_id')
            ->orderByDesc('last_entry_id')
            ->limit($limit)
            ->pluck('transaction_entries.account_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    public function customMembers(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function recurringSchedules(): HasMany
    {
        return $this->hasMany(RecurringSchedule::class);
    }

    public function creditAccounts(): HasMany
    {
        return $this->hasMany(CreditAccount::class);
    }

    public function creditFacilities(): HasMany
    {
        return $this->hasMany(CreditFacility::class);
    }

    public function creditLimitHistories(): HasMany
    {
        return $this->hasMany(CreditLimitHistory::class);
    }

    public function installmentPlans(): HasMany
    {
        return $this->hasMany(InstallmentPlan::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    public function activeGoals(): HasMany
    {
        return $this->goals()->where('status', 'active');
    }

    public function goalContributions(): HasMany
    {
        return $this->hasMany(GoalContribution::class);
    }

    public function shortPlans(): HasMany
    {
        return $this->hasMany(ShortPlan::class);
    }

    public function plannedShortPlans(): HasMany
    {
        return $this->shortPlans()->where('status', 'planned');
    }

    public function plannedIncomes(): HasMany
    {
        return $this->hasMany(PlannedIncome::class);
    }

    public function transactionRules(): HasMany
    {
        return $this->hasMany(TransactionRule::class);
    }

    public function activeTransactionRules(): HasMany
    {
        return $this->transactionRules()->active()->ordered();
    }

    public function activePlannedIncomes(): HasMany
    {
        return $this->plannedIncomes()->where('status', 'planned');
    }

    public function receivables(): HasMany
    {
        return $this->hasMany(Receivable::class);
    }

    public function activeReceivables(): HasMany
    {
        return $this->receivables()->whereIn('status', ['unpaid', 'partial']);
    }

    public function totalReceivablesBalance(): float
    {
        return round((float) $this->activeReceivables()
            ->get()
            ->sum(fn (Receivable $receivable): float => $receivable->remainingAmount()), 2);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function anomalyResolutions(): HasMany
    {
        return $this->hasMany(TransactionAnomalyResolution::class);
    }

    public function financialSimulations(): HasMany
    {
        return $this->hasMany(FinancialSimulation::class);
    }

    public function totalBalance(): int
    {
        $total = 0;
        foreach ($this->accounts()->whereNull('archived_at')->whereIn('type', ['bank', 'e-wallet', 'cash', 'investment'])->get() as $account) {
            $total += $account->currentBalance();
        }

        return $total;
    }

    public function investmentBalance(): int
    {
        $total = 0;
        foreach ($this->accounts()->whereNull('archived_at')->where('type', 'investment')->get() as $account) {
            $total += $account->currentBalance();
        }

        return $total;
    }

    public function creditLiabilities(): float
    {
        $total = 0.0;
        foreach ($this->creditAccounts()->whereNull('archived_at')->with('ledgerAccount')->get() as $creditAccount) {
            $total += $creditAccount->currentLiability();
        }

        return round($total, 2);
    }

    public function revolvingCreditLiabilities(): float
    {
        $total = 0.0;
        foreach ($this->creditAccounts()->whereNull('archived_at')->whereIn('type', ['credit_card', 'paylater'])->with('ledgerAccount')->get() as $creditAccount) {
            $total += $creditAccount->currentLiability();
        }

        return round($total, 2);
    }

    public function loanLiabilities(): float
    {
        $total = 0.0;
        foreach ($this->creditAccounts()->whereNull('archived_at')->where('type', 'loan')->with('ledgerAccount')->get() as $creditAccount) {
            $total += $creditAccount->currentLiability();
        }

        return round($total, 2);
    }

    public function creditLimitLiabilities(): float
    {
        $total = 0.0;
        foreach ($this->creditAccounts()->whereNull('archived_at')->with('ledgerAccount')->get() as $creditAccount) {
            if ($creditAccount->usesCreditLimit()) {
                $total += $creditAccount->currentLiability();
            }
        }

        return round($total, 2);
    }

    public function totalCreditLimit(): float
    {
        $standaloneLimit = (float) $this->creditAccounts()
            ->whereNull('archived_at')
            ->whereNull('credit_facility_id')
            ->where(function ($q) {
                $q->whereIn('type', ['credit_card', 'paylater'])
                    ->orWhere(fn ($loanQ) => $loanQ->where('type', 'loan')->where('has_limit', true));
            })
            ->with('space')
            ->get()
            ->sum(fn (CreditAccount $account): float => $account->effectiveLimit());

        $facilitiesLimit = (float) $this->creditFacilities()
            ->get()
            ->sum(fn (CreditFacility $facility): float => $facility->effectiveLimit());

        return round($standaloneLimit + $facilitiesLimit, 2);
    }

    public function totalAvailableLimit(): float
    {
        $standaloneAvailable = (float) $this->creditAccounts()
            ->whereNull('archived_at')
            ->whereNull('credit_facility_id')
            ->where(function ($q) {
                $q->whereIn('type', ['credit_card', 'paylater'])
                    ->orWhere(fn ($loanQ) => $loanQ->where('type', 'loan')->where('has_limit', true));
            })
            ->with(['ledgerAccount', 'space'])
            ->get()
            ->sum(fn (CreditAccount $account): float => $account->availableLimit());

        $facilitiesAvailable = (float) $this->creditFacilities()
            ->get()
            ->sum(fn (CreditFacility $facility): float => $facility->availableLimit());

        return round($standaloneAvailable + $facilitiesAvailable, 2);
    }

    public function createDefaultCategories(): void
    {
        $defaultIncome = [
            'Gaji',
            'Bonus & Tunjangan',
            'Usaha & Bisnis',
            'Investasi',
            'Lainnya',
        ];

        $defaultExpense = [
            'Makanan & Minuman',
            'Belanja Harian',
            'Tempat Tinggal',
            'Transportasi',
            'Utilitas & Tagihan',
            'Kesehatan',
            'Hiburan & Rekreasi',
            'Pendidikan',
            'Biaya Layanan & Admin',
            'Lainnya',
        ];

        foreach ($defaultIncome as $name) {
            $this->categories()->firstOrCreate([
                'name' => $name,
                'type' => 'income',
            ]);
        }

        foreach ($defaultExpense as $name) {
            $this->categories()->firstOrCreate([
                'name' => $name,
                'type' => 'expense',
            ]);
        }
    }
}
