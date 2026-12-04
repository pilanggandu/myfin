<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Category;
use App\Models\CreditDebitNote;
use App\Models\CreditPayment;
use App\Models\FinancialTransaction;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Member;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use App\Models\RecurringOccurrence;
use App\Models\Space;
use App\Models\TransactionRevision;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class TransactionService
{
    public function __construct(
        protected ActivityLogService $activityLog
    ) {}

    public function recordIncome(Space $space, User $actor, array $data): FinancialTransaction
    {
        $requestKey = $data['request_key'] ?? null;
        if ($requestKey) {
            $existing = FinancialTransaction::where('space_id', $space->id)
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($space, $actor, $data, $requestKey) {
                $amount = round((float) $data['amount'], 2);
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal transaksi harus lebih dari 0.',
                    ]);
                }

                $isSplitPayment = ! empty($data['is_split_payment']) && ! empty($data['payments']) && is_array($data['payments']);
                $preparedPayments = [];
                $account = null;

                if ($isSplitPayment) {
                    $preparedPayments = $this->validateAndPreparePayments($space, $amount, $data['payments']);
                } else {
                    $account = Account::where('space_id', $space->id)
                        ->where('id', $data['account_id'] ?? null)
                        ->lockForUpdate()
                        ->first();

                    if (! $account) {
                        throw ValidationException::withMessages([
                            'account_id' => 'Rekening tidak valid atau bukan milik ruang aktif.',
                        ]);
                    }

                    if ($account->isArchived()) {
                        throw ValidationException::withMessages([
                            'account_id' => 'Rekening yang telah diarsipkan tidak dapat menerima mutasi transaksi.',
                        ]);
                    }
                }

                $isSplit = ! empty($data['is_split']) && ! empty($data['splits']) && is_array($data['splits']);
                $preparedSplits = [];
                if ($isSplit) {
                    $preparedSplits = $this->validateAndPrepareSplits($space, 'income', $amount, $data['splits']);
                    $catId = ! empty($data['category_id']) ? (int) $data['category_id'] : $preparedSplits[0]['category_id'];
                } else {
                    $catId = (int) ($data['category_id'] ?? 0);
                }

                $category = Category::where('space_id', $space->id)
                    ->where('id', $catId)
                    ->income()
                    ->active()
                    ->first();

                if (! $category) {
                    throw ValidationException::withMessages([
                        'category_id' => 'Kategori pemasukan tidak valid, bukan milik ruang aktif, atau telah diarsipkan.',
                    ]);
                }

                $transaction = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'income',
                    'transaction_date' => $data['transaction_date'],
                    'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : now()->format('H:i:s'),
                    'description' => $data['description'],
                    'notes' => $data['notes'] ?? null,
                    'category_id' => $category->id,
                    'member_id' => $data['member_id'] ?? null,
                    'status' => 'posted',
                    'is_split' => $isSplit,
                    'is_split_payment' => $isSplitPayment,
                    'request_key' => $requestKey,
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                if ($isSplitPayment) {
                    foreach ($preparedPayments as $p) {
                        $transaction->entries()->create([
                            'account_id' => $p['account']->id,
                            'amount_signed' => $p['amount'],
                        ]);
                    }
                } else {
                    $transaction->entries()->create([
                        'account_id' => $account->id,
                        'amount_signed' => $amount,
                    ]);
                }

                if ($isSplit) {
                    foreach ($preparedSplits as $split) {
                        $transaction->splits()->create([
                            'space_id' => $space->id,
                            'category_id' => $split['category_id'],
                            'member_id' => $split['member_id'],
                            'amount' => $split['amount'],
                            'notes' => $split['notes'],
                        ]);
                    }
                }

                if (empty($data['skip_activity_log'])) {
                    $accountLabel = $isSplitPayment
                        ? count($preparedPayments).' rekening ('.collect($preparedPayments)->map(fn ($p) => $p['account']->name)->implode(', ').')'
                        : $account->name;

                    $this->activityLog->log(
                        module: 'transaction',
                        action: 'created',
                        description: "Mencatat pemasukan '{$transaction->description}' sebesar ".$this->activityLog->formatCurrency($amount)." ke {$accountLabel}",
                        space: $space,
                        actor: $actor,
                        subject: $transaction,
                        subjectLabel: "#{$transaction->id} {$transaction->description}",
                        properties: [
                            'type' => 'income',
                            'amount' => $amount,
                            'account' => $accountLabel,
                            'is_split_payment' => $isSplitPayment,
                            'category' => $category->name,
                            'date' => $transaction->transaction_date->toDateString(),
                        ],
                    );
                }

                return $transaction;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($requestKey) {
                $existing = FinancialTransaction::where('space_id', $space->id)
                    ->where('request_key', $requestKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    public function recordExpense(Space $space, User $actor, array $data): FinancialTransaction
    {
        $requestKey = $data['request_key'] ?? null;
        if ($requestKey) {
            $existing = FinancialTransaction::where('space_id', $space->id)
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($space, $actor, $data, $requestKey) {
                $amount = round((float) $data['amount'], 2);
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal transaksi harus lebih dari 0.',
                    ]);
                }

                $isSplitPayment = ! empty($data['is_split_payment']) && ! empty($data['payments']) && is_array($data['payments']);
                $preparedPayments = [];
                $account = null;

                if ($isSplitPayment) {
                    $preparedPayments = $this->validateAndPreparePayments($space, $amount, $data['payments']);
                } else {
                    $account = Account::where('space_id', $space->id)
                        ->where('id', $data['account_id'] ?? null)
                        ->lockForUpdate()
                        ->first();

                    if (! $account) {
                        throw ValidationException::withMessages([
                            'account_id' => 'Rekening tidak valid atau bukan milik ruang aktif.',
                        ]);
                    }

                    if ($account->isArchived()) {
                        throw ValidationException::withMessages([
                            'account_id' => 'Rekening yang telah diarsipkan tidak dapat melakukan mutasi transaksi.',
                        ]);
                    }
                }

                $isSplit = ! empty($data['is_split']) && ! empty($data['splits']) && is_array($data['splits']);
                $preparedSplits = [];
                if ($isSplit) {
                    $preparedSplits = $this->validateAndPrepareSplits($space, 'expense', $amount, $data['splits']);
                    $catId = ! empty($data['category_id']) ? (int) $data['category_id'] : $preparedSplits[0]['category_id'];
                } else {
                    $catId = (int) ($data['category_id'] ?? 0);
                }

                $category = Category::where('space_id', $space->id)
                    ->where('id', $catId)
                    ->expense()
                    ->active()
                    ->first();

                if (! $category) {
                    throw ValidationException::withMessages([
                        'category_id' => 'Kategori pengeluaran tidak valid, bukan milik ruang aktif, atau telah diarsipkan.',
                    ]);
                }

                $transaction = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'expense',
                    'transaction_date' => $data['transaction_date'],
                    'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : now()->format('H:i:s'),
                    'description' => $data['description'],
                    'notes' => $data['notes'] ?? null,
                    'category_id' => $category->id,
                    'member_id' => $data['member_id'] ?? null,
                    'status' => 'posted',
                    'is_split' => $isSplit,
                    'is_split_payment' => $isSplitPayment,
                    'request_key' => $requestKey,
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                if ($isSplitPayment) {
                    foreach ($preparedPayments as $p) {
                        $transaction->entries()->create([
                            'account_id' => $p['account']->id,
                            'amount_signed' => -$p['amount'],
                        ]);
                    }
                } else {
                    $transaction->entries()->create([
                        'account_id' => $account->id,
                        'amount_signed' => -$amount,
                    ]);
                }

                if ($isSplit) {
                    foreach ($preparedSplits as $split) {
                        $transaction->splits()->create([
                            'space_id' => $space->id,
                            'category_id' => $split['category_id'],
                            'member_id' => $split['member_id'],
                            'amount' => $split['amount'],
                            'notes' => $split['notes'],
                        ]);
                    }
                }

                if (empty($data['skip_activity_log'])) {
                    $accountLabel = $isSplitPayment
                        ? count($preparedPayments).' rekening ('.collect($preparedPayments)->map(fn ($p) => $p['account']->name)->implode(', ').')'
                        : $account->name;

                    $this->activityLog->log(
                        module: 'transaction',
                        action: 'created',
                        description: "Mencatat pengeluaran '{$transaction->description}' sebesar ".$this->activityLog->formatCurrency($amount)." dari {$accountLabel}",
                        space: $space,
                        actor: $actor,
                        subject: $transaction,
                        subjectLabel: "#{$transaction->id} {$transaction->description}",
                        properties: [
                            'type' => 'expense',
                            'amount' => $amount,
                            'account' => $accountLabel,
                            'is_split_payment' => $isSplitPayment,
                            'category' => $category->name,
                            'date' => $transaction->transaction_date->toDateString(),
                        ],
                    );
                }

                return $transaction;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($requestKey) {
                $existing = FinancialTransaction::where('space_id', $space->id)
                    ->where('request_key', $requestKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    public function recordTransfer(Space $space, User $actor, array $data): FinancialTransaction
    {
        $requestKey = $data['request_key'] ?? null;
        if ($requestKey) {
            $existing = FinancialTransaction::where('space_id', $space->id)
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $sourceId = (int) $data['source_account_id'];
        $destId = (int) $data['destination_account_id'];

        if ($sourceId === $destId) {
            throw ValidationException::withMessages([
                'destination_account_id' => 'Rekening tujuan transfer harus berbeda dengan rekening asal.',
            ]);
        }

        try {
            return DB::transaction(function () use ($space, $actor, $data, $sourceId, $destId, $requestKey) {
                $sortedIds = [$sourceId, $destId];
                sort($sortedIds);

                $accounts = Account::where('space_id', $space->id)
                    ->whereIn('id', $sortedIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if (! $accounts->has($sourceId) || ! $accounts->has($destId)) {
                    throw ValidationException::withMessages([
                        'source_account_id' => 'Salah satu rekening transfer tidak valid atau bukan milik ruang aktif.',
                    ]);
                }

                $sourceAccount = $accounts->get($sourceId);
                $destAccount = $accounts->get($destId);

                if ($sourceAccount->isArchived() || $destAccount->isArchived()) {
                    throw ValidationException::withMessages([
                        'source_account_id' => 'Rekening yang telah diarsipkan tidak dapat digunakan untuk transfer.',
                    ]);
                }

                $amount = round((float) $data['amount'], 2);
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal transfer harus lebih dari 0.',
                    ]);
                }

                $feeAmount = isset($data['fee_amount']) ? round((float) $data['fee_amount'], 2) : 0.0;
                if ($feeAmount < 0) {
                    throw ValidationException::withMessages([
                        'fee_amount' => 'Biaya admin transfer tidak boleh negatif.',
                    ]);
                }

                $feeCategoryId = null;
                if ($feeAmount > 0) {
                    if (! empty($data['fee_category_id'])) {
                        $cat = Category::where('space_id', $space->id)
                            ->where('id', $data['fee_category_id'])
                            ->expense()
                            ->active()
                            ->first();

                        if (! $cat) {
                            throw ValidationException::withMessages([
                                'fee_category_id' => 'Kategori biaya admin tidak valid atau telah diarsipkan.',
                            ]);
                        }

                        $feeCategoryId = $cat->id;
                    } else {
                        $cat = Category::where('space_id', $space->id)
                            ->expense()
                            ->active()
                            ->where(function ($q) {
                                $q->where('name', 'like', '%Admin%')
                                    ->orWhere('name', 'like', '%Layanan%');
                            })
                            ->first();

                        if (! $cat) {
                            $cat = Category::where('space_id', $space->id)
                                ->expense()
                                ->active()
                                ->first();
                        }

                        $feeCategoryId = $cat?->id;
                    }
                }

                $transaction = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'transfer',
                    'transaction_date' => $data['transaction_date'],
                    'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : now()->format('H:i:s'),
                    'description' => $data['description'],
                    'category_id' => null,
                    'fee_amount' => $feeAmount,
                    'fee_category_id' => $feeCategoryId,
                    'member_id' => $data['member_id'] ?? null,
                    'status' => 'posted',
                    'request_key' => $requestKey,
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                $transaction->entries()->create([
                    'account_id' => $sourceAccount->id,
                    'amount_signed' => -($amount + $feeAmount),
                ]);

                $transaction->entries()->create([
                    'account_id' => $destAccount->id,
                    'amount_signed' => $amount,
                ]);

                if (empty($data['skip_activity_log'])) {
                    $feeText = $feeAmount > 0 ? ' (biaya admin '.$this->activityLog->formatCurrency($feeAmount).')' : '';
                    $this->activityLog->log(
                        module: 'transaction',
                        action: 'created',
                        description: "Mencatat transfer '{$transaction->description}' sebesar ".$this->activityLog->formatCurrency($amount)." dari {$sourceAccount->name} ke {$destAccount->name}{$feeText}",
                        space: $space,
                        actor: $actor,
                        subject: $transaction,
                        subjectLabel: "#{$transaction->id} {$transaction->description}",
                        properties: [
                            'type' => 'transfer',
                            'amount' => $amount,
                            'fee_amount' => $feeAmount,
                            'source_account' => $sourceAccount->name,
                            'destination_account' => $destAccount->name,
                            'date' => $transaction->transaction_date->toDateString(),
                        ],
                    );
                }

                return $transaction;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($requestKey) {
                $existing = FinancialTransaction::where('space_id', $space->id)
                    ->where('request_key', $requestKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    public function correctTransaction(FinancialTransaction $transaction, User $actor, array $data, ?string $reason = null): FinancialTransaction
    {
        $expectedVersion = isset($data['version']) ? (int) $data['version'] : null;

        return DB::transaction(function () use ($transaction, $actor, $data, $reason, $expectedVersion) {
            $lockedTransaction = FinancialTransaction::where('id', $transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransaction->isVoid()) {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi yang telah dibatalkan (void) tidak dapat dikoreksi atau diubah.',
                ]);
            }

            if ($lockedTransaction->isRefund()) {
                throw ValidationException::withMessages([
                    'type' => 'Transaksi refund tidak dapat dikoreksi secara langsung. Batalkan (void) transaksi refund ini lalu catat refund baru.',
                ]);
            }

            if ($lockedTransaction->isReceivableFlow()) {
                throw ValidationException::withMessages([
                    'type' => 'Transaksi piutang dikelola melalui modul Piutang & Talangan. Batalkan (void) transaksi ini bila ingin merevisi mutasinya.',
                ]);
            }

            if ($expectedVersion !== null && $expectedVersion !== (int) $lockedTransaction->version) {
                throw ValidationException::withMessages([
                    'version' => 'Konflik pembaruan bersamaan: data transaksi ini telah diubah oleh pengguna lain. Silakan muat ulang halaman.',
                ]);
            }

            $space = $lockedTransaction->space;
            $type = $data['type'] ?? $lockedTransaction->type;
            $amount = round((float) ($data['amount'] ?? $lockedTransaction->totalAmount()), 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal transaksi harus lebih dari 0.',
                ]);
            }

            $lockedTransaction->load(['entries.account', 'category', 'feeCategory', 'splits.category', 'splits.member', 'refunds.entries']);

            $refundedAmount = $lockedTransaction->refundedAmount();
            if ($refundedAmount > 0) {
                if ($type !== $lockedTransaction->type) {
                    throw ValidationException::withMessages([
                        'type' => 'Jenis transaksi yang sudah memiliki refund aktif tidak dapat diubah.',
                    ]);
                }

                if ($amount < $refundedAmount) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal transaksi tidak boleh lebih kecil dari total dana yang sudah di-refund (Rp '.number_format($refundedAmount, 0, ',', '.').').',
                    ]);
                }
            }

            $beforeSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            $categoryId = null;
            $feeAmount = 0.0;
            $feeCategoryId = null;

            $isSplit = ! empty($data['is_split']) && ! empty($data['splits']) && is_array($data['splits']);
            $isSplitPayment = ! empty($data['is_split_payment']) && ! empty($data['payments']) && is_array($data['payments']);
            $preparedSplits = [];

            if ($type === 'income') {
                if ($isSplit) {
                    $preparedSplits = $this->validateAndPrepareSplits($space, 'income', $amount, $data['splits']);
                    $catId = ! empty($data['category_id']) ? (int) $data['category_id'] : $preparedSplits[0]['category_id'];
                } else {
                    $catId = (int) ($data['category_id'] ?? 0);
                }
                $category = $this->resolveActiveCategory($space, $catId, 'income');
                $categoryId = $category->id;

                $lockedTransaction->entries()->delete();
                if ($isSplitPayment) {
                    $preparedPayments = $this->validateAndPreparePayments($space, $amount, $data['payments']);
                    foreach ($preparedPayments as $p) {
                        $lockedTransaction->entries()->create([
                            'account_id' => $p['account']->id,
                            'amount_signed' => $p['amount'],
                        ]);
                    }
                } else {
                    $account = $this->lockActiveAccount(
                        $space,
                        (int) $data['account_id'],
                        'account_id',
                        'Rekening yang telah diarsipkan tidak dapat menerima mutasi transaksi.'
                    );
                    $lockedTransaction->entries()->create([
                        'account_id' => $account->id,
                        'amount_signed' => $amount,
                    ]);
                }

                $lockedTransaction->splits()->delete();
                if ($isSplit) {
                    foreach ($preparedSplits as $split) {
                        $lockedTransaction->splits()->create([
                            'space_id' => $space->id,
                            'category_id' => $split['category_id'],
                            'member_id' => $split['member_id'],
                            'amount' => $split['amount'],
                            'notes' => $split['notes'],
                        ]);
                    }
                }
            } elseif ($type === 'expense') {
                if ($isSplit) {
                    $preparedSplits = $this->validateAndPrepareSplits($space, 'expense', $amount, $data['splits']);
                    $catId = ! empty($data['category_id']) ? (int) $data['category_id'] : $preparedSplits[0]['category_id'];
                } else {
                    $catId = (int) ($data['category_id'] ?? 0);
                }
                $category = $this->resolveActiveCategory($space, $catId, 'expense');
                $categoryId = $category->id;

                $lockedTransaction->entries()->delete();
                if ($isSplitPayment) {
                    $preparedPayments = $this->validateAndPreparePayments($space, $amount, $data['payments']);
                    foreach ($preparedPayments as $p) {
                        $lockedTransaction->entries()->create([
                            'account_id' => $p['account']->id,
                            'amount_signed' => -$p['amount'],
                        ]);
                    }
                } else {
                    $account = $this->lockActiveAccount(
                        $space,
                        (int) $data['account_id'],
                        'account_id',
                        'Rekening yang telah diarsipkan tidak dapat melakukan mutasi transaksi.'
                    );
                    $lockedTransaction->entries()->create([
                        'account_id' => $account->id,
                        'amount_signed' => -$amount,
                    ]);
                }

                $lockedTransaction->splits()->delete();
                if ($isSplit) {
                    foreach ($preparedSplits as $split) {
                        $lockedTransaction->splits()->create([
                            'space_id' => $space->id,
                            'category_id' => $split['category_id'],
                            'member_id' => $split['member_id'],
                            'amount' => $split['amount'],
                            'notes' => $split['notes'],
                        ]);
                    }
                }
            } elseif ($type === 'transfer') {
                $sourceId = (int) ($data['source_account_id'] ?? 0);
                $destId = (int) ($data['destination_account_id'] ?? 0);

                if ($sourceId === $destId) {
                    throw ValidationException::withMessages([
                        'destination_account_id' => 'Rekening tujuan transfer harus berbeda dengan rekening asal.',
                    ]);
                }

                $accounts = $this->lockActiveTransferAccounts($space, [$sourceId, $destId]);
                $sourceAccount = $accounts->get($sourceId);
                $destAccount = $accounts->get($destId);

                $feeAmount = array_key_exists('fee_amount', $data) ? round((float) $data['fee_amount'], 2) : (float) ($lockedTransaction->fee_amount ?? 0);
                if ($feeAmount < 0) {
                    throw ValidationException::withMessages([
                        'fee_amount' => 'Biaya admin transfer tidak boleh negatif.',
                    ]);
                }

                $targetCatId = array_key_exists('fee_category_id', $data) ? $data['fee_category_id'] : $lockedTransaction->fee_category_id;
                $feeCategoryId = $this->resolveTransferFeeCategoryId($space, $feeAmount, $targetCatId);

                $lockedTransaction->entries()->delete();
                $lockedTransaction->entries()->create([
                    'account_id' => $sourceAccount->id,
                    'amount_signed' => -($amount + $feeAmount),
                ]);
                $lockedTransaction->entries()->create([
                    'account_id' => $destAccount->id,
                    'amount_signed' => $amount,
                ]);
            }

            $lockedTransaction->update([
                'type' => $type,
                'transaction_date' => $data['transaction_date'] ?? $lockedTransaction->transaction_date,
                'transaction_time' => array_key_exists('transaction_time', $data) ? $data['transaction_time'] : $lockedTransaction->transaction_time,
                'description' => $data['description'] ?? $lockedTransaction->description,
                'category_id' => $categoryId,
                'fee_amount' => $type === 'transfer' ? $feeAmount : 0,
                'fee_category_id' => $type === 'transfer' ? $feeCategoryId : null,
                'member_id' => array_key_exists('member_id', $data) ? $data['member_id'] : $lockedTransaction->member_id,
                'is_split' => in_array($type, ['income', 'expense'], true) ? $isSplit : false,
                'is_split_payment' => $type === 'transfer' ? false : $isSplitPayment,
                'updated_by' => $actor->id,
                'version' => $lockedTransaction->version + 1,
            ]);

            $lockedTransaction->load(['entries.account', 'category', 'feeCategory', 'splits.category', 'splits.member']);
            $afterSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            TransactionRevision::create([
                'transaction_id' => $lockedTransaction->id,
                'actor_id' => $actor->id,
                'before_data' => $beforeSnapshot,
                'after_data' => $afterSnapshot,
                'reason' => $reason ?? 'Koreksi rincian transaksi',
                'created_at' => now(),
            ]);

            $this->activityLog->log(
                module: 'transaction',
                action: 'updated',
                description: "Mengoreksi transaksi #{$lockedTransaction->id} '{$lockedTransaction->description}' (v{$lockedTransaction->version})",
                space: $space,
                actor: $actor,
                subject: $lockedTransaction,
                subjectLabel: "#{$lockedTransaction->id} {$lockedTransaction->description}",
                properties: array_filter([
                    'reason' => $reason,
                    'before' => $beforeSnapshot,
                    'after' => $afterSnapshot,
                ], fn (mixed $v): bool => $v !== null),
            );

            return $lockedTransaction;
        });
    }

    /**
     * Terapkan koreksi seragam atau pembatalan (void) massal pada transaksi terpilih secara atomik.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, FinancialTransaction>
     */
    public function bulkCorrectTransactions(Space $space, User $actor, array $data): Collection
    {
        $action = (string) ($data['action'] ?? 'update');
        if (! in_array($action, ['update', 'void'], true)) {
            throw ValidationException::withMessages([
                'action' => 'Aksi koreksi massal tidak valid.',
            ]);
        }

        $transactionIds = collect($data['transaction_ids'] ?? [])
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->sort()
            ->values();

        if ($transactionIds->isEmpty()) {
            throw ValidationException::withMessages([
                'transaction_ids' => 'Pilih minimal satu transaksi untuk diproses.',
            ]);
        }

        $reason = isset($data['reason']) && trim((string) $data['reason']) !== '' ? trim((string) $data['reason']) : null;
        $versions = is_array($data['versions'] ?? null) ? $data['versions'] : [];

        return DB::transaction(function () use ($space, $actor, $data, $action, $transactionIds, $reason, $versions): Collection {
            $lockedTransactions = FinancialTransaction::where('space_id', $space->id)
                ->whereIn('id', $transactionIds->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lockedTransactions->count() !== $transactionIds->count()) {
                throw ValidationException::withMessages([
                    'transaction_ids' => 'Sebagian transaksi yang dipilih tidak ditemukan di ruang aktif.',
                ]);
            }

            $lockedTransactions->load(['entries.account', 'category', 'feeCategory', 'installmentPlan']);

            foreach ($lockedTransactions as $lockedTransaction) {
                Gate::forUser($actor)->authorize($action === 'void' ? 'void' : 'update', $lockedTransaction);

                if ($lockedTransaction->isVoid()) {
                    throw ValidationException::withMessages([
                        'status' => 'Sebagian transaksi yang dipilih sudah dibatalkan (void) dan tidak dapat diproses lagi.',
                    ]);
                }

                if (! in_array($lockedTransaction->type, ['income', 'expense', 'transfer'], true)) {
                    throw ValidationException::withMessages([
                        'transaction_ids' => 'Transaksi pembayaran kredit atau penyesuaian saldo tidak dapat diubah melalui koreksi massal.',
                    ]);
                }

                $providedVersion = $versions[$lockedTransaction->id] ?? $versions[(string) $lockedTransaction->id] ?? null;
                if ($providedVersion !== null && (int) $providedVersion !== (int) $lockedTransaction->version) {
                    throw ValidationException::withMessages([
                        'version' => 'Konflik pembaruan bersamaan: salah satu transaksi yang dipilih telah diubah. Silakan muat ulang halaman.',
                    ]);
                }
            }

            if ($action === 'void') {
                $voided = $lockedTransactions->map(
                    fn (FinancialTransaction $tx): FinancialTransaction => $this->applyVoidToLockedTransaction(
                        $tx,
                        $actor,
                        $reason ?? 'Pembatalan massal transaksi (void)'
                    )
                );

                $this->activityLog->log(
                    module: 'transaction',
                    action: 'bulk_voided',
                    description: "Membatalkan (void) {$voided->count()} transaksi secara massal",
                    space: $space,
                    actor: $actor,
                    subjectLabel: "{$voided->count()} transaksi",
                    properties: array_filter([
                        'count' => $voided->count(),
                        'transaction_ids' => $voided->pluck('id')->all(),
                        'reason' => $reason,
                    ], fn (mixed $v): bool => $v !== null),
                );

                return $voided;
            }

            $updated = $this->applyBulkFieldUpdates($space, $actor, $lockedTransactions, $data, $reason);

            $this->activityLog->log(
                module: 'transaction',
                action: 'bulk_updated',
                description: "Mengoreksi {$updated->count()} transaksi secara massal",
                space: $space,
                actor: $actor,
                subjectLabel: "{$updated->count()} transaksi",
                properties: array_filter([
                    'count' => $updated->count(),
                    'transaction_ids' => $updated->pluck('id')->all(),
                    'reason' => $reason,
                ], fn (mixed $v): bool => $v !== null),
            );

            return $updated;
        });
    }

    /**
     * Catat pengembalian dana (refund) penuh atau sebagian atas transaksi pengeluaran/pemasukan.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function refundTransaction(FinancialTransaction $originalTransaction, User $actor, array $data): FinancialTransaction
    {
        $requestKey = $data['request_key'] ?? null;
        if ($requestKey) {
            $existing = FinancialTransaction::where('space_id', $originalTransaction->space_id)
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($originalTransaction, $actor, $data, $requestKey): FinancialTransaction {
                $lockedOriginal = FinancialTransaction::where('id', $originalTransaction->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedOriginal->load(['space', 'entries.account', 'category', 'member', 'installmentPlan', 'splits']);

                if (! $lockedOriginal->isPosted()) {
                    throw ValidationException::withMessages([
                        'transaction' => 'Hanya transaksi berstatus posted yang dapat di-refund.',
                    ]);
                }

                if (! in_array($lockedOriginal->type, ['expense', 'income'], true)) {
                    throw ValidationException::withMessages([
                        'transaction' => 'Hanya transaksi pengeluaran atau pemasukan yang dapat di-refund.',
                    ]);
                }

                if ($lockedOriginal->installmentPlan !== null) {
                    throw ValidationException::withMessages([
                        'transaction' => 'Transaksi pembelian cicilan dikelola melalui modul Kredit & Cicilan.',
                    ]);
                }

                $space = $lockedOriginal->space;

                $existingRefunds = FinancialTransaction::where('refunded_transaction_id', $lockedOriginal->id)
                    ->where('status', 'posted')
                    ->with('entries')
                    ->lockForUpdate()
                    ->get();

                $alreadyRefunded = (int) $existingRefunds->sum(fn (FinancialTransaction $refund): int => $refund->totalAmount());
                $originalTotal = $lockedOriginal->totalAmount();
                $remaining = max(0, $originalTotal - $alreadyRefunded);

                if ($remaining <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Transaksi ini sudah di-refund sepenuhnya.',
                    ]);
                }

                $amount = (int) round((float) ($data['amount'] ?? 0));
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal refund harus lebih dari 0.',
                    ]);
                }

                if ($amount > $remaining) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal refund melebihi sisa yang dapat di-refund (Rp '.number_format($remaining, 0, ',', '.').').',
                    ]);
                }

                $account = $this->lockActiveAccount(
                    $space,
                    (int) ($data['account_id'] ?? 0),
                    'account_id',
                    'Rekening yang telah diarsipkan tidak dapat menerima atau mengeluarkan dana refund.'
                );

                $customDesc = isset($data['description']) ? trim((string) $data['description']) : '';
                $description = $customDesc !== '' ? $customDesc : 'Refund: '.$lockedOriginal->description;
                $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

                $refundSplits = [];
                $refundCategoryId = $lockedOriginal->category_id;
                $isSplit = false;

                if ($lockedOriginal->isSplit() && $lockedOriginal->splits->isNotEmpty() && $originalTotal > 0) {
                    $originalSplits = $lockedOriginal->splits->values();
                    $allocated = 0;
                    $countSplits = $originalSplits->count();

                    foreach ($originalSplits as $idx => $origSplit) {
                        if ($idx === $countSplits - 1) {
                            $splitAmt = $amount - $allocated;
                        } else {
                            $splitAmt = (int) round(((float) $origSplit->amount / $originalTotal) * $amount);
                            $allocated += $splitAmt;
                        }

                        if ($splitAmt > 0) {
                            $refundSplits[] = [
                                'category_id' => $origSplit->category_id,
                                'member_id' => $origSplit->member_id,
                                'amount' => $splitAmt,
                                'notes' => $origSplit->notes,
                            ];
                        }
                    }

                    if (count($refundSplits) >= 2) {
                        $isSplit = true;
                        $refundCategoryId = $refundSplits[0]['category_id'];
                    } elseif (count($refundSplits) === 1) {
                        $refundCategoryId = $refundSplits[0]['category_id'];
                    }
                }

                $refundTransaction = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'refunded_transaction_id' => $lockedOriginal->id,
                    'type' => 'refund',
                    'transaction_date' => $data['transaction_date'],
                    'transaction_time' => ! empty($data['transaction_time']) ? $data['transaction_time'] : now()->format('H:i:s'),
                    'description' => $description,
                    'notes' => $notes,
                    'category_id' => $refundCategoryId,
                    'member_id' => $lockedOriginal->member_id,
                    'status' => 'posted',
                    'is_split' => $isSplit,
                    'is_split_payment' => false,
                    'request_key' => $requestKey,
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                $signedAmount = $lockedOriginal->isExpense() ? $amount : -$amount;
                $refundTransaction->entries()->create([
                    'account_id' => $account->id,
                    'amount_signed' => $signedAmount,
                ]);

                if ($isSplit) {
                    foreach ($refundSplits as $split) {
                        $refundTransaction->splits()->create([
                            'space_id' => $space->id,
                            'category_id' => $split['category_id'],
                            'member_id' => $split['member_id'],
                            'amount' => $split['amount'],
                            'notes' => $split['notes'],
                        ]);
                    }
                }

                $remainingAfter = max(0, $remaining - $amount);

                if (empty($data['skip_activity_log'])) {
                    $directionText = $lockedOriginal->isExpense() ? 'ke' : 'dari';
                    $this->activityLog->log(
                        module: 'transaction',
                        action: 'refunded',
                        description: "Mencatat refund #{$refundTransaction->id} untuk transaksi #{$lockedOriginal->id} '{$lockedOriginal->description}' sebesar ".$this->activityLog->formatCurrency($amount)." {$directionText} {$account->name}",
                        space: $space,
                        actor: $actor,
                        subject: $refundTransaction,
                        subjectLabel: "#{$refundTransaction->id} {$refundTransaction->description}",
                        properties: [
                            'refunded_transaction_id' => $lockedOriginal->id,
                            'original_type' => $lockedOriginal->type,
                            'original_amount' => $originalTotal,
                            'refund_amount' => $amount,
                            'remaining_refundable' => $remainingAfter,
                            'account' => $account->name,
                            'date' => $refundTransaction->transaction_date->toDateString(),
                        ],
                    );
                }

                return $refundTransaction;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($requestKey) {
                $existing = FinancialTransaction::where('space_id', $originalTransaction->space_id)
                    ->where('request_key', $requestKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    public function voidTransaction(FinancialTransaction $transaction, User $actor, ?string $reason = null): FinancialTransaction
    {
        return DB::transaction(function () use ($transaction, $actor, $reason) {
            $lockedTransaction = FinancialTransaction::where('id', $transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransaction->isVoid()) {
                return $lockedTransaction;
            }

            $lockedTransaction->load(['entries.account', 'category', 'feeCategory']);

            $voided = $this->applyVoidToLockedTransaction($lockedTransaction, $actor, $reason);

            $this->activityLog->log(
                module: 'transaction',
                action: 'voided',
                description: "Membatalkan (void) transaksi #{$voided->id} '{$voided->description}' sebesar ".$this->activityLog->formatCurrency($voided->totalAmount()),
                space: $voided->space,
                actor: $actor,
                subject: $voided,
                subjectLabel: "#{$voided->id} {$voided->description}",
                properties: array_filter([
                    'amount' => $voided->totalAmount(),
                    'reason' => $reason,
                ], fn (mixed $v): bool => $v !== null),
            );

            return $voided;
        });
    }

    /**
     * Hapus permanen transaksi yang sudah berstatus void beserta entri, split, dan riwayat revisinya.
     */
    public function deleteVoidTransaction(FinancialTransaction $transaction, User $actor): void
    {
        DB::transaction(function () use ($transaction, $actor): void {
            $lockedTransaction = FinancialTransaction::where('id', $transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedTransaction->isVoid()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Hanya transaksi berstatus void yang dapat dihapus permanen.',
                ]);
            }

            $lockedTransaction->load(['entries.account', 'category', 'feeCategory', 'splits.category', 'splits.member']);
            $snapshot = $this->buildRevisionSnapshot($lockedTransaction);
            $amount = $lockedTransaction->totalAmount();
            $txId = $lockedTransaction->id;
            $txDesc = $lockedTransaction->description;
            $space = $lockedTransaction->space;

            $this->activityLog->log(
                module: 'transaction',
                action: 'deleted',
                description: "Menghapus permanen transaksi void #{$txId} '{$txDesc}' sebesar ".$this->activityLog->formatCurrency($amount),
                space: $space,
                actor: $actor,
                subject: $lockedTransaction,
                subjectLabel: "#{$txId} {$txDesc}",
                properties: [
                    'amount' => $amount,
                    'type' => $lockedTransaction->type,
                    'transaction_date' => $lockedTransaction->transaction_date?->toDateString(),
                    'snapshot' => $snapshot,
                ],
            );

            $lockedTransaction->entries()->delete();
            $lockedTransaction->splits()->delete();
            $lockedTransaction->revisions()->delete();
            $lockedTransaction->delete();
        });
    }

    /**
     * Terapkan pembaruan field terpilih pada kumpulan transaksi yang sudah dikunci dan divalidasi.
     *
     * @param  Collection<int, FinancialTransaction>  $lockedTransactions
     * @param  array<string, mixed>  $data
     * @return Collection<int, FinancialTransaction>
     */
    private function applyBulkFieldUpdates(
        Space $space,
        User $actor,
        Collection $lockedTransactions,
        array $data,
        ?string $reason
    ): Collection {
        $applyCategory = (bool) ($data['apply_category'] ?? false);
        $applyAccount = (bool) ($data['apply_account'] ?? false);
        $applySourceAccount = (bool) ($data['apply_source_account'] ?? false);
        $applyDestinationAccount = (bool) ($data['apply_destination_account'] ?? false);
        $applyFeeAmount = (bool) ($data['apply_fee_amount'] ?? false);
        $applyFeeCategory = (bool) ($data['apply_fee_category'] ?? false);
        $applyMember = (bool) ($data['apply_member'] ?? false);
        $applyDate = (bool) ($data['apply_transaction_date'] ?? false);
        $applyTime = (bool) ($data['apply_transaction_time'] ?? false);
        $applyDescription = (bool) ($data['apply_description'] ?? false);
        $applyAmount = (bool) ($data['apply_amount'] ?? false);

        if (! ($applyCategory || $applyAccount || $applySourceAccount || $applyDestinationAccount || $applyFeeAmount || $applyFeeCategory || $applyMember || $applyDate || $applyTime || $applyDescription || $applyAmount)) {
            throw ValidationException::withMessages([
                'fields' => 'Pilih minimal satu kolom yang ingin dikoreksi secara massal.',
            ]);
        }

        $types = $lockedTransactions->pluck('type')->unique()->values();

        if ($applyCategory) {
            if ($types->count() !== 1 || ! in_array($types->first(), ['income', 'expense'], true)) {
                throw ValidationException::withMessages([
                    'category_id' => 'Koreksi kategori massal hanya dapat diterapkan jika seluruh transaksi yang dipilih bertipe sama (semua Pengeluaran atau semua Pemasukan).',
                ]);
            }

            $this->resolveActiveCategory($space, (int) ($data['category_id'] ?? 0), $types->first());
        }

        if ($applyAccount && $types->contains('transfer')) {
            throw ValidationException::withMessages([
                'account_id' => 'Kolom rekening tunggal tidak berlaku jika terdapat transaksi Transfer di dalam pilihan.',
            ]);
        }

        if (($applySourceAccount || $applyDestinationAccount || $applyFeeAmount || $applyFeeCategory) && ($types->count() !== 1 || $types->first() !== 'transfer')) {
            throw ValidationException::withMessages([
                'source_account_id' => 'Kolom rekening asal, rekening tujuan, atau biaya admin hanya berlaku jika seluruh transaksi yang dipilih berjenis Transfer.',
            ]);
        }

        if ($applyAmount) {
            $newAmount = round((float) ($data['amount'] ?? 0), 2);
            if ($newAmount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal transaksi harus lebih dari 0.',
                ]);
            }
        }

        if ($applyFeeAmount) {
            $newFeeAmount = round((float) ($data['fee_amount'] ?? 0), 2);
            if ($newFeeAmount < 0) {
                throw ValidationException::withMessages([
                    'fee_amount' => 'Biaya admin transfer tidak boleh negatif.',
                ]);
            }
        }

        if ($applyMember && ! empty($data['member_id'])) {
            $memberValid = Member::where('space_id', $space->id)
                ->where('id', (int) $data['member_id'])
                ->active()
                ->exists();

            if (! $memberValid) {
                throw ValidationException::withMessages([
                    'member_id' => 'Member yang dipilih tidak valid, bukan milik ruang aktif, atau telah diarsipkan.',
                ]);
            }
        }

        if ($applyAmount || $applyAccount) {
            foreach ($lockedTransactions as $tx) {
                if ($tx->installmentPlan !== null) {
                    throw ValidationException::withMessages([
                        'transaction_ids' => 'Nominal atau rekening transaksi pembelian cicilan tidak dapat diubah secara massal karena terikat jadwal cicilan.',
                    ]);
                }
            }
        }

        $accountIdsToLock = [];
        foreach ($lockedTransactions as $tx) {
            if ($tx->type === 'transfer') {
                if ($applyAmount || $applySourceAccount || $applyDestinationAccount || $applyFeeAmount) {
                    $srcId = $applySourceAccount ? (int) ($data['source_account_id'] ?? 0) : (int) ($tx->sourceAccount()?->id ?? 0);
                    $dstId = $applyDestinationAccount ? (int) ($data['destination_account_id'] ?? 0) : (int) ($tx->destinationAccount()?->id ?? 0);

                    if ($srcId <= 0 || $dstId <= 0) {
                        throw ValidationException::withMessages([
                            'source_account_id' => 'Rekening asal atau tujuan transfer tidak ditemukan.',
                        ]);
                    }

                    if ($srcId === $dstId) {
                        throw ValidationException::withMessages([
                            'destination_account_id' => 'Rekening tujuan transfer harus berbeda dengan rekening asal.',
                        ]);
                    }

                    $accountIdsToLock[] = $srcId;
                    $accountIdsToLock[] = $dstId;
                }
            } elseif ($applyAmount || $applyAccount) {
                $targetAccountId = $applyAccount ? (int) ($data['account_id'] ?? 0) : (int) ($tx->entries->first()?->account_id ?? 0);
                if ($targetAccountId <= 0) {
                    throw ValidationException::withMessages([
                        'account_id' => 'Rekening transaksi tidak ditemukan.',
                    ]);
                }

                $accountIdsToLock[] = $targetAccountId;
            }
        }

        if ($accountIdsToLock !== []) {
            $uniqueAccountIds = collect($accountIdsToLock)->unique()->sort()->values()->all();
            $lockedAccounts = Account::where('space_id', $space->id)
                ->whereIn('id', $uniqueAccountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($uniqueAccountIds as $accountId) {
                $account = $lockedAccounts->get($accountId);
                if (! $account) {
                    throw ValidationException::withMessages([
                        'account_id' => 'Rekening yang dipilih tidak valid atau bukan milik ruang aktif.',
                    ]);
                }

                if ($account->isArchived()) {
                    throw ValidationException::withMessages([
                        'account_id' => 'Rekening yang telah diarsipkan tidak dapat melakukan atau menerima mutasi transaksi.',
                    ]);
                }
            }
        }

        if ($applyFeeCategory && ! empty($data['fee_category_id'])) {
            $this->resolveActiveCategory($space, (int) $data['fee_category_id'], 'expense', 'fee_category_id');
        }

        foreach ($lockedTransactions as $tx) {
            $beforeSnapshot = $this->buildRevisionSnapshot($tx);
            $amount = $applyAmount ? round((float) $data['amount'], 2) : $tx->totalAmount();

            if ($tx->type === 'transfer') {
                $feeAmount = $applyFeeAmount ? round((float) ($data['fee_amount'] ?? 0), 2) : (float) ($tx->fee_amount ?? 0);
                if ($feeAmount <= 0) {
                    $feeCategoryId = null;
                } elseif ($applyFeeCategory) {
                    $feeCategoryId = $this->resolveTransferFeeCategoryId($space, $feeAmount, $data['fee_category_id'] ?? null);
                } elseif ($applyFeeAmount && ! $tx->fee_category_id) {
                    $feeCategoryId = $this->resolveTransferFeeCategoryId($space, $feeAmount, null);
                } else {
                    $feeCategoryId = $tx->fee_category_id;
                }

                if ($applyAmount || $applySourceAccount || $applyDestinationAccount || $applyFeeAmount) {
                    $srcId = $applySourceAccount ? (int) $data['source_account_id'] : (int) $tx->sourceAccount()->id;
                    $dstId = $applyDestinationAccount ? (int) $data['destination_account_id'] : (int) $tx->destinationAccount()->id;

                    $tx->entries()->delete();
                    $tx->entries()->create([
                        'account_id' => $srcId,
                        'amount_signed' => -($amount + $feeAmount),
                    ]);
                    $tx->entries()->create([
                        'account_id' => $dstId,
                        'amount_signed' => $amount,
                    ]);
                }

                $categoryId = null;
            } else {
                if ($applyAmount || $applyAccount) {
                    $accountId = $applyAccount ? (int) $data['account_id'] : (int) $tx->entries->first()->account_id;
                    $tx->entries()->delete();
                    $tx->entries()->create([
                        'account_id' => $accountId,
                        'amount_signed' => $tx->type === 'income' ? $amount : -$amount,
                    ]);
                }

                $categoryId = $applyCategory ? (int) $data['category_id'] : $tx->category_id;
                $feeAmount = 0;
                $feeCategoryId = null;
            }

            $tx->update([
                'transaction_date' => $applyDate ? $data['transaction_date'] : $tx->transaction_date,
                'transaction_time' => $applyTime ? ($data['transaction_time'] ?? null) : $tx->transaction_time,
                'description' => $applyDescription ? $data['description'] : $tx->description,
                'category_id' => $categoryId,
                'fee_amount' => $tx->type === 'transfer' ? $feeAmount : 0,
                'fee_category_id' => $tx->type === 'transfer' ? $feeCategoryId : null,
                'member_id' => $applyMember ? ($data['member_id'] ?? null) : $tx->member_id,
                'updated_by' => $actor->id,
                'version' => $tx->version + 1,
            ]);

            $tx->load(['entries.account', 'category', 'feeCategory']);
            $afterSnapshot = $this->buildRevisionSnapshot($tx);

            TransactionRevision::create([
                'transaction_id' => $tx->id,
                'actor_id' => $actor->id,
                'before_data' => $beforeSnapshot,
                'after_data' => $afterSnapshot,
                'reason' => $reason ?? 'Koreksi massal transaksi',
                'created_at' => now(),
            ]);
        }

        return $lockedTransactions;
    }

    /**
     * Kunci satu rekening aktif pada space saat ini untuk mutasi transaksi.
     */
    private function lockActiveAccount(Space $space, int $accountId, string $errorField, string $archivedMessage): Account
    {
        $account = Account::where('space_id', $space->id)
            ->where('id', $accountId)
            ->lockForUpdate()
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                $errorField => 'Rekening tidak valid atau bukan milik ruang aktif.',
            ]);
        }

        if ($account->isArchived()) {
            throw ValidationException::withMessages([
                $errorField => $archivedMessage,
            ]);
        }

        return $account;
    }

    /**
     * Kunci pasangan rekening asal dan tujuan transfer dalam urutan ID deterministik.
     *
     * @param  array<int, int>  $accountIds
     * @return Collection<int, Account>
     */
    private function lockActiveTransferAccounts(Space $space, array $accountIds): Collection
    {
        $sortedIds = collect($accountIds)->unique()->sort()->values()->all();

        $accounts = Account::where('space_id', $space->id)
            ->whereIn('id', $sortedIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($sortedIds as $accountId) {
            $account = $accounts->get($accountId);
            if (! $account) {
                throw ValidationException::withMessages([
                    'source_account_id' => 'Salah satu rekening transfer tidak valid atau bukan milik ruang aktif.',
                ]);
            }

            if ($account->isArchived()) {
                throw ValidationException::withMessages([
                    'source_account_id' => 'Rekening yang telah diarsipkan tidak dapat digunakan untuk transfer.',
                ]);
            }
        }

        return $accounts;
    }

    /**
     * Validasi dan ambil kategori aktif sesuai space serta tipe transaksi.
     */
    private function resolveActiveCategory(Space $space, int $categoryId, string $type, string $errorField = 'category_id'): Category
    {
        $category = Category::where('space_id', $space->id)
            ->where('id', $categoryId)
            ->where('type', $type)
            ->active()
            ->first();

        if (! $category) {
            $label = $type === 'income' ? 'pemasukan' : 'pengeluaran';
            if ($errorField === 'fee_category_id') {
                throw ValidationException::withMessages([
                    'fee_category_id' => 'Kategori biaya admin tidak valid atau telah diarsipkan.',
                ]);
            }

            throw ValidationException::withMessages([
                $errorField => "Kategori {$label} tidak valid, bukan milik ruang aktif, atau telah diarsipkan.",
            ]);
        }

        return $category;
    }

    /**
     * Tentukan ID kategori biaya admin transfer (atau fallback otomatis ke Admin/Layanan).
     */
    private function resolveTransferFeeCategoryId(Space $space, float $feeAmount, mixed $requestedCategoryId): ?int
    {
        if ($feeAmount <= 0) {
            return null;
        }

        if (! empty($requestedCategoryId)) {
            return $this->resolveActiveCategory($space, (int) $requestedCategoryId, 'expense', 'fee_category_id')->id;
        }

        $category = Category::where('space_id', $space->id)
            ->expense()
            ->active()
            ->where(function ($query): void {
                $query->where('name', 'like', '%Admin%')
                    ->orWhere('name', 'like', '%Layanan%');
            })
            ->first();

        if (! $category) {
            $category = Category::where('space_id', $space->id)
                ->expense()
                ->active()
                ->first();
        }

        return $category?->id;
    }

    /**
     * Bangun snapshot audit sebelum/sesudah perubahan untuk TransactionRevision.
     *
     * @return array<string, mixed>
     */
    private function buildRevisionSnapshot(FinancialTransaction $transaction): array
    {
        return [
            'type' => $transaction->type,
            'amount' => $transaction->totalAmount(),
            'fee_amount' => (float) ($transaction->fee_amount ?? 0),
            'fee_category_id' => $transaction->fee_category_id,
            'fee_category_name' => $transaction->feeCategory?->name,
            'transaction_date' => $transaction->transaction_date->toDateString(),
            'description' => $transaction->description,
            'category_id' => $transaction->category_id,
            'category_name' => $transaction->category?->name,
            'status' => $transaction->status,
            'is_split' => (bool) $transaction->is_split,
            'is_split_payment' => (bool) $transaction->is_split_payment,
            'version' => $transaction->version,
            'entries' => $transaction->entries->map(fn ($e): array => [
                'account_id' => $e->account_id,
                'account_name' => $e->account?->name,
                'amount_signed' => (int) $e->amount_signed,
            ])->toArray(),
            'splits' => $transaction->splits->map(fn ($s): array => [
                'category_id' => $s->category_id,
                'category_name' => $s->category?->name,
                'member_id' => $s->member_id,
                'member_name' => $s->member?->name,
                'amount' => (float) $s->amount,
                'notes' => $s->notes,
            ])->toArray(),
        ];
    }

    /**
     * Batalkan satu transaksi yang sudah dikunci beserta sinkronisasi modul terkait dan audit trail.
     */
    private function applyVoidToLockedTransaction(FinancialTransaction $lockedTransaction, User $actor, ?string $reason): FinancialTransaction
    {
        if ($lockedTransaction->refunds()->where('status', 'posted')->exists()) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi yang masih memiliki refund aktif tidak dapat di-void. Batalkan (void) transaksi refund terkait terlebih dahulu.',
            ]);
        }

        if ($lockedTransaction->isReceivableDisbursement()) {
            $disbursementReceivable = Receivable::where('disbursement_transaction_id', $lockedTransaction->id)
                ->lockForUpdate()
                ->first();

            if ($disbursementReceivable && $disbursementReceivable->postedPayments()->exists()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Piutang terkait transaksi pencairan ini sudah memiliki pelunasan atau hapus buku aktif. Batalkan pembayaran pada piutang tersebut terlebih dahulu.',
                ]);
            }
        }

        $beforeSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

        $lockedTransaction->update([
            'status' => 'void',
            'updated_by' => $actor->id,
            'version' => $lockedTransaction->version + 1,
        ]);

        $afterSnapshot = $beforeSnapshot;
        $afterSnapshot['status'] = 'void';
        $afterSnapshot['version'] = $lockedTransaction->version;

        $occurrence = RecurringOccurrence::where('transaction_id', $lockedTransaction->id)->first();
        if ($occurrence) {
            $occurrence->update([
                'status' => 'pending',
                'transaction_id' => null,
                'late_interest_amount' => 0,
                'confirmed_at' => null,
                'confirmed_by' => null,
            ]);
        }

        // Sync dengan InstallmentPlan jika transaksi yang di-void adalah transaksi pembelian kredit
        $installmentPlan = InstallmentPlan::where('financial_transaction_id', $lockedTransaction->id)->first();
        if ($installmentPlan) {
            $installmentPlan->update(['status' => 'cancelled']);
            $installmentPlan->installments()->where('status', 'pending')->update(['status' => 'cancelled']);
        }

        // Sync dengan Installment jika transaksi yang di-void adalah transaksi pembayaran cicilan
        $paidInstallments = Installment::where('payment_transaction_id', $lockedTransaction->id)
            ->with('installmentPlan')
            ->get();

        $linkedPayments = $lockedTransaction->isCreditPayment()
            ? CreditPayment::where('transaction_id', $lockedTransaction->id)->get()
            : collect();

        foreach ($paidInstallments as $paidInst) {
            $restoredPrincipal = round((float) $paidInst->principal_amount, 2);
            $principalChanged = false;

            if ($lockedTransaction->isCreditPayment() && Schema::hasTable('credit_debit_notes')) {
                $roundingNotes = CreditDebitNote::query()
                    ->where('installment_id', $paidInst->id)
                    ->where(function ($query): void {
                        $query->where('description', 'like', 'Nota Kredit (Selisih Pembulatan) Pembayaran Cicilan #%')
                            ->orWhere('description', 'like', 'Nota Debit (Selisih Biaya/Pembulatan) Pembayaran Cicilan #%');
                    })
                    ->with('transaction')
                    ->get();

                foreach ($roundingNotes as $note) {
                    if ($note->transaction && $note->transaction->isPosted()) {
                        $note->transaction->update([
                            'status' => 'void',
                            'updated_by' => $actor->id,
                            'version' => $note->transaction->version + 1,
                        ]);
                    }

                    $restoredPrincipal = $note->isCreditNote()
                        ? round($restoredPrincipal + (float) $note->amount, 2)
                        : round(max(0.0, $restoredPrincipal - (float) $note->amount), 2);
                    $principalChanged = true;
                    $note->delete();
                }
            }

            $paidInst->update([
                'principal_amount' => $restoredPrincipal,
                'status' => 'pending',
                'late_interest_amount' => 0,
                'total_amount' => round($restoredPrincipal + (float) $paidInst->interest_amount + (float) $paidInst->fee_amount, 2),
                'paid_at' => null,
                'payment_transaction_id' => null,
            ]);

            if ($paidInst->installmentPlan) {
                $planUpdates = [];
                if ($principalChanged) {
                    $planUpdates['total_amount'] = round((float) $paidInst->installmentPlan->installments()->sum('principal_amount'), 2);
                }
                if ($paidInst->installmentPlan->status === 'completed') {
                    $planUpdates['status'] = 'active';
                }
                if ($planUpdates !== []) {
                    $paidInst->installmentPlan->update($planUpdates);
                }
            }
        }

        if ($lockedTransaction->isCreditPayment()) {
            if (Schema::hasTable('credit_debit_notes')) {
                $creditAccountIds = $linkedPayments->pluck('credit_account_id')->filter()->unique()->values()->all();
                if ($creditAccountIds !== []) {
                    $windowStart = ($lockedTransaction->created_at ?? now())->copy()->subSeconds(5);
                    $windowEnd = ($lockedTransaction->created_at ?? now())->copy()->addSeconds(5);

                    $billRoundingNotes = CreditDebitNote::query()
                        ->whereIn('credit_account_id', $creditAccountIds)
                        ->whereNull('installment_id')
                        ->where('note_date', $lockedTransaction->transaction_date?->toDateString())
                        ->whereBetween('created_at', [$windowStart, $windowEnd])
                        ->where(function ($query): void {
                            $query->where('description', 'like', 'Nota Kredit (Selisih Pembayaran Tagihan) %')
                                ->orWhere('description', 'like', 'Nota Debit (Biaya/Penyesuaian Tagihan) %');
                        })
                        ->with('transaction')
                        ->get();

                    foreach ($billRoundingNotes as $billNote) {
                        if ($billNote->transaction && $billNote->transaction->isPosted()) {
                            $billNote->transaction->update([
                                'status' => 'void',
                                'updated_by' => $actor->id,
                                'version' => $billNote->transaction->version + 1,
                            ]);
                        }
                        $billNote->delete();
                    }
                }
            }

            CreditPayment::where('transaction_id', $lockedTransaction->id)->delete();
        }

        // Sync dengan Piutang jika transaksi pencairan atau pelunasan di-void langsung dari buku transaksi
        if ($lockedTransaction->isReceivableDisbursement()) {
            $disbursementReceivable = Receivable::where('disbursement_transaction_id', $lockedTransaction->id)
                ->lockForUpdate()
                ->first();

            if ($disbursementReceivable && ! $disbursementReceivable->isCancelled()) {
                $disbursementReceivable->update([
                    'status' => 'cancelled',
                    'settled_at' => null,
                    'updated_by' => $actor->id,
                ]);
            }
        }

        if ($lockedTransaction->isReceivableRepayment()) {
            $receivablePayments = ReceivablePayment::where('transaction_id', $lockedTransaction->id)
                ->where('status', 'posted')
                ->lockForUpdate()
                ->get();

            foreach ($receivablePayments as $rPay) {
                $rPay->update(['status' => 'void']);

                if ($rPay->interest_transaction_id) {
                    $interestTx = FinancialTransaction::where('id', $rPay->interest_transaction_id)
                        ->lockForUpdate()
                        ->first();
                    if ($interestTx && $interestTx->isPosted()) {
                        $this->applyVoidToLockedTransaction($interestTx, $actor, $reason ?? 'Pembatalan kelebihan/bunga pelunasan piutang');
                    }
                }

                if ($rPay->receivable) {
                    $rPay->receivable->recalculateTotals();
                }
            }
        }

        TransactionRevision::create([
            'transaction_id' => $lockedTransaction->id,
            'actor_id' => $actor->id,
            'before_data' => $beforeSnapshot,
            'after_data' => $afterSnapshot,
            'reason' => $reason ?? 'Pembatalan transaksi (void)',
            'created_at' => now(),
        ]);

        return $lockedTransaction;
    }

    /**
     * Pisahkan alokasi transaksi ke beberapa kategori atau member.
     *
     * @param  array<int, array{category_id: int|string, member_id?: int|string|null, amount: float|int|string, notes?: string|null}>  $splits
     *
     * @throws ValidationException
     */
    public function splitTransaction(FinancialTransaction $transaction, User $actor, array $splits): FinancialTransaction
    {
        if ($transaction->isVoid()) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi yang telah dibatalkan (void) tidak dapat dipisahkan.',
            ]);
        }

        if (! in_array($transaction->type, ['expense', 'income'], true)) {
            throw ValidationException::withMessages([
                'transaction' => 'Hanya transaksi pengeluaran atau pemasukan yang dapat dipisahkan.',
            ]);
        }

        $space = $transaction->space;
        $totalAmount = (float) $transaction->totalAmount();

        $preparedSplits = $this->validateAndPrepareSplits($space, $transaction->type, $totalAmount, $splits);

        return DB::transaction(function () use ($transaction, $actor, $preparedSplits, $space, $totalAmount) {
            $lockedTransaction = FinancialTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            $beforeSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            $lockedTransaction->splits()->delete();

            foreach ($preparedSplits as $split) {
                $lockedTransaction->splits()->create([
                    'space_id' => $space->id,
                    'category_id' => $split['category_id'],
                    'member_id' => $split['member_id'],
                    'amount' => $split['amount'],
                    'notes' => $split['notes'],
                ]);
            }

            $lockedTransaction->update([
                'is_split' => true,
                'updated_by' => $actor->id,
                'version' => $lockedTransaction->version + 1,
            ]);

            $afterSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            TransactionRevision::create([
                'transaction_id' => $lockedTransaction->id,
                'actor_id' => $actor->id,
                'before_data' => $beforeSnapshot,
                'after_data' => $afterSnapshot,
                'reason' => 'Pemisahan transaksi ke '.count($preparedSplits).' kategori',
                'created_at' => now(),
            ]);

            $this->activityLog->log(
                module: 'transaction',
                action: 'split_created',
                description: "Memisahkan transaksi #{$lockedTransaction->id} '{$lockedTransaction->description}' ke ".count($preparedSplits).' kategori',
                space: $space,
                actor: $actor,
                subject: $lockedTransaction,
                subjectLabel: "#{$lockedTransaction->id} {$lockedTransaction->description}",
                properties: [
                    'splits_count' => count($preparedSplits),
                    'total_amount' => $totalAmount,
                ]
            );

            return $lockedTransaction->fresh(['category', 'member', 'splits.category', 'splits.member']);
        });
    }

    /**
     * Batalkan pemisahan alokasi transaksi (unsplit), kembalikan ke pencatatan kategori tunggal.
     *
     * @throws ValidationException
     */
    public function unsplitTransaction(FinancialTransaction $transaction, User $actor, ?int $fallbackCategoryId = null): FinancialTransaction
    {
        if ($transaction->isVoid()) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi yang telah dibatalkan (void) tidak dapat diubah.',
            ]);
        }

        if (! $transaction->is_split) {
            return $transaction;
        }

        $space = $transaction->space;

        if ($fallbackCategoryId !== null) {
            $category = Category::where('space_id', $space->id)
                ->where('id', $fallbackCategoryId)
                ->active()
                ->first();

            if (! $category) {
                throw ValidationException::withMessages([
                    'fallback_category_id' => 'Kategori pengganti tidak valid atau bukan milik ruang aktif.',
                ]);
            }
        }

        return DB::transaction(function () use ($transaction, $actor, $space, $fallbackCategoryId) {
            $lockedTransaction = FinancialTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            $beforeSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            $lockedTransaction->splits()->delete();

            $updates = [
                'is_split' => false,
                'updated_by' => $actor->id,
                'version' => $lockedTransaction->version + 1,
            ];

            if ($fallbackCategoryId !== null) {
                $updates['category_id'] = $fallbackCategoryId;
            }

            $lockedTransaction->update($updates);

            $afterSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            TransactionRevision::create([
                'transaction_id' => $lockedTransaction->id,
                'actor_id' => $actor->id,
                'before_data' => $beforeSnapshot,
                'after_data' => $afterSnapshot,
                'reason' => 'Pembatalan pemisahan transaksi (unsplit)',
                'created_at' => now(),
            ]);

            $this->activityLog->log(
                module: 'transaction',
                action: 'split_removed',
                description: "Membatalkan pemisahan transaksi #{$lockedTransaction->id} '{$lockedTransaction->description}'",
                space: $space,
                actor: $actor,
                subject: $lockedTransaction,
                subjectLabel: "#{$lockedTransaction->id} {$lockedTransaction->description}",
            );

            return $lockedTransaction->fresh(['category', 'member', 'splits']);
        });
    }

    /**
     * Validasi dan siapkan baris alokasi pemisahan transaksi.
     *
     * @param  array<int, array{category_id?: int|string|null, member_id?: int|string|null, amount?: float|int|string|null, notes?: string|null}>  $splits
     * @return array<int, array{category_id: int, member_id: int|null, amount: float, notes: string|null}>
     *
     * @throws ValidationException
     */
    private function validateAndPrepareSplits(Space $space, string $transactionType, float $totalAmount, array $splits): array
    {
        if (count($splits) < 2) {
            throw ValidationException::withMessages([
                'splits' => 'Pemisahan transaksi membutuhkan minimal 2 baris alokasi.',
            ]);
        }

        $expectedType = match ($transactionType) {
            'expense' => 'expense',
            'income' => 'income',
            default => null,
        };

        if ($expectedType === null) {
            throw ValidationException::withMessages([
                'splits' => 'Hanya transaksi pengeluaran atau pemasukan yang dapat dipisahkan ke beberapa alokasi.',
            ]);
        }

        $prepared = [];
        $allocatedSum = 0.0;

        foreach ($splits as $index => $split) {
            $rowNum = $index + 1;
            $catId = ! empty($split['category_id']) ? (int) $split['category_id'] : null;

            if (! $catId) {
                throw ValidationException::withMessages([
                    "splits.{$index}.category_id" => "Kategori pada baris alokasi #{$rowNum} wajib dipilih.",
                ]);
            }

            $category = Category::where('space_id', $space->id)
                ->where('id', $catId)
                ->where('type', $expectedType)
                ->active()
                ->first();

            if (! $category) {
                throw ValidationException::withMessages([
                    "splits.{$index}.category_id" => "Kategori pada baris alokasi #{$rowNum} tidak valid atau bukan milik ruang aktif.",
                ]);
            }

            $amount = round((float) ($split['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    "splits.{$index}.amount" => "Nominal pada baris alokasi #{$rowNum} harus lebih dari 0.",
                ]);
            }

            $memberId = ! empty($split['member_id']) ? (int) $split['member_id'] : null;
            if ($memberId) {
                $memberExists = Member::where('space_id', $space->id)->where('id', $memberId)->exists();
                if (! $memberExists) {
                    throw ValidationException::withMessages([
                        "splits.{$index}.member_id" => "Pihak/Member pada baris alokasi #{$rowNum} tidak valid.",
                    ]);
                }
            }

            $allocatedSum += $amount;
            $prepared[] = [
                'category_id' => $category->id,
                'member_id' => $memberId,
                'amount' => $amount,
                'notes' => ! empty($split['notes']) ? trim((string) $split['notes']) : null,
            ];
        }

        $allocatedSum = round($allocatedSum, 2);
        $totalAmount = round($totalAmount, 2);
        $diff = round(abs($allocatedSum - $totalAmount), 2);

        if ($diff >= 0.01) {
            $formattedAllocated = 'Rp '.number_format($allocatedSum, 0, ',', '.');
            $formattedTotal = 'Rp '.number_format($totalAmount, 0, ',', '.');
            $formattedDiff = 'Rp '.number_format($diff, 0, ',', '.');

            $statusText = $allocatedSum > $totalAmount ? 'Kelebihan alokasi' : 'Kekurangan alokasi';

            throw ValidationException::withMessages([
                'splits' => "Total alokasi pemisahan ({$formattedAllocated}) harus tepat sama dengan total nominal transaksi ({$formattedTotal}). {$statusText}: {$formattedDiff}.",
            ]);
        }

        return $prepared;
    }

    /**
     * Pisahkan sumber rekening pembayaran transaksi ke beberapa rekening (Split Payment).
     *
     * @param  array<int, array{account_id: int|string, amount: float|int|string}>  $payments
     *
     * @throws ValidationException
     */
    public function splitPayment(FinancialTransaction $transaction, User $actor, array $payments): FinancialTransaction
    {
        if ($transaction->isVoid()) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi yang telah dibatalkan (void) tidak dapat diubah rekening pembayarannya.',
            ]);
        }

        if (! in_array($transaction->type, ['expense', 'income'], true)) {
            throw ValidationException::withMessages([
                'transaction' => 'Hanya transaksi pengeluaran atau pemasukan yang dapat menggunakan split payment.',
            ]);
        }

        $space = $transaction->space;
        $totalAmount = (float) $transaction->totalAmount();

        $preparedPayments = $this->validateAndPreparePayments($space, $totalAmount, $payments);

        return DB::transaction(function () use ($transaction, $actor, $preparedPayments, $space, $totalAmount) {
            $lockedTransaction = FinancialTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            $beforeSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            $lockedTransaction->entries()->delete();

            $isExpense = $lockedTransaction->isExpense();
            foreach ($preparedPayments as $p) {
                $lockedTransaction->entries()->create([
                    'account_id' => $p['account']->id,
                    'amount_signed' => $isExpense ? -$p['amount'] : $p['amount'],
                ]);
            }

            $lockedTransaction->update([
                'is_split_payment' => true,
                'updated_by' => $actor->id,
                'version' => $lockedTransaction->version + 1,
            ]);

            $afterSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            $accountNames = collect($preparedPayments)->map(fn ($p) => $p['account']->name)->implode(', ');

            TransactionRevision::create([
                'transaction_id' => $lockedTransaction->id,
                'actor_id' => $actor->id,
                'before_data' => $beforeSnapshot,
                'after_data' => $afterSnapshot,
                'reason' => 'Pemisahan sumber rekening pembayaran (split payment) ke '.count($preparedPayments)." rekening: {$accountNames}",
                'created_at' => now(),
            ]);

            $this->activityLog->log(
                module: 'transaction',
                action: 'payment_split_created',
                description: "Membagi sumber pembayaran transaksi #{$lockedTransaction->id} '{$lockedTransaction->description}' ke ".count($preparedPayments)." rekening ({$accountNames})",
                space: $space,
                actor: $actor,
                subject: $lockedTransaction,
                subjectLabel: "#{$lockedTransaction->id} {$lockedTransaction->description}",
                properties: [
                    'payments_count' => count($preparedPayments),
                    'total_amount' => $totalAmount,
                ]
            );

            return $lockedTransaction->fresh(['entries.account', 'category', 'member', 'splits.category', 'splits.member']);
        });
    }

    /**
     * Batalkan split payment, kembalikan pembayaran ke satu rekening tunggal.
     *
     * @throws ValidationException
     */
    public function unsplitPayment(FinancialTransaction $transaction, User $actor, int $targetAccountId): FinancialTransaction
    {
        if ($transaction->isVoid()) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi yang telah dibatalkan (void) tidak dapat diubah.',
            ]);
        }

        if (! in_array($transaction->type, ['expense', 'income'], true)) {
            throw ValidationException::withMessages([
                'transaction' => 'Hanya transaksi pengeluaran atau pemasukan yang dapat diubah rekening pembayarannya.',
            ]);
        }

        $space = $transaction->space;

        $targetAccount = Account::where('space_id', $space->id)
            ->where('id', $targetAccountId)
            ->lockForUpdate()
            ->first();

        if (! $targetAccount) {
            throw ValidationException::withMessages([
                'target_account_id' => 'Rekening tujuan tidak valid atau bukan milik ruang aktif.',
            ]);
        }

        if ($targetAccount->isArchived()) {
            throw ValidationException::withMessages([
                'target_account_id' => "Rekening '{$targetAccount->name}' telah diarsipkan dan tidak dapat digunakan.",
            ]);
        }

        return DB::transaction(function () use ($transaction, $actor, $space, $targetAccount) {
            $lockedTransaction = FinancialTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            $beforeSnapshot = $this->buildRevisionSnapshot($lockedTransaction);
            $totalAmount = (float) $lockedTransaction->totalAmount();

            $lockedTransaction->entries()->delete();

            $isExpense = $lockedTransaction->isExpense();
            $lockedTransaction->entries()->create([
                'account_id' => $targetAccount->id,
                'amount_signed' => $isExpense ? -$totalAmount : $totalAmount,
            ]);

            $lockedTransaction->update([
                'is_split_payment' => false,
                'updated_by' => $actor->id,
                'version' => $lockedTransaction->version + 1,
            ]);

            $afterSnapshot = $this->buildRevisionSnapshot($lockedTransaction);

            TransactionRevision::create([
                'transaction_id' => $lockedTransaction->id,
                'actor_id' => $actor->id,
                'before_data' => $beforeSnapshot,
                'after_data' => $afterSnapshot,
                'reason' => "Pengembalian split payment ke rekening tunggal: {$targetAccount->name}",
                'created_at' => now(),
            ]);

            $this->activityLog->log(
                module: 'transaction',
                action: 'payment_split_removed',
                description: "Mengembalikan sumber rekening transaksi #{$lockedTransaction->id} '{$lockedTransaction->description}' ke rekening tunggal {$targetAccount->name}",
                space: $space,
                actor: $actor,
                subject: $lockedTransaction,
                subjectLabel: "#{$lockedTransaction->id} {$lockedTransaction->description}",
                properties: [
                    'target_account' => $targetAccount->name,
                    'total_amount' => $totalAmount,
                ]
            );

            return $lockedTransaction->fresh(['entries.account', 'category', 'member', 'splits.category', 'splits.member']);
        });
    }

    /**
     * Validasi dan siapkan baris alokasi rekening pembayaran transaksi (Split Payment).
     *
     * @param  array<int, array{account_id?: int|string|null, amount?: float|int|string|null}>  $payments
     * @return array<int, array{account: Account, amount: float}>
     *
     * @throws ValidationException
     */
    private function validateAndPreparePayments(Space $space, float $totalAmount, array $payments): array
    {
        if (count($payments) < 2) {
            throw ValidationException::withMessages([
                'payments' => 'Split payment (pembayaran multi-rekening) membutuhkan minimal 2 rekening pembayaran.',
            ]);
        }

        $prepared = [];
        $allocatedSum = 0.0;
        $seenAccounts = [];

        foreach ($payments as $index => $payment) {
            $rowNum = $index + 1;
            $accId = ! empty($payment['account_id']) ? (int) $payment['account_id'] : null;

            if (! $accId) {
                throw ValidationException::withMessages([
                    "payments.{$index}.account_id" => "Rekening pada baris pembayaran #{$rowNum} wajib dipilih.",
                ]);
            }

            if (in_array($accId, $seenAccounts, true)) {
                throw ValidationException::withMessages([
                    "payments.{$index}.account_id" => "Rekening pada baris pembayaran #{$rowNum} dipilih lebih dari satu kali. Gabungkan nominalnya ke satu baris.",
                ]);
            }
            $seenAccounts[] = $accId;

            $account = Account::where('space_id', $space->id)
                ->where('id', $accId)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw ValidationException::withMessages([
                    "payments.{$index}.account_id" => "Rekening pada baris pembayaran #{$rowNum} tidak valid atau bukan milik ruang aktif.",
                ]);
            }

            if ($account->isArchived()) {
                throw ValidationException::withMessages([
                    "payments.{$index}.account_id" => "Rekening '{$account->name}' telah diarsipkan dan tidak dapat digunakan untuk pembayaran.",
                ]);
            }

            $amount = round((float) ($payment['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    "payments.{$index}.amount" => "Nominal pembayaran pada baris #{$rowNum} harus lebih dari 0.",
                ]);
            }

            $allocatedSum += $amount;
            $prepared[] = [
                'account' => $account,
                'amount' => $amount,
            ];
        }

        $allocatedSum = round($allocatedSum, 2);
        $totalAmount = round($totalAmount, 2);
        $diff = round(abs($allocatedSum - $totalAmount), 2);

        if ($diff >= 0.01) {
            $formattedAllocated = 'Rp '.number_format($allocatedSum, 0, ',', '.');
            $formattedTotal = 'Rp '.number_format($totalAmount, 0, ',', '.');
            $formattedDiff = 'Rp '.number_format($diff, 0, ',', '.');

            $statusText = $allocatedSum > $totalAmount ? 'Kelebihan alokasi' : 'Kekurangan alokasi';

            throw ValidationException::withMessages([
                'payments' => "Total alokasi rekening pembayaran ({$formattedAllocated}) harus tepat sama dengan total nominal transaksi ({$formattedTotal}). {$statusText}: {$formattedDiff}.",
            ]);
        }

        return $prepared;
    }
}
