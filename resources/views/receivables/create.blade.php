<x-layouts.app title="Catat Piutang & Talangan Baru">
    @php
        $selectedSourceId = old('source_account_id', $defaultAccount?->id ?? $sourceAccounts->first()?->id);
        $hasPersonalShareInitial = (float) old('personal_expense_amount', 0) > 0;
        $deductInitial = old('deduct_from_account', '1') === '1' || old('deduct_from_account') === true;
        $canUseMembers = ! $space->isPersonal() && $members->isNotEmpty();

        $orderedAccounts = collect($recentAccountIds)
            ->map(fn ($id) => $sourceAccounts->firstWhere('id', $id))
            ->filter()
            ->concat($sourceAccounts->whereNotIn('id', $recentAccountIds));
    @endphp

    <div class="max-w-3xl mx-auto">
        <div class="mb-6">
            <x-back-link :href="route('receivables.index')" label="Kembali ke Piutang &amp; Talangan" />
            <h1 class="font-serif text-2xl sm:text-3xl text-forest font-normal tracking-tight mt-2">
                Catat Piutang &amp; Talangan Baru
            </h1>
            <p class="text-xs text-muted mt-1 leading-relaxed">
                Catat uang yang dipinjamkan ke teman atau ditalangi dulu saat patungan. Saldo rekening asal berkurang tanpa merusak statistik pengeluaran atau anggaran bulanan.
            </p>
        </div>

        @if ($errors->any())
            <div class="mb-5 p-4 rounded-xl border border-rose-500/30 bg-rose-500/10 text-xs text-rose-700 dark:text-rose-300 space-y-1" role="alert">
                <div class="font-bold">Periksa kembali data yang Anda masukkan:</div>
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('receivables.store') }}" class="space-y-6" id="createReceivableForm">
            @csrf
            <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">

            <div class="panel-card p-5 sm:p-6 space-y-5">
                <div class="border-b border-line pb-3">
                    <h2 class="text-sm font-bold text-charcoal">Informasi Peminjam &amp; Keperluan</h2>
                </div>

                @if ($canUseMembers)
                    <div>
                        <label for="member_id" class="block text-xs font-bold text-charcoal mb-1.5">
                            Pilih Member Ruang (Opsional)
                        </label>
                        <select name="member_id" id="member_id" class="field-select w-full min-h-[44px]">
                            <option value="">-- Peminjam di luar daftar member --</option>
                            @foreach ($members as $member)
                                <option value="{{ $member->id }}" data-member-name="{{ $member->name }}" @selected((int) old('member_id') === $member->id)>
                                    {{ $member->name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-muted mt-1">Memilih member akan otomatis mengisi nama peminjam di bawah.</p>
                    </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="borrower_name" class="block text-xs font-bold text-charcoal mb-1.5">
                            Nama Peminjam / Teman <span class="text-red">*</span>
                        </label>
                        <input
                            type="text"
                            name="borrower_name"
                            id="borrower_name"
                            value="{{ old('borrower_name') }}"
                            placeholder="Contoh: Budi, Rina, Andi"
                            class="field-input w-full min-h-[44px] @error('borrower_name') has-error @enderror"
                            required
                            maxlength="255"
                        >
                        @error('borrower_name')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="borrower_contact" class="block text-xs font-bold text-charcoal mb-1.5">
                            Kontak / Rekening Teman (Opsional)
                        </label>
                        <input
                            type="text"
                            name="borrower_contact"
                            id="borrower_contact"
                            value="{{ old('borrower_contact') }}"
                            placeholder="Contoh: 0812-xxxx / BCA 1234"
                            class="field-input w-full min-h-[44px] @error('borrower_contact') has-error @enderror"
                            maxlength="255"
                        >
                        @error('borrower_contact')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="title" class="block text-xs font-bold text-charcoal mb-1.5">
                        Keperluan / Judul Piutang <span class="text-red">*</span>
                    </label>
                    <input
                        type="text"
                        name="title"
                        id="title"
                        value="{{ old('title') }}"
                        placeholder="Contoh: Talangan makan siang, Pinjam biaya service motor"
                        class="field-input w-full min-h-[44px] @error('title') has-error @enderror"
                        required
                        maxlength="255"
                    >
                    @error('title')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="principal_amount" class="block text-xs font-bold text-charcoal mb-1.5">
                            Nominal Piutang / Porsi Teman (Rp) <span class="text-red">*</span>
                        </label>
                        <input
                            type="text"
                            inputmode="numeric"
                            name="principal_amount"
                            id="principal_amount"
                            value="{{ old('principal_amount') }}"
                            placeholder="200000"
                            class="field-input money-input w-full min-h-[44px] font-mono @error('principal_amount') has-error @enderror"
                            required
                        >
                        @error('principal_amount')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="due_date" class="block text-xs font-bold text-charcoal mb-1.5">
                            Estimasi Tanggal Kembali (Opsional)
                        </label>
                        <input
                            type="date"
                            name="due_date"
                            id="due_date"
                            value="{{ old('due_date') }}"
                            class="field-input w-full min-h-[44px] @error('due_date') has-error @enderror"
                        >
                        <p class="text-[11px] text-muted mt-1">Dipakai untuk pengingat jatuh tempo dan proyeksi arus kas.</p>
                        @error('due_date')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="lent_date" class="block text-xs font-bold text-charcoal mb-1.5">
                            Tanggal Pinjam <span class="text-red">*</span>
                        </label>
                        <input
                            type="date"
                            name="lent_date"
                            id="lent_date"
                            value="{{ old('lent_date', $now->toDateString()) }}"
                            class="field-input w-full min-h-[44px] @error('lent_date') has-error @enderror"
                            required
                        >
                        @error('lent_date')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="lent_time" class="block text-xs font-bold text-charcoal mb-1.5">
                            Jam (Opsional)
                        </label>
                        <input
                            type="time"
                            name="lent_time"
                            id="lent_time"
                            value="{{ old('lent_time', $now->format('H:i')) }}"
                            class="field-input w-full min-h-[44px]"
                        >
                    </div>
                </div>
            </div>

            <div class="panel-card p-5 sm:p-6 space-y-5">
                <div class="border-b border-line pb-3 flex items-start justify-between gap-3 flex-wrap">
                    <div>
                        <h2 class="text-sm font-bold text-charcoal">Rekening Sumber &amp; Mutasi Saldo</h2>
                        <p class="text-[11px] text-muted mt-0.5">
                            Saat pengembalian nanti, teman Anda bebas mentransfer ke rekening atau dompet mana saja.
                        </p>
                    </div>
                </div>

                <label class="flex items-start gap-3 p-3 rounded-xl border border-line bg-cream/40 cursor-pointer">
                    <input type="hidden" name="deduct_from_account" value="0">
                    <input
                        type="checkbox"
                        name="deduct_from_account"
                        id="deduct_from_account"
                        value="1"
                        class="field-checkbox mt-0.5"
                        @checked($deductInitial)
                    >
                    <div class="min-w-0">
                        <span class="text-xs font-bold text-charcoal block">Potong saldo rekening sumber sekarang</span>
                        <span class="text-[11px] text-muted block mt-0.5 leading-relaxed">
                            Centang untuk pencatatan pinjaman baru yang uangnya keluar hari ini (saldo berkurang, tetapi tidak masuk pos Pengeluaran/Anggaran). Kosongkan bila hanya mencatat piutang lama yang uangnya sudah keluar sebelumnya.
                        </span>
                    </div>
                </label>

                <div id="sourceAccountSection">
                    <label for="source_account_id" class="block text-xs font-bold text-charcoal mb-1.5">
                        Rekening Sumber Dana <span id="sourceAccountRequiredMark" class="text-red {{ $deductInitial ? '' : 'hidden' }}">*</span>
                    </label>
                    <select
                        name="source_account_id"
                        id="source_account_id"
                        class="field-select w-full min-h-[44px] @error('source_account_id') has-error @enderror"
                        data-searchable-picker="true"
                    >
                        <option value="">-- Pilih rekening sumber --</option>
                        @foreach ($orderedAccounts as $acc)
                            <option value="{{ $acc->id }}" @selected((int) $selectedSourceId === $acc->id)>
                                {{ $acc->name }} ({{ $acc->typeLabel() }}) - Saldo: Rp {{ number_format($acc->currentBalance(), 0, ',', '.') }}
                            </option>
                        @endforeach
                    </select>
                    @error('source_account_id')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pt-3 border-t border-line space-y-3">
                    <label class="inline-flex items-center gap-2.5 cursor-pointer text-xs font-bold text-charcoal min-h-[36px]">
                        <input
                            type="checkbox"
                            id="toggleSplitBill"
                            class="field-checkbox"
                            @checked($hasPersonalShareInitial)
                        >
                        <span>Mode Talangan / Split Bill (sekalian catat porsi belanja pribadi Anda)</span>
                    </label>

                    <div id="splitBillPanel" class="{{ $hasPersonalShareInitial ? '' : 'hidden' }} p-4 rounded-xl bg-cream/40 border border-line space-y-4">
                        <p class="text-[11px] text-muted leading-relaxed m-0">
                            Contoh: total bayar makan malam Rp 150.000, bagian teman Rp 100.000 (masuk Piutang) dan bagian Anda sendiri Rp 50.000 (otomatis dicatat sebagai Pengeluaran biasa).
                        </p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="personal_expense_amount" class="block text-xs font-bold text-charcoal mb-1.5">
                                    Porsi Pengeluaran Pribadi (Rp)
                                </label>
                                <input
                                    type="text"
                                    inputmode="numeric"
                                    name="personal_expense_amount"
                                    id="personal_expense_amount"
                                    value="{{ old('personal_expense_amount', $hasPersonalShareInitial ? old('personal_expense_amount') : '') }}"
                                    placeholder="0"
                                    class="field-input money-input w-full min-h-[44px] font-mono @error('personal_expense_amount') has-error @enderror"
                                >
                                @error('personal_expense_amount')
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="expense_category_id" class="block text-xs font-bold text-charcoal mb-1.5">
                                    Kategori Pengeluaran Pribadi
                                </label>
                                <select
                                    name="expense_category_id"
                                    id="expense_category_id"
                                    class="field-select w-full min-h-[44px] @error('expense_category_id') has-error @enderror"
                                    data-category-picker="true"
                                >
                                    <option value="">-- Pilih kategori pengeluaran --</option>
                                    @foreach ($expenseCategories as $cat)
                                        <option value="{{ $cat->id }}" @selected((int) old('expense_category_id') === $cat->id)>
                                            {{ $cat->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('expense_category_id')
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="flex items-center justify-between text-xs pt-2 border-t border-line/70">
                            <span class="text-muted font-medium">Total dana keluar dari rekening asal:</span>
                            <span id="splitTotalPreview" class="font-mono font-bold text-charcoal">Rp 0</span>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="notes" class="block text-xs font-bold text-charcoal mb-1.5">
                        Catatan Tambahan (Opsional)
                    </label>
                    <textarea
                        name="notes"
                        id="notes"
                        rows="2"
                        placeholder="Catatan perjanjian atau rincian talangan..."
                        class="field-input w-full text-xs @error('notes') has-error @enderror"
                        maxlength="1000"
                    >{{ old('notes') }}</textarea>
                    @error('notes')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                <a href="{{ route('receivables.index') }}" class="btn-arus-secondary min-h-[44px] sm:min-h-[40px] justify-center">
                    Batal
                </a>
                <button type="submit" class="btn-arus-primary min-h-[44px] sm:min-h-[40px] justify-center">
                    Simpan Piutang
                </button>
            </div>
        </form>
    </div>

    @push('scripts')
    <script>
        (function () {
            const memberSelect = document.getElementById('member_id');
            const borrowerInput = document.getElementById('borrower_name');
            if (memberSelect && borrowerInput) {
                memberSelect.addEventListener('change', () => {
                    const opt = memberSelect.options[memberSelect.selectedIndex];
                    const mName = opt?.getAttribute('data-member-name');
                    if (mName) {
                        borrowerInput.value = mName;
                    }
                });
            }

            const deductCheckbox = document.getElementById('deduct_from_account');
            const splitCheckbox = document.getElementById('toggleSplitBill');
            const splitPanel = document.getElementById('splitBillPanel');
            const principalInput = document.getElementById('principal_amount');
            const personalInput = document.getElementById('personal_expense_amount');
            const splitPreview = document.getElementById('splitTotalPreview');
            const sourceReqMark = document.getElementById('sourceAccountRequiredMark');

            function parseAmount(raw) {
                const digits = String(raw || '').replace(/[^\d]/g, '');
                return digits ? parseInt(digits, 10) : 0;
            }

            function syncSplitPreview() {
                if (!splitPreview) return;
                const total = parseAmount(principalInput?.value) + (splitCheckbox?.checked ? parseAmount(personalInput?.value) : 0);
                splitPreview.textContent = 'Rp ' + total.toLocaleString('id-ID');
            }

            function syncDeductState() {
                const mustDeduct = Boolean(deductCheckbox?.checked);
                if (sourceReqMark) {
                    sourceReqMark.classList.toggle('hidden', !mustDeduct);
                }
                if (!mustDeduct && splitCheckbox?.checked) {
                    splitCheckbox.checked = false;
                    splitPanel?.classList.add('hidden');
                    if (personalInput) personalInput.value = '';
                }
                syncSplitPreview();
            }

            splitCheckbox?.addEventListener('change', () => {
                const enabled = splitCheckbox.checked;
                splitPanel?.classList.toggle('hidden', !enabled);
                if (enabled && deductCheckbox && !deductCheckbox.checked) {
                    deductCheckbox.checked = true;
                }
                if (!enabled && personalInput) {
                    personalInput.value = '';
                }
                syncDeductState();
            });

            deductCheckbox?.addEventListener('change', syncDeductState);
            principalInput?.addEventListener('input', syncSplitPreview);
            personalInput?.addEventListener('input', syncSplitPreview);
            syncSplitPreview();
        })();
    </script>
    @endpush
</x-layouts.app>
