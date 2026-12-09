@php
    $prefix = $prefix ?? 'late_interest';
    $selectedType = old('late_interest_type', $typeValue ?? 'none');
    $rateVal = old('late_interest_rate', $rateValue ?? 0);
    $graceVal = old('late_grace_days', $graceValue ?? 0);
    $isFixedAmount = $selectedType === 'fixed_amount';
    $rateDecimals = $isFixedAmount ? 2 : 5;
    $subtitle = $subtitle ?? 'Jika pembayaran melewati tanggal jatuh tempo dan masa tenggang, sistem akan menghitung bunga atau denda keterlambatan otomatis saat pencatatan.';
@endphp

<div class="p-3.5 rounded-xl border border-line bg-cream/30 space-y-3" data-late-interest-config="{{ $prefix }}">
    <div>
        <div class="text-xs font-bold text-charcoal">Bunga / Denda Keterlambatan (Lewat Jatuh Tempo)</div>
        <p class="text-[11px] text-muted mt-0.5 leading-relaxed">{{ $subtitle }}</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="sm:col-span-1">
            <label for="{{ $prefix }}_type" class="block text-xs font-semibold text-charcoal mb-1">
                Skema Bunga Telat
            </label>
            <select
                name="late_interest_type"
                id="{{ $prefix }}_type"
                onchange="onLateInterestTypeChange('{{ $prefix }}')"
                class="field-select w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest cursor-pointer @error('late_interest_type') has-error @enderror"
            >
                <option value="none" {{ $selectedType === 'none' ? 'selected' : '' }}>Tanpa Bunga Telat</option>
                <option value="daily" {{ $selectedType === 'daily' ? 'selected' : '' }}>% per Hari</option>
                <option value="monthly" {{ $selectedType === 'monthly' ? 'selected' : '' }}>% per Bulan (per 30 hr)</option>
                <option value="fixed_once" {{ $selectedType === 'fixed_once' ? 'selected' : '' }}>% Flat Sekali Telat</option>
                <option value="fixed_amount" {{ $selectedType === 'fixed_amount' ? 'selected' : '' }}>Rp Tetap Sekali Telat</option>
            </select>
            @error('late_interest_type')
                <div class="mt-1 text-[11px] text-red">{{ $message }}</div>
            @enderror
        </div>

        <div id="{{ $prefix }}_rate_wrap" class="{{ $selectedType === 'none' ? 'hidden' : '' }}">
            <label for="{{ $prefix }}_rate" id="{{ $prefix }}_rate_label" class="block text-xs font-semibold text-charcoal mb-1">
                {{ $isFixedAmount ? 'Nominal Denda Tetap (Rp)' : 'Tarif Bunga (%)' }}
            </label>
            <input
                type="text"
                inputmode="decimal"
                name="late_interest_rate"
                id="{{ $prefix }}_rate"
                value="{{ (float) $rateVal > 0 ? rtrim(rtrim(number_format((float) $rateVal, $rateDecimals, ',', ''), '0'), ',') : '' }}"
                placeholder="{{ $isFixedAmount ? 'Contoh: 50000' : 'Contoh: 0,2 atau 2,5' }}"
                class="field-input w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal font-mono focus:outline-none focus:ring-1 focus:ring-forest @error('late_interest_rate') has-error @enderror"
            >
            <span id="{{ $prefix }}_rate_hint" class="text-[10px] text-muted block mt-0.5">
                {{ $isFixedAmount ? 'Nominal rupiah tetap satu kali jika melewati masa tenggang.' : 'Persentase dari nominal tagihan.' }}
            </span>
            @error('late_interest_rate')
                <div class="mt-1 text-[11px] text-red">{{ $message }}</div>
            @enderror
        </div>

        <div id="{{ $prefix }}_grace_wrap" class="{{ $selectedType === 'none' ? 'hidden' : '' }}">
            <label for="{{ $prefix }}_grace" class="block text-xs font-semibold text-charcoal mb-1">
                Masa Tenggang (Hari)
            </label>
            <input
                type="number"
                name="late_grace_days"
                id="{{ $prefix }}_grace"
                min="0"
                max="365"
                value="{{ (int) $graceVal }}"
                placeholder="0"
                class="field-input w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal font-mono focus:outline-none focus:ring-1 focus:ring-forest @error('late_grace_days') has-error @enderror"
            >
            <span class="text-[10px] text-muted block mt-0.5">0 = kena denda/bunga mulai H+1 tempo.</span>
            @error('late_grace_days')
                <div class="mt-1 text-[11px] text-red">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>

<script>
    if (typeof window.onLateInterestTypeChange !== 'function') {
        window.onLateInterestTypeChange = function (prefix) {
            const typeEl = document.getElementById(prefix + '_type');
            const rateWrap = document.getElementById(prefix + '_rate_wrap');
            const graceWrap = document.getElementById(prefix + '_grace_wrap');
            const rateLabel = document.getElementById(prefix + '_rate_label');
            const rateInput = document.getElementById(prefix + '_rate');
            const graceInput = document.getElementById(prefix + '_grace');
            const hintEl = document.getElementById(prefix + '_rate_hint');
            if (!typeEl || !rateWrap || !graceWrap) return;

            const val = typeEl.value;
            if (val === 'none') {
                rateWrap.classList.add('hidden');
                graceWrap.classList.add('hidden');
                if (rateInput) rateInput.disabled = true;
                if (graceInput) graceInput.disabled = true;
            } else {
                rateWrap.classList.remove('hidden');
                graceWrap.classList.remove('hidden');
                if (rateInput) rateInput.disabled = false;
                if (graceInput) graceInput.disabled = false;
                if (val === 'fixed_amount') {
                    if (rateLabel) rateLabel.textContent = 'Nominal Denda Tetap (Rp)';
                    if (rateInput) rateInput.placeholder = 'Contoh: 50000';
                    if (hintEl) hintEl.textContent = 'Nominal rupiah tetap satu kali jika melewati masa tenggang.';
                } else {
                    if (rateLabel) rateLabel.textContent = 'Tarif Bunga (%)';
                    if (rateInput) rateInput.placeholder = 'Contoh: 0,2 atau 2,5';
                    if (hintEl) {
                        if (val === 'daily') {
                            hintEl.textContent = 'Dikalikan jumlah hari melewati jatuh tempo + tenggang.';
                        } else if (val === 'monthly') {
                            hintEl.textContent = 'Dikalikan per periode 30 hari keterlambatan.';
                        } else {
                            hintEl.textContent = 'Dikenakan satu kali jika melewati masa tenggang.';
                        }
                    }
                }
            }
        };
    }
    document.addEventListener('DOMContentLoaded', function () {
        window.onLateInterestTypeChange('{{ $prefix }}');
    });
</script>
