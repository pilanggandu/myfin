<x-layouts.app title="Buat Jadwal Berulang">
    <div class="mb-6">
        <x-back-link :fallback="route('recurring.index')" label="Kembali ke daftar jadwal berulang" />
        <div class="text-[11px] font-bold tracking-[1.5px] text-muted uppercase mt-3">ARUS / RECURRING / TAMBAH</div>
        <h1 class="font-serif text-3xl sm:text-4xl text-forest font-normal tracking-tight mt-1 mb-1">
            Buat Jadwal Berulang Baru
        </h1>
        <p class="text-xs text-muted max-w-2xl">
            Atur pengeluaran berulang (Kas, Bank, E-Wallet, atau Kartu Kredit/PayLater), transfer berkala, maupun jadwal pembayaran tagihan kartu kredit. Saldo tidak berubah otomatis sebelum Anda menekan konfirmasi pencatatan.
        </p>
    </div>

    @if ($accounts->isEmpty() && $creditAccounts->isEmpty())
        <div class="panel-card p-8 text-center space-y-4 max-w-xl mx-auto border border-line rounded-2xl bg-panel">
            <div class="w-12 h-12 rounded-2xl bg-amber-500/10 text-amber-500 flex items-center justify-center mx-auto text-xl">
                ⚠️
            </div>
            <div>
                <h3 class="font-bold text-base text-charcoal">Belum Ada Rekening Aktif</h3>
                <p class="text-xs text-muted mt-1 max-w-md mx-auto">
                    Anda perlu memiliki setidaknya satu rekening aktif sebelum dapat membuat jadwal pengeluaran atau transfer berulang.
                </p>
            </div>
            <div class="pt-2">
                <a href="{{ route('accounts.create') }}" class="btn-arus-primary">
                    + Tambah Rekening Sekarang
                </a>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('recurring.store') }}" id="recurringForm" novalidate>
            @csrf

            <div class="w-full space-y-6">
                <!-- 1. Tipe Jadwal -->
                <div class="panel-card p-5 sm:p-6 rounded-2xl border border-line bg-panel space-y-4 shadow-xs">
                    <div class="text-[11px] font-bold tracking-wider text-muted uppercase">
                        1. JENIS JADWAL BERULANG
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <label class="cursor-pointer">
                            <input 
                                type="radio" 
                                name="type" 
                                value="expense" 
                                class="sr-only peer" 
                                {{ old('type', $defaultType) === 'expense' ? 'checked' : '' }}
                                onchange="onRecurringTypeChange('expense')"
                            />
                            <div class="p-4 rounded-xl border border-line bg-sidebar peer-checked:bg-panel peer-checked:border-forest peer-checked:ring-2 peer-checked:ring-forest/20 transition flex items-center gap-3 h-full min-h-[44px]">
                                <span class="text-2xl shrink-0">🏷️</span>
                                <div>
                                    <div class="font-bold text-xs text-charcoal">Tagihan Pengeluaran</div>
                                    <div class="text-[11px] text-muted">Langganan, sewa, listrik via Kas/Bank atau Kartu Kredit</div>
                                </div>
                            </div>
                        </label>

                        <label class="cursor-pointer">
                            <input 
                                type="radio" 
                                name="type" 
                                value="transfer" 
                                class="sr-only peer" 
                                {{ old('type', $defaultType) === 'transfer' ? 'checked' : '' }}
                                onchange="onRecurringTypeChange('transfer')"
                            />
                            <div class="p-4 rounded-xl border border-line bg-sidebar peer-checked:bg-panel peer-checked:border-forest peer-checked:ring-2 peer-checked:ring-forest/20 transition flex items-center gap-3 h-full min-h-[44px]">
                                <span class="text-2xl shrink-0">⇄</span>
                                <div>
                                    <div class="font-bold text-xs text-charcoal">Transfer Berulang</div>
                                    <div class="text-[11px] text-muted">Rotasi kas rutin antar-rekening sendiri</div>
                                </div>
                            </div>
                        </label>

                        <label class="cursor-pointer">
                            <input 
                                type="radio" 
                                name="type" 
                                value="credit_payment" 
                                class="sr-only peer" 
                                {{ old('type', $defaultType) === 'credit_payment' ? 'checked' : '' }}
                                onchange="onRecurringTypeChange('credit_payment')"
                            />
                            <div class="p-4 rounded-xl border border-line bg-sidebar peer-checked:bg-panel peer-checked:border-forest peer-checked:ring-2 peer-checked:ring-forest/20 transition flex items-center gap-3 h-full min-h-[44px]">
                                <span class="text-2xl shrink-0">💳</span>
                                <div>
                                    <div class="font-bold text-xs text-charcoal">Bayar Tagihan Kredit</div>
                                    <div class="text-[11px] text-muted">Jadwal pelunasan rutin Kartu Kredit atau PayLater</div>
                                </div>
                            </div>
                        </label>
                    </div>
                    @error('type')
                        <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                    @enderror
                </div>

                <!-- 2. Informasi Utama Jadwal -->
                <div class="panel-card p-5 sm:p-6 rounded-2xl border border-line bg-panel space-y-4 shadow-xs">
                    <div class="text-[11px] font-bold tracking-wider text-muted uppercase">
                        2. INFORMASI JADWAL
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label for="recurringName" class="block text-xs font-bold text-charcoal mb-1">
                                Nama Jadwal <span class="text-rose-500">*</span>
                            </label>
                            <input 
                                type="text" 
                                name="name" 
                                id="recurringName" 
                                value="{{ old('name') }}"
                                placeholder="Contoh: Langganan Netflix, Tagihan Internet IndiHome, Uang Bulanan" 
                                class="field-input w-full text-xs" 
                                required 
                            />
                            @error('name')
                                <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                            @enderror
                        </div>

                        <div>
                            <label for="recurringMember" class="block text-xs font-bold text-charcoal mb-1">
                                Pihak / Member (Opsional)
                            </label>
                            <select name="member_id" id="recurringMember" class="field-select w-full text-xs">
                                <option value="">Tanpa Member (Umum)</option>
                                @foreach ($members as $m)
                                    <option value="{{ $m->id }}" {{ (string)old('member_id') === (string)$m->id ? 'selected' : '' }}>
                                        {{ $m->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('member_id')
                                <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                            @enderror
                        </div>

                        <div>
                            <label for="recurringFrequency" class="block text-xs font-bold text-charcoal mb-1">
                                Frekuensi Perulangan <span class="text-rose-500">*</span>
                            </label>
                            <select name="frequency" id="recurringFrequency" class="field-select w-full text-xs" required>
                                <option value="monthly" {{ old('frequency', 'monthly') === 'monthly' ? 'selected' : '' }}>Bulanan (Setiap Bulan)</option>
                                <option value="weekly" {{ old('frequency') === 'weekly' ? 'selected' : '' }}>Mingguan (Setiap Minggu)</option>
                                <option value="yearly" {{ old('frequency') === 'yearly' ? 'selected' : '' }}>Tahunan (Setiap Tahun)</option>
                            </select>
                            @error('frequency')
                                <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <!-- 3. Alur Rekening & Kategori -->
                <div class="panel-card p-5 sm:p-6 rounded-2xl border border-line bg-panel space-y-4 shadow-xs">
                    <div class="text-[11px] font-bold tracking-wider text-muted uppercase">
                        3. REKENING & POS KEUANGAN
                    </div>

                    <!-- Blok Expense -->
                    <div id="expenseFields" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="expenseCategory" class="block text-xs font-bold text-charcoal mb-1">
                                Pos / Kategori Pengeluaran <span class="text-rose-500">*</span>
                            </label>
                            <select name="category_id" id="expenseCategory" class="field-select w-full text-xs">
                                <option value="">Pilih Kategori...</option>
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat->id }}" {{ (string)old('category_id') === (string)$cat->id ? 'selected' : '' }}>
                                        {{ $cat->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('category_id')
                                <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                            @enderror
                        </div>

                        <div>
                            <label for="sourceAccountExpense" class="block text-xs font-bold text-charcoal mb-1">
                                Rekening Sumber Pembayaran <span class="text-[10px] text-muted font-normal">(Opsional / Fleksibel)</span>
                            </label>
                            <select name="source_account_id" id="sourceAccountExpense" class="field-select w-full text-xs">
                                <option value="">Pilih saat bayar (Rekening Fleksibel)</option>
                                @if ($liquidAccounts->isNotEmpty())
                                    <optgroup label="Kas, Bank, E-Wallet &amp; Investasi">
                                        @foreach ($liquidAccounts as $acc)
                                            <option value="{{ $acc->id }}" {{ (string)old('source_account_id') === (string)$acc->id ? 'selected' : '' }}>
                                                {{ $acc->name }}{{ $acc->is_default ? ' (Default)' : '' }} (Rp {{ number_format($acc->currentBalance(), 0, ',', '.') }})
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @php
                                    $creditExpenseAccounts = $accounts->filter(fn ($acc) => $acc->isCreditSpendAccount() && $acc->creditAccount);
                                @endphp
                                @if ($creditExpenseAccounts->isNotEmpty())
                                    <optgroup label="Kartu Kredit &amp; PayLater (Masuk Lembar Tagihan)">
                                        @foreach ($creditExpenseAccounts as $acc)
                                            <option value="{{ $acc->id }}" {{ (string)old('source_account_id') === (string)$acc->id ? 'selected' : '' }}>
                                                💳 {{ $acc->creditAccount->name }} (Sisa Limit: {{ $acc->creditAccount->formatted_available_limit }})
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                            <div class="text-[11px] text-muted mt-1">
                                Kosongkan jika ingin memilih rekening saat konfirmasi tiba. Jika memakai Kartu Kredit atau PayLater, transaksi otomatis tercatat di Lembar Tagihan saat dikonfirmasi.
                            </div>
                            @error('source_account_id')
                                <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <!-- Blok Transfer -->
                    <div id="transferFields" class="hidden space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="sourceAccountTransfer" class="block text-xs font-bold text-charcoal mb-1">
                                    Dari Rekening (Asal) <span class="text-rose-500">*</span>
                                </label>
                                <select name="source_account_id" id="sourceAccountTransfer" class="field-select w-full text-xs" onchange="syncTransferAccounts()" disabled>
                                    <option value="">Pilih Rekening Asal...</option>
                                    @foreach ($liquidAccounts as $acc)
                                        <option value="{{ $acc->id }}" {{ (string)old('source_account_id') === (string)$acc->id ? 'selected' : '' }}>
                                            {{ $acc->name }}{{ $acc->is_default ? ' (Default)' : '' }} (Rp {{ number_format($acc->currentBalance(), 0, ',', '.') }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="destinationAccountTransfer" class="block text-xs font-bold text-charcoal mb-1">
                                    Ke Rekening (Tujuan) <span class="text-rose-500">*</span>
                                </label>
                                <select name="destination_account_id" id="destinationAccountTransfer" class="field-select w-full text-xs" onchange="syncTransferAccounts()" disabled>
                                    <option value="">Pilih Rekening Tujuan...</option>
                                    @foreach ($liquidAccounts as $acc)
                                        <option value="{{ $acc->id }}" {{ (string)old('destination_account_id') === (string)$acc->id ? 'selected' : '' }}>
                                            {{ $acc->name }} (Rp {{ number_format($acc->currentBalance(), 0, ',', '.') }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('destination_account_id')
                                    <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div id="transferSameAccountAlert" class="hidden p-2.5 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-600 dark:text-amber-400 text-xs font-semibold flex items-center gap-2">
                            <svg class="w-4 h-4 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                            </svg>
                            <span>Rekening tujuan transfer tidak boleh sama dengan rekening asal.</span>
                        </div>
                    </div>

                    <!-- Blok Pembayaran Tagihan Kredit -->
                    <div id="creditPaymentFields" class="hidden space-y-3">
                        @if ($creditAccounts->isEmpty())
                            <div class="p-4 rounded-xl border border-amber-500/30 bg-amber-500/10 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <div class="font-bold text-charcoal">Belum Ada Akun Kartu Kredit atau PayLater Aktif</div>
                                    <p class="text-[11px] text-muted mt-0.5">Tambahkan kartu kredit atau paylater terlebih dahulu untuk menjadwalkan pembayaran tagihannya.</p>
                                </div>
                                <a href="{{ route('credit.index', ['tab' => 'accounts']) }}" class="btn-arus-secondary text-xs font-bold min-h-[44px] px-3 shrink-0">
                                    + Tambah Akun Kredit
                                </a>
                            </div>
                        @endif

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="creditAccountSelect" class="block text-xs font-bold text-charcoal mb-1">
                                    Kartu Kredit / PayLater Tujuan <span class="text-rose-500">*</span>
                                </label>
                                <select name="credit_account_id" id="creditAccountSelect" class="field-select w-full text-xs" onchange="onCreditAccountSelectChange()" disabled>
                                    <option value="">Pilih Kartu Kredit / PayLater...</option>
                                    @foreach ($creditAccounts as $ca)
                                        <option 
                                            value="{{ $ca->id }}" 
                                            data-due-day="{{ $ca->due_day ?? '' }}"
                                            data-liability="{{ $ca->formatted_liability }}"
                                            {{ (string)old('credit_account_id', $defaultCreditAccountId) === (string)$ca->id ? 'selected' : '' }}
                                        >
                                            💳 {{ $ca->name }}{{ $ca->isSharedFacility() ? ' [' . $ca->creditFacility?->name . ']' : '' }} (Kewajiban: {{ $ca->formatted_liability }})
                                        </option>
                                    @endforeach
                                </select>
                                <div id="creditAccountDueHint" class="text-[11px] text-muted mt-1">
                                    Pilih kartu atau akun kredit yang tagihannya akan dibayar secara berkala.
                                </div>
                                @error('credit_account_id')
                                    <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                                @enderror
                            </div>

                            <div>
                                <label for="sourceAccountCreditPayment" class="block text-xs font-bold text-charcoal mb-1">
                                    Rekening Kas / Bank Pembayar <span class="text-[10px] text-muted font-normal">(Opsional / Fleksibel)</span>
                                </label>
                                <select name="source_account_id" id="sourceAccountCreditPayment" class="field-select w-full text-xs" disabled>
                                    <option value="">Pilih saat bayar (Rekening Fleksibel)</option>
                                    @foreach ($billPaymentAccounts as $acc)
                                        <option value="{{ $acc->id }}" {{ (string)old('source_account_id') === (string)$acc->id ? 'selected' : '' }}>
                                            {{ $acc->name }}{{ $acc->is_default ? ' (Default)' : '' }} (Rp {{ number_format($acc->currentBalance(), 0, ',', '.') }})
                                        </option>
                                    @endforeach
                                </select>
                                <div class="text-[11px] text-muted mt-1">
                                    Saat dikonfirmasi, saldo rekening ini berkurang dan kewajiban kartu kredit ikut lunas.
                                </div>
                                @error('source_account_id')
                                    <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Nominal & Waktu Jatuh Tempo -->
                <div class="panel-card p-5 sm:p-6 rounded-2xl border border-line bg-panel space-y-4 shadow-xs">
                    <div class="text-[11px] font-bold tracking-wider text-muted uppercase">
                        4. NOMINAL & PERIODE WAKTU
                    </div>

                    <div class="space-y-4">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                                <label for="recurringAmount" class="block text-xs font-bold text-charcoal">
                                    Nominal Transaksi (Rp)
                                </label>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input 
                                        type="checkbox" 
                                        name="is_variable_amount" 
                                        id="toggleVariableAmount" 
                                        value="1" 
                                        class="rounded border-line text-forest focus:ring-forest"
                                        {{ old('is_variable_amount') ? 'checked' : '' }}
                                        onchange="onToggleVariable(this.checked)"
                                    />
                                    <span class="text-xs text-muted font-normal">Nominal Fleksibel (diisi saat konfirmasi)</span>
                                </label>
                            </div>

                            <input 
                                type="number" 
                                name="amount" 
                                id="recurringAmount" 
                                min="1" 
                                value="{{ old('amount') }}"
                                placeholder="Contoh: 150000" 
                                class="field-input w-full text-xs font-mono font-bold"
                                onfocus="this.select()"
                                onclick="this.select()"
                            />
                            @error('amount')
                                <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                            @enderror
                            <div class="text-[11px] text-muted mt-1" id="amountHelper">
                                Masukkan nominal rupiah tetap. Untuk tagihan seperti listrik yang nilainya berubah, aktifkan opsi nominal fleksibel.
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="recurringStartDate" class="block text-xs font-bold text-charcoal mb-1">
                                    Tanggal Mulai / Jatuh Tempo Pertama <span class="text-rose-500">*</span>
                                </label>
                                <input 
                                    type="date" 
                                    name="start_date" 
                                    id="recurringStartDate" 
                                    value="{{ old('start_date', (app('currentSpace') ? app('currentSpace')->now() : now())->format('Y-m-d')) }}" 
                                    class="field-input w-full text-xs" 
                                    required 
                                />
                                <div class="text-[11px] text-muted mt-1">
                                    Tanggal ini menetapkan hari patokan perulangan (misal tgl 31 akan otomatis menyesuaikan pada bulan pendek).
                                </div>
                                @error('start_date')
                                    <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                                @enderror
                            </div>

                            <div>
                                <label for="recurringEndDate" class="block text-xs font-bold text-charcoal mb-1">
                                    Tanggal Berakhir (Opsional)
                                </label>
                                <input 
                                    type="date" 
                                    name="end_date" 
                                    id="recurringEndDate" 
                                    value="{{ old('end_date') }}" 
                                    class="field-input w-full text-xs" 
                                />
                                <div class="text-[11px] text-muted mt-1">
                                    Kosongkan jika jadwal berlangsung seterusnya tanpa batas akhir.
                                </div>
                                @error('end_date')
                                    <div class="field-error mt-1 text-xs text-rose-500">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div>
                            <label for="recurringDescription" class="block text-xs font-bold text-charcoal mb-1">
                                Catatan Tambahan (Opsional)
                            </label>
                            <textarea 
                                name="description" 
                                id="recurringDescription" 
                                rows="2" 
                                placeholder="Nomor pelanggan, tautan portal pembayaran, atau rincian lainnya..." 
                                class="field-input w-full text-xs"
                            >{{ old('description') }}</textarea>
                        </div>

                        @include('partials._late-interest-fields', [
                            'prefix' => 'recurring_late_interest',
                            'typeValue' => 'none',
                            'rateValue' => 0,
                            'graceValue' => 0,
                            'subtitle' => 'Opsional: kenakan bunga keterlambatan otomatis jika konfirmasi pembayaran melewati jatuh tempo dan masa tenggang.',
                        ])
                    </div>
                </div>

                <!-- Tombol Aksi -->
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 sm:gap-3 pt-2">
                    <button type="submit" class="btn-arus-primary min-h-[44px] px-6 text-xs font-bold cursor-pointer">
                        + Simpan Jadwal Berulang
                    </button>
                    <x-back-link :fallback="route('recurring.index')" variant="button" class="btn-arus-secondary min-h-[44px] px-5 text-xs font-bold">
                        Batal
                    </x-back-link>
                </div>
            </div>
        </form>
    @endif

    <script>
        let currentType = '{{ old('type', $defaultType) }}';

        function onRecurringTypeChange(type) {
            currentType = type;
            const expFields = document.getElementById('expenseFields');
            const trfFields = document.getElementById('transferFields');
            const ccFields = document.getElementById('creditPaymentFields');
            const expSource = document.getElementById('sourceAccountExpense');
            const expCat = document.getElementById('expenseCategory');
            const trfSource = document.getElementById('sourceAccountTransfer');
            const trfDest = document.getElementById('destinationAccountTransfer');
            const ccSelect = document.getElementById('creditAccountSelect');
            const ccSource = document.getElementById('sourceAccountCreditPayment');

            expFields.classList.add('hidden');
            trfFields.classList.add('hidden');
            if (ccFields) ccFields.classList.add('hidden');

            if (expSource) expSource.disabled = true;
            if (expCat) expCat.disabled = true;
            if (trfSource) trfSource.disabled = true;
            if (trfDest) trfDest.disabled = true;
            if (ccSelect) ccSelect.disabled = true;
            if (ccSource) ccSource.disabled = true;

            if (type === 'transfer') {
                trfFields.classList.remove('hidden');
                if (trfSource) trfSource.disabled = false;
                if (trfDest) trfDest.disabled = false;
                syncTransferAccounts();
            } else if (type === 'credit_payment') {
                if (ccFields) ccFields.classList.remove('hidden');
                if (ccSelect) ccSelect.disabled = false;
                if (ccSource) ccSource.disabled = false;
                onCreditAccountSelectChange();
            } else {
                expFields.classList.remove('hidden');
                if (expSource) expSource.disabled = false;
                if (expCat) expCat.disabled = false;
            }
        }

        function onCreditAccountSelectChange() {
            const ccSelect = document.getElementById('creditAccountSelect');
            const hintEl = document.getElementById('creditAccountDueHint');
            if (!ccSelect || !hintEl) return;

            const opt = ccSelect.options[ccSelect.selectedIndex];
            if (!opt || !opt.value) {
                hintEl.textContent = 'Pilih kartu atau akun kredit yang tagihannya akan dibayar secara berkala.';
                return;
            }

            const dueDay = opt.dataset.dueDay;
            const liability = opt.dataset.liability;
            const dueText = dueDay ? 'Jatuh tempo kartu setiap tanggal ' + dueDay + '. ' : '';
            hintEl.textContent = dueText + 'Sisa kewajiban saat ini: ' + (liability || 'Rp 0') + '.';
        }

        function onToggleVariable(isVariable) {
            const amountInput = document.getElementById('recurringAmount');
            const helper = document.getElementById('amountHelper');
            if (isVariable) {
                amountInput.value = '';
                amountInput.disabled = true;
                amountInput.classList.add('opacity-50');
                helper.textContent = 'Nominal fleksibel aktif: Anda akan memasukkan nominal riil saat mengonfirmasi tagihan.';
            } else {
                amountInput.disabled = false;
                amountInput.classList.remove('opacity-50');
                helper.textContent = 'Masukkan nominal rupiah tetap untuk setiap periode.';
            }
        }

        function syncTransferAccounts() {
            const src = document.getElementById('sourceAccountTransfer');
            const dst = document.getElementById('destinationAccountTransfer');
            const alertEl = document.getElementById('transferSameAccountAlert');
            if (!src || !dst) return;

            const srcVal = src.value;
            const dstVal = dst.value;

            for (let i = 0; i < dst.options.length; i++) {
                const opt = dst.options[i];
                if (!opt.value) continue;
                if (srcVal && opt.value === srcVal) {
                    opt.disabled = true;
                    if (opt.selected) dst.value = '';
                } else {
                    opt.disabled = false;
                }
            }

            for (let i = 0; i < src.options.length; i++) {
                const opt = src.options[i];
                if (!opt.value) continue;
                if (dstVal && opt.value === dstVal) {
                    opt.disabled = true;
                    if (opt.selected) src.value = '';
                } else {
                    opt.disabled = false;
                }
            }

            if (alertEl) {
                if (src.value && dst.value && src.value === dst.value) {
                    alertEl.classList.remove('hidden');
                } else {
                    alertEl.classList.add('hidden');
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            onRecurringTypeChange(currentType);
            const toggle = document.getElementById('toggleVariableAmount');
            if (toggle) onToggleVariable(toggle.checked);

            const form = document.getElementById('recurringForm');
            if (form) {
                form.addEventListener('submit', function(e) {
                    if (currentType === 'transfer') {
                        const src = document.getElementById('sourceAccountTransfer');
                        const dst = document.getElementById('destinationAccountTransfer');
                        if (src && dst && (!src.value || !dst.value || src.value === dst.value)) {
                            e.preventDefault();
                            const alertEl = document.getElementById('transferSameAccountAlert');
                            if (alertEl) alertEl.classList.remove('hidden');
                            if (src.value === dst.value || !dst.value) {
                                dst.focus();
                            } else {
                                src.focus();
                            }
                            return false;
                        }
                    }
                });
            }
        });
    </script>
</x-layouts.app>
