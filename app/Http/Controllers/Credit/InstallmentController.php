<?php

namespace App\Http\Controllers\Credit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Credit\PayInstallmentRequest;
use App\Http\Requests\Credit\PayoffPlanRequest;
use App\Http\Requests\Credit\StoreCreditDebitNoteRequest;
use App\Http\Requests\Credit\StoreCreditPurchaseRequest;
use App\Http\Requests\Credit\UpdateInstallmentAmountsRequest;
use App\Http\Requests\Credit\UpdateInstallmentDueDateRequest;
use App\Http\Requests\Credit\UpdateInstallmentPlanDatesRequest;
use App\Http\Requests\Credit\UpdateInstallmentPlanNameRequest;
use App\Http\Requests\Credit\UpdateInstallmentPlanRequest;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Services\CreditService;
use App\Services\DirectReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class InstallmentController extends Controller
{
    public function __construct(
        protected CreditService $creditService,
        protected DirectReminderService $directReminderService
    ) {}

    public function create(): View
    {
        $space = app('currentSpace');
        Gate::authorize('create', InstallmentPlan::class);

        $creditAccounts = $space->creditAccounts()->active()->with('creditFacility')->orderBy('name')->get();
        $categories = $space->categories()->expense()->active()->orderBy('name')->get();
        $members = $space->customMembers()->active()->orderBy('name')->get();

        return view('credit.create-purchase', compact('creditAccounts', 'categories', 'members'));
    }

    public function store(StoreCreditPurchaseRequest $request): RedirectResponse
    {
        $space = app('currentSpace');
        Gate::authorize('create', InstallmentPlan::class);

        $plan = $this->creditService->recordCreditPurchase($space, auth()->user(), $request->validated());

        return redirect()->route('credit.plans.show', $plan)
            ->with('status', 'Pembelian dengan cicilan berhasil dicatat.');
    }

    public function show(Request $request, InstallmentPlan $plan): View
    {
        Gate::authorize('view', $plan);
        $space = app('currentSpace');

        $relations = [
            'creditAccount',
            'category',
            'member',
            'purchaseTransaction',
            'installments.payments.sourceAccount',
        ];

        if (Schema::hasTable('credit_debit_notes')) {
            $relations[] = 'creditDebitNotes';
        }

        $plan->load($relations);

        $cashAccounts = $space->accounts()->whereNull('archived_at')->whereIn('type', ['bank', 'cash', 'e-wallet'])->orderBy('name')->get();
        $expenseCategories = $space->categories()->expense()->active()->orderBy('name')->get();
        if ($plan->category && ! $expenseCategories->contains('id', $plan->category->id)) {
            $expenseCategories->push($plan->category);
        }
        $members = $space->customMembers()->active()->orderBy('name')->get();
        if ($plan->member && ! $members->contains('id', $plan->member->id)) {
            $members->push($plan->member);
        }
        $linkedInstallmentReminders = $this->directReminderService->linkedRemindersMap(
            $space,
            $request->user(),
            Installment::class,
            $plan->installments->pluck('id')
        );

        return view('credit.show-plan', compact('plan', 'cashAccounts', 'expenseCategories', 'members', 'linkedInstallmentReminders'));
    }

    public function update(UpdateInstallmentPlanRequest $request, InstallmentPlan $plan): RedirectResponse
    {
        Gate::authorize('update', $plan);
        $space = app('currentSpace');

        $updated = $this->creditService->updatePlanDetails($space, auth()->user(), $plan, $request->validated());

        return redirect()->route('credit.plans.show', $updated)
            ->with('status', "Detail rencana cicilan \"{$updated->name}\" berhasil diperbarui.");
    }

    public function updateName(UpdateInstallmentPlanNameRequest $request, InstallmentPlan $plan): RedirectResponse
    {
        Gate::authorize('update', $plan);
        $space = app('currentSpace');

        $updated = $this->creditService->updatePlanName($space, auth()->user(), $plan, $request->validated());

        if ($request->input('redirect_to') === 'index') {
            $query = array_filter([
                'tab' => $request->input('tab', $updated->isActive() ? 'plans' : 'history'),
                'q' => $request->input('q'),
                'account_id' => $request->input('account_id'),
            ], fn (mixed $val): bool => $val !== null && $val !== '');

            return redirect()->route('credit.index', $query)
                ->with('status', "Nama rencana cicilan berhasil diperbarui menjadi \"{$updated->name}\".");
        }

        return redirect()->route('credit.plans.show', $updated)
            ->with('status', "Nama rencana cicilan berhasil diperbarui menjadi \"{$updated->name}\".");
    }

    public function updateDates(UpdateInstallmentPlanDatesRequest $request, InstallmentPlan $plan): RedirectResponse
    {
        Gate::authorize('update', $plan);
        $space = app('currentSpace');

        $this->creditService->updatePlanDates($space, auth()->user(), $plan, $request->validated());

        return redirect()->route('credit.plans.show', $plan)
            ->with('status', 'Tanggal rencana cicilan berhasil diperbarui.');
    }

    public function updateDueDate(UpdateInstallmentDueDateRequest $request, Installment $installment): RedirectResponse
    {
        Gate::authorize('update', $installment->installmentPlan);
        $space = app('currentSpace');

        $this->creditService->updateInstallmentDueDate($space, auth()->user(), $installment, $request->validated()['due_date']);

        return redirect()->route('credit.plans.show', $installment->installmentPlan)
            ->with('status', 'Tanggal jatuh tempo cicilan ke-'.$installment->installment_number.' berhasil diperbarui.');
    }

    public function updateAmounts(UpdateInstallmentAmountsRequest $request, Installment $installment): RedirectResponse
    {
        Gate::authorize('update', $installment->installmentPlan);
        $space = app('currentSpace');

        $this->creditService->updateInstallmentAmounts($space, auth()->user(), $installment, $request->validated());

        return redirect()->route('credit.plans.show', $installment->installmentPlan)
            ->with('status', 'Rincian pokok & bunga cicilan ke-'.$installment->installment_number.' berhasil diperbarui.');
    }

    public function pay(PayInstallmentRequest $request, Installment $installment): RedirectResponse
    {
        Gate::authorize('view', $installment->installmentPlan);
        $space = app('currentSpace');

        $payment = $this->creditService->payInstallment($space, auth()->user(), $installment, $request->validated());

        $lateMsg = $payment->late_interest_amount > 0
            ? ' (termasuk bunga keterlambatan Rp '.number_format($payment->late_interest_amount, fmod((float) $payment->late_interest_amount, 1.0) == 0.0 ? 0 : 2, ',', '.').')'
            : '';

        return redirect()->route('credit.plans.show', $installment->installmentPlan)
            ->with('status', 'Pembayaran cicilan ke-'.$installment->installment_number.' berhasil diposting'.$lateMsg.'.');
    }

    public function markPaidWithoutCash(Request $request, Installment $installment): RedirectResponse
    {
        Gate::authorize('view', $installment->installmentPlan);
        $space = app('currentSpace');

        $this->creditService->markInstallmentPaidWithoutCash($space, auth()->user(), $installment, $request->input('notes'));

        return redirect()->route('credit.plans.show', $installment->installmentPlan)
            ->with('status', 'Cicilan ke-'.$installment->installment_number.' berhasil ditandai lunas tanpa memotong saldo kas/bank.');
    }

    public function markOverduePaidWithoutCash(Request $request, InstallmentPlan $plan): RedirectResponse
    {
        Gate::authorize('view', $plan);
        $space = app('currentSpace');

        $count = $this->creditService->markOverdueInstallmentsPaidWithoutCash($space, auth()->user(), $plan, $request->input('notes'));

        return redirect()->route('credit.plans.show', $plan)
            ->with('status', $count.' cicilan lampau berhasil ditandai lunas tanpa memotong saldo kas/bank.');
    }

    public function resetToPending(Request $request, Installment $installment): RedirectResponse
    {
        Gate::authorize('view', $installment->installmentPlan);
        $space = app('currentSpace');

        $this->creditService->resetInstallmentToPending($space, auth()->user(), $installment);

        return redirect()->route('credit.plans.show', $installment->installmentPlan)
            ->with('status', 'Status cicilan ke-'.$installment->installment_number.' berhasil dikembalikan menjadi menunggu pembayaran.');
    }

    public function payoff(PayoffPlanRequest $request, InstallmentPlan $plan): RedirectResponse
    {
        Gate::authorize('view', $plan);
        $space = app('currentSpace');

        $result = $this->creditService->payoffPlan($space, auth()->user(), $plan, $request->validated());

        $lateMsg = ! empty($result['late_interest_paid']) && $result['late_interest_paid'] > 0
            ? ' (termasuk bunga keterlambatan Rp '.number_format($result['late_interest_paid'], fmod((float) $result['late_interest_paid'], 1.0) == 0.0 ? 0 : 2, ',', '.').')'
            : '';

        return redirect()->route('credit.plans.show', $plan)
            ->with('status', 'Seluruh sisa '.$result['settled_count'].' cicilan sebesar Rp '.number_format($result['total_paid'], 0, ',', '.').' berhasil dilunasi sekaligus'.$lateMsg.' (Lunas Selesai).');
    }

    public function void(Request $request, InstallmentPlan $plan): RedirectResponse
    {
        Gate::authorize('delete', $plan);
        $space = app('currentSpace');

        $this->creditService->voidCreditPurchase($space, auth()->user(), $plan);

        return redirect()->route('credit.index', ['tab' => 'plans'])
            ->with('status', 'Rencana cicilan dan transaksi pembelian berhasil dibatalkan (void).');
    }

    public function storeNote(StoreCreditDebitNoteRequest $request): RedirectResponse
    {
        $space = app('currentSpace');
        $note = $this->creditService->recordCreditDebitNote($space, auth()->user(), $request->validated());

        $redirect = $note->installmentPlan
            ? redirect()->route('credit.plans.show', $note->installmentPlan)
            : redirect()->route('credit.index', ['tab' => 'accounts']);

        return $redirect->with('status', $note->typeLabel().' sebesar Rp '.number_format($note->amount, 0, ',', '.').' berhasil diposting.');
    }
}
