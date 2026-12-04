<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivableService
{
    public function __construct(
        protected TransactionService $transactionService,
        protected ActivityLogService $activityLog
    ) {}

    /**
     * Catat piutang baru (pemberian pinjaman atau talangan split bill).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function createReceivable(Space $space, User $actor, array $data): Receivable
    {
        $requestKey = ! empty($data['request_key']) ? (string) $data['request_key'] : null;
        if ($requestKey) {
            $existing = Receivable::where('space_id', $space->id)
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($space, $actor, $data, $requestKey): Receivable {
                $principalAmount = round((float) ($data['principal_amount'] ?? 0), 2);
                if ($principalAmount <= 0) {
                    throw ValidationException::withMessages([
                        'principal_amount' => 'Nominal yang dipinjamkan harus lebih dari 0.',
                    ]);
                }

                $personalExpenseAmount = round((float) ($data['personal_expense_amount'] ?? 0), 2);
                if ($personalExpenseAmount < 0) {
                    throw ValidationException::withMessages([
                        'personal_expense_amount' => 'Porsi beban pribadi tidak boleh negatif.',
                    ]);
                }

                $deductFromAccount = array_key_exists('deduct_from_account', $data)
                    ? (bool) $data['deduct_from_account']
                    : true;

                if ($personalExpenseAmount > 0 && ! $deductFromAccount) {
                    throw ValidationException::withMessages([
                        'deduct_from_account' => 'Talangan dengan porsi beban pribadi wajib memotong rekening sumber dana.',
                    ]);
                }

                $member = null;
                if (! empty($data['member_id'])) {
                    $member = Member::where('space_id', $space->id)
                        ->where('id', (int) $data['member_id'])
                        ->active()
                        ->first();

                    if (! $member) {
                        throw ValidationException::withMessages([
                            'member_id' => 'Member yang dipilih tidak valid atau telah diarsipkan.',
                        ]);
                    }
                }

                $borrowerName = trim((string) ($data['borrower_name'] ?? ''));
                if ($borrowerName === '' && $member) {
                    $borrowerName = $member->name;
                }
                if ($borrowerName === '') {
                    throw ValidationException::withMessages([
                        'borrower_name' => 'Nama peminjam wajib diisi.',
                    ]);
                }

                $title = trim((string) ($data['title'] ?? ''));
                if ($title === '') {
                    throw ValidationException::withMessages([
                        'title' => 'Keperluan atau judul piutang wajib diisi.',
                    ]);
                }

                $lentDate = (string) $data['lent_date'];
                $lentTime = ! empty($data['lent_time']) ? (string) $data['lent_time'] : now()->format('H:i:s');
                $dueDate = ! empty($data['due_date']) ? (string) $data['due_date'] : null;

                $sourceAccount = null;
                $disbursementTx = null;
                $personalExpenseTx = null;

                if ($deductFromAccount) {
                    $sourceAccount = Account::where('space_id', $space->id)
                        ->where('id', (int) ($data['source_account_id'] ?? 0))
                        ->lockForUpdate()
                        ->first();

                    if (! $sourceAccount || $sourceAccount->isArchived()) {
                        throw ValidationException::withMessages([
                            'source_account_id' => 'Rekening sumber dana tidak valid atau telah diarsipkan.',
                        ]);
                    }

                    if (! in_array($sourceAccount->type, ['bank', 'e-wallet', 'cash', 'investment', 'credit_card', 'paylater'], true)) {
                        throw ValidationException::withMessages([
                            'source_account_id' => 'Rekening sumber dana tidak mendukung pengeluaran pinjaman.',
                        ]);
                    }

                    $disbursementTx = FinancialTransaction::create([
                        'space_id' => $space->id,
                        'type' => 'receivable_disbursement',
                        'transaction_date' => $lentDate,
                        'transaction_time' => $lentTime,
                        'description' => "Piutang: {$title} ({$borrowerName})",
                        'notes' => $data['notes'] ?? null,
                        'category_id' => null,
                        'member_id' => $member?->id,
                        'status' => 'posted',
                        'created_by' => $actor->id,
                        'version' => 1,
                    ]);

                    $disbursementTx->entries()->create([
                        'account_id' => $sourceAccount->id,
                        'amount_signed' => -$principalAmount,
                    ]);

                    if ($personalExpenseAmount > 0) {
                        $expenseCategory = Category::where('space_id', $space->id)
                            ->where('id', (int) ($data['expense_category_id'] ?? 0))
                            ->expense()
                            ->active()
                            ->first();

                        if (! $expenseCategory) {
                            throw ValidationException::withMessages([
                                'expense_category_id' => 'Kategori pengeluaran untuk porsi pribadi tidak valid.',
                            ]);
                        }

                        $personalExpenseTx = $this->transactionService->recordExpense($space, $actor, [
                            'account_id' => $sourceAccount->id,
                            'category_id' => $expenseCategory->id,
                            'amount' => $personalExpenseAmount,
                            'transaction_date' => $lentDate,
                            'transaction_time' => $lentTime,
                            'description' => "Porsi Pribadi (Talangan): {$title}",
                            'notes' => "Bagian pribadi bersama piutang {$borrowerName}",
                            'member_id' => $member?->id,
                            'skip_activity_log' => true,
                        ]);
                    }
                } elseif (! empty($data['source_account_id'])) {
                    $sourceAccount = Account::where('space_id', $space->id)
                        ->where('id', (int) $data['source_account_id'])
                        ->first();
                }

                $receivable = Receivable::create([
                    'space_id' => $space->id,
                    'member_id' => $member?->id,
                    'borrower_name' => $borrowerName,
                    'borrower_contact' => ! empty($data['borrower_contact']) ? trim((string) $data['borrower_contact']) : null,
                    'title' => $title,
                    'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
                    'principal_amount' => $principalAmount,
                    'paid_amount' => 0,
                    'written_off_amount' => 0,
                    'source_account_id' => $sourceAccount?->id,
                    'disbursement_transaction_id' => $disbursementTx?->id,
                    'personal_expense_transaction_id' => $personalExpenseTx?->id,
                    'personal_expense_amount' => $personalExpenseAmount,
                    'lent_date' => $lentDate,
                    'due_date' => $dueDate,
                    'status' => 'unpaid',
                    'request_key' => $requestKey,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                $accountSuffix = $disbursementTx && $sourceAccount
                    ? " dari {$sourceAccount->name}"
                    : ' (catatan historis tanpa potong saldo)';

                $this->activityLog->log(
                    module: 'receivable',
                    action: 'created',
                    description: "Mencatat piutang '{$receivable->title}' kepada {$receivable->borrower_name} sebesar ".$this->activityLog->formatCurrency($principalAmount).$accountSuffix,
                    space: $space,
                    actor: $actor,
                    subject: $receivable,
                    subjectLabel: "{$receivable->borrower_name} - {$receivable->title}",
                    properties: array_filter([
                        'borrower_name' => $receivable->borrower_name,
                        'principal_amount' => $principalAmount,
                        'personal_expense_amount' => $personalExpenseAmount > 0 ? $personalExpenseAmount : null,
                        'source_account' => $sourceAccount?->name,
                        'deducted_from_account' => $disbursementTx !== null,
                        'lent_date' => $lentDate,
                        'due_date' => $dueDate,
                    ], fn (mixed $v): bool => $v !== null),
                );

                return $receivable;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($requestKey) {
                $existing = Receivable::where('space_id', $space->id)
                    ->where('request_key', $requestKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    /**
     * Perbarui detail piutang (tanpa mengubah mutasi kas yang sudah tercatat).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateReceivable(Receivable $receivable, User $actor, array $data): Receivable
    {
        return DB::transaction(function () use ($receivable, $actor, $data): Receivable {
            $locked = Receivable::where('id', $receivable->id)->lockForUpdate()->firstOrFail();

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages([
                    'status' => 'Piutang yang sudah dibatalkan tidak dapat diperbarui.',
                ]);
            }

            $space = $locked->space;

            $member = null;
            if (! empty($data['member_id'])) {
                $member = Member::where('space_id', $space->id)
                    ->where('id', (int) $data['member_id'])
                    ->active()
                    ->first();

                if (! $member) {
                    throw ValidationException::withMessages([
                        'member_id' => 'Member yang dipilih tidak valid atau telah diarsipkan.',
                    ]);
                }
            }

            $borrowerName = trim((string) ($data['borrower_name'] ?? ''));
            if ($borrowerName === '' && $member) {
                $borrowerName = $member->name;
            }
            if ($borrowerName === '') {
                throw ValidationException::withMessages([
                    'borrower_name' => 'Nama peminjam wajib diisi.',
                ]);
            }

            $before = [
                'borrower_name' => $locked->borrower_name,
                'title' => $locked->title,
                'principal_amount' => (float) $locked->principal_amount,
                'due_date' => $locked->due_date?->toDateString(),
            ];

            $newPrincipal = (float) $locked->principal_amount;
            if ($locked->disbursement_transaction_id === null && isset($data['principal_amount'])) {
                $candidatePrincipal = round((float) $data['principal_amount'], 2);
                $settled = $locked->settledPrincipalAmount();
                if ($candidatePrincipal < $settled) {
                    throw ValidationException::withMessages([
                        'principal_amount' => 'Nominal pokok tidak boleh lebih kecil dari total yang sudah dilunasi atau dihapusbukukan (Rp '.number_format($settled, 0, ',', '.').').',
                    ]);
                }
                $newPrincipal = $candidatePrincipal;
            }

            $locked->update([
                'member_id' => $member?->id,
                'borrower_name' => $borrowerName,
                'borrower_contact' => ! empty($data['borrower_contact']) ? trim((string) $data['borrower_contact']) : null,
                'title' => trim((string) $data['title']),
                'principal_amount' => $newPrincipal,
                'lent_date' => $locked->disbursement_transaction_id === null ? ($data['lent_date'] ?? $locked->lent_date) : $locked->lent_date,
                'due_date' => ! empty($data['due_date']) ? (string) $data['due_date'] : null,
                'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
                'updated_by' => $actor->id,
            ]);

            $locked->recalculateTotals();

            $after = [
                'borrower_name' => $locked->borrower_name,
                'title' => $locked->title,
                'principal_amount' => (float) $locked->principal_amount,
                'due_date' => $locked->due_date?->toDateString(),
            ];

            $diff = $this->activityLog->buildDiff($before, $after, [
                'borrower_name' => 'Peminjam',
                'title' => 'Keperluan',
                'principal_amount' => 'Nominal Pokok',
                'due_date' => 'Jatuh Tempo',
            ]);

            $this->activityLog->log(
                module: 'receivable',
                action: 'updated',
                description: "Memperbarui piutang '{$locked->title}' ({$locked->borrower_name})",
                space: $space,
                actor: $actor,
                subject: $locked,
                subjectLabel: "{$locked->borrower_name} - {$locked->title}",
                properties: $diff,
            );

            return $locked->fresh();
        });
    }

    /**
     * Catat pengembalian piutang (penuh atau sebagian) ke rekening tujuan mana saja yang aktif.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function recordRepayment(Receivable $receivable, User $actor, array $data): ReceivablePayment
    {
        $requestKey = ! empty($data['request_key']) ? (string) $data['request_key'] : null;
        if ($requestKey) {
            $existing = ReceivablePayment::where('space_id', $receivable->space_id)
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($receivable, $actor, $data, $requestKey): ReceivablePayment {
                $lockedReceivable = Receivable::where('id', $receivable->id)->lockForUpdate()->firstOrFail();

                if (! $lockedReceivable->canReceivePayment()) {
                    throw ValidationException::withMessages([
                        'receivable' => 'Piutang ini sudah lunas, dihapusbukukan, atau dibatalkan.',
                    ]);
                }

                $space = $lockedReceivable->space;
                $remaining = $lockedReceivable->remainingAmount();

                $principalAmount = round((float) ($data['principal_amount'] ?? 0), 2);
                if ($principalAmount <= 0) {
                    throw ValidationException::withMessages([
                        'principal_amount' => 'Nominal pokok pengembalian harus lebih dari 0.',
                    ]);
                }

                if ($principalAmount > ($remaining + 0.005)) {
                    throw ValidationException::withMessages([
                        'principal_amount' => 'Nominal pokok melebihi sisa piutang (Rp '.number_format($remaining, 0, ',', '.').'). Bila ada kelebihan/bunga, masukkan di kolom Kelebihan/Bunga.',
                    ]);
                }

                $principalAmount = min($principalAmount, $remaining);
                $interestAmount = round((float) ($data['interest_amount'] ?? 0), 2);
                if ($interestAmount < 0) {
                    throw ValidationException::withMessages([
                        'interest_amount' => 'Nominal kelebihan atau bunga tidak boleh negatif.',
                    ]);
                }

                $destinationAccount = Account::where('space_id', $space->id)
                    ->where('id', (int) ($data['destination_account_id'] ?? 0))
                    ->lockForUpdate()
                    ->first();

                if (! $destinationAccount || $destinationAccount->isArchived()) {
                    throw ValidationException::withMessages([
                        'destination_account_id' => 'Rekening tujuan tidak valid atau telah diarsipkan.',
                    ]);
                }

                if (! in_array($destinationAccount->type, ['bank', 'e-wallet', 'cash', 'investment'], true)) {
                    throw ValidationException::withMessages([
                        'destination_account_id' => 'Rekening tujuan dana masuk harus berupa Bank, E-Wallet, Kas Tunai, atau Investasi.',
                    ]);
                }

                $paymentDate = (string) $data['payment_date'];
                $paymentTime = ! empty($data['payment_time']) ? (string) $data['payment_time'] : now()->format('H:i:s');
                $notes = ! empty($data['notes']) ? trim((string) $data['notes']) : null;

                $repaymentTx = FinancialTransaction::create([
                    'space_id' => $space->id,
                    'type' => 'receivable_repayment',
                    'transaction_date' => $paymentDate,
                    'transaction_time' => $paymentTime,
                    'description' => "Pelunasan Piutang: {$lockedReceivable->title} ({$lockedReceivable->borrower_name})",
                    'notes' => $notes,
                    'category_id' => null,
                    'member_id' => $lockedReceivable->member_id,
                    'status' => 'posted',
                    'created_by' => $actor->id,
                    'version' => 1,
                ]);

                $repaymentTx->entries()->create([
                    'account_id' => $destinationAccount->id,
                    'amount_signed' => $principalAmount,
                ]);

                $interestTx = null;
                if ($interestAmount > 0) {
                    $incomeCategory = $this->resolveInterestIncomeCategory(
                        $space,
                        ! empty($data['interest_category_id']) ? (int) $data['interest_category_id'] : null
                    );

                    $interestTx = $this->transactionService->recordIncome($space, $actor, [
                        'account_id' => $destinationAccount->id,
                        'category_id' => $incomeCategory->id,
                        'amount' => $interestAmount,
                        'transaction_date' => $paymentDate,
                        'transaction_time' => $paymentTime,
                        'description' => "Kelebihan/Bunga Piutang: {$lockedReceivable->title} ({$lockedReceivable->borrower_name})",
                        'notes' => $notes,
                        'member_id' => $lockedReceivable->member_id,
                        'skip_activity_log' => true,
                    ]);
                }

                $totalReceived = round($principalAmount + $interestAmount, 2);

                $payment = ReceivablePayment::create([
                    'space_id' => $space->id,
                    'receivable_id' => $lockedReceivable->id,
                    'type' => 'repayment',
                    'destination_account_id' => $destinationAccount->id,
                    'transaction_id' => $repaymentTx->id,
                    'interest_transaction_id' => $interestTx?->id,
                    'principal_amount' => $principalAmount,
                    'interest_amount' => $interestAmount,
                    'total_received' => $totalReceived,
                    'payment_date' => $paymentDate,
                    'status' => 'posted',
                    'notes' => $notes,
                    'request_key' => $requestKey,
                    'created_by' => $actor->id,
                ]);

                $lockedReceivable->recalculateTotals();

                $interestSuffix = $interestAmount > 0
                    ? ' (+ kelebihan '.$this->activityLog->formatCurrency($interestAmount).')'
                    : '';

                $this->activityLog->log(
                    module: 'receivable',
                    action: 'repaid',
                    description: "Menerima pengembalian piutang '{$lockedReceivable->title}' dari {$lockedReceivable->borrower_name} sebesar ".$this->activityLog->formatCurrency($principalAmount)." ke {$destinationAccount->name}{$interestSuffix}",
                    space: $space,
                    actor: $actor,
                    subject: $lockedReceivable,
                    subjectLabel: "{$lockedReceivable->borrower_name} - {$lockedReceivable->title}",
                    properties: array_filter([
                        'payment_id' => $payment->id,
                        'principal_amount' => $principalAmount,
                        'interest_amount' => $interestAmount > 0 ? $interestAmount : null,
                        'total_received' => $totalReceived,
                        'destination_account' => $destinationAccount->name,
                        'remaining_after' => $lockedReceivable->remainingAmount(),
                        'payment_date' => $paymentDate,
                    ], fn (mixed $v): bool => $v !== null),
                );

                return $payment;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($requestKey) {
                $existing = ReceivablePayment::where('space_id', $receivable->space_id)
                    ->where('request_key', $requestKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    /**
     * Hapus buku / ikhlaskan sebagian atau seluruh sisa piutang tanpa memotong rekening lagi.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function writeOffReceivable(Receivable $receivable, User $actor, array $data): ReceivablePayment
    {
        $requestKey = ! empty($data['request_key']) ? (string) $data['request_key'] : null;
        if ($requestKey) {
            $existing = ReceivablePayment::where('space_id', $receivable->space_id)
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($receivable, $actor, $data, $requestKey): ReceivablePayment {
                $lockedReceivable = Receivable::where('id', $receivable->id)->lockForUpdate()->firstOrFail();

                if (! $lockedReceivable->canReceivePayment()) {
                    throw ValidationException::withMessages([
                        'receivable' => 'Piutang ini tidak memiliki sisa aktif untuk dihapusbukukan.',
                    ]);
                }

                $remaining = $lockedReceivable->remainingAmount();
                $amount = round((float) ($data['amount'] ?? 0), 2);
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal hapus buku harus lebih dari 0.',
                    ]);
                }

                if ($amount > ($remaining + 0.005)) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal hapus buku melebihi sisa piutang (Rp '.number_format($remaining, 0, ',', '.').').',
                    ]);
                }

                $amount = min($amount, $remaining);
                $writeOffDate = (string) $data['write_off_date'];
                $notes = ! empty($data['notes']) ? trim((string) $data['notes']) : 'Piutang diikhlaskan / tidak tertagih';

                $payment = ReceivablePayment::create([
                    'space_id' => $lockedReceivable->space_id,
                    'receivable_id' => $lockedReceivable->id,
                    'type' => 'write_off',
                    'destination_account_id' => null,
                    'transaction_id' => null,
                    'interest_transaction_id' => null,
                    'principal_amount' => $amount,
                    'interest_amount' => 0,
                    'total_received' => $amount,
                    'payment_date' => $writeOffDate,
                    'status' => 'posted',
                    'notes' => $notes,
                    'request_key' => $requestKey,
                    'created_by' => $actor->id,
                ]);

                $lockedReceivable->recalculateTotals();

                $this->activityLog->log(
                    module: 'receivable',
                    action: 'written_off',
                    description: "Menghapusbukukan piutang '{$lockedReceivable->title}' ({$lockedReceivable->borrower_name}) sebesar ".$this->activityLog->formatCurrency($amount),
                    space: $lockedReceivable->space,
                    actor: $actor,
                    subject: $lockedReceivable,
                    subjectLabel: "{$lockedReceivable->borrower_name} - {$lockedReceivable->title}",
                    properties: [
                        'payment_id' => $payment->id,
                        'amount' => $amount,
                        'remaining_after' => $lockedReceivable->remainingAmount(),
                        'write_off_date' => $writeOffDate,
                    ],
                );

                return $payment;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($requestKey) {
                $existing = ReceivablePayment::where('space_id', $receivable->space_id)
                    ->where('request_key', $requestKey)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    /**
     * Batalkan (void) satu riwayat pelunasan atau hapus buku dan pulihkan sisa piutang.
     */
    public function voidPayment(ReceivablePayment $payment, User $actor, ?string $reason = null): ReceivablePayment
    {
        return DB::transaction(function () use ($payment, $actor, $reason): ReceivablePayment {
            $lockedPayment = ReceivablePayment::where('id', $payment->id)->lockForUpdate()->firstOrFail();
            if ($lockedPayment->isVoid()) {
                return $lockedPayment;
            }

            $lockedReceivable = Receivable::where('id', $lockedPayment->receivable_id)->lockForUpdate()->firstOrFail();

            $lockedPayment->update(['status' => 'void']);

            if ($lockedPayment->transaction_id) {
                $tx = FinancialTransaction::where('id', $lockedPayment->transaction_id)->lockForUpdate()->first();
                if ($tx && $tx->isPosted()) {
                    $this->transactionService->voidTransaction($tx, $actor, $reason ?? 'Pembatalan pelunasan piutang');
                }
            }

            if ($lockedPayment->interest_transaction_id) {
                $intTx = FinancialTransaction::where('id', $lockedPayment->interest_transaction_id)->lockForUpdate()->first();
                if ($intTx && $intTx->isPosted()) {
                    $this->transactionService->voidTransaction($intTx, $actor, $reason ?? 'Pembatalan kelebihan/bunga pelunasan piutang');
                }
            }

            $lockedReceivable->recalculateTotals();

            $this->activityLog->log(
                module: 'receivable',
                action: 'payment_voided',
                description: "Membatalkan catatan {$lockedPayment->typeLabel()} pada piutang '{$lockedReceivable->title}' sebesar ".$this->activityLog->formatCurrency($lockedPayment->principal_amount),
                space: $lockedReceivable->space,
                actor: $actor,
                subject: $lockedReceivable,
                subjectLabel: "{$lockedReceivable->borrower_name} - {$lockedReceivable->title}",
                properties: array_filter([
                    'payment_id' => $lockedPayment->id,
                    'type' => $lockedPayment->type,
                    'principal_amount' => $lockedPayment->principal_amount,
                    'reason' => $reason,
                ], fn (mixed $v): bool => $v !== null),
            );

            return $lockedPayment->fresh();
        });
    }

    /**
     * Batalkan seluruh piutang (hanya jika belum memiliki pembayaran aktif) beserta transaksi pencairannya.
     *
     * @throws ValidationException
     */
    public function cancelReceivable(Receivable $receivable, User $actor, ?string $reason = null): Receivable
    {
        return DB::transaction(function () use ($receivable, $actor, $reason): Receivable {
            $lockedReceivable = Receivable::where('id', $receivable->id)->lockForUpdate()->firstOrFail();

            if ($lockedReceivable->isCancelled()) {
                return $lockedReceivable;
            }

            if (! $lockedReceivable->canBeCancelled()) {
                throw ValidationException::withMessages([
                    'receivable' => 'Piutang yang sudah memiliki pelunasan atau hapus buku aktif tidak dapat dibatalkan langsung. Batalkan riwayat pembayarannya terlebih dahulu.',
                ]);
            }

            $lockedReceivable->update([
                'status' => 'cancelled',
                'settled_at' => null,
                'updated_by' => $actor->id,
            ]);

            if ($lockedReceivable->disbursement_transaction_id) {
                $tx = FinancialTransaction::where('id', $lockedReceivable->disbursement_transaction_id)->lockForUpdate()->first();
                if ($tx && $tx->isPosted()) {
                    $this->transactionService->voidTransaction($tx, $actor, $reason ?? "Pembatalan piutang '{$lockedReceivable->title}'");
                }
            }

            if ($lockedReceivable->personal_expense_transaction_id) {
                $expTx = FinancialTransaction::where('id', $lockedReceivable->personal_expense_transaction_id)->lockForUpdate()->first();
                if ($expTx && $expTx->isPosted()) {
                    $this->transactionService->voidTransaction($expTx, $actor, $reason ?? "Pembatalan porsi pribadi talangan '{$lockedReceivable->title}'");
                }
            }

            $this->activityLog->log(
                module: 'receivable',
                action: 'cancelled',
                description: "Membatalkan piutang '{$lockedReceivable->title}' ({$lockedReceivable->borrower_name}) sebesar ".$this->activityLog->formatCurrency($lockedReceivable->principal_amount),
                space: $lockedReceivable->space,
                actor: $actor,
                subject: $lockedReceivable,
                subjectLabel: "{$lockedReceivable->borrower_name} - {$lockedReceivable->title}",
                properties: array_filter([
                    'principal_amount' => $lockedReceivable->principal_amount,
                    'reason' => $reason,
                ], fn (mixed $v): bool => $v !== null),
            );

            return $lockedReceivable->fresh();
        });
    }

    /**
     * Hapus permanen piutang yang sudah berstatus dibatalkan.
     *
     * @throws ValidationException
     */
    public function deleteReceivable(Receivable $receivable, User $actor): void
    {
        DB::transaction(function () use ($receivable, $actor): void {
            $lockedReceivable = Receivable::where('id', $receivable->id)->lockForUpdate()->firstOrFail();

            if (! $lockedReceivable->isCancelled()) {
                throw ValidationException::withMessages([
                    'receivable' => 'Hanya piutang berstatus dibatalkan yang dapat dihapus permanen.',
                ]);
            }

            $space = $lockedReceivable->space;
            $label = "{$lockedReceivable->borrower_name} - {$lockedReceivable->title}";
            $amount = $lockedReceivable->principal_amount;

            $this->activityLog->log(
                module: 'receivable',
                action: 'deleted',
                description: "Menghapus permanen piutang '{$lockedReceivable->title}' ({$lockedReceivable->borrower_name})",
                space: $space,
                actor: $actor,
                subject: $lockedReceivable,
                subjectLabel: $label,
                properties: [
                    'principal_amount' => $amount,
                ],
            );

            $lockedReceivable->payments()->delete();
            $lockedReceivable->delete();
        });
    }

    private function resolveInterestIncomeCategory(Space $space, ?int $requestedCategoryId): Category
    {
        if ($requestedCategoryId) {
            $cat = Category::where('space_id', $space->id)
                ->where('id', $requestedCategoryId)
                ->income()
                ->active()
                ->first();

            if (! $cat) {
                throw ValidationException::withMessages([
                    'interest_category_id' => 'Kategori pemasukan untuk kelebihan/bunga tidak valid atau telah diarsipkan.',
                ]);
            }

            return $cat;
        }

        $fallback = Category::where('space_id', $space->id)
            ->income()
            ->active()
            ->where(function ($q): void {
                $q->where('name', 'like', '%Lainnya%')
                    ->orWhere('name', 'like', '%Investasi%')
                    ->orWhere('name', 'like', '%Bonus%');
            })
            ->first();

        if (! $fallback) {
            $fallback = Category::where('space_id', $space->id)
                ->income()
                ->active()
                ->first();
        }

        if (! $fallback) {
            $fallback = $space->categories()->firstOrCreate(
                ['name' => 'Lainnya', 'type' => 'income'],
                ['name' => 'Lainnya', 'type' => 'income']
            );
        }

        return $fallback;
    }
}
