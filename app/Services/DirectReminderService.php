<?php

namespace App\Services;

use App\Models\CreditAccount;
use App\Models\Installment;
use App\Models\RecurringSchedule;
use App\Models\Reminder;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DirectReminderService
{
    public const SOURCE_CREDIT_STATEMENT = 'credit_statement';

    public const SOURCE_INSTALLMENT = 'installment';

    public const SOURCE_RECURRING_SCHEDULE = 'recurring_schedule';

    public function __construct(
        protected ReminderService $reminderService,
        protected ActivityLogService $activityLog
    ) {}

    /**
     * Resolve morph model class for an allowed direct-reminder source type.
     *
     * @return class-string<CreditAccount|Installment|RecurringSchedule>
     */
    public function sourceClassFor(string $sourceType): string
    {
        return match ($sourceType) {
            self::SOURCE_CREDIT_STATEMENT => CreditAccount::class,
            self::SOURCE_INSTALLMENT => Installment::class,
            self::SOURCE_RECURRING_SCHEDULE => RecurringSchedule::class,
            default => throw ValidationException::withMessages([
                'source_type' => 'Sumber pengingat tidak valid.',
            ]),
        };
    }

    /**
     * Fetch existing linked reminders for the current user & space indexed by remindable_id.
     *
     * @param  iterable<int>  $ids
     * @return Collection<int, Reminder>
     */
    public function linkedRemindersMap(Space $space, User $user, string $morphClass, iterable $ids): Collection
    {
        $idList = collect($ids)->filter()->unique()->values()->all();
        if ($idList === []) {
            return collect();
        }

        return Reminder::query()
            ->where('space_id', $space->id)
            ->where('user_id', $user->id)
            ->where('remindable_type', $morphClass)
            ->whereIn('remindable_id', $idList)
            ->orderByDesc('id')
            ->get()
            ->keyBy('remindable_id');
    }

    /**
     * Resolve and authorize the underlying entity strictly within the active space.
     */
    public function resolveSource(Space $space, string $sourceType, int $sourceId): CreditAccount|Installment|RecurringSchedule
    {
        return match ($sourceType) {
            self::SOURCE_CREDIT_STATEMENT => $this->resolveCreditAccount($space, $sourceId),
            self::SOURCE_INSTALLMENT => $this->resolveInstallment($space, $sourceId),
            self::SOURCE_RECURRING_SCHEDULE => $this->resolveRecurringSchedule($space, $sourceId),
            default => throw ValidationException::withMessages([
                'source_type' => 'Sumber pengingat tidak valid.',
            ]),
        };
    }

    /**
     * Build canonical default reminder metadata and destination link for a source entity.
     *
     * @return array{
     *     source_type: string,
     *     source_id: int,
     *     source_label: string,
     *     title: string,
     *     amount: float,
     *     due_date: ?string,
     *     frequency: string,
     *     notes: string,
     *     action_url: string,
     *     details: array<string, string>
     * }
     */
    public function buildContext(
        Space $space,
        CreditAccount|Installment|RecurringSchedule $source,
        ?string $statementMonth = null
    ): array {
        if ($source instanceof CreditAccount) {
            return $this->buildCreditStatementContext($space, $source, $statementMonth);
        }

        if ($source instanceof Installment) {
            return $this->buildInstallmentContext($space, $source);
        }

        return $this->buildRecurringScheduleContext($source);
    }

    /**
     * Execute instant dispatch and/or anti-duplicate reminder scheduling.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function handle(Space $space, User $user, array $validated, ?Request $request = null): array
    {
        $source = $this->resolveSource(
            $space,
            (string) $validated['source_type'],
            (int) $validated['source_id']
        );

        $context = $this->buildContext(
            $space,
            $source,
            isset($validated['statement_month']) ? (string) $validated['statement_month'] : null
        );

        $action = (string) $validated['action'];
        $sendNow = $action === 'send_now';
        $saveSchedule = $action === 'schedule_only' || (bool) ($validated['save_schedule'] ?? false);

        $title = trim((string) ($validated['title'] ?? '')) ?: $context['title'];
        $channel = (string) $validated['channel'];
        $targetPhone = isset($validated['target_phone']) && trim((string) $validated['target_phone']) !== ''
            ? trim((string) $validated['target_phone'])
            : null;
        $amount = array_key_exists('amount', $validated) && $validated['amount'] !== null
            ? round((float) $validated['amount'], 2)
            : $context['amount'];
        $dueDate = ! empty($validated['due_date']) ? (string) $validated['due_date'] : $context['due_date'];
        $reminderTime = ! empty($validated['reminder_time'])
            ? (string) $validated['reminder_time']
            : ($user->daily_reminder_time ?: '09:00');
        $frequency = (string) ($validated['frequency'] ?? $context['frequency']);
        $notes = isset($validated['notes']) && trim((string) $validated['notes']) !== ''
            ? trim((string) $validated['notes'])
            : $context['notes'];

        $existingReminder = Reminder::query()
            ->where('space_id', $space->id)
            ->where('user_id', $user->id)
            ->where('remindable_type', $source::class)
            ->where('remindable_id', $source->id)
            ->first();

        if ($existingReminder) {
            Gate::authorize('update', $existingReminder);
        } else {
            Gate::authorize('create', Reminder::class);
        }

        $linkedReminder = $existingReminder;
        $wasScheduledNow = false;

        if ($saveSchedule) {
            $payload = [
                'space_id' => $space->id,
                'user_id' => $user->id,
                'title' => $title,
                'type' => 'bill_payment',
                'channel' => $channel,
                'target_phone' => $targetPhone,
                'remindable_type' => $source::class,
                'remindable_id' => $source->id,
                'amount' => $amount,
                'due_date' => $dueDate,
                'reminder_time' => $reminderTime,
                'frequency' => $frequency,
                'notes' => $notes,
                'is_active' => true,
            ];

            if ($existingReminder) {
                $existingReminder->update($payload);
                $linkedReminder = $existingReminder->fresh();
                $this->logReminderActivity($space, $user, 'updated', "Memperbarui jadwal pengingat \"{$linkedReminder->title}\"", $linkedReminder, $request);
            } else {
                $linkedReminder = Reminder::create($payload);
                $this->logReminderActivity($space, $user, 'created', "Menjadwalkan pengingat \"{$linkedReminder->title}\"", $linkedReminder, $request);
            }
            $wasScheduledNow = true;
        }

        $results = [
            'email' => null,
            'whatsapp' => null,
        ];

        if ($sendNow) {
            $details = $this->mergeEditableDetails($context['details'], $amount, $dueDate, $channel, $frequency);

            if ($channel === 'email' || $channel === 'both') {
                $actionLabel = match ($context['source_type']) {
                    self::SOURCE_CREDIT_STATEMENT => 'Buka Lembar Tagihan',
                    self::SOURCE_INSTALLMENT => 'Buka Detail Cicilan',
                    self::SOURCE_RECURRING_SCHEDULE => 'Buka Jadwal Berulang',
                    default => 'Buka Dashboard ARUS',
                };

                $results['email'] = $this->reminderService->dispatchEmail(
                    user: $user,
                    space: $space,
                    reminder: $linkedReminder,
                    title: $title,
                    messageText: $notes,
                    details: $details,
                    actionUrl: $context['action_url'],
                    actionLabel: $actionLabel
                );
            }

            if ($channel === 'whatsapp' || $channel === 'both') {
                $results['whatsapp'] = $this->reminderService->dispatchWhatsApp(
                    $user,
                    $space,
                    $linkedReminder,
                    $title,
                    $notes,
                    $targetPhone,
                    $context['action_url'],
                    allowContactPicker: true
                );
            }

            if ($linkedReminder) {
                $linkedReminder->update(['last_sent_at' => Carbon::now()]);
                $linkedReminder = $linkedReminder->fresh();
            }

            $this->logReminderActivity(
                $space,
                $user,
                'sent',
                "Mengirim pengingat langsung \"{$title}\" ({$context['source_label']})",
                $linkedReminder ?? $source,
                $request,
                [
                    'source_type' => $context['source_type'],
                    'source_id' => $context['source_id'],
                    'channel' => $channel,
                    'saved_schedule' => $wasScheduledNow,
                ]
            );
        }

        [$statusType, $summaryMessage] = $this->buildFeedbackMessage($sendNow, $wasScheduledNow, $linkedReminder, $results);

        return [
            'ok' => true,
            'status_type' => $statusType,
            'message' => $summaryMessage,
            'wa_direct_link' => $results['whatsapp']['direct_link'] ?? null,
            'wa_recipient' => $results['whatsapp']['recipient'] ?? null,
            'scheduled' => $linkedReminder !== null,
            'reminder' => $linkedReminder ? [
                'id' => $linkedReminder->id,
                'title' => $linkedReminder->title,
                'channel' => $linkedReminder->channel,
                'target_phone' => $linkedReminder->target_phone,
                'amount' => (float) ($linkedReminder->amount ?? 0),
                'due_date' => $linkedReminder->due_date?->toDateString(),
                'reminder_time' => $linkedReminder->reminder_time,
                'frequency' => $linkedReminder->frequency,
                'notes' => $linkedReminder->notes,
                'is_active' => (bool) $linkedReminder->is_active,
            ] : null,
            'results' => $results,
        ];
    }

    protected function resolveCreditAccount(Space $space, int $sourceId): CreditAccount
    {
        $creditAccount = CreditAccount::where('space_id', $space->id)->findOrFail($sourceId);
        Gate::authorize('view', $creditAccount);

        if ($creditAccount->isArchived()) {
            throw ValidationException::withMessages([
                'source_id' => 'Akun kredit yang diarsipkan tidak dapat dikirim pengingat.',
            ]);
        }

        return $creditAccount;
    }

    protected function resolveInstallment(Space $space, int $sourceId): Installment
    {
        $installment = Installment::where('space_id', $space->id)
            ->with(['installmentPlan.creditAccount', 'installmentPlan.member', 'installmentPlan.category'])
            ->findOrFail($sourceId);

        if (! $installment->installmentPlan) {
            throw ValidationException::withMessages([
                'source_id' => 'Rencana cicilan tidak ditemukan.',
            ]);
        }

        Gate::authorize('view', $installment->installmentPlan);

        if ($installment->isCancelled() || ! $installment->isPending()) {
            throw ValidationException::withMessages([
                'source_id' => 'Cicilan ini sudah lunas atau dibatalkan.',
            ]);
        }

        return $installment;
    }

    protected function resolveRecurringSchedule(Space $space, int $sourceId): RecurringSchedule
    {
        $schedule = RecurringSchedule::where('space_id', $space->id)
            ->with(['creditAccount', 'sourceAccount', 'destinationAccount', 'category', 'member'])
            ->findOrFail($sourceId);

        Gate::authorize('view', $schedule);

        if ($schedule->isArchived() || $schedule->status !== 'active') {
            throw ValidationException::withMessages([
                'source_id' => 'Jadwal pembayaran yang tidak aktif atau diarsipkan tidak dapat dikirim pengingat.',
            ]);
        }

        return $schedule;
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildCreditStatementContext(Space $space, CreditAccount $creditAccount, ?string $statementMonth): array
    {
        $month = $statementMonth ?: $space->now()->format('Y-m');
        $statement = $creditAccount->getStatementBill($month);

        if ((int) ($statement['pending_count'] ?? 0) <= 0 || (float) ($statement['total_pending'] ?? 0) <= 0) {
            throw ValidationException::withMessages([
                'source_id' => 'Tidak ada tagihan menunggu pembayaran pada periode ini.',
            ]);
        }

        $dueDate = $statement['due_date'];
        $lateInterest = (float) ($statement['estimated_late_interest'] ?? 0);
        $amount = round((float) ($statement['total_pending_with_late_interest'] ?: $statement['total_pending']), 2);

        $details = [
            'Jenis' => 'Tagihan Kartu / PayLater',
            'Akun Kredit' => $creditAccount->name,
            'Periode Tagihan' => (string) $statement['month_name'],
            'Item Belum Lunas' => $statement['pending_count'].' item',
            'Total Tagihan' => (string) $statement['formatted_total_pending'],
        ];

        if ($lateInterest > 0) {
            $details['Estimasi Bunga Terlambat'] = (string) $statement['formatted_estimated_late_interest'];
        }

        $details['Jatuh Tempo'] = $dueDate->translatedFormat('d M Y');

        return [
            'source_type' => self::SOURCE_CREDIT_STATEMENT,
            'source_id' => $creditAccount->id,
            'source_label' => 'Tagihan Kredit',
            'title' => Str::limit("Tagihan {$creditAccount->name} ({$statement['month_name']})", 150, ''),
            'amount' => $amount,
            'due_date' => $dueDate->toDateString(),
            'frequency' => 'monthly',
            'notes' => "Pengingat lembar tagihan {$creditAccount->name} periode {$statement['month_name']} ({$statement['pending_count']} item menunggu pembayaran).",
            'action_url' => route('credit.accounts.statement', [
                'creditAccount' => $creditAccount,
                'month' => $statement['month_year'],
            ]),
            'details' => $details,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildInstallmentContext(Space $space, Installment $installment): array
    {
        $plan = $installment->installmentPlan;
        $creditAccount = $plan?->creditAccount;
        $estimatedLate = $installment->estimatedLateInterest($space->now());
        $amount = round((float) $installment->total_amount + $estimatedLate, 2);

        $details = [
            'Jenis' => 'Cicilan Kredit',
            'Rencana Cicilan' => "{$plan->name} (#{$installment->installment_number}/{$plan->tenor})",
            'Pembiayaan' => $creditAccount?->name ?? '-',
            'Pokok Cicilan' => $installment->formatted_principal,
        ];

        if ((float) $installment->interest_amount > 0) {
            $details['Bunga'] = $installment->formatted_interest;
        }
        if ((float) $installment->fee_amount > 0) {
            $details['Biaya Admin'] = $installment->formatted_fee;
        }
        if ($estimatedLate > 0) {
            $decimals = fmod($estimatedLate, 1.0) == 0.0 ? 0 : 2;
            $details['Estimasi Bunga Terlambat'] = 'Rp '.number_format($estimatedLate, $decimals, ',', '.');
        }

        $details['Status'] = $installment->dueStatusLabel();
        $details['Jatuh Tempo'] = $installment->due_date->translatedFormat('d M Y');

        if ($plan->member) {
            $details['Anggota Terkait'] = $plan->member->name;
        }

        return [
            'source_type' => self::SOURCE_INSTALLMENT,
            'source_id' => $installment->id,
            'source_label' => 'Cicilan',
            'title' => Str::limit("Cicilan {$plan->name} (#{$installment->installment_number}/{$plan->tenor})", 150, ''),
            'amount' => $amount,
            'due_date' => $installment->due_date->toDateString(),
            'frequency' => 'once',
            'notes' => "Pengingat cicilan {$plan->name} termin ke-{$installment->installment_number} dari {$plan->tenor}"
                .($creditAccount ? " ({$creditAccount->name})" : '')
                .' jatuh tempo '.$installment->due_date->translatedFormat('d M Y').'.',
            'action_url' => route('credit.plans.show', $plan),
            'details' => $details,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildRecurringScheduleContext(RecurringSchedule $schedule): array
    {
        $amount = (float) ($schedule->amount ?? 0);
        if ($schedule->isCreditPayment() && $schedule->creditAccount) {
            $statementDue = (int) $schedule->creditAccount->statement_due_amount;
            $liability = (int) $schedule->creditAccount->currentLiability();
            $amount = (float) ($statementDue > 0 ? $statementDue : ($liability > 0 ? $liability : $amount));
        }

        $typeLabel = match ($schedule->type) {
            'transfer' => 'Transfer Terjadwal',
            'credit_payment' => 'Pembayaran Tagihan Kredit',
            default => 'Pengeluaran Terjadwal',
        };

        $dueDate = $schedule->next_due_date;
        $frequency = match ($schedule->frequency) {
            'daily' => 'daily',
            'weekly' => 'weekly',
            'monthly' => 'monthly',
            default => 'once',
        };

        $details = [
            'Jenis' => $typeLabel,
            'Nama Jadwal' => $schedule->name,
            'Frekuensi Jadwal' => $schedule->frequencyLabel(),
            'Jatuh Tempo' => $dueDate ? $dueDate->translatedFormat('d M Y') : '-',
        ];

        if ($schedule->creditAccount) {
            $details['Akun Kredit'] = $schedule->creditAccount->name;
        } elseif ($schedule->sourceAccount) {
            $details['Rekening Sumber'] = $schedule->sourceAccount->name;
        }

        if ($schedule->category) {
            $details['Kategori'] = $schedule->category->name;
        }

        if ($schedule->member) {
            $details['Anggota'] = $schedule->member->name;
        }

        return [
            'source_type' => self::SOURCE_RECURRING_SCHEDULE,
            'source_id' => $schedule->id,
            'source_label' => 'Pembayaran Jadwal',
            'title' => Str::limit("Jadwal: {$schedule->name}", 150, ''),
            'amount' => round($amount, 2),
            'due_date' => $dueDate?->toDateString(),
            'frequency' => $frequency,
            'notes' => "Pengingat {$typeLabel} \"{$schedule->name}\" jatuh tempo "
                .($dueDate ? $dueDate->translatedFormat('d M Y') : 'segera').'.',
            'action_url' => route('recurring.show', $schedule),
            'details' => $details,
        ];
    }

    /**
     * @param  array<string, string>  $details
     * @return array<string, string>
     */
    protected function mergeEditableDetails(
        array $details,
        float $amount,
        ?string $dueDate,
        string $channel,
        string $frequency
    ): array {
        $details['Saluran'] = match ($channel) {
            'email' => 'Email',
            'whatsapp' => 'WhatsApp',
            'both' => 'Email & WhatsApp',
            default => ucfirst($channel),
        };

        $details['Frekuensi Pengingat'] = match ($frequency) {
            'once' => 'Satu Kali',
            'daily' => 'Harian',
            'weekly' => 'Mingguan',
            'monthly' => 'Bulanan',
            default => ucfirst($frequency),
        };

        if ($amount > 0) {
            $decimals = fmod($amount, 1.0) == 0.0 ? 0 : 2;
            $details['Nominal'] = 'Rp '.number_format($amount, $decimals, ',', '.');
        }

        if ($dueDate) {
            $details['Jatuh Tempo'] = Carbon::parse($dueDate)->translatedFormat('d M Y');
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $results
     * @return array{0: string, 1: string}
     */
    protected function buildFeedbackMessage(
        bool $sendNow,
        bool $wasScheduledNow,
        ?Reminder $linkedReminder,
        array $results
    ): array {
        $parts = [];
        $hasFailure = false;

        if ($wasScheduledNow && $linkedReminder) {
            $parts[] = "Jadwal pengingat \"{$linkedReminder->title}\" disimpan.";
        }

        if ($sendNow) {
            foreach (['email', 'whatsapp'] as $key) {
                $res = $results[$key] ?? null;
                if (! is_array($res)) {
                    continue;
                }
                if (! ($res['success'] ?? false)) {
                    $hasFailure = true;
                }
                if (! empty($res['message'])) {
                    $parts[] = $res['message'];
                }
            }
        }

        return [
            $hasFailure ? 'warning' : 'success',
            implode(' ', $parts),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    protected function logReminderActivity(
        Space $space,
        User $user,
        string $action,
        string $description,
        Model $subject,
        ?Request $request,
        array $properties = []
    ): void {
        $label = match (true) {
            $subject instanceof Reminder => $subject->title,
            $subject instanceof CreditAccount => $subject->name,
            $subject instanceof RecurringSchedule => $subject->name,
            $subject instanceof Installment => $subject->installmentPlan?->name ?? ('Cicilan #'.$subject->installment_number),
            default => null,
        };

        $this->activityLog->log(
            module: 'reminder',
            action: $action,
            description: $description,
            space: $space,
            actor: $user,
            subject: $subject,
            subjectLabel: $label,
            properties: $properties,
            request: $request,
        );
    }
}
