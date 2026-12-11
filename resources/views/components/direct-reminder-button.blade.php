@props([
    'sourceType',
    'sourceId',
    'title',
    'sourceLabel',
    'sourceSubtitle' => null,
    'statementMonth' => null,
    'amount' => 0,
    'dueDate' => null,
    'dueDateLabel' => '-',
    'frequency' => 'once',
    'notes' => '',
    'linkedReminder' => null,
    'variant' => 'default',
    'label' => null,
])

@php
    $isScheduled = $linkedReminder !== null && (bool) $linkedReminder->is_active;
    $resolvedTitle = $linkedReminder?->title ?: $title;
    $resolvedAmount = $linkedReminder !== null && $linkedReminder->amount !== null ? (float) $linkedReminder->amount : (float) $amount;
    $resolvedDueDate = $linkedReminder?->due_date?->toDateString() ?: $dueDate;
    $resolvedDueDateLabel = $linkedReminder?->due_date
        ? $linkedReminder->due_date->translatedFormat('d M Y')
        : ($dueDateLabel ?: '-');
    $resolvedFrequency = $linkedReminder?->frequency ?: $frequency;
    $resolvedChannel = $linkedReminder?->channel ?: '';
    $resolvedTargetPhone = $linkedReminder?->target_phone ?: '';
    $resolvedTime = $linkedReminder?->reminder_time ?: '';
    $resolvedNotes = $linkedReminder?->notes ?: $notes;

    $defaultText = $label ?? ($isScheduled ? 'Terjadwal' : 'Ingatkan');
    $accessibleLabel = ($isScheduled ? 'Kelola atau kirim pengingat: ' : 'Kirim pengingat langsung: ') . $resolvedTitle;

    $stateClasses = $isScheduled
        ? 'border-emerald-700/40 dark:border-emerald-400/40 bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100/80 dark:hover:bg-emerald-950/50'
        : 'border-line bg-panel text-charcoal hover:text-forest hover:border-forest/40 hover:bg-cream';

    $sizeClasses = match ($variant) {
        'icon' => 'w-11 h-11 lg:w-8 lg:h-8 rounded-lg inline-flex items-center justify-center shrink-0',
        'compact' => 'min-h-[44px] lg:min-h-[36px] px-2.5 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center justify-center gap-1.5 whitespace-nowrap',
        default => 'min-h-[44px] sm:min-h-[36px] px-3 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center justify-center gap-1.5 whitespace-nowrap',
    };
@endphp

<button
    type="button"
    onclick="window.openDirectReminderModalFromButton(this)"
    data-direct-reminder-trigger="1"
    data-dr-key="{{ $sourceType }}:{{ $sourceId }}"
    data-dr-variant="{{ $variant }}"
    data-dr-source-type="{{ $sourceType }}"
    data-dr-source-id="{{ $sourceId }}"
    data-dr-statement-month="{{ $statementMonth ?? '' }}"
    data-dr-source-label="{{ $sourceLabel }}"
    data-dr-source-subtitle="{{ $sourceSubtitle ?? '' }}"
    data-dr-title="{{ $resolvedTitle }}"
    data-dr-amount="{{ $resolvedAmount }}"
    data-dr-due-date="{{ $resolvedDueDate ?? '' }}"
    data-dr-due-date-label="{{ $resolvedDueDateLabel }}"
    data-dr-frequency="{{ $resolvedFrequency }}"
    data-dr-channel="{{ $resolvedChannel }}"
    data-dr-target-phone="{{ $resolvedTargetPhone }}"
    data-dr-reminder-time="{{ $resolvedTime }}"
    data-dr-notes="{{ $resolvedNotes }}"
    data-dr-scheduled="{{ $isScheduled ? '1' : '0' }}"
    title="{{ $accessibleLabel }}"
    aria-label="{{ $accessibleLabel }}"
    {{ $attributes->merge(['class' => "{$sizeClasses} border transition cursor-pointer shadow-2xs {$stateClasses}"]) }}
>
    @if ($isScheduled)
        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0M3.124 7.5A8.969 8.969 0 0 1 5.292 3m13.416 0a8.969 8.969 0 0 1 2.168 4.5" />
        </svg>
    @else
        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
        </svg>
    @endif

    @if ($variant !== 'icon')
        <span data-dr-button-label>{{ $defaultText }}</span>
    @endif
</button>
