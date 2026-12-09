<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Category;
use App\Models\CreditAccount;
use App\Models\CreditDebitNote;
use App\Models\CreditFacility;
use App\Models\CreditLimitHistory;
use App\Models\CreditPayment;
use App\Models\FinancialTransaction;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Member;
use App\Models\Space;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CreditService
{
    public function __construct(
        protected ActivityLogService $activityLog,
        protected LateInterestService $lateInterest
    ) {}

    public function createCreditFacility(Space $space, array $data): CreditFacility
    {
        return DB::transaction(function () use ($space, $data) {
            $facility = CreditFacility::create([
                'space_id' => $space->id,
                'name' => $data['name'],
                'total_limit' => (float) ($data['total_limit'] ?? 0),
                'notes' => $data['notes'] ?? null,
            ]);

            $this->activityLog->log(
                module: 'credit',
                action: 'created',
                description: "Menambahkan fasilitas limit gabungan \"{$facility->name}\" (plafon ".$this->activityLog->formatCurrency($facility->total_limit).')',
                space: $space,
                subject: $facility,
                subjectLabel: $facility->name,
                properties: [
                    'total_limit' => $facility->total_limit,
                ],
            );

            return $facility;
        });
    }

    public function updateCreditFacility(CreditFacility $facility, array $data): CreditFacility
    {
        return DB::transaction(function () use ($facility, $data) {
            $oldTotalLimit = (float) $facility->total_limit;
            $newTotalLimit = round((float) ($data['total_limit'] ?? 0), 2);
            $before = [
                'name' => $facility->name,
                'total_limit' => $oldTotalLimit,
                'notes' => $facility->notes,
            ];

            $facility->update([
                'name' => $data['name'],
                'total_limit' => $newTotalLimit,
                'notes' => $data['notes'] ?? null,
            ]);

            if (abs($newTotalLimit - $oldTotalLimit) >= 0.01) {
                $this->recordLimitHistory(
                    space: $facility->space,
                    actor: auth()->user(),
                    changeType: $newTotalLimit > $oldTotalLimit ? 'upgrade' : 'downgrade',
                    previousLimit: $oldTotalLimit,
                    newLimit: $newTotalLimit,
                    startsAt: null,
                    expiresAt: null,
                    effectiveDate: $facility->space->now()->toDateString(),
                    notes: $data['notes'] ?? null,
                    creditFacility: $facility,
                );
            }

            $diff = $this->activityLog->buildDiff($before, [
                'name' => $facility->name,
                'total_limit' => $facility->total_limit,
                'notes' => $facility->notes,
            ], [
                'name' => 'Nama Fasilitas',
                'total_limit' => 'Total Plafon Limit',
                'notes' => 'Catatan',
            ]);

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "Memperbarui fasilitas limit gabungan \"{$facility->name}\"",
                space: $facility->space,
                subject: $facility,
                subjectLabel: $facility->name,
                properties: $diff,
            );

            return $facility;
        });
    }

    public function applyExtraLimitToAccount(Space $space, User $actor, CreditAccount $creditAccount, array $data): CreditAccount
    {
        if ($creditAccount->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun kredit bukan milik ruang aktif.',
            ]);
        }

        if (! $creditAccount->usesCreditLimit()) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun pinjaman non-limit tidak menggunakan limit kredit atau Extra Limit.',
            ]);
        }

        if ($creditAccount->isArchived()) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun kredit yang diarsipkan tidak dapat diubah limitnya.',
            ]);
        }

        $permanent = $creditAccount->permanentLimit();
        $extraAmount = $this->resolveExtraLimitAmount($permanent, $data);

        return DB::transaction(function () use ($space, $actor, $creditAccount, $extraAmount, $data) {
            $locked = CreditAccount::where('id', $creditAccount->id)->lockForUpdate()->firstOrFail();
            $oldTemp = round((float) ($locked->temporary_limit ?? 0), 2);
            $startsAt = ! empty($data['starts_at']) ? Carbon::parse($data['starts_at'])->toDateString() : null;
            $expiresAt = ! empty($data['expires_at']) ? Carbon::parse($data['expires_at'])->toDateString() : null;
            $notes = $data['notes'] ?? null;

            $locked->update([
                'temporary_limit' => $extraAmount,
                'temporary_limit_starts_at' => $startsAt,
                'temporary_limit_expires_at' => $expiresAt,
                'temporary_limit_notes' => $notes,
            ]);

            $this->recordLimitHistory(
                space: $space,
                actor: $actor,
                changeType: 'extra_limit',
                previousLimit: $oldTemp,
                newLimit: $extraAmount,
                startsAt: $startsAt,
                expiresAt: $expiresAt,
                effectiveDate: $startsAt ?? $space->now()->toDateString(),
                notes: $notes,
                creditAccount: $locked,
            );

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "Mengatur Advanced Extra Limit \"{$locked->name}\" sebesar +".$this->activityLog->formatCurrency($extraAmount),
                space: $space,
                actor: $actor,
                subject: $locked,
                subjectLabel: $locked->name,
                properties: [
                    'extra_limit' => $extraAmount,
                    'starts_at' => $startsAt,
                    'expires_at' => $expiresAt,
                    'notes' => $notes,
                ],
            );

            return $locked->fresh();
        });
    }

    public function removeExtraLimitFromAccount(Space $space, User $actor, CreditAccount $creditAccount, ?string $notes = null): CreditAccount
    {
        if ($creditAccount->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun kredit bukan milik ruang aktif.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $creditAccount, $notes) {
            $locked = CreditAccount::where('id', $creditAccount->id)->lockForUpdate()->firstOrFail();
            $oldTemp = round((float) ($locked->temporary_limit ?? 0), 2);

            if ($oldTemp <= 0) {
                return $locked;
            }

            $locked->update([
                'temporary_limit' => 0.0,
                'temporary_limit_starts_at' => null,
                'temporary_limit_expires_at' => null,
                'temporary_limit_notes' => null,
            ]);

            $this->recordLimitHistory(
                space: $space,
                actor: $actor,
                changeType: 'extra_limit_removed',
                previousLimit: $oldTemp,
                newLimit: 0.0,
                startsAt: null,
                expiresAt: null,
                effectiveDate: $space->now()->toDateString(),
                notes: $notes,
                creditAccount: $locked,
            );

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "Menonaktifkan Extra Limit \"{$locked->name}\" (sebelumnya ".$this->activityLog->formatCurrency($oldTemp).')',
                space: $space,
                actor: $actor,
                subject: $locked,
                subjectLabel: $locked->name,
                properties: [
                    'previous_extra_limit' => $oldTemp,
                    'notes' => $notes,
                ],
            );

            return $locked->fresh();
        });
    }

    public function applyNewLimitToAccount(Space $space, User $actor, CreditAccount $creditAccount, array $data): CreditAccount
    {
        if ($creditAccount->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun kredit bukan milik ruang aktif.',
            ]);
        }

        if (! $creditAccount->usesCreditLimit()) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun pinjaman non-limit tidak menggunakan plafon limit.',
            ]);
        }

        if ($creditAccount->isArchived()) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun kredit yang diarsipkan tidak dapat diubah limitnya.',
            ]);
        }

        if ($creditAccount->isSharedFacility() && $creditAccount->creditFacility && ($creditAccount->sub_limit === null || $creditAccount->sub_limit <= 0)) {
            $this->applyNewLimitToFacility($space, $actor, $creditAccount->creditFacility, $data);

            return $creditAccount->fresh(['creditFacility']);
        }

        $isSubLimit = $creditAccount->isSharedFacility() && $creditAccount->sub_limit !== null && $creditAccount->sub_limit > 0;
        $currentPermanent = $creditAccount->permanentLimit();
        $newPermanent = $this->resolveNewLimitAmount($currentPermanent, $data);
        $changeType = $newPermanent > $currentPermanent ? 'upgrade' : 'downgrade';

        return DB::transaction(function () use ($space, $actor, $creditAccount, $isSubLimit, $currentPermanent, $newPermanent, $changeType, $data) {
            $locked = CreditAccount::where('id', $creditAccount->id)->lockForUpdate()->firstOrFail();
            $oldTemp = round((float) ($locked->temporary_limit ?? 0), 2);
            $effectiveDate = ! empty($data['effective_date'])
                ? Carbon::parse($data['effective_date'])->toDateString()
                : $space->now()->toDateString();
            $notes = $data['notes'] ?? null;

            $updates = $isSubLimit
                ? ['sub_limit' => $newPermanent]
                : ['credit_limit' => $newPermanent];

            $shouldResetExtra = ! empty($data['reset_extra_limit']) && $oldTemp > 0;
            if ($shouldResetExtra) {
                $updates['temporary_limit'] = 0.0;
                $updates['temporary_limit_starts_at'] = null;
                $updates['temporary_limit_expires_at'] = null;
                $updates['temporary_limit_notes'] = null;
            }

            $locked->update($updates);

            $this->recordLimitHistory(
                space: $space,
                actor: $actor,
                changeType: $changeType,
                previousLimit: $currentPermanent,
                newLimit: $newPermanent,
                startsAt: null,
                expiresAt: null,
                effectiveDate: $effectiveDate,
                notes: $notes,
                creditAccount: $locked,
            );

            if ($shouldResetExtra) {
                $this->recordLimitHistory(
                    space: $space,
                    actor: $actor,
                    changeType: 'extra_limit_removed',
                    previousLimit: $oldTemp,
                    newLimit: 0.0,
                    startsAt: null,
                    expiresAt: null,
                    effectiveDate: $effectiveDate,
                    notes: 'Reset otomatis saat '.($changeType === 'upgrade' ? 'Upgrade' : 'Downgrade').' limit permanen',
                    creditAccount: $locked,
                );
            }

            $actionLabel = $changeType === 'upgrade' ? 'Upgrade Limit' : 'Downgrade Limit';
            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "{$actionLabel} \"{$locked->name}\" dari ".$this->activityLog->formatCurrency($currentPermanent).' menjadi '.$this->activityLog->formatCurrency($newPermanent),
                space: $space,
                actor: $actor,
                subject: $locked,
                subjectLabel: $locked->name,
                properties: [
                    'change_type' => $changeType,
                    'previous_limit' => $currentPermanent,
                    'new_limit' => $newPermanent,
                    'effective_date' => $effectiveDate,
                    'reset_extra_limit' => $shouldResetExtra,
                    'notes' => $notes,
                ],
            );

            return $locked->fresh();
        });
    }

    public function applyExtraLimitToFacility(Space $space, User $actor, CreditFacility $facility, array $data): CreditFacility
    {
        if ($facility->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'credit_facility' => 'Fasilitas limit gabungan bukan milik ruang aktif.',
            ]);
        }

        $permanent = $facility->permanentLimit();
        $extraAmount = $this->resolveExtraLimitAmount($permanent, $data);

        return DB::transaction(function () use ($space, $actor, $facility, $extraAmount, $data) {
            $locked = CreditFacility::where('id', $facility->id)->lockForUpdate()->firstOrFail();
            $oldTemp = round((float) ($locked->temporary_limit ?? 0), 2);
            $startsAt = ! empty($data['starts_at']) ? Carbon::parse($data['starts_at'])->toDateString() : null;
            $expiresAt = ! empty($data['expires_at']) ? Carbon::parse($data['expires_at'])->toDateString() : null;
            $notes = $data['notes'] ?? null;

            $locked->update([
                'temporary_limit' => $extraAmount,
                'temporary_limit_starts_at' => $startsAt,
                'temporary_limit_expires_at' => $expiresAt,
                'temporary_limit_notes' => $notes,
            ]);

            $this->recordLimitHistory(
                space: $space,
                actor: $actor,
                changeType: 'extra_limit',
                previousLimit: $oldTemp,
                newLimit: $extraAmount,
                startsAt: $startsAt,
                expiresAt: $expiresAt,
                effectiveDate: $startsAt ?? $space->now()->toDateString(),
                notes: $notes,
                creditFacility: $locked,
            );

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "Mengatur Advanced Extra Limit fasilitas \"{$locked->name}\" sebesar +".$this->activityLog->formatCurrency($extraAmount),
                space: $space,
                actor: $actor,
                subject: $locked,
                subjectLabel: $locked->name,
                properties: [
                    'extra_limit' => $extraAmount,
                    'starts_at' => $startsAt,
                    'expires_at' => $expiresAt,
                    'notes' => $notes,
                ],
            );

            return $locked->fresh();
        });
    }

    public function removeExtraLimitFromFacility(Space $space, User $actor, CreditFacility $facility, ?string $notes = null): CreditFacility
    {
        if ($facility->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'credit_facility' => 'Fasilitas limit gabungan bukan milik ruang aktif.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $facility, $notes) {
            $locked = CreditFacility::where('id', $facility->id)->lockForUpdate()->firstOrFail();
            $oldTemp = round((float) ($locked->temporary_limit ?? 0), 2);

            if ($oldTemp <= 0) {
                return $locked;
            }

            $locked->update([
                'temporary_limit' => 0.0,
                'temporary_limit_starts_at' => null,
                'temporary_limit_expires_at' => null,
                'temporary_limit_notes' => null,
            ]);

            $this->recordLimitHistory(
                space: $space,
                actor: $actor,
                changeType: 'extra_limit_removed',
                previousLimit: $oldTemp,
                newLimit: 0.0,
                startsAt: null,
                expiresAt: null,
                effectiveDate: $space->now()->toDateString(),
                notes: $notes,
                creditFacility: $locked,
            );

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "Menonaktifkan Extra Limit fasilitas \"{$locked->name}\" (sebelumnya ".$this->activityLog->formatCurrency($oldTemp).')',
                space: $space,
                actor: $actor,
                subject: $locked,
                subjectLabel: $locked->name,
                properties: [
                    'previous_extra_limit' => $oldTemp,
                    'notes' => $notes,
                ],
            );

            return $locked->fresh();
        });
    }

    public function applyNewLimitToFacility(Space $space, User $actor, CreditFacility $facility, array $data): CreditFacility
    {
        if ($facility->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'credit_facility' => 'Fasilitas limit gabungan bukan milik ruang aktif.',
            ]);
        }

        $currentPermanent = $facility->permanentLimit();
        $newPermanent = $this->resolveNewLimitAmount($currentPermanent, $data);
        $changeType = $newPermanent > $currentPermanent ? 'upgrade' : 'downgrade';

        return DB::transaction(function () use ($space, $actor, $facility, $currentPermanent, $newPermanent, $changeType, $data) {
            $locked = CreditFacility::where('id', $facility->id)->lockForUpdate()->firstOrFail();
            $oldTemp = round((float) ($locked->temporary_limit ?? 0), 2);
            $effectiveDate = ! empty($data['effective_date'])
                ? Carbon::parse($data['effective_date'])->toDateString()
                : $space->now()->toDateString();
            $notes = $data['notes'] ?? null;

            $updates = ['total_limit' => $newPermanent];
            $shouldResetExtra = ! empty($data['reset_extra_limit']) && $oldTemp > 0;
            if ($shouldResetExtra) {
                $updates['temporary_limit'] = 0.0;
                $updates['temporary_limit_starts_at'] = null;
                $updates['temporary_limit_expires_at'] = null;
                $updates['temporary_limit_notes'] = null;
            }

            $locked->update($updates);

            $this->recordLimitHistory(
                space: $space,
                actor: $actor,
                changeType: $changeType,
                previousLimit: $currentPermanent,
                newLimit: $newPermanent,
                startsAt: null,
                expiresAt: null,
                effectiveDate: $effectiveDate,
                notes: $notes,
                creditFacility: $locked,
            );

            if ($shouldResetExtra) {
                $this->recordLimitHistory(
                    space: $space,
                    actor: $actor,
                    changeType: 'extra_limit_removed',
                    previousLimit: $oldTemp,
                    newLimit: 0.0,
                    startsAt: null,
                    expiresAt: null,
                    effectiveDate: $effectiveDate,
                    notes: 'Reset otomatis saat '.($changeType === 'upgrade' ? 'Upgrade' : 'Downgrade').' plafon bersama',
                    creditFacility: $locked,
                );
            }

            $actionLabel = $changeType === 'upgrade' ? 'Upgrade Limit' : 'Downgrade Limit';
            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "{$actionLabel} fasilitas \"{$locked->name}\" dari ".$this->activityLog->formatCurrency($currentPermanent).' menjadi '.$this->activityLog->formatCurrency($newPermanent),
                space: $space,
                actor: $actor,
                subject: $locked,
                subjectLabel: $locked->name,
                properties: [
                    'change_type' => $changeType,
                    'previous_limit' => $currentPermanent,
                    'new_limit' => $newPermanent,
                    'effective_date' => $effectiveDate,
                    'reset_extra_limit' => $shouldResetExtra,
                    'notes' => $notes,
                ],
            );

            return $locked->fresh();
        });
    }

    public function deleteCreditFacility(CreditFacility $facility): void
    {
        DB::transaction(function () use ($facility) {
            foreach ($facility->creditAccounts as $account) {
                $account->update([
                    'credit_facility_id' => null,
                    'credit_limit' => $account->sub_limit ?: $facility->total_limit,
                    'sub_limit' => null,
                ]);
            }

            $this->activityLog->log(
                module: 'credit',
                action: 'deleted',
                description: "Menghapus fasilitas limit gabungan \"{$facility->name}\"",
                space: $facility->space,
                subject: $facility,
                subjectLabel: $facility->name,
            );

            $facility->delete();
        });
    }

    public function createCreditAccount(Space $space, array $data): CreditAccount
    {
        return DB::transaction(function () use ($space, $data) {
            $accountType = (string) ($data['type'] ?? 'credit_card');
            $isLoan = $accountType === 'loan';
            $hasLimit = ! $isLoan || filter_var($data['has_limit'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $creditFacilityId = ($hasLimit && ! empty($data['credit_facility_id'])) ? (int) $data['credit_facility_id'] : null;
            if ($creditFacilityId) {
                $facilityExists = CreditFacility::where('space_id', $space->id)->where('id', $creditFacilityId)->exists();
                if (! $facilityExists) {
                    throw ValidationException::withMessages([
                        'credit_facility_id' => 'Fasilitas limit kredit tidak valid.',
                    ]);
                }
            }

            $subLimit = ($hasLimit && isset($data['sub_limit']) && $data['sub_limit'] !== '' && $data['sub_limit'] !== null)
                ? (float) $data['sub_limit']
                : null;

            $ledgerAccount = Account::create([
                'space_id' => $space->id,
                'name' => $data['name'].' (Kewajiban)',
                'type' => $accountType,
                'opening_balance' => 0,
                'opened_on' => now()->toDateString(),
                'is_default' => false,
            ]);

            $lateType = in_array($data['late_interest_type'] ?? 'none', LateInterestService::VALID_TYPES, true)
                ? (string) ($data['late_interest_type'] ?? 'none')
                : 'none';
            $lateRate = $lateType === 'none' ? 0.0 : max(0.0, round((float) ($data['late_interest_rate'] ?? 0), 5));
            $lateGrace = $lateType === 'none' ? 0 : max(0, (int) ($data['late_grace_days'] ?? 0));
            $tempLimit = ! $hasLimit ? 0.0 : max(0.0, round((float) ($data['temporary_limit'] ?? 0), 2));
            $tempStartsAt = ($hasLimit && $tempLimit > 0 && ! empty($data['temporary_limit_starts_at']))
                ? Carbon::parse($data['temporary_limit_starts_at'])->toDateString()
                : null;
            $tempExpiresAt = ($hasLimit && $tempLimit > 0 && ! empty($data['temporary_limit_expires_at']))
                ? Carbon::parse($data['temporary_limit_expires_at'])->toDateString()
                : null;
            $tempNotes = ($hasLimit && $tempLimit > 0) ? ($data['temporary_limit_notes'] ?? null) : null;
            $creditLimit = ! $hasLimit ? 0.0 : (float) ($data['credit_limit'] ?? 0);

            $creditAccount = CreditAccount::create([
                'space_id' => $space->id,
                'account_id' => $ledgerAccount->id,
                'credit_facility_id' => $creditFacilityId,
                'name' => $data['name'],
                'type' => $accountType,
                'has_limit' => $hasLimit,
                'credit_limit' => $creditLimit,
                'sub_limit' => $subLimit,
                'temporary_limit' => $tempLimit,
                'temporary_limit_starts_at' => $tempStartsAt,
                'temporary_limit_expires_at' => $tempExpiresAt,
                'temporary_limit_notes' => $tempNotes,
                'billing_cycle_day' => ! empty($data['billing_cycle_day']) ? (int) $data['billing_cycle_day'] : null,
                'due_day' => ! empty($data['due_day']) ? (int) $data['due_day'] : null,
                'late_interest_type' => $lateType,
                'late_interest_rate' => $lateRate,
                'late_grace_days' => $lateGrace,
            ]);

            $limitSummary = ! $hasLimit
                ? 'pinjaman tanpa limit'
                : 'limit '.$this->activityLog->formatCurrency($creditAccount->effectiveLimit());

            $this->activityLog->log(
                module: 'credit',
                action: 'created',
                description: "Menambahkan akun kredit \"{$creditAccount->name}\" ({$limitSummary})",
                space: $space,
                subject: $creditAccount,
                subjectLabel: $creditAccount->name,
                properties: [
                    'type' => $creditAccount->type,
                    'has_limit' => $creditAccount->has_limit,
                    'credit_limit' => $creditAccount->credit_limit,
                    'credit_facility_id' => $creditAccount->credit_facility_id,
                    'sub_limit' => $creditAccount->sub_limit,
                    'temporary_limit' => $creditAccount->temporary_limit,
                    'temporary_limit_expires_at' => $creditAccount->temporary_limit_expires_at?->toDateString(),
                ],
            );

            return $creditAccount;
        });
    }

    public function updateCreditAccount(CreditAccount $creditAccount, array $data): CreditAccount
    {
        return DB::transaction(function () use ($creditAccount, $data) {
            $nextType = (string) ($data['type'] ?? $creditAccount->type);
            $isLoan = $nextType === 'loan';
            $hasLimit = ! $isLoan || (array_key_exists('has_limit', $data)
                ? filter_var($data['has_limit'], FILTER_VALIDATE_BOOLEAN)
                : $creditAccount->usesCreditLimit());

            $creditFacilityId = ! $hasLimit
                ? null
                : (array_key_exists('credit_facility_id', $data)
                    ? (! empty($data['credit_facility_id']) ? (int) $data['credit_facility_id'] : null)
                    : $creditAccount->credit_facility_id);

            if ($creditFacilityId) {
                $facilityExists = CreditFacility::where('space_id', $creditAccount->space_id)->where('id', $creditFacilityId)->exists();
                if (! $facilityExists) {
                    throw ValidationException::withMessages([
                        'credit_facility_id' => 'Fasilitas limit kredit tidak valid.',
                    ]);
                }
            }

            $subLimit = ! $hasLimit
                ? null
                : (array_key_exists('sub_limit', $data)
                    ? (isset($data['sub_limit']) && $data['sub_limit'] !== '' && $data['sub_limit'] !== null ? (float) $data['sub_limit'] : null)
                    : $creditAccount->sub_limit);

            $before = [
                'name' => $creditAccount->name,
                'type' => $creditAccount->type,
                'has_limit' => $creditAccount->usesCreditLimit(),
                'credit_limit' => $creditAccount->credit_limit,
                'credit_facility_id' => $creditAccount->credit_facility_id,
                'sub_limit' => $creditAccount->sub_limit,
                'temporary_limit' => (float) ($creditAccount->temporary_limit ?? 0),
                'temporary_limit_expires_at' => $creditAccount->temporary_limit_expires_at?->toDateString(),
                'billing_cycle_day' => $creditAccount->billing_cycle_day,
                'due_day' => $creditAccount->due_day,
                'late_interest_type' => $creditAccount->late_interest_type ?? 'none',
                'late_interest_rate' => (float) ($creditAccount->late_interest_rate ?? 0),
                'late_grace_days' => (int) ($creditAccount->late_grace_days ?? 0),
            ];

            $lateType = array_key_exists('late_interest_type', $data)
                ? (in_array($data['late_interest_type'], LateInterestService::VALID_TYPES, true) ? (string) $data['late_interest_type'] : 'none')
                : ($creditAccount->late_interest_type ?? 'none');
            $lateRate = $lateType === 'none'
                ? 0.0
                : (array_key_exists('late_interest_rate', $data) ? max(0.0, round((float) ($data['late_interest_rate'] ?? 0), 5)) : (float) ($creditAccount->late_interest_rate ?? 0));
            $lateGrace = $lateType === 'none'
                ? 0
                : (array_key_exists('late_grace_days', $data) ? max(0, (int) ($data['late_grace_days'] ?? 0)) : (int) ($creditAccount->late_grace_days ?? 0));
            $oldTemp = round((float) ($creditAccount->temporary_limit ?? 0), 2);
            $oldPermanent = $creditAccount->permanentLimit();
            $tempLimit = ! $hasLimit
                ? 0.0
                : (array_key_exists('temporary_limit', $data)
                    ? max(0.0, round((float) ($data['temporary_limit'] ?? 0), 2))
                    : $oldTemp);
            $tempStartsAt = ($hasLimit && $tempLimit > 0)
                ? (array_key_exists('temporary_limit_starts_at', $data)
                    ? (! empty($data['temporary_limit_starts_at']) ? Carbon::parse($data['temporary_limit_starts_at'])->toDateString() : null)
                    : $creditAccount->temporary_limit_starts_at?->toDateString())
                : null;
            $tempExpiresAt = ($hasLimit && $tempLimit > 0)
                ? (array_key_exists('temporary_limit_expires_at', $data)
                    ? (! empty($data['temporary_limit_expires_at']) ? Carbon::parse($data['temporary_limit_expires_at'])->toDateString() : null)
                    : $creditAccount->temporary_limit_expires_at?->toDateString())
                : null;
            $tempNotes = ($hasLimit && $tempLimit > 0)
                ? (array_key_exists('temporary_limit_notes', $data) ? $data['temporary_limit_notes'] : $creditAccount->temporary_limit_notes)
                : null;
            $creditLimit = ! $hasLimit ? 0.0 : (float) ($data['credit_limit'] ?? 0);

            $creditAccount->update([
                'name' => $data['name'],
                'type' => $nextType,
                'has_limit' => $hasLimit,
                'credit_facility_id' => $creditFacilityId,
                'credit_limit' => $creditLimit,
                'sub_limit' => $subLimit,
                'temporary_limit' => $tempLimit,
                'temporary_limit_starts_at' => $tempStartsAt,
                'temporary_limit_expires_at' => $tempExpiresAt,
                'temporary_limit_notes' => $tempNotes,
                'billing_cycle_day' => ! empty($data['billing_cycle_day']) ? (int) $data['billing_cycle_day'] : null,
                'due_day' => ! empty($data['due_day']) ? (int) $data['due_day'] : null,
                'late_interest_type' => $lateType,
                'late_interest_rate' => $lateRate,
                'late_grace_days' => $lateGrace,
            ]);

            if (($hasLimit || $before['has_limit']) && $creditAccount->space) {
                $newPermanent = $creditAccount->fresh(['creditFacility'])->permanentLimit();
                if ($creditAccount->credit_facility_id === $before['credit_facility_id'] && abs($newPermanent - $oldPermanent) >= 0.01) {
                    $this->recordLimitHistory(
                        space: $creditAccount->space,
                        actor: auth()->user(),
                        changeType: $newPermanent > $oldPermanent ? 'upgrade' : 'downgrade',
                        previousLimit: $oldPermanent,
                        newLimit: $newPermanent,
                        startsAt: null,
                        expiresAt: null,
                        effectiveDate: $creditAccount->space->now()->toDateString(),
                        notes: 'Pembaruan melalui edit akun kredit',
                        creditAccount: $creditAccount,
                    );
                }

                if (abs($tempLimit - $oldTemp) >= 0.01) {
                    $this->recordLimitHistory(
                        space: $creditAccount->space,
                        actor: auth()->user(),
                        changeType: $tempLimit > 0 ? 'extra_limit' : 'extra_limit_removed',
                        previousLimit: $oldTemp,
                        newLimit: $tempLimit,
                        startsAt: $tempStartsAt,
                        expiresAt: $tempExpiresAt,
                        effectiveDate: $tempStartsAt ?? $creditAccount->space->now()->toDateString(),
                        notes: $tempNotes,
                        creditAccount: $creditAccount,
                    );
                }
            }

            if ($creditAccount->ledgerAccount) {
                $creditAccount->ledgerAccount->update([
                    'name' => $data['name'].' (Kewajiban)',
                    'type' => $data['type'] ?? $creditAccount->type,
                ]);
            }

            $diff = $this->activityLog->buildDiff($before, [
                'name' => $creditAccount->name,
                'type' => $creditAccount->type,
                'has_limit' => $creditAccount->usesCreditLimit(),
                'credit_limit' => $creditAccount->credit_limit,
                'credit_facility_id' => $creditAccount->credit_facility_id,
                'sub_limit' => $creditAccount->sub_limit,
                'temporary_limit' => (float) ($creditAccount->temporary_limit ?? 0),
                'temporary_limit_expires_at' => $creditAccount->temporary_limit_expires_at?->toDateString(),
                'billing_cycle_day' => $creditAccount->billing_cycle_day,
                'due_day' => $creditAccount->due_day,
                'late_interest_type' => $creditAccount->late_interest_type,
                'late_interest_rate' => (float) $creditAccount->late_interest_rate,
                'late_grace_days' => (int) $creditAccount->late_grace_days,
            ], [
                'name' => 'Nama Akun',
                'type' => 'Tipe',
                'has_limit' => 'Opsi Plafon Limit',
                'credit_limit' => 'Limit Kredit',
                'credit_facility_id' => 'Fasilitas Limit Gabungan',
                'sub_limit' => 'Sub-limit',
                'temporary_limit' => 'Limit Sementara',
                'temporary_limit_expires_at' => 'Kedaluwarsa Limit Sementara',
                'billing_cycle_day' => 'Tanggal Cetak Tagihan',
                'due_day' => 'Tanggal Jatuh Tempo',
                'late_interest_type' => 'Tipe Bunga/Denda Keterlambatan',
                'late_interest_rate' => $lateType === 'fixed_amount'
                    ? 'Nominal Denda Keterlambatan (Rp)'
                    : 'Tarif Bunga Keterlambatan (%)',
                'late_grace_days' => 'Masa Tenggang (Hari)',
            ]);

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "Memperbarui akun kredit \"{$creditAccount->name}\"",
                space: $creditAccount->space,
                subject: $creditAccount,
                subjectLabel: $creditAccount->name,
                properties: $diff,
            );

            return $creditAccount;
        });
    }

    public function recordCreditPurchase(Space $space, User $actor, array $data): InstallmentPlan
    {
        $creditAccount = CreditAccount::where('space_id', $space->id)
            ->where('id', $data['credit_account_id'])
            ->first();

        if (! $creditAccount || $creditAccount->isArchived()) {
            throw ValidationException::withMessages([
                'credit_account_id' => 'Akun kredit tidak valid atau telah diarsipkan.',
            ]);
        }

        $category = Category::where('space_id', $space->id)
            ->where('id', $data['category_id'])
            ->expense()
            ->active()
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'Kategori pengeluaran tidak valid atau telah diarsipkan.',
            ]);
        }

        $totalAmount = round((float) $data['total_amount'], 2);
        if ($totalAmount <= 0) {
            throw ValidationException::withMessages([
                'total_amount' => 'Nominal pembelian harus lebih dari 0.',
            ]);
        }

        $tenor = max(1, (int) ($data['tenor'] ?? 1));

        return DB::transaction(function () use ($space, $actor, $creditAccount, $category, $data, $totalAmount, $tenor) {
            $lockedCreditAccount = CreditAccount::where('id', $creditAccount->id)->lockForUpdate()->first();
            if ($lockedCreditAccount->credit_facility_id) {
                CreditFacility::where('id', $lockedCreditAccount->credit_facility_id)->lockForUpdate()->first();
            }

            if ($lockedCreditAccount->usesCreditLimit()) {
                $available = $lockedCreditAccount->availableLimit();

                if ($totalAmount > $available) {
                    throw ValidationException::withMessages([
                        'total_amount' => 'Nominal pembelian melebihi sisa limit kredit yang tersedia ('.$lockedCreditAccount->formatted_available_limit.').',
                    ]);
                }
            }

            $transaction = FinancialTransaction::create([
                'space_id' => $space->id,
                'type' => 'expense',
                'transaction_date' => $data['start_date'],
                'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : now()->format('H:i:s'),
                'description' => 'Pembelian Kredit: '.$data['name'].' ('.$lockedCreditAccount->name.')',
                'category_id' => $category->id,
                'member_id' => $data['member_id'] ?? null,
                'status' => 'posted',
                'created_by' => $actor->id,
                'version' => 1,
            ]);

            $transaction->entries()->create([
                'account_id' => $lockedCreditAccount->account_id,
                'amount_signed' => -$totalAmount,
            ]);

            $interestRate = (float) ($data['interest_rate'] ?? 0);
            $adminFee = ! empty($data['admin_fee']) ? round((float) $data['admin_fee'], 2) : 0;

            $planData = [
                'space_id' => $space->id,
                'credit_account_id' => $lockedCreditAccount->id,
                'financial_transaction_id' => $transaction->id,
                'category_id' => $category->id,
                'member_id' => $data['member_id'] ?? null,
                'name' => $data['name'],
                'total_amount' => $totalAmount,
                'tenor' => $tenor,
                'interest_rate' => $interestRate,
                'start_date' => $data['start_date'],
                'status' => 'active',
                'notes' => $data['notes'] ?? null,
            ];

            if (Schema::hasColumn('installment_plans', 'admin_fee')) {
                $planData['admin_fee'] = $adminFee;
            }

            $plan = InstallmentPlan::create($planData);

            $monthlyInterest = round($totalAmount * ($interestRate / 100), 2);
            $principalShares = $this->distributePlanAmount($totalAmount, $tenor);
            $feeShares = $this->distributePlanAmount($adminFee, $tenor);

            $startDate = Carbon::parse($data['start_date']);
            $firstDueDate = ! empty($data['first_due_date'])
                ? Carbon::parse($data['first_due_date'])
                : $lockedCreditAccount->calculateFirstDueDate($startDate);

            $targetDueDay = ! empty($lockedCreditAccount->due_day) ? $lockedCreditAccount->due_day : $firstDueDate->day;

            $markPastPaid = ! empty($data['mark_past_paid']);
            $pastPaidPrincipal = 0;
            $pastPaidInstallments = [];

            for ($i = 1; $i <= $tenor; $i++) {
                $principal = $principalShares[$i - 1];
                $fee = $feeShares[$i - 1];
                if ($i === 1) {
                    $dueDate = $firstDueDate->copy();
                } else {
                    $dueDate = $firstDueDate->copy()->addMonthsNoOverflow($i - 1);
                    $dueDate->setDay(min($targetDueDay, $dueDate->daysInMonth));
                }
                $totalInst = round($principal + $monthlyInterest + $fee, 2);

                $isPast = $markPastPaid && $dueDate->copy()->startOfDay()->isPast() && ! $dueDate->isToday();
                $status = $isPast ? 'paid' : 'pending';
                $paidAt = $isPast ? now() : null;

                $inst = Installment::create([
                    'space_id' => $space->id,
                    'installment_plan_id' => $plan->id,
                    'installment_number' => $i,
                    'due_date' => $dueDate->toDateString(),
                    'principal_amount' => $principal,
                    'interest_amount' => $monthlyInterest,
                    'fee_amount' => $fee,
                    'total_amount' => $totalInst,
                    'status' => $status,
                    'paid_at' => $paidAt,
                ]);

                if ($isPast) {
                    $pastPaidPrincipal += $principal;
                    $pastPaidInstallments[] = $inst;
                }
            }

            if ($pastPaidPrincipal > 0 && $lockedCreditAccount->account_id) {
                $adjTx = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'adjustment',
                    'transaction_date' => now()->toDateString(),
                    'transaction_time' => now()->format('H:i:s'),
                    'description' => 'Pelunasan Pra-Pencatatan ARUS ('.count($pastPaidInstallments).' cicilan lampau) - '.$plan->name,
                    'category_id' => null,
                    'member_id' => $plan->member_id,
                    'status' => 'posted',
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                $adjTx->entries()->create([
                    'account_id' => $lockedCreditAccount->account_id,
                    'amount_signed' => $pastPaidPrincipal,
                ]);

                foreach ($pastPaidInstallments as $pastInst) {
                    $pastInst->update(['payment_transaction_id' => $adjTx->id]);
                }

                $plan->checkCompletion();
            }

            if (empty($data['skip_activity_log'])) {
                $this->activityLog->log(
                    module: 'credit',
                    action: 'created',
                    description: "Mencatat pembelian kredit \"{$plan->name}\" sebesar ".$this->activityLog->formatCurrency($totalAmount)." ({$tenor}x cicilan via {$lockedCreditAccount->name})",
                    space: $space,
                    actor: $actor,
                    subject: $plan,
                    subjectLabel: $plan->name,
                    properties: [
                        'credit_account' => $lockedCreditAccount->name,
                        'total_amount' => $totalAmount,
                        'tenor' => $tenor,
                    ],
                );
            }

            return $plan;
        });
    }

    public function payInstallment(Space $space, User $actor, Installment $installment, array $data): CreditPayment
    {
        if ($installment->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan bukan milik ruang aktif.',
            ]);
        }

        if ($installment->isPaid()) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan ini sudah lunas atau pernah dibayar.',
            ]);
        }

        $sourceAccount = Account::where('space_id', $space->id)
            ->where('id', $data['source_account_id'])
            ->first();

        if (! $sourceAccount || $sourceAccount->isArchived()) {
            throw ValidationException::withMessages([
                'source_account_id' => 'Rekening sumber dana tidak valid atau telah diarsipkan.',
            ]);
        }

        if (! in_array($sourceAccount->type, ['bank', 'cash', 'e-wallet'])) {
            throw ValidationException::withMessages([
                'source_account_id' => 'Rekening sumber dana harus berupa rekening kas, bank, atau e-wallet.',
            ]);
        }

        $maxPrincipal = round((float) $installment->principal_amount, 2);
        $paymentAmount = isset($data['amount']) ? round((float) $data['amount'], 2) : $maxPrincipal;

        if ($paymentAmount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal pembayaran harus lebih dari 0.',
            ]);
        }

        if ($paymentAmount > $maxPrincipal) {
            $decimals = fmod($maxPrincipal, 1.0) == 0.0 ? 0 : 2;
            throw ValidationException::withMessages([
                'amount' => 'Nominal pembayaran pokok tidak boleh melebihi sisa pokok cicilan ini (Rp '.number_format($maxPrincipal, $decimals, ',', '.').'). Gunakan Nota Debit jika ada penambahan pokok atau biaya penyesuaian.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $installment, $sourceAccount, $paymentAmount, $data) {
            $lockedInstallment = Installment::where('id', $installment->id)->lockForUpdate()->first();
            if ($lockedInstallment->isPaid()) {
                throw ValidationException::withMessages([
                    'installment' => 'Cicilan ini sudah lunas atau pernah dibayar.',
                ]);
            }

            $creditAccount = $lockedInstallment->installmentPlan->creditAccount;
            $lockedOriginalPrincipal = round((float) $lockedInstallment->principal_amount, 2);
            $diff = round($paymentAmount - $lockedOriginalPrincipal, 2);
            $hasRoundingDiff = abs($diff) >= 0.01;

            $interestAmount = round((float) $lockedInstallment->interest_amount, 2);
            $feeAmount = round((float) $lockedInstallment->fee_amount, 2);

            $lateCalc = $creditAccount->calculateLateInterestFor($paymentAmount, $lockedInstallment->due_date, $data['payment_date']);
            $lateInterestAmount = $this->lateInterest->resolveEffectiveAmount($data, $lateCalc['late_interest_amount']);
            $totalFinancingCharge = round($interestAmount + $feeAmount + $lateInterestAmount, 2);
            $totalCashOutflow = round($paymentAmount + $totalFinancingCharge, 2);
            $feeCategoryId = $totalFinancingCharge > 0
                ? $this->lateInterest->resolveFeeCategoryId($space, ! empty($data['late_interest_category_id']) ? (int) $data['late_interest_category_id'] : null)
                : null;

            $accountIds = [$sourceAccount->id, $creditAccount->account_id];
            sort($accountIds);
            Account::whereIn('id', $accountIds)->lockForUpdate()->get();

            $lateSuffix = $lateInterestAmount > 0
                ? ' (+ Bunga Telat '.$this->activityLog->formatCurrency($lateInterestAmount).')'
                : '';

            $transaction = FinancialTransaction::create([
                'space_id' => $space->id,
                'type' => 'credit_payment',
                'transaction_date' => $data['payment_date'],
                'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : $space->now()->format('H:i:s'),
                'description' => 'Pembayaran Cicilan #'.$lockedInstallment->installment_number.' - '.$lockedInstallment->installmentPlan->name.$lateSuffix,
                'category_id' => null,
                'fee_amount' => $totalFinancingCharge,
                'fee_category_id' => $feeCategoryId,
                'member_id' => $lockedInstallment->installmentPlan->member_id,
                'status' => 'posted',
                'created_by' => $actor->id,
                'version' => 1,
            ]);

            $transaction->entries()->create([
                'account_id' => $sourceAccount->id,
                'amount_signed' => -$totalCashOutflow,
            ]);

            $transaction->entries()->create([
                'account_id' => $creditAccount->account_id,
                'amount_signed' => $paymentAmount,
            ]);

            if ($hasRoundingDiff && Schema::hasTable('credit_debit_notes')) {
                $noteTx = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'adjustment',
                    'transaction_date' => $data['payment_date'],
                    'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : $space->now()->format('H:i:s'),
                    'description' => ($diff < 0 ? 'Nota Kredit (Selisih Pembulatan): ' : 'Nota Debit (Selisih Biaya/Pembulatan): ').'Cicilan #'.$lockedInstallment->installment_number.' - '.$lockedInstallment->installmentPlan->name,
                    'category_id' => null,
                    'member_id' => $lockedInstallment->installmentPlan->member_id,
                    'status' => 'posted',
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                if ($creditAccount->account_id) {
                    $noteTx->entries()->create([
                        'account_id' => $creditAccount->account_id,
                        'amount_signed' => $diff < 0 ? abs($diff) : -$diff,
                    ]);
                }

                CreditDebitNote::create([
                    'space_id' => $space->id,
                    'credit_account_id' => $creditAccount->id,
                    'installment_plan_id' => $lockedInstallment->installment_plan_id,
                    'installment_id' => $lockedInstallment->id,
                    'financial_transaction_id' => $noteTx->id,
                    'type' => $diff < 0 ? 'credit_note' : 'debit_note',
                    'amount' => abs($diff),
                    'note_date' => $data['payment_date'],
                    'description' => ($diff < 0 ? 'Nota Kredit (Selisih Pembulatan) Pembayaran Cicilan #' : 'Nota Debit (Selisih Biaya/Pembulatan) Pembayaran Cicilan #').$lockedInstallment->installment_number,
                ]);
            }

            $lockedInstallment->update([
                'principal_amount' => $paymentAmount,
                'late_interest_amount' => $lateInterestAmount,
                'total_amount' => $totalCashOutflow,
                'status' => 'paid',
                'paid_at' => now(),
                'payment_transaction_id' => $transaction->id,
            ]);

            if ($hasRoundingDiff) {
                $lockedInstallment->installmentPlan->update([
                    'total_amount' => round((float) $lockedInstallment->installmentPlan->installments()->sum('principal_amount'), 2),
                ]);
            }

            $defaultNote = null;
            if ($hasRoundingDiff) {
                $defaultNote = 'Pembayaran dengan penyesuaian selisih '.($diff < 0 ? '- '.$this->activityLog->formatCurrency(abs($diff)) : '+ '.$this->activityLog->formatCurrency($diff));
            } elseif ($lateInterestAmount > 0) {
                $defaultNote = 'Termasuk bunga keterlambatan '.$this->activityLog->formatCurrency($lateInterestAmount);
            }

            $payment = CreditPayment::create([
                'space_id' => $space->id,
                'credit_account_id' => $creditAccount->id,
                'installment_id' => $lockedInstallment->id,
                'source_account_id' => $sourceAccount->id,
                'transaction_id' => $transaction->id,
                'principal_amount' => $paymentAmount,
                'interest_amount' => $interestAmount,
                'fee_amount' => $feeAmount,
                'late_interest_amount' => $lateInterestAmount,
                'total_amount' => $totalCashOutflow,
                'payment_date' => $data['payment_date'],
                'notes' => $data['notes'] ?? $defaultNote,
            ]);

            $lockedInstallment->installmentPlan->checkCompletion();

            $this->activityLog->log(
                module: 'credit',
                action: 'paid',
                description: "Membayar cicilan ke-{$lockedInstallment->installment_number} \"{$lockedInstallment->installmentPlan->name}\" sebesar ".$this->activityLog->formatCurrency($totalCashOutflow).$lateSuffix,
                space: $space,
                actor: $actor,
                subject: $lockedInstallment->installmentPlan,
                subjectLabel: $lockedInstallment->installmentPlan->name,
                properties: [
                    'installment_number' => $lockedInstallment->installment_number,
                    'principal_amount' => $paymentAmount,
                    'interest_amount' => $interestAmount,
                    'fee_amount' => $feeAmount,
                    'late_interest_amount' => $lateInterestAmount,
                    'total_amount' => $totalCashOutflow,
                    'source_account' => $sourceAccount->name,
                    'payment_date' => $data['payment_date'],
                ],
            );

            return $payment;
        });
    }

    public function voidCreditPurchase(Space $space, User $actor, InstallmentPlan $plan): void
    {
        if ($plan->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'plan' => 'Rencana cicilan bukan milik ruang aktif.',
            ]);
        }

        if ($plan->installments()->where('status', 'paid')->exists()) {
            throw ValidationException::withMessages([
                'plan' => 'Rencana cicilan yang sudah memiliki pembayaran tidak dapat dibatalkan secara langsung.',
            ]);
        }

        DB::transaction(function () use ($actor, $plan) {
            $plan->update(['status' => 'cancelled']);
            $plan->installments()->update(['status' => 'cancelled']);

            if ($plan->purchaseTransaction && $plan->purchaseTransaction->isPosted()) {
                $plan->purchaseTransaction->update([
                    'status' => 'void',
                    'updated_by' => $actor->id,
                ]);
            }

            $this->activityLog->log(
                module: 'credit',
                action: 'voided',
                description: "Membatalkan (void) rencana cicilan \"{$plan->name}\" sebesar ".$this->activityLog->formatCurrency($plan->total_amount),
                space: $plan->space,
                actor: $actor,
                subject: $plan,
                subjectLabel: $plan->name,
                properties: [
                    'total_amount' => $plan->total_amount,
                ],
            );
        });
    }

    public function payoffPlan(Space $space, User $actor, InstallmentPlan $plan, array $data): array
    {
        if ($plan->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'plan' => 'Rencana cicilan bukan milik ruang aktif.',
            ]);
        }

        if (! $plan->isActive()) {
            throw ValidationException::withMessages([
                'plan' => 'Rencana cicilan sudah selesai atau tidak aktif.',
            ]);
        }

        $sourceAccount = Account::where('space_id', $space->id)
            ->where('id', $data['source_account_id'])
            ->first();

        if (! $sourceAccount || $sourceAccount->isArchived()) {
            throw ValidationException::withMessages([
                'source_account_id' => 'Rekening sumber dana tidak valid atau telah diarsipkan.',
            ]);
        }

        if (! in_array($sourceAccount->type, ['bank', 'cash', 'e-wallet'])) {
            throw ValidationException::withMessages([
                'source_account_id' => 'Rekening sumber dana harus berupa rekening kas, bank, atau e-wallet.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $plan, $sourceAccount, $data) {
            $lockedPlan = InstallmentPlan::where('id', $plan->id)->lockForUpdate()->first();
            $pendingInstallments = $lockedPlan->installments()->where('status', 'pending')->lockForUpdate()->get();

            if ($pendingInstallments->isEmpty()) {
                throw ValidationException::withMessages([
                    'plan' => 'Tidak ada sisa cicilan pending yang perlu dilunasi.',
                ]);
            }

            $totalRemainingPrincipal = round((float) $pendingInstallments->sum('principal_amount'), 2);
            $creditAccount = $lockedPlan->creditAccount;

            $lateSummary = $creditAccount->calculateLateInterestForInstallments($pendingInstallments, $data['payment_date']);
            $autoLateInterest = $lateSummary['total'];
            $perInstallmentLate = $lateSummary['per_installment'];
            $lateInterestAmount = $this->lateInterest->resolveEffectiveAmount($data, $autoLateInterest);
            $totalCashOutflow = round($totalRemainingPrincipal + $lateInterestAmount, 2);
            $feeCategoryId = $lateInterestAmount > 0
                ? $this->lateInterest->resolveFeeCategoryId($space, ! empty($data['late_interest_category_id']) ? (int) $data['late_interest_category_id'] : null)
                : null;

            $accountIds = [$sourceAccount->id, $creditAccount->account_id];
            sort($accountIds);
            Account::whereIn('id', $accountIds)->lockForUpdate()->get();

            $lateSuffix = $lateInterestAmount > 0
                ? ' (+ Bunga Telat '.$this->activityLog->formatCurrency($lateInterestAmount).')'
                : '';

            $transaction = FinancialTransaction::create([
                'space_id' => $space->id,
                'type' => 'credit_payment',
                'transaction_date' => $data['payment_date'],
                'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : $space->now()->format('H:i:s'),
                'description' => 'Pelunasan Dipercepat: '.$lockedPlan->name.' ('.$pendingInstallments->count().' Cicilan)'.$lateSuffix,
                'category_id' => null,
                'fee_amount' => $lateInterestAmount,
                'fee_category_id' => $feeCategoryId,
                'member_id' => $lockedPlan->member_id,
                'status' => 'posted',
                'created_by' => $actor->id,
                'version' => 1,
            ]);

            $transaction->entries()->create([
                'account_id' => $sourceAccount->id,
                'amount_signed' => -$totalCashOutflow,
            ]);

            $transaction->entries()->create([
                'account_id' => $creditAccount->account_id,
                'amount_signed' => $totalRemainingPrincipal,
            ]);

            $settledCount = 0;
            $firstInstId = $pendingInstallments->first()?->id;
            foreach ($pendingInstallments as $inst) {
                $instLate = 0.0;
                if ($lateInterestAmount > 0) {
                    if ($autoLateInterest > 0 && abs($lateInterestAmount - $autoLateInterest) < 0.01) {
                        $instLate = $perInstallmentLate[$inst->id] ?? 0.0;
                    } elseif ($inst->id === $firstInstId) {
                        $instLate = $lateInterestAmount;
                    }
                }

                $instPrincipal = round((float) $inst->principal_amount, 2);
                $inst->update([
                    'interest_amount' => 0.0,
                    'fee_amount' => 0.0,
                    'late_interest_amount' => $instLate,
                    'total_amount' => round($instPrincipal + $instLate, 2),
                    'status' => 'paid',
                    'paid_at' => now(),
                    'payment_transaction_id' => $transaction->id,
                ]);

                CreditPayment::create([
                    'space_id' => $space->id,
                    'credit_account_id' => $creditAccount->id,
                    'installment_id' => $inst->id,
                    'source_account_id' => $sourceAccount->id,
                    'transaction_id' => $transaction->id,
                    'principal_amount' => $instPrincipal,
                    'interest_amount' => 0.0,
                    'fee_amount' => 0.0,
                    'late_interest_amount' => $instLate,
                    'total_amount' => round($instPrincipal + $instLate, 2),
                    'payment_date' => $data['payment_date'],
                    'notes' => $data['notes'] ?? 'Pelunasan Dipercepat Sekaligus',
                ]);

                $settledCount++;
            }

            $lockedPlan->update(['status' => 'completed']);

            $this->activityLog->log(
                module: 'credit',
                action: 'payoff',
                description: "Melunasi penuh rencana cicilan \"{$lockedPlan->name}\" ({$settledCount} cicilan) sebesar ".$this->activityLog->formatCurrency($totalCashOutflow).$lateSuffix,
                space: $space,
                actor: $actor,
                subject: $lockedPlan,
                subjectLabel: $lockedPlan->name,
                properties: [
                    'settled_count' => $settledCount,
                    'principal_paid' => $totalRemainingPrincipal,
                    'late_interest_paid' => $lateInterestAmount,
                    'total_paid' => $totalCashOutflow,
                    'source_account' => $sourceAccount->name,
                ],
            );

            return [
                'transaction' => $transaction,
                'settled_count' => $settledCount,
                'late_interest_paid' => $lateInterestAmount,
                'total_paid' => $totalCashOutflow,
            ];
        });
    }

    public function markInstallmentPaidWithoutCash(Space $space, User $actor, Installment $installment, ?string $notes = null): Installment
    {
        if ($installment->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan bukan milik ruang aktif.',
            ]);
        }

        if ($installment->isPaid()) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan ini sudah lunas.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $installment, $notes) {
            $lockedInstallment = Installment::where('id', $installment->id)->lockForUpdate()->first();
            if ($lockedInstallment->isPaid()) {
                throw ValidationException::withMessages([
                    'installment' => 'Cicilan ini sudah lunas.',
                ]);
            }

            $creditAccount = $lockedInstallment->installmentPlan->creditAccount;

            $lockedInstallment->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            if ($creditAccount && $creditAccount->account_id) {
                $transaction = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'adjustment',
                    'transaction_date' => $lockedInstallment->due_date->toDateString(),
                    'transaction_time' => now()->format('H:i:s'),
                    'description' => 'Pelunasan Pra-Pencatatan ARUS: Cicilan #'.$lockedInstallment->installment_number.' - '.$lockedInstallment->installmentPlan->name.($notes ? ' ('.$notes.')' : ''),
                    'category_id' => null,
                    'member_id' => $lockedInstallment->installmentPlan->member_id,
                    'status' => 'posted',
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                $transaction->entries()->create([
                    'account_id' => $creditAccount->account_id,
                    'amount_signed' => $lockedInstallment->principal_amount,
                ]);

                $lockedInstallment->update([
                    'payment_transaction_id' => $transaction->id,
                ]);
            }

            $lockedInstallment->installmentPlan->checkCompletion();

            $this->activityLog->log(
                module: 'credit',
                action: 'mark_paid',
                description: "Menandai lunas tanpa kas untuk cicilan ke-{$lockedInstallment->installment_number} \"{$lockedInstallment->installmentPlan->name}\"",
                space: $space,
                actor: $actor,
                subject: $lockedInstallment->installmentPlan,
                subjectLabel: $lockedInstallment->installmentPlan->name,
                properties: [
                    'installment_number' => $lockedInstallment->installment_number,
                    'principal_amount' => $lockedInstallment->principal_amount,
                    'notes' => $notes,
                ],
            );

            return $lockedInstallment;
        });
    }

    public function markOverdueInstallmentsPaidWithoutCash(Space $space, User $actor, InstallmentPlan $plan, ?string $notes = null): int
    {
        if ($plan->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'plan' => 'Rencana cicilan bukan milik ruang aktif.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $plan, $notes) {
            $overdueInstallments = $plan->installments()
                ->where('status', 'pending')
                ->where('due_date', '<', now()->startOfDay())
                ->lockForUpdate()
                ->get();

            if ($overdueInstallments->isEmpty()) {
                return 0;
            }

            $creditAccount = $plan->creditAccount;
            $totalPrincipal = 0;

            foreach ($overdueInstallments as $installment) {
                $installment->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);
                $totalPrincipal += $installment->principal_amount;
            }

            if ($totalPrincipal > 0 && $creditAccount && $creditAccount->account_id) {
                $transaction = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'adjustment',
                    'transaction_date' => now()->toDateString(),
                    'transaction_time' => now()->format('H:i:s'),
                    'description' => 'Pelunasan Pra-Pencatatan ARUS ('.$overdueInstallments->count().' cicilan lampau) - '.$plan->name.($notes ? ' ('.$notes.')' : ''),
                    'category_id' => null,
                    'member_id' => $plan->member_id,
                    'status' => 'posted',
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                $transaction->entries()->create([
                    'account_id' => $creditAccount->account_id,
                    'amount_signed' => $totalPrincipal,
                ]);

                foreach ($overdueInstallments as $installment) {
                    $installment->update(['payment_transaction_id' => $transaction->id]);
                }
            }

            $plan->checkCompletion();

            $this->activityLog->log(
                module: 'credit',
                action: 'mark_paid',
                description: "Menandai lunas {$overdueInstallments->count()} cicilan lampau untuk \"{$plan->name}\"",
                space: $space,
                actor: $actor,
                subject: $plan,
                subjectLabel: $plan->name,
                properties: [
                    'count' => $overdueInstallments->count(),
                    'total_principal' => $totalPrincipal,
                    'notes' => $notes,
                ],
            );

            return $overdueInstallments->count();
        });
    }

    public function resetInstallmentToPending(Space $space, User $actor, Installment $installment): Installment
    {
        if ($installment->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan bukan milik ruang aktif.',
            ]);
        }

        if (! $installment->isPaid()) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan belum lunas.',
            ]);
        }

        if ($installment->payments()->exists()) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan yang dibayar dengan kas/bank harus dibatalkan melalui transaksi pembayarannya.',
            ]);
        }

        return DB::transaction(function () use ($actor, $installment) {
            $locked = Installment::where('id', $installment->id)->lockForUpdate()->first();

            if ($locked->paymentTransaction && $locked->paymentTransaction->type === 'adjustment') {
                $locked->paymentTransaction->update([
                    'status' => 'void',
                    'updated_by' => $actor->id,
                ]);
            }

            $locked->update([
                'status' => 'pending',
                'paid_at' => null,
                'payment_transaction_id' => null,
            ]);

            $plan = $locked->installmentPlan;
            if ($plan->status === 'completed') {
                $plan->update(['status' => 'active']);
            }

            $this->activityLog->log(
                module: 'credit',
                action: 'reset_pending',
                description: "Mengembalikan status cicilan ke-{$locked->installment_number} \"{$plan->name}\" menjadi menunggu",
                space: $plan->space,
                actor: $actor,
                subject: $plan,
                subjectLabel: $plan->name,
                properties: [
                    'installment_number' => $locked->installment_number,
                ],
            );

            return $locked;
        });
    }

    public function recordCreditDebitNote(Space $space, User $actor, array $data): CreditDebitNote
    {
        $creditAccount = CreditAccount::where('space_id', $space->id)
            ->where('id', $data['credit_account_id'])
            ->first();

        if (! $creditAccount) {
            throw ValidationException::withMessages([
                'credit_account_id' => 'Akun kredit tidak ditemukan.',
            ]);
        }

        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal nota harus lebih dari 0.',
            ]);
        }

        $type = $data['type'] ?? 'credit_note';
        if (! in_array($type, ['credit_note', 'debit_note'])) {
            throw ValidationException::withMessages([
                'type' => 'Tipe nota harus berupa credit_note atau debit_note.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $creditAccount, $type, $amount, $data) {
            $installment = null;
            $installmentPlan = null;

            if (! empty($data['installment_id'])) {
                $installment = Installment::where('space_id', $space->id)
                    ->where('id', $data['installment_id'])
                    ->lockForUpdate()
                    ->first();

                if ($installment) {
                    $installmentPlan = $installment->installmentPlan;
                }
            } elseif (! empty($data['installment_plan_id'])) {
                $installmentPlan = InstallmentPlan::where('space_id', $space->id)
                    ->where('id', $data['installment_plan_id'])
                    ->first();
            }

            $sourceAccount = null;
            if (! empty($data['source_account_id'])) {
                $sourceAccount = Account::where('space_id', $space->id)
                    ->where('id', $data['source_account_id'])
                    ->first();
            }

            $description = $data['description'] ?? ($type === 'credit_note' ? 'Nota Kredit' : 'Nota Debit');
            $noteDate = $data['note_date'] ?? now()->toDateString();

            $transaction = FinancialTransaction::create([
                'space_id' => $space->id,
                'type' => $sourceAccount ? 'expense' : 'adjustment',
                'transaction_date' => $noteDate,
                'transaction_time' => now()->format('H:i:s'),
                'description' => ($type === 'credit_note' ? 'Nota Kredit: ' : 'Nota Debit: ').$description,
                'category_id' => $data['category_id'] ?? null,
                'member_id' => $installmentPlan?->member_id,
                'status' => 'posted',
                'created_by' => $actor->id,
                'version' => 1,
            ]);

            if ($type === 'credit_note') {
                if ($sourceAccount) {
                    $transaction->entries()->create([
                        'account_id' => $sourceAccount->id,
                        'amount_signed' => $amount,
                    ]);
                } elseif ($creditAccount->account_id) {
                    $transaction->entries()->create([
                        'account_id' => $creditAccount->account_id,
                        'amount_signed' => $amount,
                    ]);
                }

                if ($installment && ! $installment->isPaid()) {
                    $newPrincipal = round(max(0.0, (float) $installment->principal_amount - $amount), 2);
                    $installment->update([
                        'principal_amount' => $newPrincipal,
                        'total_amount' => round($newPrincipal + (float) $installment->interest_amount + (float) $installment->fee_amount, 2),
                    ]);
                    $installmentPlan?->update([
                        'total_amount' => round((float) $installmentPlan->installments()->sum('principal_amount'), 2),
                    ]);
                }
            } else {
                if ($sourceAccount) {
                    $transaction->entries()->create([
                        'account_id' => $sourceAccount->id,
                        'amount_signed' => -$amount,
                    ]);
                } elseif ($creditAccount->account_id) {
                    $transaction->entries()->create([
                        'account_id' => $creditAccount->account_id,
                        'amount_signed' => -$amount,
                    ]);
                }

                if ($installment && ! $installment->isPaid()) {
                    $newPrincipal = round((float) $installment->principal_amount + $amount, 2);
                    $installment->update([
                        'principal_amount' => $newPrincipal,
                        'total_amount' => round($newPrincipal + (float) $installment->interest_amount + (float) $installment->fee_amount, 2),
                    ]);
                    $installmentPlan?->update([
                        'total_amount' => round((float) $installmentPlan->installments()->sum('principal_amount'), 2),
                    ]);
                }
            }

            $note = new CreditDebitNote([
                'space_id' => $space->id,
                'credit_account_id' => $creditAccount->id,
                'installment_plan_id' => $installmentPlan?->id,
                'installment_id' => $installment?->id,
                'financial_transaction_id' => $transaction->id,
                'type' => $type,
                'amount' => $amount,
                'note_date' => $noteDate,
                'description' => $description,
            ]);

            if (Schema::hasTable('credit_debit_notes')) {
                $note->save();
            }

            $this->activityLog->log(
                module: 'credit',
                action: 'note_added',
                description: 'Mencatat '.($type === 'credit_note' ? 'nota kredit' : 'nota debit')." pada akun \"{$creditAccount->name}\" sebesar ".$this->activityLog->formatCurrency($amount),
                space: $space,
                actor: $actor,
                subject: $creditAccount,
                subjectLabel: $creditAccount->name,
                properties: [
                    'note_type' => $type,
                    'amount' => $amount,
                    'note_date' => $noteDate,
                    'description' => $description,
                ],
            );

            return $note;
        });
    }

    public function payCreditAccountBill(Space $space, User $actor, CreditAccount $creditAccount, array $data): CreditPayment
    {
        if ($creditAccount->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun kredit bukan milik ruang aktif.',
            ]);
        }

        if ($creditAccount->isArchived()) {
            throw ValidationException::withMessages([
                'credit_account' => 'Akun kredit telah diarsipkan.',
            ]);
        }

        $currentLiability = $creditAccount->currentLiability();
        if ($currentLiability <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Akun kredit tidak memiliki kewajiban hutang yang perlu dibayar.',
            ]);
        }

        $paymentAmount = round((float) $data['amount'], 2);
        if ($paymentAmount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal pembayaran harus lebih dari 0.',
            ]);
        }

        $sourceAccount = Account::where('space_id', $space->id)
            ->where('id', $data['source_account_id'])
            ->first();

        if (! $sourceAccount || $sourceAccount->isArchived()) {
            throw ValidationException::withMessages([
                'source_account_id' => 'Rekening sumber dana tidak valid atau telah diarsipkan.',
            ]);
        }

        if (! in_array($sourceAccount->type, ['bank', 'cash', 'e-wallet'])) {
            throw ValidationException::withMessages([
                'source_account_id' => 'Rekening sumber dana harus berupa rekening kas, bank, atau e-wallet.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $creditAccount, $sourceAccount, $currentLiability, $paymentAmount, $data) {
            $accountIds = [$sourceAccount->id, $creditAccount->account_id];
            sort($accountIds);
            Account::whereIn('id', $accountIds)->lockForUpdate()->get();

            $targetInstallments = collect();
            if (! empty($data['installment_ids']) && is_array($data['installment_ids'])) {
                $targetInstallments = Installment::whereHas('installmentPlan', function ($q) use ($creditAccount) {
                    $q->where('credit_account_id', $creditAccount->id)->where('status', 'active');
                })->whereIn('id', $data['installment_ids'])
                    ->where('status', 'pending')
                    ->orderBy('due_date', 'asc')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get();
            }

            $pendingInstallments = $targetInstallments->isNotEmpty()
                ? $targetInstallments
                : Installment::whereHas('installmentPlan', function ($q) use ($creditAccount) {
                    $q->where('credit_account_id', $creditAccount->id)->where('status', 'active');
                })->where('status', 'pending')->orderBy('due_date', 'asc')->orderBy('id', 'asc')->lockForUpdate()->get();

            $ceilingCharges = $targetInstallments->isNotEmpty()
                ? round((float) $targetInstallments->sum(fn (Installment $inst): float => (float) $inst->interest_amount + (float) $inst->fee_amount), 2)
                : $creditAccount->installmentInterestAndFeeLiability();

            $totalPayableCeiling = round($currentLiability + $ceilingCharges, 2);
            if ($paymentAmount > $totalPayableCeiling + 0.001) {
                $formattedCeiling = $creditAccount->formatted_payable_liability;
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran melebihi total kewajiban ('.$formattedCeiling.').',
                ]);
            }

            $autoLateInterest = 0.0;
            $perInstallmentLate = [];
            $appliedInterest = 0.0;
            $appliedFee = 0.0;
            $appliedCharges = 0.0;
            $ledgerCreditAmount = $paymentAmount;
            $diff = 0.0;
            $settledInstallments = collect();

            if ($targetInstallments->isNotEmpty()) {
                $targetPrincipal = round((float) $targetInstallments->sum('principal_amount'), 2);
                $targetInterest = round((float) $targetInstallments->sum('interest_amount'), 2);
                $targetFee = round((float) $targetInstallments->sum('fee_amount'), 2);
                $targetCharges = round($targetInterest + $targetFee, 2);

                $appliedCharges = round(min($paymentAmount, $targetCharges), 2);
                $appliedInterest = $targetCharges > 0 ? round(min($targetInterest, $appliedCharges), 2) : 0.0;
                $appliedFee = round($appliedCharges - $appliedInterest, 2);
                $ledgerCreditAmount = round($paymentAmount - $appliedCharges, 2);
                $diff = round($ledgerCreditAmount - $targetPrincipal, 2);
                $settledInstallments = $targetInstallments;

                $lateSummary = $creditAccount->calculateLateInterestForInstallments($targetInstallments, $data['payment_date']);
                $perInstallmentLate = $lateSummary['per_installment'];
                $autoLateInterest = $lateSummary['total'];
            } elseif ($pendingInstallments->isNotEmpty()) {
                $remainingToAllocate = $paymentAmount;
                $allocatedPrincipal = 0.0;
                $allocatedBases = [];
                foreach ($pendingInstallments as $inst) {
                    if ($remainingToAllocate <= 0) {
                        break;
                    }

                    $instPrincipal = round((float) $inst->principal_amount, 2);
                    $instInterest = round((float) $inst->interest_amount, 2);
                    $instFee = round((float) $inst->fee_amount, 2);
                    $instContractual = round($instPrincipal + $instInterest + $instFee, 2);

                    if ($remainingToAllocate + 0.001 >= $instContractual) {
                        $settledInstallments->push($inst);
                        $allocatedBases[(int) $inst->id] = $instPrincipal;
                        $allocatedPrincipal = round($allocatedPrincipal + $instPrincipal, 2);
                        $appliedInterest = round($appliedInterest + $instInterest, 2);
                        $appliedFee = round($appliedFee + $instFee, 2);
                        $remainingToAllocate = max(0.0, round($remainingToAllocate - $instContractual, 2));
                    }
                }

                $lateSummary = $creditAccount->calculateLateInterestForInstallments(
                    $settledInstallments,
                    $data['payment_date'],
                    fn (Installment $inst): float => $allocatedBases[(int) $inst->id] ?? 0.0
                );
                $perInstallmentLate = $lateSummary['per_installment'];
                $autoLateInterest = $lateSummary['total'];

                $appliedCharges = round($appliedInterest + $appliedFee, 2);
                $ledgerCreditAmount = round($allocatedPrincipal + $remainingToAllocate, 2);
            } elseif (! empty($data['due_date'])) {
                $calc = $creditAccount->calculateLateInterestFor($paymentAmount, $data['due_date'], $data['payment_date']);
                $autoLateInterest = $calc['late_interest_amount'];
            }

            $autoLateInterest = round($autoLateInterest, 2);
            $lateInterestAmount = $this->lateInterest->resolveEffectiveAmount($data, $autoLateInterest);
            $totalFinancingCharge = round($appliedCharges + $lateInterestAmount, 2);
            $totalCashOutflow = round($paymentAmount + $lateInterestAmount, 2);
            $feeCategoryId = $totalFinancingCharge > 0
                ? $this->lateInterest->resolveFeeCategoryId($space, ! empty($data['late_interest_category_id']) ? (int) $data['late_interest_category_id'] : null)
                : null;
            $lateSuffix = $lateInterestAmount > 0
                ? ' (+ Bunga Telat '.$this->activityLog->formatCurrency($lateInterestAmount).')'
                : '';

            $transaction = FinancialTransaction::create([
                'space_id' => $space->id,
                'type' => 'credit_payment',
                'transaction_date' => $data['payment_date'],
                'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : $space->now()->format('H:i:s'),
                'description' => 'Pembayaran Tagihan Kartu/Kredit: '.$creditAccount->name.$lateSuffix,
                'category_id' => null,
                'fee_amount' => $totalFinancingCharge,
                'fee_category_id' => $feeCategoryId,
                'member_id' => null,
                'status' => 'posted',
                'created_by' => $actor->id,
                'version' => 1,
            ]);

            $transaction->entries()->create([
                'account_id' => $sourceAccount->id,
                'amount_signed' => -$totalCashOutflow,
            ]);

            if ($creditAccount->account_id && $ledgerCreditAmount > 0) {
                $transaction->entries()->create([
                    'account_id' => $creditAccount->account_id,
                    'amount_signed' => $ledgerCreditAmount,
                ]);
            }

            $firstSettledId = $settledInstallments->first()?->id;
            foreach ($settledInstallments as $inst) {
                $instLate = 0.0;
                if ($lateInterestAmount > 0) {
                    if ($autoLateInterest > 0 && abs($lateInterestAmount - $autoLateInterest) < 0.01) {
                        $instLate = $perInstallmentLate[$inst->id] ?? 0.0;
                    } elseif ($inst->id === $firstSettledId) {
                        $instLate = $lateInterestAmount;
                    }
                }

                $inst->update([
                    'late_interest_amount' => $instLate,
                    'total_amount' => round((float) $inst->principal_amount + (float) $inst->interest_amount + (float) $inst->fee_amount + $instLate, 2),
                    'status' => 'paid',
                    'paid_at' => now(),
                    'payment_transaction_id' => $transaction->id,
                ]);
                $inst->installmentPlan->checkCompletion();
            }

            if ($targetInstallments->isNotEmpty() && abs($diff) >= 0.01 && Schema::hasTable('credit_debit_notes')) {
                $noteTx = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'adjustment',
                    'transaction_date' => $data['payment_date'],
                    'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : $space->now()->format('H:i:s'),
                    'description' => ($diff < 0 ? 'Nota Kredit (Selisih Pembayaran Tagihan): ' : 'Nota Debit (Biaya/Penyesuaian Tagihan): ').$creditAccount->name,
                    'category_id' => null,
                    'member_id' => null,
                    'status' => 'posted',
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                if ($creditAccount->account_id) {
                    $noteTx->entries()->create([
                        'account_id' => $creditAccount->account_id,
                        'amount_signed' => $diff < 0 ? abs($diff) : -$diff,
                    ]);
                }

                CreditDebitNote::create([
                    'space_id' => $space->id,
                    'credit_account_id' => $creditAccount->id,
                    'installment_plan_id' => null,
                    'installment_id' => null,
                    'financial_transaction_id' => $noteTx->id,
                    'type' => $diff < 0 ? 'credit_note' : 'debit_note',
                    'amount' => abs($diff),
                    'note_date' => $data['payment_date'],
                    'description' => ($diff < 0 ? 'Nota Kredit (Selisih Pembayaran Tagihan) ' : 'Nota Debit (Biaya/Penyesuaian Tagihan) ').$creditAccount->name,
                ]);
            }

            $payment = CreditPayment::create([
                'space_id' => $space->id,
                'credit_account_id' => $creditAccount->id,
                'installment_id' => null,
                'source_account_id' => $sourceAccount->id,
                'transaction_id' => $transaction->id,
                'principal_amount' => $ledgerCreditAmount,
                'interest_amount' => $appliedInterest,
                'fee_amount' => $appliedFee,
                'late_interest_amount' => $lateInterestAmount,
                'total_amount' => $totalCashOutflow,
                'payment_date' => $data['payment_date'],
                'notes' => $data['notes'] ?? ($lateInterestAmount > 0
                    ? 'Pembayaran Tagihan Akun Kredit (Bunga Telat '.$this->activityLog->formatCurrency($lateInterestAmount).')'
                    : 'Pembayaran Tagihan Akun Kredit'),
            ]);

            if (empty($data['skip_activity_log'])) {
                $this->activityLog->log(
                    module: 'credit',
                    action: 'paid',
                    description: "Membayar tagihan akun kredit \"{$creditAccount->name}\" sebesar ".$this->activityLog->formatCurrency($totalCashOutflow).$lateSuffix,
                    space: $space,
                    actor: $actor,
                    subject: $creditAccount,
                    subjectLabel: $creditAccount->name,
                    properties: [
                        'amount' => $paymentAmount,
                        'late_interest_amount' => $lateInterestAmount,
                        'total_amount' => $totalCashOutflow,
                        'source_account' => $sourceAccount->name,
                        'payment_date' => $data['payment_date'],
                    ],
                );
            }

            return $payment;
        });
    }

    public function updatePlanName(Space $space, User $actor, InstallmentPlan $plan, array $data): InstallmentPlan
    {
        if ($plan->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'plan' => 'Rencana cicilan bukan milik ruang aktif.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $plan, $data) {
            $lockedPlan = InstallmentPlan::where('id', $plan->id)
                ->with(['creditAccount', 'purchaseTransaction'])
                ->lockForUpdate()
                ->firstOrFail();

            $oldName = (string) $lockedPlan->name;
            $newName = trim((string) $data['name']);
            $hasNotesKey = array_key_exists('notes', $data);
            $oldNotes = $lockedPlan->notes;
            $newNotes = $hasNotesKey
                ? ($data['notes'] !== null && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null)
                : $oldNotes;

            if ($oldName === $newName && $oldNotes === $newNotes) {
                return $lockedPlan;
            }

            $lockedPlan->update([
                'name' => $newName,
                'notes' => $newNotes,
            ]);

            if ($oldName !== $newName && $lockedPlan->purchaseTransaction && ! $lockedPlan->purchaseTransaction->isVoid()) {
                $tx = $lockedPlan->purchaseTransaction;
                $newDescription = $this->resolveUpdatedPurchaseDescription($lockedPlan, $oldName, $newName);

                if ($newDescription !== null && $newDescription !== (string) $tx->description) {
                    $tx->update([
                        'description' => $newDescription,
                        'updated_by' => $actor->id,
                    ]);
                }
            }

            $changes = [];
            if ($oldName !== $newName) {
                $changes['name'] = ['from' => $oldName, 'to' => $newName];
            }
            if ($oldNotes !== $newNotes) {
                $changes['notes'] = ['from' => $oldNotes, 'to' => $newNotes];
            }

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: $oldName !== $newName
                    ? "Mengubah nama rencana cicilan \"{$oldName}\" menjadi \"{$newName}\""
                    : "Memperbarui catatan rencana cicilan \"{$newName}\"",
                space: $space,
                actor: $actor,
                subject: $lockedPlan,
                subjectLabel: $newName,
                properties: $changes,
            );

            return $lockedPlan->fresh(['creditAccount', 'purchaseTransaction']) ?? $lockedPlan;
        });
    }

    /**
     * Perbarui rincian lengkap rencana cicilan (nominal, bunga, biaya admin, tenor, kategori, member, tanggal, nama).
     */
    public function updatePlanDetails(Space $space, User $actor, InstallmentPlan $plan, array $data): InstallmentPlan
    {
        if ($plan->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'plan' => 'Rencana cicilan bukan milik ruang aktif.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $plan, $data) {
            $lockedPlan = InstallmentPlan::where('id', $plan->id)
                ->with(['creditAccount', 'purchaseTransaction.entries'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedPlan->isActive()) {
                throw ValidationException::withMessages([
                    'plan' => 'Hanya rencana cicilan aktif yang rinciannya dapat diperbarui.',
                ]);
            }

            $lockedCreditAccount = CreditAccount::where('id', $lockedPlan->credit_account_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCreditAccount->credit_facility_id) {
                CreditFacility::where('id', $lockedCreditAccount->credit_facility_id)
                    ->lockForUpdate()
                    ->first();
            }

            $categoryId = (int) $data['category_id'];
            $categoryQuery = Category::where('space_id', $space->id)
                ->where('id', $categoryId)
                ->expense();

            if ($categoryId !== (int) $lockedPlan->category_id) {
                $categoryQuery->active();
            }

            $category = $categoryQuery->first();
            if (! $category) {
                throw ValidationException::withMessages([
                    'category_id' => 'Kategori pengeluaran tidak valid atau telah diarsipkan.',
                ]);
            }

            $memberId = ! empty($data['member_id']) ? (int) $data['member_id'] : null;
            if ($memberId !== null) {
                $memberQuery = Member::where('space_id', $space->id)->where('id', $memberId);
                if ($memberId !== (int) ($lockedPlan->member_id ?? 0)) {
                    $memberQuery->active();
                }

                if (! $memberQuery->exists()) {
                    throw ValidationException::withMessages([
                        'member_id' => 'Member tidak ditemukan pada ruang aktif.',
                    ]);
                }
            }

            $installments = $lockedPlan->installments()
                ->orderBy('installment_number', 'asc')
                ->lockForUpdate()
                ->get();

            $paidInstallments = $installments->where('status', 'paid')->values();
            $pendingInstallments = $installments->where('status', 'pending')->values();
            $paidCount = $paidInstallments->count();
            $paidPrincipal = round((float) $paidInstallments->sum('principal_amount'), 2);
            $paidFee = round((float) $paidInstallments->sum('fee_amount'), 2);
            $oldPendingPrincipal = round((float) $pendingInstallments->sum('principal_amount'), 2);

            $newName = trim((string) $data['name']);
            $newTotalAmount = round((float) $data['total_amount'], 2);
            $newTenor = max(1, (int) $data['tenor']);
            $newInterestRate = max(0.0, round((float) ($data['interest_rate'] ?? 0), 5));
            $newAdminFee = max(0.0, round((float) ($data['admin_fee'] ?? 0), 2));
            $newStartDate = Carbon::parse($data['start_date'])->toDateString();
            $newNotes = isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null;

            if ($newTotalAmount + 0.001 < $paidPrincipal) {
                throw ValidationException::withMessages([
                    'total_amount' => 'Total pokok hutang tidak boleh lebih kecil dari pokok yang sudah dibayar ('.$this->activityLog->formatCurrency($paidPrincipal).').',
                ]);
            }

            if ($newAdminFee + 0.001 < $paidFee) {
                throw ValidationException::withMessages([
                    'admin_fee' => 'Total biaya admin tidak boleh lebih kecil dari biaya admin pada cicilan yang sudah lunas ('.$this->activityLog->formatCurrency($paidFee).').',
                ]);
            }

            $remainingPrincipal = max(0.0, round($newTotalAmount - $paidPrincipal, 2));
            $remainingFee = max(0.0, round($newAdminFee - $paidFee, 2));
            $minTenor = $paidCount > 0
                ? (($remainingPrincipal > 0 || $remainingFee > 0) ? $paidCount + 1 : $paidCount)
                : 1;

            if ($newTenor < $minTenor) {
                throw ValidationException::withMessages([
                    'tenor' => "Tenor tidak boleh kurang dari {$minTenor} bulan karena sudah ada {$paidCount} cicilan yang berstatus lunas.",
                ]);
            }

            $principalDelta = round($remainingPrincipal - $oldPendingPrincipal, 2);

            if ($principalDelta > 0.009 && $lockedCreditAccount->usesCreditLimit()) {
                $available = $lockedCreditAccount->availableLimit();
                if ($principalDelta > $available) {
                    throw ValidationException::withMessages([
                        'total_amount' => 'Kenaikan pokok melebihi sisa limit kredit yang tersedia ('.$lockedCreditAccount->formatted_available_limit.').',
                    ]);
                }
            }

            $before = [
                'name' => (string) $lockedPlan->name,
                'category_id' => $lockedPlan->category_id,
                'member_id' => $lockedPlan->member_id,
                'total_amount' => round((float) $lockedPlan->total_amount, 2),
                'tenor' => (int) $lockedPlan->tenor,
                'interest_rate' => round((float) $lockedPlan->interest_rate, 5),
                'admin_fee' => round((float) $lockedPlan->admin_fee, 2),
                'start_date' => $lockedPlan->start_date?->toDateString(),
                'notes' => $lockedPlan->notes,
            ];

            $newPendingCount = $newTenor - $paidCount;
            $keptPending = $pendingInstallments->take($newPendingCount)->values();

            if ($pendingInstallments->count() > $newPendingCount) {
                $excessIds = $pendingInstallments->slice($newPendingCount)->pluck('id')->all();
                Installment::whereIn('id', $excessIds)->delete();
            } elseif ($keptPending->count() < $newPendingCount) {
                $needed = $newPendingCount - $keptPending->count();
                $surviving = $paidInstallments->concat($keptPending)->sortBy('installment_number')->values();
                $nextNumber = ((int) ($surviving->max('installment_number') ?? 0)) + 1;
                $lastDueDate = $surviving->last()?->due_date
                    ? Carbon::parse($surviving->last()->due_date)
                    : $lockedCreditAccount->calculateFirstDueDate(Carbon::parse($newStartDate));
                $targetDueDay = ! empty($lockedCreditAccount->due_day)
                    ? (int) $lockedCreditAccount->due_day
                    : $lastDueDate->day;

                for ($k = 0; $k < $needed; $k++) {
                    $nextDueDate = $lastDueDate->copy()->addMonthsNoOverflow(1);
                    $nextDueDate->setDay(min($targetDueDay, $nextDueDate->daysInMonth));
                    $lastDueDate = $nextDueDate->copy();

                    $createdInst = Installment::create([
                        'space_id' => $space->id,
                        'installment_plan_id' => $lockedPlan->id,
                        'installment_number' => $nextNumber++,
                        'due_date' => $nextDueDate->toDateString(),
                        'principal_amount' => 0,
                        'interest_amount' => 0,
                        'fee_amount' => 0,
                        'total_amount' => 0,
                        'status' => 'pending',
                    ]);
                    $keptPending->push($createdInst);
                }
            }

            if ($newPendingCount > 0) {
                $principalShares = $this->distributePlanAmount($remainingPrincipal, $newPendingCount);
                $feeShares = $this->distributePlanAmount($remainingFee, $newPendingCount);
                $monthlyInterest = round($newTotalAmount * ($newInterestRate / 100), 2);

                foreach ($keptPending->values() as $index => $inst) {
                    $p = $principalShares[$index];
                    $f = $feeShares[$index];
                    $inst->update([
                        'principal_amount' => $p,
                        'interest_amount' => $monthlyInterest,
                        'fee_amount' => $f,
                        'total_amount' => round($p + $monthlyInterest + $f, 2),
                    ]);
                }
            }

            $planUpdates = [
                'name' => $newName,
                'category_id' => $category->id,
                'member_id' => $memberId,
                'total_amount' => $newTotalAmount,
                'tenor' => $newTenor,
                'interest_rate' => $newInterestRate,
                'start_date' => $newStartDate,
                'notes' => $newNotes,
            ];
            if (Schema::hasColumn('installment_plans', 'admin_fee')) {
                $planUpdates['admin_fee'] = $newAdminFee;
            }
            $lockedPlan->update($planUpdates);

            if (abs($principalDelta) >= 0.01 && $lockedCreditAccount->account_id) {
                Account::where('id', $lockedCreditAccount->account_id)->lockForUpdate()->first();
            }

            $tx = $lockedPlan->purchaseTransaction;
            $principalSyncedViaPurchaseTx = false;

            if ($tx && ! $tx->isVoid()) {
                $txUpdates = [
                    'transaction_date' => $newStartDate,
                    'category_id' => $category->id,
                    'member_id' => $memberId,
                    'updated_by' => $actor->id,
                ];

                if ($before['name'] !== $newName) {
                    $resolvedDescription = $this->resolveUpdatedPurchaseDescription($lockedPlan, $before['name'], $newName);
                    if ($resolvedDescription !== null && $resolvedDescription !== (string) $tx->description) {
                        $txUpdates['description'] = $resolvedDescription;
                    }
                }

                $tx->update($txUpdates);

                if (abs($principalDelta) >= 0.01 && $lockedCreditAccount->account_id && ! $tx->is_split && ! $tx->is_split_payment) {
                    $entries = $tx->entries;
                    $creditEntry = $entries->count() === 1
                        ? $entries->firstWhere('account_id', $lockedCreditAccount->account_id)
                        : null;

                    if ($creditEntry) {
                        $newEntrySigned = round((float) $creditEntry->amount_signed - $principalDelta, 2);
                        if ($newEntrySigned < 0) {
                            $creditEntry->update(['amount_signed' => $newEntrySigned]);
                            $principalSyncedViaPurchaseTx = true;
                        }
                    }
                }
            }

            if (abs($principalDelta) >= 0.01 && ! $principalSyncedViaPurchaseTx && $lockedCreditAccount->account_id) {
                $adjTx = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'adjustment',
                    'transaction_date' => $newStartDate,
                    'transaction_time' => now()->format('H:i:s'),
                    'description' => 'Penyesuaian Pokok Rencana Cicilan - '.$newName,
                    'category_id' => null,
                    'member_id' => $memberId,
                    'status' => 'posted',
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                $adjTx->entries()->create([
                    'account_id' => $lockedCreditAccount->account_id,
                    'amount_signed' => -$principalDelta,
                ]);
            }

            $lockedPlan->checkCompletion();

            $after = [
                'name' => $newName,
                'category_id' => $category->id,
                'member_id' => $memberId,
                'total_amount' => $newTotalAmount,
                'tenor' => $newTenor,
                'interest_rate' => $newInterestRate,
                'admin_fee' => $newAdminFee,
                'start_date' => $newStartDate,
                'notes' => $newNotes,
            ];

            $diff = $this->activityLog->buildDiff($before, $after, [
                'name' => 'Nama Rencana',
                'category_id' => 'Kategori',
                'member_id' => 'Member',
                'total_amount' => 'Total Pokok Hutang',
                'tenor' => 'Tenor',
                'interest_rate' => 'Bunga (%/bln)',
                'admin_fee' => 'Biaya Admin',
                'start_date' => 'Tanggal Transaksi',
                'notes' => 'Catatan',
            ]);

            if (! empty($diff)) {
                $this->activityLog->log(
                    module: 'credit',
                    action: 'updated',
                    description: "Memperbarui detail rencana cicilan \"{$newName}\" (Pokok: ".$this->activityLog->formatCurrency($newTotalAmount).", {$newTenor}x, Bunga: ".rtrim(rtrim(number_format($newInterestRate, 5, ',', '.'), '0'), ',').'%/bln)',
                    space: $space,
                    actor: $actor,
                    subject: $lockedPlan,
                    subjectLabel: $newName,
                    properties: $diff,
                );
            }

            return $lockedPlan->fresh(['creditAccount', 'category', 'member', 'purchaseTransaction', 'installments']) ?? $lockedPlan;
        });
    }

    public function updatePlanDates(Space $space, User $actor, InstallmentPlan $plan, array $data): InstallmentPlan
    {
        if ($plan->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'plan' => 'Rencana cicilan bukan milik ruang aktif.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $plan, $data) {
            $lockedPlan = InstallmentPlan::where('id', $plan->id)->lockForUpdate()->firstOrFail();
            $changes = [];

            if (! empty($data['start_date'])) {
                $newStartDate = Carbon::parse($data['start_date'])->toDateString();
                $oldStartDate = $lockedPlan->start_date ? $lockedPlan->start_date->toDateString() : null;

                if ($newStartDate !== $oldStartDate) {
                    $lockedPlan->update(['start_date' => $newStartDate]);
                    $changes['start_date'] = ['from' => $oldStartDate, 'to' => $newStartDate];

                    if ($lockedPlan->purchaseTransaction && ! $lockedPlan->purchaseTransaction->isVoid()) {
                        $lockedPlan->purchaseTransaction->update([
                            'transaction_date' => $newStartDate,
                            'updated_by' => $actor->id,
                        ]);
                    }
                }
            }

            $pendingInstallments = $lockedPlan->installments()
                ->where('status', 'pending')
                ->orderBy('installment_number', 'asc')
                ->lockForUpdate()
                ->get();

            if ($pendingInstallments->isNotEmpty()) {
                if (! empty($data['first_due_date'])) {
                    $firstDueDate = Carbon::parse($data['first_due_date']);
                    $targetDueDay = $firstDueDate->day;
                    $updatedCount = 0;

                    foreach ($pendingInstallments as $index => $inst) {
                        if ($index === 0) {
                            $dueDate = $firstDueDate->copy();
                        } else {
                            $dueDate = $firstDueDate->copy()->addMonthsNoOverflow($index);
                            $dueDate->setDay(min($targetDueDay, $dueDate->daysInMonth));
                        }

                        $inst->update(['due_date' => $dueDate->toDateString()]);
                        $updatedCount++;
                    }
                    $changes['due_dates_recalculated'] = $updatedCount;
                } elseif (! empty($data['due_day'])) {
                    $dueDay = (int) $data['due_day'];
                    $updatedCount = 0;

                    foreach ($pendingInstallments as $inst) {
                        $currentDate = Carbon::parse($inst->due_date);
                        $newDueDate = $currentDate->copy()->setDay(min($dueDay, $currentDate->daysInMonth));
                        $inst->update(['due_date' => $newDueDate->toDateString()]);
                        $updatedCount++;
                    }
                    $changes['due_day_shifted'] = ['day' => $dueDay, 'count' => $updatedCount];
                }
            }

            if (! empty($changes)) {
                $this->activityLog->log(
                    module: 'credit',
                    action: 'updated',
                    description: "Memperbarui tanggal pada rencana cicilan \"{$lockedPlan->name}\"",
                    space: $space,
                    actor: $actor,
                    subject: $lockedPlan,
                    subjectLabel: $lockedPlan->name,
                    properties: $changes,
                );
            }

            return $lockedPlan;
        });
    }

    public function updateInstallmentDueDate(Space $space, User $actor, Installment $installment, string $newDueDate): Installment
    {
        if ($installment->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan bukan milik ruang aktif.',
            ]);
        }

        if (! $installment->isPending()) {
            throw ValidationException::withMessages([
                'due_date' => 'Hanya cicilan yang belum lunas (pending) yang dapat diubah tanggal jatuh temponya.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $installment, $newDueDate) {
            $locked = Installment::where('id', $installment->id)->lockForUpdate()->firstOrFail();
            $oldDueDate = $locked->due_date ? $locked->due_date->toDateString() : null;
            $parsedNewDueDate = Carbon::parse($newDueDate)->toDateString();

            $locked->update(['due_date' => $parsedNewDueDate]);

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "Memperbarui tanggal jatuh tempo cicilan ke-{$locked->installment_number} \"{$locked->installmentPlan->name}\" menjadi ".Carbon::parse($parsedNewDueDate)->format('d M Y'),
                space: $space,
                actor: $actor,
                subject: $locked->installmentPlan,
                subjectLabel: $locked->installmentPlan->name,
                properties: [
                    'installment_number' => $locked->installment_number,
                    'old_due_date' => $oldDueDate,
                    'new_due_date' => $parsedNewDueDate,
                ],
            );

            return $locked;
        });
    }

    /**
     * Perbarui rincian pokok, bunga, dan biaya admin pada satu cicilan pending dan sinkronkan saldo kewajiban kartu.
     */
    public function updateInstallmentAmounts(Space $space, User $actor, Installment $installment, array $data): Installment
    {
        if ($installment->space_id !== $space->id) {
            throw ValidationException::withMessages([
                'installment' => 'Cicilan bukan milik ruang aktif.',
            ]);
        }

        return DB::transaction(function () use ($space, $actor, $installment, $data) {
            $locked = Installment::where('id', $installment->id)->lockForUpdate()->firstOrFail();
            $lockedPlan = InstallmentPlan::where('id', $locked->installment_plan_id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending() || ! $lockedPlan->isActive()) {
                throw ValidationException::withMessages([
                    'principal_amount' => 'Hanya cicilan yang belum lunas (pending) pada rencana aktif yang nominalnya dapat diubah.',
                ]);
            }

            $oldPrincipal = round((float) $locked->principal_amount, 2);
            $oldInterest = round((float) $locked->interest_amount, 2);
            $oldFee = round((float) $locked->fee_amount, 2);

            $newPrincipal = round(max(0.0, (float) ($data['principal_amount'] ?? $oldPrincipal)), 2);
            $newInterest = round(max(0.0, (float) ($data['interest_amount'] ?? $oldInterest)), 2);
            $newFee = round(max(0.0, (float) ($data['fee_amount'] ?? $oldFee)), 2);
            $newTotal = round($newPrincipal + $newInterest + $newFee, 2);
            $principalDelta = round($newPrincipal - $oldPrincipal, 2);

            $locked->update([
                'principal_amount' => $newPrincipal,
                'interest_amount' => $newInterest,
                'fee_amount' => $newFee,
                'total_amount' => $newTotal,
            ]);

            $planUpdates = [
                'total_amount' => round((float) $lockedPlan->installments()->sum('principal_amount'), 2),
            ];
            if (Schema::hasColumn('installment_plans', 'admin_fee')) {
                $planUpdates['admin_fee'] = round((float) $lockedPlan->installments()->sum('fee_amount'), 2);
            }
            $lockedPlan->update($planUpdates);

            $creditAccount = $lockedPlan->creditAccount;
            if (abs($principalDelta) >= 0.01 && $creditAccount && $creditAccount->account_id) {
                Account::where('id', $creditAccount->account_id)->lockForUpdate()->first();
                $notes = ! empty($data['notes']) ? ' ('.$data['notes'].')' : '';

                $adjTx = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'adjustment',
                    'transaction_date' => now()->toDateString(),
                    'transaction_time' => now()->format('H:i:s'),
                    'description' => 'Penyesuaian Pokok Cicilan #'.$locked->installment_number.' - '.$lockedPlan->name.$notes,
                    'category_id' => null,
                    'member_id' => $lockedPlan->member_id,
                    'status' => 'posted',
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                $adjTx->entries()->create([
                    'account_id' => $creditAccount->account_id,
                    'amount_signed' => -$principalDelta,
                ]);
            }

            $this->activityLog->log(
                module: 'credit',
                action: 'updated',
                description: "Menyesuaikan rincian cicilan ke-{$locked->installment_number} \"{$lockedPlan->name}\" (Pokok: ".$this->activityLog->formatCurrency($newPrincipal).', Bunga: '.$this->activityLog->formatCurrency($newInterest).')',
                space: $space,
                actor: $actor,
                subject: $lockedPlan,
                subjectLabel: $lockedPlan->name,
                properties: [
                    'installment_number' => $locked->installment_number,
                    'old_principal' => $oldPrincipal,
                    'new_principal' => $newPrincipal,
                    'old_interest' => $oldInterest,
                    'new_interest' => $newInterest,
                    'old_fee' => $oldFee,
                    'new_fee' => $newFee,
                    'notes' => $data['notes'] ?? null,
                ],
            );

            return $locked;
        });
    }

    private function resolveExtraLimitAmount(float $permanentLimit, array $data): float
    {
        if (($data['input_mode'] ?? 'delta') === 'total') {
            $targetTotal = round((float) ($data['target_total_limit'] ?? 0), 2);
            if ($targetTotal <= $permanentLimit) {
                throw ValidationException::withMessages([
                    'target_total_limit' => 'Target total limit sementara harus lebih besar dari limit permanen saat ini ('.$this->activityLog->formatCurrency($permanentLimit).').',
                ]);
            }

            return round($targetTotal - $permanentLimit, 2);
        }

        $extraAmount = round((float) ($data['extra_limit_amount'] ?? 0), 2);
        if ($extraAmount <= 0) {
            throw ValidationException::withMessages([
                'extra_limit_amount' => 'Nominal tambahan Extra Limit harus lebih dari 0.',
            ]);
        }

        return $extraAmount;
    }

    private function resolveNewLimitAmount(float $currentPermanent, array $data): float
    {
        $actionType = (string) ($data['action_type'] ?? 'set');
        $inputMode = (string) ($data['input_mode'] ?? 'target');

        if ($inputMode === 'delta') {
            $delta = round((float) ($data['adjustment_amount'] ?? 0), 2);
            if ($delta <= 0) {
                throw ValidationException::withMessages([
                    'adjustment_amount' => 'Nominal kenaikan atau penurunan limit harus lebih dari 0.',
                ]);
            }

            if ($actionType === 'downgrade') {
                $newLimit = round($currentPermanent - $delta, 2);
                if ($newLimit < 0) {
                    throw ValidationException::withMessages([
                        'adjustment_amount' => 'Nominal penurunan melebihi limit permanen saat ini ('.$this->activityLog->formatCurrency($currentPermanent).').',
                    ]);
                }
            } else {
                $newLimit = round($currentPermanent + $delta, 2);
            }
        } else {
            $newLimit = round((float) ($data['new_limit'] ?? 0), 2);
            if ($newLimit < 0) {
                throw ValidationException::withMessages([
                    'new_limit' => 'Nominal limit baru tidak boleh negatif.',
                ]);
            }
        }

        if ($actionType === 'upgrade' && $newLimit <= $currentPermanent) {
            throw ValidationException::withMessages([
                'new_limit' => 'Nominal Upgrade Limit harus lebih besar dari limit permanen saat ini ('.$this->activityLog->formatCurrency($currentPermanent).').',
            ]);
        }

        if ($actionType === 'downgrade' && $newLimit >= $currentPermanent) {
            throw ValidationException::withMessages([
                'new_limit' => 'Nominal Downgrade Limit harus lebih kecil dari limit permanen saat ini ('.$this->activityLog->formatCurrency($currentPermanent).').',
            ]);
        }

        if (abs($newLimit - $currentPermanent) < 0.01) {
            throw ValidationException::withMessages([
                'new_limit' => 'Nominal New Limit tidak mengalami perubahan dari limit permanen saat ini.',
            ]);
        }

        return $newLimit;
    }

    private function recordLimitHistory(
        Space $space,
        ?User $actor,
        string $changeType,
        float $previousLimit,
        float $newLimit,
        ?string $startsAt,
        ?string $expiresAt,
        ?string $effectiveDate,
        ?string $notes,
        ?CreditAccount $creditAccount = null,
        ?CreditFacility $creditFacility = null
    ): void {
        if (! Schema::hasTable('credit_limit_histories')) {
            return;
        }

        CreditLimitHistory::create([
            'space_id' => $space->id,
            'credit_account_id' => $creditAccount?->id,
            'credit_facility_id' => $creditFacility?->id,
            'change_type' => $changeType,
            'previous_limit' => round($previousLimit, 2),
            'new_limit' => round($newLimit, 2),
            'delta_amount' => round($newLimit - $previousLimit, 2),
            'starts_at' => $startsAt,
            'expires_at' => $expiresAt,
            'effective_date' => $effectiveDate ?? $space->now()->toDateString(),
            'notes' => $notes,
            'created_by' => $actor?->id,
        ]);
    }

    /**
     * Bagi nominal secara merata ke N cicilan dengan selisih pembulatan pada cicilan pertama.
     *
     * @return array<int, float>
     */
    private function distributePlanAmount(float $total, int $count): array
    {
        if ($count <= 0) {
            return [];
        }

        $roundedTotal = round($total, 2);
        if (fmod($roundedTotal, 1.0) == 0.0) {
            $intTotal = (int) round($roundedTotal);
            $base = intdiv($intTotal, $count);
            $remainder = $intTotal % $count;
        } else {
            $base = round($roundedTotal / $count, 2);
            $remainder = round($roundedTotal - ($base * $count), 2);
        }

        $shares = [];
        for ($i = 0; $i < $count; $i++) {
            $shares[] = round($base + ($i === 0 ? $remainder : 0), 2);
        }

        return $shares;
    }

    private function resolveUpdatedPurchaseDescription(InstallmentPlan $plan, string $oldName, string $newName): ?string
    {
        $tx = $plan->purchaseTransaction;
        if (! $tx) {
            return null;
        }

        $currentDesc = (string) $tx->description;
        $creditName = (string) ($plan->creditAccount?->name ?? '');
        $autoPrefix = 'Pembelian Kredit: '.$oldName;

        if ($currentDesc === $oldName) {
            return $newName;
        }

        if ($currentDesc === $autoPrefix.' ('.$creditName.')' || str_starts_with($currentDesc, $autoPrefix.' (')) {
            return 'Pembelian Kredit: '.$newName.substr($currentDesc, strlen($autoPrefix));
        }

        return null;
    }
}
