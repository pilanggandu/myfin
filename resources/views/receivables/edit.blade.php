<x-layouts.app title="Ubah Detail Piutang">
    @php
        $canUseMembers = ! $space->isPersonal() && $members->isNotEmpty();
        $hasDisbursementTx = $receivable->disbursement_transaction_id !== null;
    @endphp

    <div class="max-w-2xl mx-auto">
        <div class="mb-6">
            <x-back-link :href="route('receivables.show', $receivable)" label="Kembali ke Detail Piutang" />
            <h1 class="font-serif text-2xl sm:text-3xl text-forest font-normal tracking-tight mt-2">
                Ubah Detail Piutang
            </h1>
            <p class="text-xs text-muted mt-1 leading-relaxed">
                Perbarui nama peminjam, kontak, estimasi jatuh tempo, atau catatan piutang <strong>{{ $receivable->title }}</strong>.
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

        <form method="POST" action="{{ route('receivables.update', $receivable) }}" class="panel-card p-5 sm:p-6 space-y-5">
            @csrf
            @method('PUT')

            @if ($canUseMembers)
                <div>
                    <label for="member_id" class="block text-xs font-bold text-charcoal mb-1.5">
                        Member Terkait (Opsional)
                    </label>
                    <select name="member_id" id="member_id" class="field-select w-full min-h-[44px]">
                        <option value="">-- Bukan member ruang --</option>
                        @foreach ($members as $member)
                            <option value="{{ $member->id }}" @selected((int) old('member_id', $receivable->member_id) === $member->id)>
                                {{ $member->name }}
                            </option>
                        @endforeach
                    </select>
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
                        value="{{ old('borrower_name', $receivable->borrower_name) }}"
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
                        Kontak / Rekening Teman
                    </label>
                    <input
                        type="text"
                        name="borrower_contact"
                        id="borrower_contact"
                        value="{{ old('borrower_contact', $receivable->borrower_contact) }}"
                        class="field-input w-full min-h-[44px] @error('borrower_contact') has-error @enderror"
                        maxlength="255"
                    >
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
                    value="{{ old('title', $receivable->title) }}"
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
                        Nominal Pokok Piutang (Rp)
                    </label>
                    @if ($hasDisbursementTx)
                        <input
                            type="text"
                            value="Rp {{ number_format($receivable->principal_amount, 0, ',', '.') }}"
                            class="field-input w-full min-h-[44px] font-mono bg-cream/60 text-muted cursor-not-allowed"
                            disabled
                        >
                        <p class="text-[11px] text-muted mt-1">
                            Pokok terkunci karena terhubung ke mutasi kas sumber. Untuk membetulkan nominal pencairan, batalkan piutang dan catat ulang.
                        </p>
                    @else
                        <input
                            type="text"
                            inputmode="numeric"
                            name="principal_amount"
                            id="principal_amount"
                            value="{{ old('principal_amount', (int) round($receivable->principal_amount)) }}"
                            class="field-input money-input w-full min-h-[44px] font-mono @error('principal_amount') has-error @enderror"
                            required
                        >
                        @error('principal_amount')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    @endif
                </div>

                <div>
                    <label for="lent_date" class="block text-xs font-bold text-charcoal mb-1.5">
                        Tanggal Pinjam <span class="text-red">*</span>
                    </label>
                    @if ($hasDisbursementTx)
                        <input type="hidden" name="lent_date" value="{{ $receivable->lent_date->toDateString() }}">
                        <input
                            type="date"
                            value="{{ $receivable->lent_date->toDateString() }}"
                            class="field-input w-full min-h-[44px] bg-cream/60 text-muted cursor-not-allowed"
                            disabled
                        >
                    @else
                        <input
                            type="date"
                            name="lent_date"
                            id="lent_date"
                            value="{{ old('lent_date', $receivable->lent_date->toDateString()) }}"
                            class="field-input w-full min-h-[44px] @error('lent_date') has-error @enderror"
                            required
                        >
                        @error('lent_date')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    @endif
                </div>
            </div>

            <div>
                <label for="due_date" class="block text-xs font-bold text-charcoal mb-1.5">
                    Estimasi Tanggal Jatuh Tempo (Opsional)
                </label>
                <input
                    type="date"
                    name="due_date"
                    id="due_date"
                    value="{{ old('due_date', $receivable->due_date?->toDateString()) }}"
                    class="field-input w-full min-h-[44px] @error('due_date') has-error @enderror"
                >
                @error('due_date')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="notes" class="block text-xs font-bold text-charcoal mb-1.5">
                    Catatan Tambahan
                </label>
                <textarea
                    name="notes"
                    id="notes"
                    rows="3"
                    class="field-input w-full text-xs @error('notes') has-error @enderror"
                    maxlength="1000"
                >{{ old('notes', $receivable->notes) }}</textarea>
            </div>

            <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 pt-2 border-t border-line">
                <a href="{{ route('receivables.show', $receivable) }}" class="btn-arus-secondary min-h-[44px] sm:min-h-[40px] justify-center">
                    Batal
                </a>
                <button type="submit" class="btn-arus-primary min-h-[44px] sm:min-h-[40px] justify-center">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</x-layouts.app>
