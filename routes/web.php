<?php

use App\Http\Controllers\Accounts\AccountController;
use App\Http\Controllers\ActivityLogs\ActivityLogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Budgets\BudgetController;
use App\Http\Controllers\Categories\CategoryController;
use App\Http\Controllers\Credit\CreditAccountController;
use App\Http\Controllers\Credit\CreditFacilityController;
use App\Http\Controllers\Credit\DebtPayoffController;
use App\Http\Controllers\Credit\InstallmentController;
use App\Http\Controllers\Currencies\CurrencyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\Goals\GoalController;
use App\Http\Controllers\Members\MemberController;
use App\Http\Controllers\PlannedIncomes\PlannedIncomeController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\Projections\CashflowProjectionController;
use App\Http\Controllers\Receivables\ReceivableController;
use App\Http\Controllers\Recurring\RecurringScheduleController;
use App\Http\Controllers\Recurring\SubscriptionAnalyticsController;
use App\Http\Controllers\Reminders\ReminderController;
use App\Http\Controllers\Reports\NetWorthReportController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\ShortPlans\ShortPlanController;
use App\Http\Controllers\Simulations\FinancialSimulationController;
use App\Http\Controllers\Spaces\SpaceController;
use App\Http\Controllers\Transactions\FinancialTransactionController;
use App\Http\Controllers\Transactions\TransactionImportController;
use App\Http\Controllers\Transactions\TransactionRuleController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/register/verify-otp', [AuthController::class, 'showVerifyOtp'])->name('register.otp.show');
    Route::post('/register/verify-otp', [AuthController::class, 'verifyOtp'])->name('register.otp.verify');
    Route::post('/register/resend-otp', [AuthController::class, 'resendOtp'])->name('register.otp.resend');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetOtp'])->name('password.email');
    Route::get('/forgot-password/verify-otp', [ForgotPasswordController::class, 'showVerifyOtp'])->name('password.otp.show');
    Route::post('/forgot-password/verify-otp', [ForgotPasswordController::class, 'verifyResetOtp'])->name('password.otp.verify');
    Route::post('/forgot-password/resend-otp', [ForgotPasswordController::class, 'resendOtp'])->name('password.otp.resend');
});

Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index']);
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/search', [GlobalSearchController::class, 'index'])->name('search.global');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/clean-data', [ProfileController::class, 'cleanData'])->name('profile.clean-data');
    Route::post('/profile/google/unlink', [GoogleAuthController::class, 'unlink'])->name('profile.google.unlink');

    Route::get('/spaces', [SpaceController::class, 'index'])->name('spaces.index');
    Route::get('/spaces/create', [SpaceController::class, 'create'])->name('spaces.create');
    Route::post('/spaces', [SpaceController::class, 'store'])->name('spaces.store');
    Route::post('/spaces/{space}/switch', [SpaceController::class, 'switchSpace'])->name('spaces.switch');
    Route::get('/spaces/{space}/edit', [SpaceController::class, 'edit'])->name('spaces.edit');
    Route::put('/spaces/{space}', [SpaceController::class, 'update'])->name('spaces.update');
    Route::delete('/spaces/{space}', [SpaceController::class, 'destroy'])->name('spaces.destroy');

    Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::get('/accounts/create', [AccountController::class, 'create'])->name('accounts.create');
    Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::get('/accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
    Route::get('/accounts/{account}/edit', [AccountController::class, 'edit'])->name('accounts.edit');
    Route::put('/accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::post('/accounts/{account}/archive', [AccountController::class, 'archive'])->name('accounts.archive');
    Route::post('/accounts/{account}/unarchive', [AccountController::class, 'unarchive'])->name('accounts.unarchive');
    Route::post('/accounts/{account}/set-default', [AccountController::class, 'setDefault'])->name('accounts.setDefault');
    Route::post('/accounts/{account}/adjust', [AccountController::class, 'adjust'])->name('accounts.adjust');

    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::post('/categories/{category}/rollover', [CategoryController::class, 'updateRollover'])->name('categories.rollover');
    Route::post('/categories/{category}/archive', [CategoryController::class, 'archive'])->name('categories.archive');
    Route::post('/categories/{category}/unarchive', [CategoryController::class, 'unarchive'])->name('categories.unarchive');

    Route::get('/transactions', [FinancialTransactionController::class, 'index'])->name('transactions.index');
    Route::get('/transactions/create', [FinancialTransactionController::class, 'create'])->name('transactions.create');
    Route::get('/transactions/import', [TransactionImportController::class, 'show'])->name('transactions.import');
    Route::post('/transactions/import/parse', [TransactionImportController::class, 'parse'])->name('transactions.import.parse');
    Route::post('/transactions/import/execute', [TransactionImportController::class, 'execute'])->name('transactions.import.execute');
    Route::get('/transactions/import/sample-csv', [TransactionImportController::class, 'downloadSample'])->name('transactions.import.sample');
    Route::post('/transactions', [FinancialTransactionController::class, 'store'])->name('transactions.store');
    Route::post('/transactions/bulk-correct', [FinancialTransactionController::class, 'bulkCorrect'])->name('transactions.bulk-correct');
    Route::post('/transactions/bulk-resolve-anomalies', [FinancialTransactionController::class, 'bulkResolveAnomalies'])->name('transactions.bulk-resolve-anomalies');
    Route::post('/transactions/anomalies/resolve-category-spike', [FinancialTransactionController::class, 'resolveCategorySpike'])->name('transactions.anomalies.resolve-category-spike');
    Route::post('/transactions/anomaly-resolutions/{resolution}/reopen', [FinancialTransactionController::class, 'reopenAnomalyResolution'])->name('transactions.anomaly-resolutions.reopen');
    Route::get('/transactions/{transaction}', [FinancialTransactionController::class, 'show'])->name('transactions.show');
    Route::get('/transactions/{transaction}/edit', [FinancialTransactionController::class, 'edit'])->name('transactions.edit');
    Route::put('/transactions/{transaction}', [FinancialTransactionController::class, 'update'])->name('transactions.update');
    Route::post('/transactions/{transaction}/void', [FinancialTransactionController::class, 'void'])->name('transactions.void');
    Route::post('/transactions/{transaction}/refund', [FinancialTransactionController::class, 'refund'])->name('transactions.refund');
    Route::post('/transactions/{transaction}/resolve-anomaly', [FinancialTransactionController::class, 'resolveAnomaly'])->name('transactions.resolve-anomaly');
    Route::delete('/transactions/{transaction}', [FinancialTransactionController::class, 'destroy'])->name('transactions.destroy');
    Route::post('/transactions/{transaction}/split', [FinancialTransactionController::class, 'split'])->name('transactions.split');
    Route::post('/transactions/{transaction}/unsplit', [FinancialTransactionController::class, 'unsplit'])->name('transactions.unsplit');
    Route::delete('/transactions/{transaction}/split', [FinancialTransactionController::class, 'unsplit'])->name('transactions.split.destroy');
    Route::post('/transactions/{transaction}/split-payment', [FinancialTransactionController::class, 'splitPayment'])->name('transactions.split-payment');
    Route::post('/transactions/{transaction}/unsplit-payment', [FinancialTransactionController::class, 'unsplitPayment'])->name('transactions.unsplit-payment');

    Route::get('/transaction-rules', [TransactionRuleController::class, 'index'])->name('transaction-rules.index');
    Route::post('/transaction-rules', [TransactionRuleController::class, 'store'])->name('transaction-rules.store');
    Route::post('/transaction-rules/simulate', [TransactionRuleController::class, 'simulate'])->name('transaction-rules.simulate');
    Route::get('/transaction-rules/{rule}', [TransactionRuleController::class, 'show'])->name('transaction-rules.show');
    Route::put('/transaction-rules/{rule}', [TransactionRuleController::class, 'update'])->name('transaction-rules.update');
    Route::delete('/transaction-rules/{rule}', [TransactionRuleController::class, 'destroy'])->name('transaction-rules.destroy');
    Route::post('/transaction-rules/{rule}/toggle-active', [TransactionRuleController::class, 'toggleActive'])->name('transaction-rules.toggle-active');
    Route::post('/transaction-rules/{rule}/apply-existing', [TransactionRuleController::class, 'applyExisting'])->name('transaction-rules.apply-existing');

    Route::get('/budgets', [BudgetController::class, 'index'])->name('budgets.index');
    Route::post('/budgets', [BudgetController::class, 'store'])->name('budgets.store');
    Route::put('/budgets/{budget}', [BudgetController::class, 'update'])->name('budgets.update');
    Route::delete('/budgets/{budget}', [BudgetController::class, 'destroy'])->name('budgets.destroy');

    Route::get('/goals', [GoalController::class, 'index'])->name('goals.index');
    Route::get('/goals/create', [GoalController::class, 'create'])->name('goals.create');
    Route::post('/goals', [GoalController::class, 'store'])->name('goals.store');
    Route::get('/goals/{goal}', [GoalController::class, 'show'])->name('goals.show');
    Route::get('/goals/{goal}/edit', [GoalController::class, 'edit'])->name('goals.edit');
    Route::put('/goals/{goal}', [GoalController::class, 'update'])->name('goals.update');
    Route::delete('/goals/{goal}', [GoalController::class, 'destroy'])->name('goals.destroy');
    Route::post('/goals/{goal}/contribute', [GoalController::class, 'contribute'])->name('goals.contribute');
    Route::post('/goals/{goal}/withdraw', [GoalController::class, 'withdraw'])->name('goals.withdraw');
    Route::post('/goals/{goal}/toggle-status', [GoalController::class, 'toggleStatus'])->name('goals.toggle-status');

    Route::get('/short-plans', [ShortPlanController::class, 'index'])->name('short-plans.index');
    Route::get('/short-plans/create', [ShortPlanController::class, 'create'])->name('short-plans.create');
    Route::post('/short-plans', [ShortPlanController::class, 'store'])->name('short-plans.store');
    Route::get('/short-plans/{shortPlan}', [ShortPlanController::class, 'show'])->name('short-plans.show');
    Route::get('/short-plans/{shortPlan}/edit', [ShortPlanController::class, 'edit'])->name('short-plans.edit');
    Route::put('/short-plans/{shortPlan}', [ShortPlanController::class, 'update'])->name('short-plans.update');
    Route::delete('/short-plans/{shortPlan}', [ShortPlanController::class, 'destroy'])->name('short-plans.destroy');
    Route::post('/short-plans/{shortPlan}/realize', [ShortPlanController::class, 'realize'])->name('short-plans.realize');
    Route::post('/short-plans/{shortPlan}/cancel', [ShortPlanController::class, 'cancel'])->name('short-plans.cancel');
    Route::post('/short-plans/{shortPlan}/reopen', [ShortPlanController::class, 'reopen'])->name('short-plans.reopen');
    Route::post('/short-plans/{shortPlan}/items', [ShortPlanController::class, 'storeItem'])->name('short-plans.items.store');
    Route::post('/short-plans/{shortPlan}/items/{item}/toggle', [ShortPlanController::class, 'toggleItem'])->name('short-plans.items.toggle');
    Route::post('/short-plans/{shortPlan}/sync-amount', [ShortPlanController::class, 'syncAmountFromItems'])->name('short-plans.sync-amount');
    Route::delete('/short-plans/{shortPlan}/items/{item}', [ShortPlanController::class, 'destroyItem'])->name('short-plans.items.destroy');

    Route::get('/projections', [CashflowProjectionController::class, 'index'])->name('projections.index');
    Route::get('/projections/export-csv', [CashflowProjectionController::class, 'exportCsv'])->name('projections.export-csv');

    Route::get('/simulations', [FinancialSimulationController::class, 'index'])->name('simulations.index');
    Route::post('/simulations/simulate', [FinancialSimulationController::class, 'simulate'])->name('simulations.simulate');
    Route::post('/simulations', [FinancialSimulationController::class, 'store'])->name('simulations.store');
    Route::get('/simulations/{simulation}', [FinancialSimulationController::class, 'show'])->name('simulations.show');
    Route::post('/simulations/{simulation}/toggle-starred', [FinancialSimulationController::class, 'toggleStarred'])->name('simulations.toggleStarred');
    Route::delete('/simulations/{simulation}', [FinancialSimulationController::class, 'destroy'])->name('simulations.destroy');

    Route::post('/planned-incomes', [PlannedIncomeController::class, 'store'])->name('planned-incomes.store');
    Route::put('/planned-incomes/{plannedIncome}', [PlannedIncomeController::class, 'update'])->name('planned-incomes.update');
    Route::delete('/planned-incomes/{plannedIncome}', [PlannedIncomeController::class, 'destroy'])->name('planned-incomes.destroy');
    Route::post('/planned-incomes/{plannedIncome}/realize', [PlannedIncomeController::class, 'realize'])->name('planned-incomes.realize');
    Route::post('/planned-incomes/{plannedIncome}/cancel', [PlannedIncomeController::class, 'cancel'])->name('planned-incomes.cancel');
    Route::post('/planned-incomes/{plannedIncome}/reopen', [PlannedIncomeController::class, 'reopen'])->name('planned-incomes.reopen');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export-csv', [ReportController::class, 'exportCsv'])->name('reports.export-csv');
    Route::get('/reports/net-worth', [NetWorthReportController::class, 'index'])->name('reports.net-worth');
    Route::get('/reports/net-worth/export-csv', [NetWorthReportController::class, 'exportCsv'])->name('reports.net-worth.export-csv');

    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('/activity-logs/export-csv', [ActivityLogController::class, 'exportCsv'])->name('activity-logs.export-csv');

    Route::get('/currencies', [CurrencyController::class, 'index'])->name('currencies.index');
    Route::post('/currencies', [CurrencyController::class, 'store'])->name('currencies.store');
    Route::post('/currencies/sync', [CurrencyController::class, 'syncRates'])->name('currencies.sync');
    Route::post('/currencies/convert', [CurrencyController::class, 'convert'])->name('currencies.convert');
    Route::put('/currencies/{currency}', [CurrencyController::class, 'update'])->name('currencies.update');
    Route::delete('/currencies/{currency}', [CurrencyController::class, 'destroy'])->name('currencies.destroy');
    Route::post('/currencies/{currency}/toggle-active', [CurrencyController::class, 'toggleActive'])->name('currencies.toggleActive');
    Route::post('/currencies/{currency}/set-default', [CurrencyController::class, 'setDefault'])->name('currencies.setDefault');

    Route::get('/reminders', [ReminderController::class, 'index'])->name('reminders.index');
    Route::post('/reminders', [ReminderController::class, 'store'])->name('reminders.store');
    Route::put('/reminders/{reminder}', [ReminderController::class, 'update'])->name('reminders.update');
    Route::delete('/reminders/{reminder}', [ReminderController::class, 'destroy'])->name('reminders.destroy');
    Route::post('/reminders/{reminder}/toggle-active', [ReminderController::class, 'toggleActive'])->name('reminders.toggleActive');
    Route::post('/reminders/{reminder}/send-now', [ReminderController::class, 'sendNow'])->name('reminders.sendNow');
    Route::post('/reminders/direct', [ReminderController::class, 'direct'])->name('reminders.direct');
    Route::post('/reminders/test', [ReminderController::class, 'sendTest'])->name('reminders.sendTest');
    Route::post('/reminders/settings', [ReminderController::class, 'updateSettings'])->name('reminders.updateSettings');

    Route::get('/members', [MemberController::class, 'index'])->name('members.index');
    Route::post('/members', [MemberController::class, 'store'])->name('members.store');
    Route::put('/members/{member}', [MemberController::class, 'update'])->name('members.update');
    Route::delete('/members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');

    Route::get('/recurring', [RecurringScheduleController::class, 'index'])->name('recurring.index');
    Route::get('/recurring/subscriptions', [SubscriptionAnalyticsController::class, 'index'])->name('recurring.subscriptions');
    Route::get('/recurring/create', [RecurringScheduleController::class, 'create'])->name('recurring.create');
    Route::post('/recurring', [RecurringScheduleController::class, 'store'])->name('recurring.store');
    Route::get('/recurring/{recurring}', [RecurringScheduleController::class, 'show'])->name('recurring.show');
    Route::get('/recurring/{recurring}/edit', [RecurringScheduleController::class, 'edit'])->name('recurring.edit');
    Route::put('/recurring/{recurring}', [RecurringScheduleController::class, 'update'])->name('recurring.update');
    Route::delete('/recurring/{recurring}', [RecurringScheduleController::class, 'destroy'])->name('recurring.destroy');
    Route::post('/recurring/{recurring}/confirm', [RecurringScheduleController::class, 'confirm'])->name('recurring.confirm');
    Route::post('/recurring/{recurring}/skip', [RecurringScheduleController::class, 'skip'])->name('recurring.skip');

    Route::get('/credit', [CreditAccountController::class, 'index'])->name('credit.index');
    Route::post('/credit/facilities', [CreditFacilityController::class, 'store'])->name('credit.facilities.store');
    Route::put('/credit/facilities/{facility}', [CreditFacilityController::class, 'update'])->name('credit.facilities.update');
    Route::delete('/credit/facilities/{facility}', [CreditFacilityController::class, 'destroy'])->name('credit.facilities.destroy');
    Route::post('/credit/facilities/{facility}/extra-limit', [CreditFacilityController::class, 'applyExtraLimit'])->name('credit.facilities.extraLimit');
    Route::delete('/credit/facilities/{facility}/extra-limit', [CreditFacilityController::class, 'removeExtraLimit'])->name('credit.facilities.extraLimit.destroy');
    Route::post('/credit/facilities/{facility}/new-limit', [CreditFacilityController::class, 'applyNewLimit'])->name('credit.facilities.newLimit');
    Route::get('/credit/payoff-planner', [DebtPayoffController::class, 'index'])->name('credit.payoff.index');
    Route::post('/credit/payoff-planner/simulate', [DebtPayoffController::class, 'simulate'])->name('credit.payoff.simulate');
    Route::get('/credit/accounts/{creditAccount}/statement', [CreditAccountController::class, 'statement'])->name('credit.accounts.statement');
    Route::post('/credit/accounts', [CreditAccountController::class, 'store'])->name('credit.accounts.store');
    Route::post('/credit/accounts/{creditAccount}/pay-bill', [CreditAccountController::class, 'payBill'])->name('credit.accounts.payBill');
    Route::put('/credit/accounts/{creditAccount}', [CreditAccountController::class, 'update'])->name('credit.accounts.update');
    Route::delete('/credit/accounts/{creditAccount}', [CreditAccountController::class, 'destroy'])->name('credit.accounts.destroy');
    Route::post('/credit/accounts/{creditAccount}/unarchive', [CreditAccountController::class, 'unarchive'])->name('credit.accounts.unarchive');
    Route::post('/credit/accounts/{creditAccount}/extra-limit', [CreditAccountController::class, 'applyExtraLimit'])->name('credit.accounts.extraLimit');
    Route::delete('/credit/accounts/{creditAccount}/extra-limit', [CreditAccountController::class, 'removeExtraLimit'])->name('credit.accounts.extraLimit.destroy');
    Route::post('/credit/accounts/{creditAccount}/new-limit', [CreditAccountController::class, 'applyNewLimit'])->name('credit.accounts.newLimit');

    Route::get('/credit/purchases/create', [InstallmentController::class, 'create'])->name('credit.purchases.create');
    Route::post('/credit/purchases', [InstallmentController::class, 'store'])->name('credit.purchases.store');
    Route::get('/credit/plans/{plan}', [InstallmentController::class, 'show'])->name('credit.plans.show');
    Route::put('/credit/plans/{plan}', [InstallmentController::class, 'update'])->name('credit.plans.update');
    Route::put('/credit/plans/{plan}/name', [InstallmentController::class, 'updateName'])->name('credit.plans.updateName');
    Route::put('/credit/plans/{plan}/dates', [InstallmentController::class, 'updateDates'])->name('credit.plans.updateDates');
    Route::put('/credit/installments/{installment}/due-date', [InstallmentController::class, 'updateDueDate'])->name('credit.installments.updateDueDate');
    Route::put('/credit/installments/{installment}/amounts', [InstallmentController::class, 'updateAmounts'])->name('credit.installments.updateAmounts');
    Route::post('/credit/installments/{installment}/pay', [InstallmentController::class, 'pay'])->name('credit.installments.pay');
    Route::post('/credit/installments/{installment}/mark-paid', [InstallmentController::class, 'markPaidWithoutCash'])->name('credit.installments.markPaidWithoutCash');
    Route::post('/credit/installments/{installment}/reset-to-pending', [InstallmentController::class, 'resetToPending'])->name('credit.installments.resetToPending');
    Route::post('/credit/plans/{plan}/mark-overdue-paid', [InstallmentController::class, 'markOverduePaidWithoutCash'])->name('credit.plans.markOverduePaidWithoutCash');
    Route::post('/credit/plans/{plan}/payoff', [InstallmentController::class, 'payoff'])->name('credit.plans.payoff');
    Route::post('/credit/plans/{plan}/void', [InstallmentController::class, 'void'])->name('credit.plans.void');
    Route::post('/credit/notes', [InstallmentController::class, 'storeNote'])->name('credit.notes.store');

    Route::get('/receivables', [ReceivableController::class, 'index'])->name('receivables.index');
    Route::get('/receivables/create', [ReceivableController::class, 'create'])->name('receivables.create');
    Route::post('/receivables', [ReceivableController::class, 'store'])->name('receivables.store');
    Route::get('/receivables/{receivable}', [ReceivableController::class, 'show'])->name('receivables.show');
    Route::get('/receivables/{receivable}/edit', [ReceivableController::class, 'edit'])->name('receivables.edit');
    Route::put('/receivables/{receivable}', [ReceivableController::class, 'update'])->name('receivables.update');
    Route::post('/receivables/{receivable}/repay', [ReceivableController::class, 'repay'])->name('receivables.repay');
    Route::post('/receivables/{receivable}/write-off', [ReceivableController::class, 'writeOff'])->name('receivables.write-off');
    Route::post('/receivables/{receivable}/payments/{payment}/void', [ReceivableController::class, 'voidPayment'])->name('receivables.payments.void');
    Route::post('/receivables/{receivable}/cancel', [ReceivableController::class, 'cancel'])->name('receivables.cancel');
    Route::delete('/receivables/{receivable}', [ReceivableController::class, 'destroy'])->name('receivables.destroy');
});
