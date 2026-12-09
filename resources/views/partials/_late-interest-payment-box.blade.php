@php
    $key = $key ?? 'lateInterest';
    $boxId = $boxId ?? ($key.'LateInterestBox');
    $toggleWrapId = $toggleWrapId ?? ($key.'LateToggleWrap');
    $toggleBtnId = $toggleBtnId ?? ($key.'LateToggleBtn');
    $closeBtnId = $closeBtnId ?? ($key.'LateCloseBtn');
    $noticeId = $noticeId ?? ($key.'LateNotice');
    $inputId = $inputId ?? ($key.'_late_interest_amount');
    $totalInputId = $totalInputId ?? ($key.'_late_total_amount');
    $totalWarnId = $totalWarnId ?? ($key.'_late_total_warn');
    $waiveId = $waiveId ?? ($key.'_waive_late');
    $totalOutflowId = $totalOutflowId ?? ($key.'TotalOutflowText');
    $title = $title ?? 'Denda / Bunga Keterlambatan';
    $outflowLabel = $outflowLabel ?? 'Total Keluar dari Rekening:';
    $outflowInputLabel = $outflowInputLabel ?? 'Total Dibayar / Keluar (Rp)';
    $initialOpen = (bool) ($initialOpen ?? false);
    $initialNotice = $initialNotice ?? '';
    $initialAmount = $initialAmount ?? 0;
    $initialTotalOutflowText = $initialTotalOutflowText ?? 'Rp 0';
    $recalculateFn = $recalculateFn ?? null;
    $toggleWaiveExpr = $recalculateFn
        ? "window.ArusLateInterest.toggleWaive('{$key}', this.checked, {$recalculateFn})"
        : "window.ArusLateInterest.toggleWaive('{$key}', this.checked)";
@endphp

<div id="{{ $toggleWrapId }}" class="{{ $initialOpen ? 'hidden' : '' }}">
    <button
        type="button"
        id="{{ $toggleBtnId }}"
        aria-expanded="{{ $initialOpen ? 'true' : 'false' }}"
        aria-controls="{{ $boxId }}"
        onclick="window.ArusLateInterest.openManualPanel('{{ $key }}')"
        class="w-full sm:w-auto min-h-[44px] sm:min-h-[36px] inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-charcoal bg-cream/40 hover:bg-cream border border-dashed border-line hover:border-forest/60 rounded-lg transition cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-forest"
    >
        <span aria-hidden="true">+</span>
        <span>Tambah Denda / Bunga Telat Manual</span>
    </button>
</div>

<div
    id="{{ $boxId }}"
    class="{{ $initialOpen ? '' : 'hidden' }} p-3.5 rounded-xl border border-amber-500/35 bg-amber-50/75 dark:bg-amber-950/25 space-y-2.5"
>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-bold text-amber-800 dark:text-amber-300">{{ $title }}</span>
        <div class="flex flex-wrap items-center gap-2">
            <label class="inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[28px] text-[11px] font-medium text-charcoal cursor-pointer">
                <input
                    type="checkbox"
                    name="waive_late_interest"
                    id="{{ $waiveId }}"
                    value="1"
                    onchange="{{ $toggleWaiveExpr }}"
                    class="rounded border-line text-forest focus:ring-forest"
                >
                <span>Bebaskan (Rp 0)</span>
            </label>
            <button
                type="button"
                id="{{ $closeBtnId }}"
                onclick="window.ArusLateInterest.closeManualPanel('{{ $key }}')"
                class="hidden min-h-[44px] sm:min-h-[28px] px-2.5 py-1 text-[11px] font-semibold text-charcoal/80 hover:text-charcoal border border-line rounded-md bg-panel hover:bg-cream transition cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-forest"
            >
                Tutup
            </button>
        </div>
    </div>

    <div id="{{ $noticeId }}" class="text-[11px] text-charcoal/85 leading-relaxed">{{ $initialNotice }}</div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-start">
        <div>
            <label for="{{ $inputId }}" class="block text-[11px] font-semibold text-charcoal mb-1">
                Denda / Bunga Telat (Rp)
            </label>
            <input
                type="number"
                name="late_interest_amount"
                id="{{ $inputId }}"
                min="0"
                step="any"
                value="{{ $initialAmount }}"
                oninput="window.ArusLateInterest.onLateInputChanged('{{ $key }}')"
                onfocus="this.select()"
                class="field-input w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 text-xs font-mono font-bold focus-visible:outline-2 focus-visible:outline-forest"
            >
        </div>

        <div>
            <label for="{{ $totalInputId }}" class="block text-[11px] font-semibold text-charcoal mb-1">
                {{ $outflowInputLabel }}
            </label>
            <input
                type="number"
                id="{{ $totalInputId }}"
                min="0"
                step="any"
                value="0"
                oninput="window.ArusLateInterest.onTotalInputChanged('{{ $key }}')"
                onblur="window.ArusLateInterest.onTotalInputBlur('{{ $key }}')"
                onfocus="this.select()"
                class="field-input w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 text-xs font-mono font-bold focus-visible:outline-2 focus-visible:outline-forest"
            >
            <div id="{{ $totalWarnId }}" class="hidden mt-1 text-[10.5px] font-medium text-red dark:text-red-300 leading-tight"></div>
        </div>
    </div>

    <p class="text-[10.5px] text-charcoal/75 leading-relaxed">
        Isi nominal denda langsung, atau ketik total yang dibayarkan di kolom kanan untuk menghitung selisih dendanya otomatis.
    </p>

    <div class="pt-2 border-t border-amber-500/25 flex items-center justify-between gap-2 text-xs">
        <span class="text-charcoal/85 font-semibold">{{ $outflowLabel }}</span>
        <span id="{{ $totalOutflowId }}" class="font-mono font-bold text-sm text-charcoal">{{ $initialTotalOutflowText }}</span>
    </div>
</div>
