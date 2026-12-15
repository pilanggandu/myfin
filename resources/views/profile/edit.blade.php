<x-layouts.app title="Pengaturan Profil">
    <div class="mb-6">
        <h1 class="font-serif text-3xl sm:text-4xl text-charcoal font-normal tracking-tight mb-1">
            Pengaturan Profil Akun
        </h1>
        <p class="text-xs text-muted">Perbarui identitas diri, kata sandi keamanan, dan preferensi tema tampilan.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Informasi Profil -->
        <x-panel title="Informasi Akun">
            <form method="POST" action="{{ route('profile.update') }}" novalidate>
                @csrf
                @method('PATCH')

                <x-input 
                    name="name" 
                    label="Nama Lengkap" 
                    :value="$user->name" 
                    required 
                />

                <x-input 
                    name="email" 
                    label="Alamat Email" 
                    type="email" 
                    :value="$user->email" 
                    required 
                />

                <div class="pt-3">
                    <x-button type="submit" variant="primary">
                        Perbarui Informasi
                    </x-button>
                </div>
            </form>
        </x-panel>

        <div id="password-section">
            <x-panel :title="$user->has_password ? 'Ubah Kata Sandi' : 'Buat Kata Sandi Akun'" :subtitle="!$user->has_password ? 'Akun Anda belum memiliki kata sandi mandiri. Buat kata sandi agar dapat masuk menggunakan email dan password.' : 'Perbarui kata sandi untuk mengamankan akun Anda.'">
            <form method="POST" action="{{ route('profile.password') }}" novalidate>
                @csrf
                @method('PUT')

                @if (! $user->has_password)
                    <div class="mb-4 p-3 rounded-lg bg-forest-light border border-forest/20 text-xs text-forest">
                        Akun Anda didaftarkan melalui Google SSO. Tentukan kata sandi agar Anda juga dapat masuk menggunakan alamat email dan kata sandi tanpa Google.
                    </div>
                @else
                    <x-input 
                        name="current_password" 
                        label="Kata Sandi Saat Ini" 
                        type="password" 
                        required 
                        autocomplete="current-password"
                        placeholder="Masukkan kata sandi saat ini" 
                    />
                @endif

                <x-input 
                    name="password" 
                    :label="$user->has_password ? 'Kata Sandi Baru' : 'Kata Sandi'" 
                    type="password" 
                    required 
                    autocomplete="new-password"
                    placeholder="Minimal 8 karakter" 
                />

                <x-input 
                    name="password_confirmation" 
                    :label="$user->has_password ? 'Konfirmasi Kata Sandi Baru' : 'Ulangi Kata Sandi'" 
                    type="password" 
                    required 
                    autocomplete="new-password"
                    :placeholder="$user->has_password ? 'Ulangi kata sandi baru' : 'Ulangi kata sandi'" 
                />

                <div class="pt-3">
                    <x-button type="submit" variant="primary">
                        {{ $user->has_password ? 'Ubah Kata Sandi' : 'Simpan Kata Sandi' }}
                    </x-button>
                </div>
            </form>
        </x-panel>
        </div>

        <div class="lg:col-span-2">
            <x-panel title="Metode Masuk & Akun Terhubung" subtitle="Kelola integrasi login sosial untuk masuk ke akun ARUS Anda dengan cepat dan praktis.">
                <div class="p-4 rounded-xl border border-line bg-panel flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-center gap-3.5">
                        <div class="w-10 h-10 rounded-xl bg-cream dark:bg-line/40 flex items-center justify-center shrink-0 border border-line">
                            <svg class="w-5 h-5" viewBox="0 0 24 24">
                                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                            </svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-bold text-charcoal">Google</span>
                                @if ($user->google_id)
                                    <span class="px-2 py-0.5 rounded-md text-[10.5px] font-semibold bg-forest-light text-forest border border-forest/20">
                                        Terhubung
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-md text-[10.5px] font-medium bg-cream text-muted border border-line">
                                        Belum Terhubung
                                    </span>
                                @endif
                            </div>
                            <p class="text-xs text-muted mt-0.5">
                                @if ($user->google_id)
                                    Akun Google aktif terhubung. Anda dapat menggunakannya untuk masuk langsung dengan satu klik.
                                @else
                                    Hubungkan akun Google Anda untuk kemudahan masuk cepat tanpa mengetik kata sandi.
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        @if ($user->google_id)
                            @if ($user->has_password)
                                <form method="POST" action="{{ route('profile.google.unlink') }}" data-confirm-title="Putuskan Tautan Google" data-confirm-message="Apakah Anda yakin ingin memutuskan tautan akun Google ini?" data-confirm-ok="Ya, Putuskan">
                                    @csrf
                                    <button type="submit" class="min-h-[44px] sm:min-h-[36px] w-full sm:w-auto inline-flex items-center justify-center px-3.5 py-2 rounded-xl text-xs font-semibold border border-line bg-panel hover:bg-cream dark:hover:bg-line/40 text-charcoal transition cursor-pointer">
                                        Putuskan Tautan
                                    </button>
                                </form>
                            @else
                                <span class="text-[11px] text-muted italic" title="Buat kata sandi akun terlebih dahulu">
                                    Buat kata sandi akun untuk memutuskan
                                </span>
                            @endif
                        @else
                            <a href="{{ route('auth.google.redirect', ['action' => 'bind']) }}" class="btn-arus-primary min-h-[44px] sm:min-h-[36px] w-full sm:w-auto justify-center px-4 py-2 text-xs font-semibold cursor-pointer">
                                <span>Hubungkan Akun Google</span>
                            </a>
                        @endif
                    </div>
                </div>
            </x-panel>
        </div>

        <div class="lg:col-span-2">
            <x-panel title="Preferensi Tema Tampilan" subtitle="Pilih nuansa tampilan antarmuka yang paling nyaman untuk Anda.">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
                    <button type="button" onclick="setArusTheme('light')" data-theme-value="light" class="p-4 rounded-xl border border-line bg-panel hover:bg-cream transition text-left cursor-pointer group">
                        <div class="flex items-center justify-between mb-2.5">
                            <span class="w-8 h-8 rounded-lg bg-cream border border-line text-forest inline-flex items-center justify-center" aria-hidden="true">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                                </svg>
                            </span>
                            <span class="text-[11px] font-semibold text-muted bg-cream border border-line px-2 py-0.5 rounded-md">Terang</span>
                        </div>
                        <div class="font-bold text-sm text-charcoal">Mode Terang</div>
                        <p class="text-xs text-muted mt-1 m-0">Latar hangat ivory dengan panel kertas bersih dan tinta gelap.</p>
                    </button>

                    <button type="button" onclick="setArusTheme('dark')" data-theme-value="dark" class="p-4 rounded-xl border border-line bg-panel hover:bg-cream transition text-left cursor-pointer group">
                        <div class="flex items-center justify-between mb-2.5">
                            <span class="w-8 h-8 rounded-lg bg-cream border border-line text-forest inline-flex items-center justify-center" aria-hidden="true">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                                </svg>
                            </span>
                            <span class="text-[11px] font-semibold text-muted bg-cream border border-line px-2 py-0.5 rounded-md">Gelap</span>
                        </div>
                        <div class="font-bold text-sm text-charcoal">Mode Gelap</div>
                        <p class="text-xs text-muted mt-1 m-0">Latar gelap deep pine yang tenang dan nyaman untuk mata di malam hari.</p>
                    </button>

                    <button type="button" onclick="setArusTheme('system')" data-theme-value="system" class="p-4 rounded-xl border border-line bg-panel hover:bg-cream transition text-left cursor-pointer group">
                        <div class="flex items-center justify-between mb-2.5">
                            <span class="w-8 h-8 rounded-lg bg-cream border border-line text-forest inline-flex items-center justify-center" aria-hidden="true">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25A2.25 2.25 0 0 1 5.25 3h13.5A2.25 2.25 0 0 1 21 5.25Z" />
                                </svg>
                            </span>
                            <span class="text-[11px] font-semibold text-muted bg-cream border border-line px-2 py-0.5 rounded-md">Otomatis</span>
                        </div>
                        <div class="font-bold text-sm text-charcoal">Ikuti Sistem</div>
                        <p class="text-xs text-muted mt-1 m-0">Menyesuaikan mode secara otomatis dengan preferensi tema perangkat Anda.</p>
                    </button>
                </div>
            </x-panel>
        </div>

        <!-- ZONA BAHAYA: BERSIHKAN / RESET DATA PEMBUKUAN -->
        <div class="lg:col-span-2">
            <div class="panel-card p-6 rounded-2xl border border-rose-500/30 bg-rose-500/5 space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-rose-500/20 pb-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded text-[10px] font-black tracking-wider uppercase bg-rose-600 text-white">
                                DANGER ZONE
                            </span>
                            <h3 class="font-serif text-xl text-rose-600 dark:text-rose-400 font-bold">Bersihkan Data Pembukuan</h3>
                        </div>
                        <p class="text-xs text-muted mt-1">
                            Hapus transaksi uji coba, bersihkan data per modul, atau reset penuh seluruh data keuangan ruang kerja Anda.
                        </p>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center gap-2 w-full sm:w-auto">
                        <button 
                            type="button" 
                            onclick="openCleanDataModal('custom')" 
                            class="min-h-[44px] sm:min-h-[38px] w-full sm:w-auto inline-flex items-center justify-center px-4 py-2 rounded-xl text-xs font-bold border border-rose-500/40 bg-panel text-rose-600 dark:text-rose-400 hover:bg-rose-500/10 transition cursor-pointer"
                        >
                            Pilih Per Modul...
                        </button>
                        <button 
                            type="button" 
                            onclick="openCleanDataModal('all')" 
                            class="min-h-[44px] sm:min-h-[38px] w-full sm:w-auto justify-center px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white transition shadow-xs cursor-pointer inline-flex items-center gap-1.5"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                            </svg>
                            <span>Hapus Semua Data</span>
                        </button>
                    </div>
                </div>

                @if ($errors->hasAny(['modules', 'accounts', 'categories', 'credit', 'space_id', 'confirm_space_name']) || (old('space_id') && $errors->has('password')))
                    <div class="p-3.5 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs space-y-1" role="alert">
                        <div class="font-bold">Pembersihan data tidak dapat diproses:</div>
                        <ul class="list-disc pl-4 space-y-0.5">
                            @foreach (['space_id', 'modules', 'accounts', 'credit', 'categories', 'password', 'confirm_space_name'] as $errKey)
                                @if ($errors->has($errKey) && ($errKey !== 'password' || old('space_id')))
                                    <li>{{ $errors->first($errKey) }}</li>
                                @endif
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div class="p-3.5 rounded-lg bg-panel border border-line">
                        <div class="font-bold text-charcoal">Transaksi, Kredit &amp; Target</div>
                        <p class="text-[11.5px] text-muted mt-1 leading-relaxed m-0">Menghapus mutasi kas, jurnal audit, akun kredit beserta cicilan dan nota, serta target tabungan.</p>
                    </div>
                    <div class="p-3.5 rounded-lg bg-panel border border-line">
                        <div class="font-bold text-charcoal">Anggaran, Jadwal &amp; Pengingat</div>
                        <p class="text-[11.5px] text-muted mt-1 leading-relaxed m-0">Menghapus limit anggaran bulanan, jadwal transaksi berulang, dan pengingat beserta log notifikasi.</p>
                    </div>
                    <div class="p-3.5 rounded-lg bg-panel border border-line">
                        <div class="font-bold text-charcoal">Rekening, Member &amp; Kategori</div>
                        <p class="text-[11.5px] text-muted mt-1 leading-relaxed m-0">Reset saldo awal rekening ke Rp 0, hapus rekening dan member, atau reset kategori ke standar sistem.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="cleanDataModal" class="fixed inset-0 z-50 bg-charcoal/55 dark:bg-black/75 flex items-start sm:items-center justify-center p-3 sm:p-4 overflow-y-auto hidden" role="dialog" aria-modal="true" aria-labelledby="cleanDataModalTitle" onclick="if (event.target === this) closeCleanDataModal()">
        <div class="panel-card bg-panel border border-line rounded-xl max-w-lg w-full p-4 sm:p-6 shadow-xl space-y-4 my-auto max-h-[calc(100dvh-1.5rem)] sm:max-h-[90dvh] overflow-y-auto">
            <div class="flex items-start justify-between gap-3 border-b border-line pb-3">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg bg-red text-white flex items-center justify-center shrink-0" aria-hidden="true">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                        </svg>
                    </span>
                    <div>
                        <h3 id="cleanDataModalTitle" class="font-serif text-lg text-rose-600 dark:text-rose-400 font-bold">
                            Konfirmasi Pembersihan Data
                        </h3>
                        <p class="text-[11px] text-muted">
                            Pilih modul keuangan yang ingin Anda bersihkan secara permanen.
                        </p>
                    </div>
                </div>
                <button type="button" onclick="closeCleanDataModal()" class="w-11 h-11 sm:w-8 sm:h-8 -mr-2 sm:mr-0 inline-flex items-center justify-center rounded-lg text-muted hover:text-charcoal hover:bg-cream transition cursor-pointer" aria-label="Tutup">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Peringatan Danger -->
            <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-600 dark:text-rose-400 text-xs font-semibold flex items-start gap-2">
                <svg class="w-5 h-5 shrink-0 text-rose-500 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                </svg>
                <div class="leading-relaxed">
                    <strong>PERINGATAN KERAS:</strong> Tindakan ini bersifat permanen dan tidak dapat dibatalkan. Seluruh transaksi dan data yang dipilih akan dihapus tuntas dari sistem.
                </div>
            </div>

            <form method="POST" action="{{ route('profile.clean-data') }}" id="cleanDataForm" class="space-y-4">
                @csrf

                <!-- Pilihan Ruang Keuangan -->
                <div>
                    <label for="cleanSpaceSelect" class="block text-xs font-bold text-charcoal mb-1">
                        Pilih Ruang Keuangan yang Dibersihkan <span class="text-red">*</span>
                    </label>
                    <select name="space_id" id="cleanSpaceSelect" class="field-select w-full text-xs" required onchange="syncCleanSpaceHint()">
                        @foreach ($ownedSpaces as $sp)
                            <option value="{{ $sp->id }}" data-space-name="{{ $sp->name }}" {{ (old('space_id') ? (int) old('space_id') === (int) $sp->id : ($currentSpace && $currentSpace->id === $sp->id)) ? 'selected' : '' }}>
                                {{ $sp->name }} ({{ $sp->type === 'personal' ? 'Personal' : 'Bersama' }})
                            </option>
                        @endforeach
                    </select>
                    <div class="text-[11px] text-muted mt-1">
                        Hanya ruang yang Anda miliki (Owner) yang dapat dibersihkan.
                    </div>
                </div>

                <!-- Checkbox Pilihan Modul -->
                <div class="space-y-3 border-t border-line pt-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-charcoal">1. Data Operasional &amp; Perencanaan:</span>
                        <button type="button" onclick="toggleSelectOperationalModules()" id="btnSelectAllModules" class="min-h-[44px] sm:min-h-0 px-2 text-xs text-forest hover:underline font-bold cursor-pointer">
                            Pilih Semua Operasional
                        </button>
                    </div>

                    <div class="space-y-1">
                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="transactions" value="1" id="chk_transactions" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" checked onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Transaksi &amp; Jurnal Pembukuan</div>
                                <div class="text-[11px] text-muted">Menghapus seluruh pemasukan, pengeluaran, transfer, dan log audit mutasi.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="budgets" value="1" id="chk_budgets" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Batas Anggaran Bulanan (Budgets)</div>
                                <div class="text-[11px] text-muted">Menghapus seluruh limit anggaran pada kategori pengeluaran.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="recurring" value="1" id="chk_recurring" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Jadwal Berulang (Recurring)</div>
                                <div class="text-[11px] text-muted">Menghapus seluruh jadwal pembayaran dan transfer berkala beserta riwayat kejadiannya.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="credit" value="1" id="chk_credit" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Kredit, Cicilan, Fasilitas &amp; Nota</div>
                                <div class="text-[11px] text-muted">Menghapus fasilitas kredit, kartu kredit/paylater, rencana cicilan, angsuran, pembayaran tagihan, dan nota kredit/debit.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="goals" value="1" id="chk_goals" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Target Keuangan &amp; Kontribusi</div>
                                <div class="text-[11px] text-muted">Menghapus seluruh target tabungan beserta riwayat setoran dan penarikannya.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="short_plans" value="1" id="chk_short_plans" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Short Plan</div>
                                <div class="text-[11px] text-muted">Menghapus seluruh rencana belanja jangka pendek beserta daftar itemnya.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="planned_incomes" value="1" id="chk_planned_incomes" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Pemasukan Terencana (Proyeksi)</div>
                                <div class="text-[11px] text-muted">Menghapus daftar pemasukan terjadwal pada proyeksi arus kas.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="receivables" value="1" id="chk_receivables" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Piutang &amp; Talangan</div>
                                <div class="text-[11px] text-muted">Menghapus catatan pinjaman teman, talangan split bill, dan riwayat cicilan pelunasannya.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="simulations" value="1" id="chk_simulations" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Simulasi Keputusan</div>
                                <div class="text-[11px] text-muted">Menghapus seluruh skenario simulasi pembelian aset, cicilan, dan tabungan.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="transaction_rules" value="1" id="chk_transaction_rules" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Aturan Transaksi</div>
                                <div class="text-[11px] text-muted">Menghapus seluruh aturan kategorisasi otomatis transaksi.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="reminders" value="1" id="chk_reminders" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Pengingat &amp; Log Notifikasi</div>
                                <div class="text-[11px] text-muted">Menghapus seluruh jadwal pengingat tagihan dan riwayat pengiriman notifikasi di ruang ini.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-cream transition cursor-pointer">
                            <input type="checkbox" name="activity_logs" value="1" id="chk_activity_logs" class="field-checkbox clean-module-chk clean-operational-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Log Aktivitas Ruang</div>
                                <div class="text-[11px] text-muted">Menghapus riwayat aktivitas pembukuan yang tercatat pada ruang ini.</div>
                            </div>
                        </label>
                    </div>

                    <div class="pt-3 border-t border-rose-500/20 space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-red">2. Reset Struktur &amp; Master Data (Dampak Permanen):</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-rose-500/15 text-rose-700 dark:text-rose-300">Hati-hati</span>
                        </div>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-rose-500/5 transition cursor-pointer">
                            <input type="checkbox" name="reset_account_balances" value="1" id="chk_reset_balances" class="field-checkbox clean-module-chk clean-structural-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Reset Saldo Awal Rekening ke Nol</div>
                                <div class="text-[11px] text-muted">Mengubah saldo dasar pembukuan menjadi Rp 0 dan menghapus log perubahan saldo awal.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-rose-500/5 transition cursor-pointer">
                            <input type="checkbox" name="accounts" value="1" id="chk_accounts" class="field-checkbox clean-module-chk clean-structural-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Hapus Seluruh Rekening</div>
                                <div class="text-[11px] text-muted">Menghapus semua akun kas, bank, dompet digital, dan rekening kewajiban kredit (mewajibkan hapus transaksi &amp; kredit).</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-rose-500/5 transition cursor-pointer">
                            <input type="checkbox" name="members" value="1" id="chk_members" class="field-checkbox clean-module-chk clean-structural-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Master Member</div>
                                <div class="text-[11px] text-muted">Menghapus data member pihak ketiga (Me, Parent, Family, dll).</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2 min-h-[44px] rounded-lg hover:bg-rose-500/5 transition cursor-pointer">
                            <input type="checkbox" name="reset_categories" value="1" id="chk_categories" class="field-checkbox clean-module-chk clean-structural-chk mt-0.5" onchange="onModuleCheckboxChange(this)">
                            <div>
                                <div class="text-xs font-bold text-charcoal">Reset Kategori ke Standar Sistem</div>
                                <div class="text-[11px] text-muted">Menghapus kategori buatan sendiri dan mengembalikan kategori default sistem (mewajibkan hapus transaksi &amp; kredit).</div>
                            </div>
                        </label>
                    </div>
                </div>

                <div id="cleanModuleClientError" class="hidden p-2.5 rounded-lg bg-rose-500/10 border border-rose-500/30 text-rose-600 dark:text-rose-400 text-xs font-semibold" role="alert">
                    Pilih minimal satu modul data yang ingin dibersihkan.
                </div>

                <!-- Otorisasi Verifikasi Pemilik Akun -->
                <div class="border-t border-line pt-3">
                    @if ($user->has_password)
                        <label for="cleanPassword" class="block text-xs font-bold text-charcoal mb-1">
                            Konfirmasi Kata Sandi Akun Anda <span class="text-red">*</span>
                        </label>
                        <input
                            type="password"
                            name="password"
                            id="cleanPassword"
                            placeholder="Ketik kata sandi akun untuk verifikasi keamanan"
                            class="field-input w-full text-xs @error('password') has-error @enderror"
                            required
                            autocomplete="current-password"
                        />
                        <div class="text-[11px] text-muted mt-1">
                            Diperlukan untuk memastikan otorisasi pemilik akun sebelum pembersihan dieksekusi.
                        </div>
                    @else
                        <div class="mb-3 p-3 rounded-xl bg-forest-light/60 border border-forest/25 text-xs text-charcoal space-y-1">
                            <div class="font-bold text-forest">Verifikasi Khusus Akun Google SSO</div>
                            <p class="text-[11px] text-muted leading-relaxed m-0">
                                Akun Anda belum memiliki kata sandi lokal. Ketik persis nama ruang keuangan di bawah untuk mengonfirmasi penghapusan, atau
                                <a href="#password-section" onclick="closeCleanDataModal()" class="text-forest font-bold underline">buat kata sandi akun</a> terlebih dahulu.
                            </p>
                        </div>
                        <label for="cleanConfirmSpaceName" class="block text-xs font-bold text-charcoal mb-1">
                            Ketik Nama Ruang "<span id="cleanTargetSpaceNameLabel">{{ $currentSpace?->name ?? $ownedSpaces->first()?->name }}</span>" <span class="text-red">*</span>
                        </label>
                        <input
                            type="text"
                            name="confirm_space_name"
                            id="cleanConfirmSpaceName"
                            value="{{ old('confirm_space_name') }}"
                            placeholder="Ketik persis nama ruang di atas"
                            class="field-input w-full text-xs @error('confirm_space_name') has-error @enderror"
                            required
                            autocomplete="off"
                        />
                        @error('confirm_space_name')
                            <div class="field-error">{{ $message }}</div>
                        @enderror
                    @endif
                </div>

                <!-- Tombol Aksi Modal -->
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-line">
                    <button type="button" onclick="closeCleanDataModal()" class="btn-arus-secondary min-h-[44px] sm:min-h-[38px] w-full sm:w-auto justify-center px-4 py-2 text-xs font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" id="btnSubmitCleanData" class="btn-arus-danger-solid min-h-[44px] sm:min-h-[38px] w-full sm:w-auto justify-center px-5 py-2 text-xs font-bold cursor-pointer inline-flex items-center gap-1.5">
                        <svg id="cleanSpinner" class="animate-spin -ml-1 mr-1.5 h-3.5 w-3.5 text-white shrink-0 hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span id="cleanSubmitLabel">Konfirmasi &amp; Bersihkan Data</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function syncCleanSpaceHint() {
            const sel = document.getElementById('cleanSpaceSelect');
            const labelEl = document.getElementById('cleanTargetSpaceNameLabel');
            if (!sel || !labelEl) return;
            const opt = sel.options[sel.selectedIndex];
            if (opt) {
                labelEl.textContent = opt.getAttribute('data-space-name') || opt.textContent;
            }
        }

        function syncSelectAllLabel() {
            const chks = Array.from(document.querySelectorAll('.clean-operational-chk'));
            const allChecked = chks.length > 0 && chks.every(c => c.checked);
            const btn = document.getElementById('btnSelectAllModules');
            if (btn) {
                btn.textContent = allChecked ? 'Batal Pilih Operasional' : 'Pilih Semua Operasional';
            }
        }

        function openCleanDataModal(mode) {
            const modal = document.getElementById('cleanDataModal');
            if (!modal) return;

            const opChks = document.querySelectorAll('.clean-operational-chk');
            const structChks = document.querySelectorAll('.clean-structural-chk');
            if (mode === 'all') {
                opChks.forEach(chk => chk.checked = true);
                structChks.forEach(chk => chk.checked = (chk.id !== 'chk_reset_balances'));
            } else {
                opChks.forEach(chk => chk.checked = (chk.id === 'chk_transactions'));
                structChks.forEach(chk => chk.checked = false);
            }

            const clientErr = document.getElementById('cleanModuleClientError');
            if (clientErr) clientErr.classList.add('hidden');

            syncSelectAllLabel();
            syncCleanSpaceHint();

            const pwd = document.getElementById('cleanPassword');
            const confirmSpace = document.getElementById('cleanConfirmSpaceName');
            if (pwd) pwd.value = '';
            if (confirmSpace) confirmSpace.value = '';

            modal.classList.remove('hidden');
            setTimeout(() => {
                if (pwd) {
                    pwd.focus();
                } else if (confirmSpace) {
                    confirmSpace.focus();
                }
            }, 100);
        }

        function closeCleanDataModal() {
            const modal = document.getElementById('cleanDataModal');
            if (modal) modal.classList.add('hidden');
        }

        function toggleSelectOperationalModules() {
            const chks = Array.from(document.querySelectorAll('.clean-operational-chk'));
            const allChecked = chks.every(c => c.checked);
            chks.forEach(c => c.checked = !allChecked);
            const clientErr = document.getElementById('cleanModuleClientError');
            if (clientErr && !allChecked) clientErr.classList.add('hidden');
            syncSelectAllLabel();
        }

        function onModuleCheckboxChange(changed) {
            const chkAccounts = document.getElementById('chk_accounts');
            const chkCategories = document.getElementById('chk_categories');
            const chkCredit = document.getElementById('chk_credit');
            const chkTx = document.getElementById('chk_transactions');
            const clientErr = document.getElementById('cleanModuleClientError');

            if (chkAccounts && chkAccounts.checked) {
                if (chkTx) chkTx.checked = true;
                if (chkCredit) chkCredit.checked = true;
            }
            if (chkCategories && chkCategories.checked) {
                if (chkTx) chkTx.checked = true;
                if (chkCredit) chkCredit.checked = true;
            }
            if (chkCredit && chkCredit.checked && chkTx) {
                chkTx.checked = true;
            }
            if (changed && changed.checked && clientErr) {
                clientErr.classList.add('hidden');
            }

            syncSelectAllLabel();
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('cleanDataModal');
                if (modal && !modal.classList.contains('hidden')) {
                    closeCleanDataModal();
                }
            }
        });

        document.getElementById('cleanDataForm')?.addEventListener('submit', function(e) {
            const chks = document.querySelectorAll('.clean-module-chk:checked');
            if (chks.length === 0) {
                e.preventDefault();
                const clientErr = document.getElementById('cleanModuleClientError');
                if (clientErr) clientErr.classList.remove('hidden');
                return false;
            }

            const btn = document.getElementById('btnSubmitCleanData');
            const spinner = document.getElementById('cleanSpinner');
            const label = document.getElementById('cleanSubmitLabel');
            if (spinner) spinner.classList.remove('hidden');
            if (label) label.textContent = 'Membersihkan Data...';
            if (btn) btn.classList.add('opacity-75', 'pointer-events-none');
        });
    </script>
</x-layouts.app>
