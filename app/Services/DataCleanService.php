<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountOpeningBalanceLog;
use App\Models\ActivityLog;
use App\Models\Budget;
use App\Models\Category;
use App\Models\CreditAccount;
use App\Models\CreditDebitNote;
use App\Models\CreditFacility;
use App\Models\CreditPayment;
use App\Models\FinancialSimulation;
use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Member;
use App\Models\PlannedIncome;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use App\Models\RecurringOccurrence;
use App\Models\RecurringSchedule;
use App\Models\Reminder;
use App\Models\ReminderLog;
use App\Models\ShortPlan;
use App\Models\ShortPlanItem;
use App\Models\Space;
use App\Models\TransactionAnomalyResolution;
use App\Models\TransactionEntry;
use App\Models\TransactionRevision;
use App\Models\TransactionRule;
use App\Models\TransactionSplit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DataCleanService
{
    public function cleanSpace(Space $space, array $options): array
    {
        $isAll = ! empty($options['all']);
        $cleanTransactions = $isAll || ! empty($options['transactions']);
        $cleanBudgets = $isAll || ! empty($options['budgets']);
        $cleanRecurring = $isAll || ! empty($options['recurring']);
        $cleanMembers = $isAll || ! empty($options['members']);
        $cleanAccounts = $isAll || ! empty($options['accounts']);
        $cleanCredit = $isAll || ! empty($options['credit']);
        $cleanGoals = $isAll || ! empty($options['goals']);
        $cleanShortPlans = $isAll || ! empty($options['short_plans']);
        $cleanPlannedIncomes = $isAll || ! empty($options['planned_incomes']);
        $cleanReceivables = $isAll || ! empty($options['receivables']);
        $cleanSimulations = $isAll || ! empty($options['simulations']);
        $cleanTransactionRules = $isAll || ! empty($options['transaction_rules']);
        $cleanReminders = $isAll || ! empty($options['reminders']);
        $cleanActivityLogs = $isAll || ! empty($options['activity_logs']);
        $resetAccountBalances = ! empty($options['reset_account_balances']);
        $resetCategories = $isAll || ! empty($options['reset_categories']);

        if (
            ! $cleanTransactions
            && ! $cleanBudgets
            && ! $cleanRecurring
            && ! $cleanMembers
            && ! $cleanAccounts
            && ! $cleanCredit
            && ! $cleanGoals
            && ! $cleanShortPlans
            && ! $cleanPlannedIncomes
            && ! $cleanReceivables
            && ! $cleanSimulations
            && ! $cleanTransactionRules
            && ! $cleanReminders
            && ! $cleanActivityLogs
            && ! $resetAccountBalances
            && ! $resetCategories
        ) {
            throw ValidationException::withMessages([
                'modules' => 'Pilih minimal satu modul yang ingin dibersihkan.',
            ]);
        }

        if ($cleanAccounts && ! $cleanTransactions) {
            $hasTx = FinancialTransaction::where('space_id', $space->id)->exists();
            if ($hasTx) {
                throw ValidationException::withMessages([
                    'accounts' => 'Rekening tidak dapat dihapus jika transaksi masih ada. Harap centang juga opsi Transaksi.',
                ]);
            }
        }

        if ($cleanAccounts && ! $cleanCredit) {
            $hasCredit = CreditAccount::where('space_id', $space->id)->exists();
            if ($hasCredit) {
                throw ValidationException::withMessages([
                    'accounts' => 'Rekening tidak dapat dihapus jika data kredit dan cicilan masih ada. Harap centang juga opsi Kredit & Cicilan.',
                ]);
            }
        }

        if ($cleanCredit && ! $cleanTransactions) {
            $creditAccountLedgerIds = CreditAccount::where('space_id', $space->id)->pluck('account_id');
            $hasCreditTx = $creditAccountLedgerIds->isNotEmpty()
                && TransactionEntry::whereIn('account_id', $creditAccountLedgerIds)->exists();
            $hasCreditPayments = CreditPayment::where('space_id', $space->id)->exists();

            if ($hasCreditTx || $hasCreditPayments) {
                throw ValidationException::withMessages([
                    'credit' => 'Kredit dan cicilan tidak dapat dihapus jika transaksi kredit masih ada. Harap centang juga opsi Transaksi.',
                ]);
            }
        }

        if ($resetCategories && ! $cleanTransactions) {
            $hasTx = FinancialTransaction::where('space_id', $space->id)->exists();
            if ($hasTx) {
                throw ValidationException::withMessages([
                    'categories' => 'Kategori tidak dapat direset jika transaksi masih ada. Harap centang juga opsi Transaksi.',
                ]);
            }
        }

        if ($resetCategories && ! $cleanCredit) {
            $hasPlans = InstallmentPlan::where('space_id', $space->id)->exists();
            if ($hasPlans) {
                throw ValidationException::withMessages([
                    'categories' => 'Kategori tidak dapat direset jika data cicilan masih ada. Harap centang juga opsi Kredit & Cicilan.',
                ]);
            }
        }

        $summary = [];

        DB::transaction(function () use (
            $space,
            $cleanTransactions,
            $cleanBudgets,
            $cleanRecurring,
            $cleanMembers,
            $cleanAccounts,
            $cleanCredit,
            $cleanGoals,
            $cleanShortPlans,
            $cleanPlannedIncomes,
            $cleanReceivables,
            $cleanSimulations,
            $cleanTransactionRules,
            $cleanReminders,
            $cleanActivityLogs,
            $resetAccountBalances,
            $resetCategories,
            &$summary
        ) {
            if ($cleanTransactions) {
                $txIds = FinancialTransaction::where('space_id', $space->id)->pluck('id');

                if ($txIds->isNotEmpty()) {
                    TransactionRevision::whereIn('transaction_id', $txIds)->delete();
                    TransactionEntry::whereIn('transaction_id', $txIds)->delete();
                    TransactionSplit::whereIn('transaction_id', $txIds)->delete();

                    CreditPayment::where('space_id', $space->id)
                        ->whereIn('transaction_id', $txIds)
                        ->delete();

                    InstallmentPlan::where('space_id', $space->id)
                        ->whereIn('financial_transaction_id', $txIds)
                        ->update(['financial_transaction_id' => null]);

                    Installment::where('space_id', $space->id)
                        ->whereIn('payment_transaction_id', $txIds)
                        ->update(['payment_transaction_id' => null]);

                    CreditDebitNote::where('space_id', $space->id)
                        ->whereIn('financial_transaction_id', $txIds)
                        ->update(['financial_transaction_id' => null]);

                    GoalContribution::where('space_id', $space->id)
                        ->whereIn('financial_transaction_id', $txIds)
                        ->update(['financial_transaction_id' => null]);

                    ShortPlan::where('space_id', $space->id)
                        ->whereIn('financial_transaction_id', $txIds)
                        ->update(['financial_transaction_id' => null]);

                    PlannedIncome::where('space_id', $space->id)
                        ->whereIn('financial_transaction_id', $txIds)
                        ->update(['financial_transaction_id' => null]);

                    Receivable::where('space_id', $space->id)
                        ->whereIn('disbursement_transaction_id', $txIds)
                        ->update(['disbursement_transaction_id' => null]);

                    Receivable::where('space_id', $space->id)
                        ->whereIn('personal_expense_transaction_id', $txIds)
                        ->update(['personal_expense_transaction_id' => null]);

                    ReceivablePayment::where('space_id', $space->id)
                        ->whereIn('transaction_id', $txIds)
                        ->update(['transaction_id' => null]);

                    ReceivablePayment::where('space_id', $space->id)
                        ->whereIn('interest_transaction_id', $txIds)
                        ->update(['interest_transaction_id' => null]);
                }

                RecurringOccurrence::where('space_id', $space->id)
                    ->whereNotNull('transaction_id')
                    ->update([
                        'transaction_id' => null,
                        'status' => 'pending',
                        'confirmed_at' => null,
                        'confirmed_by' => null,
                    ]);

                $deletedTxCount = FinancialTransaction::where('space_id', $space->id)->delete();
                TransactionAnomalyResolution::where('space_id', $space->id)->delete();
                $summary['transactions'] = $deletedTxCount;
            }

            if ($cleanRecurring) {
                RecurringOccurrence::where('space_id', $space->id)->delete();
                $deletedRecurring = RecurringSchedule::where('space_id', $space->id)->delete();
                $summary['recurring'] = $deletedRecurring;
            }

            if ($cleanBudgets) {
                $deletedBudgets = Budget::where('space_id', $space->id)->delete();
                $summary['budgets'] = $deletedBudgets;
            }

            if ($cleanGoals) {
                GoalContribution::where('space_id', $space->id)->delete();
                $deletedGoals = Goal::where('space_id', $space->id)->delete();
                $summary['goals'] = $deletedGoals;
            }

            if ($cleanShortPlans) {
                ShortPlanItem::where('space_id', $space->id)->delete();
                $deletedShortPlans = ShortPlan::where('space_id', $space->id)->delete();
                $summary['short_plans'] = $deletedShortPlans;
            }

            if ($cleanPlannedIncomes) {
                $deletedPlannedIncomes = PlannedIncome::where('space_id', $space->id)->delete();
                $summary['planned_incomes'] = $deletedPlannedIncomes;
            }

            if ($cleanReceivables) {
                ReceivablePayment::where('space_id', $space->id)->delete();
                $deletedReceivables = Receivable::where('space_id', $space->id)->delete();
                $summary['receivables'] = $deletedReceivables;
            }

            if ($cleanSimulations) {
                $deletedSimulations = FinancialSimulation::where('space_id', $space->id)->delete();
                $summary['simulations'] = $deletedSimulations;
            }

            if ($cleanTransactionRules) {
                $deletedRules = TransactionRule::where('space_id', $space->id)->delete();
                $summary['transaction_rules'] = $deletedRules;
            }

            if ($cleanReminders) {
                ReminderLog::where('space_id', $space->id)->delete();
                $deletedReminders = Reminder::where('space_id', $space->id)->delete();
                $summary['reminders'] = $deletedReminders;
            }

            if ($cleanMembers) {
                FinancialTransaction::where('space_id', $space->id)->update(['member_id' => null]);
                TransactionSplit::where('space_id', $space->id)->update(['member_id' => null]);
                RecurringSchedule::where('space_id', $space->id)->update(['member_id' => null]);
                InstallmentPlan::where('space_id', $space->id)->update(['member_id' => null]);
                GoalContribution::where('space_id', $space->id)->update(['member_id' => null]);
                ShortPlan::where('space_id', $space->id)->update(['member_id' => null]);
                PlannedIncome::where('space_id', $space->id)->update(['member_id' => null]);
                Receivable::where('space_id', $space->id)->update(['member_id' => null]);
                TransactionRule::where('space_id', $space->id)->update(['action_member_id' => null]);
                $deletedMembers = Member::where('space_id', $space->id)->delete();
                $summary['members'] = $deletedMembers;
            }

            if ($cleanCredit) {
                CreditDebitNote::where('space_id', $space->id)->delete();
                CreditPayment::where('space_id', $space->id)->delete();
                Installment::where('space_id', $space->id)->delete();
                InstallmentPlan::where('space_id', $space->id)->delete();

                RecurringSchedule::where('space_id', $space->id)
                    ->whereNotNull('credit_account_id')
                    ->update(['credit_account_id' => null]);

                $creditAccountLedgerIds = CreditAccount::where('space_id', $space->id)->pluck('account_id');
                $deletedCreditAccounts = CreditAccount::where('space_id', $space->id)->delete();
                CreditFacility::where('space_id', $space->id)->delete();

                if ($creditAccountLedgerIds->isNotEmpty()) {
                    $creditScheduleIds = RecurringSchedule::where('space_id', $space->id)
                        ->whereIn('source_account_id', $creditAccountLedgerIds)
                        ->pluck('id');

                    if ($creditScheduleIds->isNotEmpty()) {
                        RecurringOccurrence::whereIn('recurring_schedule_id', $creditScheduleIds)->delete();
                        RecurringSchedule::whereIn('id', $creditScheduleIds)->delete();
                    }

                    RecurringSchedule::where('space_id', $space->id)
                        ->whereIn('destination_account_id', $creditAccountLedgerIds)
                        ->update(['destination_account_id' => null]);

                    AccountOpeningBalanceLog::whereIn('account_id', $creditAccountLedgerIds)->delete();
                    Account::whereIn('id', $creditAccountLedgerIds)->delete();
                }

                $summary['credit'] = $deletedCreditAccounts;
            }

            if ($cleanAccounts) {
                Goal::where('space_id', $space->id)->update(['account_id' => null]);
                ShortPlan::where('space_id', $space->id)->update(['account_id' => null]);
                PlannedIncome::where('space_id', $space->id)->update(['account_id' => null]);
                Receivable::where('space_id', $space->id)->update(['source_account_id' => null]);
                ReceivablePayment::where('space_id', $space->id)->update(['destination_account_id' => null]);
                TransactionRule::where('space_id', $space->id)->update(['account_id' => null]);
                RecurringOccurrence::where('space_id', $space->id)->delete();
                RecurringSchedule::where('space_id', $space->id)->delete();
                AccountOpeningBalanceLog::whereIn('account_id', Account::where('space_id', $space->id)->pluck('id'))->delete();
                $deletedAccounts = Account::where('space_id', $space->id)->delete();
                $summary['accounts'] = $deletedAccounts;
            } elseif ($resetAccountBalances) {
                $accountIds = Account::where('space_id', $space->id)->pluck('id');
                if ($accountIds->isNotEmpty()) {
                    AccountOpeningBalanceLog::whereIn('account_id', $accountIds)->delete();
                }
                Account::where('space_id', $space->id)->update(['opening_balance' => 0]);
                $summary['reset_balances'] = true;
            }

            if ($resetCategories) {
                RecurringSchedule::where('space_id', $space->id)->update(['category_id' => null]);
                Goal::where('space_id', $space->id)->update(['category_id' => null]);
                ShortPlan::where('space_id', $space->id)->update(['category_id' => null]);
                PlannedIncome::where('space_id', $space->id)->update(['category_id' => null]);
                TransactionRule::where('space_id', $space->id)->update(['action_category_id' => null]);
                Budget::where('space_id', $space->id)->delete();
                Category::where('space_id', $space->id)->delete();
                $space->createDefaultCategories();
                $summary['categories_reset'] = true;
            }

            if ($cleanActivityLogs) {
                $deletedActivityLogs = ActivityLog::where('space_id', $space->id)->delete();
                $summary['activity_logs'] = $deletedActivityLogs;
            }
        });

        return $summary;
    }
}
