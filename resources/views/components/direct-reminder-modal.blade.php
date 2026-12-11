@php
    $drUser = auth()->user();
    $defaultChannel = 'both';
    if ($drUser) {
        if ($drUser->email_notifications_enabled && $drUser->whatsapp_notifications_enabled) {
            $defaultChannel = 'both';
        } elseif ($drUser->whatsapp_notifications_enabled) {
            $defaultChannel = 'whatsapp';
        } elseif ($drUser->email_notifications_enabled) {
            $defaultChannel = 'email';
        }
    }
    $defaultPhone = $drUser?->phone ?? '';
    $defaultTime = $drUser?->daily_reminder_time ?: '09:00';
@endphp

<div
    id="directReminderModal"
    onclick="if (event.target === this) window.closeDirectReminderModal()"
    class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs flex items-start sm:items-center justify-center p-2.5 sm:p-4 overflow-y-auto hidden"
    role="dialog"
    aria-modal="true"
    aria-labelledby="drModalHeading"
>
    <div
        class="panel-card bg-panel border border-line rounded-2xl max-w-lg w-full p-4 sm:p-6 shadow-2xl space-y-4 my-2 sm:my-6 max-h-[calc(100dvh-1rem)] sm:max-h-[90dvh] overflow-y-auto"
        onclick="event.stopPropagation()"
    >
        <!-- Header Modal -->
        <div class="flex items-start justify-between gap-3 border-b border-line pb-3">
            <div class="flex items-start gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-lg bg-forest text-white flex items-center justify-center shrink-0 mt-0.5 shadow-xs" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                    </svg>
                </span>
                <div class="min-w-0">
                    <h3 id="drModalHeading" class="font-serif text-lg text-charcoal font-medium leading-tight">
                        Direct Reminder
                    </h3>
                    <p class="text-[11px] text-muted mt-0.5">
                        Kirim pengingat instan atau simpan sebagai pengingat terjadwal.
                    </p>
                </div>
            </div>
            <button
                type="button"
                onclick="window.closeDirectReminderModal()"
                class="w-11 h-11 sm:w-8 sm:h-8 rounded-lg border border-line text-muted hover:text-charcoal hover:bg-cream transition flex items-center justify-center cursor-pointer shrink-0"
                aria-label="Tutup modal direct reminder"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Ringkasan Sumber -->
        <div class="p-3 rounded-xl bg-cream/40 border border-line space-y-1.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span id="drContextLabel" class="inline-flex items-center px-2 py-0.5 rounded bg-forest-light text-forest text-[10px] font-bold uppercase tracking-wider">
                    Tagihan
                </span>
                <span id="drScheduledBadge" class="hidden inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-700/30 dark:border-emerald-400/30 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold">
                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                    </svg>
                    <span>Terjadwal Aktif</span>
                </span>
            </div>
            <div id="drContextSubtitle" class="text-xs font-semibold text-charcoal break-words"></div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-muted">
                <span>Jatuh tempo: <strong id="drContextDueDate" class="text-charcoal font-mono">-</strong></span>
                <span>Nominal awal: <strong id="drContextAmount" class="text-charcoal font-mono">Rp 0</strong></span>
            </div>
        </div>

        <!-- Status / Hasil / Direct WA -->
        <div id="drModalAlert" class="hidden" role="status" aria-live="polite"></div>

        <form id="directReminderForm" method="POST" action="{{ route('reminders.direct') }}" class="space-y-3.5" novalidate>
            @csrf
            <input type="hidden" name="source_type" id="drSourceType">
            <input type="hidden" name="source_id" id="drSourceId">
            <input type="hidden" name="statement_month" id="drStatementMonth">
            <input type="hidden" name="action" id="drAction" value="send_now">

            <div>
                <label for="drTitle" class="block text-xs font-bold text-charcoal mb-1">
                    Judul Pengingat <span class="text-red">*</span>
                </label>
                <input
                    type="text"
                    name="title"
                    id="drTitle"
                    required
                    maxlength="150"
                    class="field-input w-full text-xs font-semibold"
                >
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="drChannel" class="block text-xs font-bold text-charcoal mb-1">
                        Saluran Notifikasi <span class="text-red">*</span>
                    </label>
                    <select name="channel" id="drChannel" required class="field-select w-full text-xs font-semibold">
                        <option value="both">Email & WhatsApp</option>
                        <option value="whatsapp">WhatsApp Saja</option>
                        <option value="email">Email Saja ({{ $drUser?->email }})</option>
                    </select>
                </div>

                <div>
                    <label for="drTargetPhone" class="block text-xs font-bold text-charcoal mb-1">
                        Nomor WhatsApp Tujuan
                    </label>
                    <input
                        type="text"
                        name="target_phone"
                        id="drTargetPhone"
                        maxlength="30"
                        value="{{ $defaultPhone }}"
                        placeholder="08123456789 (opsional)"
                        class="field-input w-full text-xs font-mono"
                    >
                    <span class="text-[11px] text-muted block mt-1">
                        Kosongkan untuk pakai nomor profil atau pilih kontak langsung di WhatsApp.
                    </span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="drAmount" class="block text-xs font-bold text-charcoal mb-1">
                        Nominal Tagihan (Rp)
                    </label>
                    <input
                        type="number"
                        name="amount"
                        id="drAmount"
                        min="0"
                        step="any"
                        class="field-input w-full text-xs font-mono font-bold"
                    >
                </div>

                <div>
                    <label for="drDueDate" class="block text-xs font-bold text-charcoal mb-1">
                        Tanggal Jatuh Tempo
                    </label>
                    <input
                        type="date"
                        name="due_date"
                        id="drDueDate"
                        class="field-input w-full text-xs"
                    >
                </div>
            </div>

            <!-- Opsi Simpan Jadwal -->
            <div class="p-3 rounded-xl border border-line bg-sidebar/40 space-y-2.5">
                <label class="flex items-start gap-2.5 cursor-pointer text-xs text-charcoal">
                    <input
                        type="checkbox"
                        name="save_schedule"
                        id="drSaveSchedule"
                        value="1"
                        onchange="window.toggleDirectReminderScheduleFields()"
                        class="mt-0.5 rounded border-line text-forest focus:ring-forest"
                    >
                    <span>
                        <strong class="block">Simpan atau perbarui di Jadwal Pengingat</strong>
                        <span class="text-[11px] text-muted">Menautkan pengingat ini ke daftar /reminders secara otomatis dan anti-duplikat.</span>
                    </span>
                </label>

                <div id="drScheduleFields" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-line/70">
                    <div>
                        <label for="drFrequency" class="block text-[11px] font-bold text-charcoal mb-1">
                            Frekuensi Jadwal
                        </label>
                        <select name="frequency" id="drFrequency" class="field-select w-full text-xs">
                            <option value="once">Satu Kali</option>
                            <option value="daily">Harian (Setiap Hari)</option>
                            <option value="weekly">Mingguan (Tiap Pekan)</option>
                            <option value="monthly">Bulanan</option>
                        </select>
                    </div>
                    <div>
                        <label for="drTime" class="block text-[11px] font-bold text-charcoal mb-1">
                            Jam Pengingat (WIB)
                        </label>
                        <input
                            type="time"
                            name="reminder_time"
                            id="drTime"
                            value="{{ $defaultTime }}"
                            class="field-input w-full text-xs font-mono"
                        >
                    </div>
                </div>
            </div>

            <div>
                <label for="drNotes" class="block text-xs font-bold text-charcoal mb-1">
                    Pesan / Catatan Tambahan
                </label>
                <textarea
                    name="notes"
                    id="drNotes"
                    rows="2"
                    maxlength="1000"
                    class="field-input w-full text-xs"
                    placeholder="Contoh: Transfer via m-BCA sebelum jam 17:00..."
                ></textarea>
            </div>

            <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-2 pt-3 border-t border-line">
                <button
                    type="button"
                    onclick="window.closeDirectReminderModal()"
                    class="btn-arus-secondary w-full sm:w-auto min-h-[44px] sm:min-h-[38px] px-4 text-xs font-bold cursor-pointer"
                >
                    Batal
                </button>
                <div class="flex flex-col-reverse sm:flex-row sm:items-center gap-2">
                    <button
                        type="submit"
                        data-dr-submit-btn="schedule_only"
                        onclick="document.getElementById('drAction').value = 'schedule_only'"
                        class="btn-arus-secondary w-full sm:w-auto min-h-[44px] sm:min-h-[38px] px-4 text-xs font-bold cursor-pointer"
                    >
                        <span data-dr-schedule-btn-label>Simpan Jadwal</span>
                    </button>
                    <button
                        type="submit"
                        data-dr-submit-btn="send_now"
                        onclick="document.getElementById('drAction').value = 'send_now'"
                        class="btn-arus-primary w-full sm:w-auto min-h-[44px] sm:min-h-[38px] px-5 text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer"
                    >
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                        </svg>
                        <span>Kirim Sekarang</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@once
    <script>
        (function () {
            const DEFAULT_CHANNEL = @json($defaultChannel);
            const DEFAULT_PHONE = @json($defaultPhone);
            const DEFAULT_TIME = @json($defaultTime);

            let lastOpener = null;
            let currentKey = null;

            function formatRupiah(value) {
                const numeric = Number(value || 0);
                if (!Number.isFinite(numeric) || numeric <= 0) {
                    return 'Rp 0';
                }
                const hasDecimals = Math.abs(numeric % 1) > 0.001;
                return 'Rp ' + numeric.toLocaleString('id-ID', {
                    minimumFractionDigits: hasDecimals ? 2 : 0,
                    maximumFractionDigits: hasDecimals ? 2 : 0,
                });
            }

            function resetAlert() {
                const alertBox = document.getElementById('drModalAlert');
                if (!alertBox) return;
                alertBox.className = 'hidden';
                alertBox.innerHTML = '';
            }

            function escapeHtml(text) {
                const div = document.createElement('div');
                div.textContent = String(text ?? '');
                return div.innerHTML;
            }

            function renderOutcomeAlert(payload, isError) {
                const alertBox = document.getElementById('drModalAlert');
                if (!alertBox) return;

                if (isError) {
                    alertBox.className = 'p-3 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-800 dark:text-rose-200 text-xs space-y-1';
                    alertBox.innerHTML = '<div class="font-bold">' + escapeHtml(payload.message || 'Gagal memproses pengingat.') + '</div>';
                    return;
                }

                const isWarning = payload.status_type === 'warning';
                const boxClass = isWarning
                    ? 'p-3.5 rounded-xl border border-amber-500/40 bg-amber-50 dark:bg-amber-950/30 text-amber-900 dark:text-amber-200 text-xs space-y-2.5'
                    : 'p-3.5 rounded-xl border border-emerald-700/30 dark:border-emerald-400/30 bg-emerald-50 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-200 text-xs space-y-2.5';

                let html = '<div class="font-semibold leading-relaxed">' + escapeHtml(payload.message || 'Berhasil.') + '</div>';

                if (payload.wa_direct_link) {
                    const recipientText = payload.wa_recipient ? ' (' + escapeHtml(payload.wa_recipient) + ')' : '';
                    html += '<div class="pt-2 border-t border-current/15 flex flex-col sm:flex-row sm:items-center justify-between gap-2">';
                    html += '<span class="text-[11px]">Tautan WhatsApp siap dibuka' + recipientText + '.</span>';
                    html += '<div class="flex flex-wrap items-center gap-2">';
                    html += '<button type="button" onclick="window.copyDirectReminderWaText(this)" data-wa-url="' + escapeHtml(payload.wa_direct_link) + '" class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-lg border border-line bg-panel text-charcoal hover:bg-cream text-xs font-semibold cursor-pointer">Salin Teks</button>';
                    html += '<a href="' + escapeHtml(payload.wa_direct_link) + '" target="_blank" rel="noopener noreferrer" style="background-color:#047857;color:#FFFFFF;" class="min-h-[44px] sm:min-h-[34px] px-4 py-1.5 rounded-lg text-xs font-bold inline-flex items-center justify-center gap-1.5 shadow-xs hover:opacity-95 transition">Buka WhatsApp Sekarang</a>';
                    html += '</div></div>';
                }

                alertBox.className = boxClass;
                alertBox.innerHTML = html;
            }

            window.copyDirectReminderWaText = function (btn) {
                try {
                    const rawUrl = btn.getAttribute('data-wa-url') || '';
                    const parsed = new URL(rawUrl);
                    const text = parsed.searchParams.get('text') || '';
                    if (!text) return;

                    const markCopied = () => {
                        const prev = btn.textContent;
                        btn.textContent = 'Tersalin';
                        setTimeout(() => { btn.textContent = prev; }, 1800);
                    };

                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(text).then(markCopied).catch(() => {});
                        return;
                    }

                    const temp = document.createElement('textarea');
                    temp.value = text;
                    temp.setAttribute('readonly', '');
                    temp.style.position = 'fixed';
                    temp.style.opacity = '0';
                    document.body.appendChild(temp);
                    temp.select();
                    document.execCommand('copy');
                    document.body.removeChild(temp);
                    markCopied();
                } catch (e) {
                    // ignore clipboard fallback errors
                }
            };

            window.toggleDirectReminderScheduleFields = function () {
                const checkbox = document.getElementById('drSaveSchedule');
                const container = document.getElementById('drScheduleFields');
                if (!checkbox || !container) return;
                container.classList.toggle('opacity-60', !checkbox.checked);
            };

            window.openDirectReminderModalFromButton = function (buttonEl) {
                const modal = document.getElementById('directReminderModal');
                if (!modal || !buttonEl) return;

                lastOpener = buttonEl;
                const d = buttonEl.dataset;
                currentKey = d.drKey || (d.drSourceType + ':' + d.drSourceId);

                resetAlert();

                const isScheduled = d.drScheduled === '1';
                document.getElementById('drSourceType').value = d.drSourceType || '';
                document.getElementById('drSourceId').value = d.drSourceId || '';
                document.getElementById('drStatementMonth').value = d.drStatementMonth || '';
                document.getElementById('drAction').value = 'send_now';

                document.getElementById('drContextLabel').textContent = d.drSourceLabel || 'Pengingat';
                document.getElementById('drContextSubtitle').textContent = d.drSourceSubtitle || d.drTitle || '-';
                document.getElementById('drContextDueDate').textContent = d.drDueDateLabel || '-';
                document.getElementById('drContextAmount').textContent = formatRupiah(d.drAmount);
                document.getElementById('drScheduledBadge').classList.toggle('hidden', !isScheduled);
                document.querySelector('[data-dr-schedule-btn-label]').textContent = isScheduled ? 'Perbarui Jadwal' : 'Simpan Jadwal';

                document.getElementById('drTitle').value = d.drTitle || '';
                document.getElementById('drChannel').value = d.drChannel || DEFAULT_CHANNEL || 'both';
                document.getElementById('drTargetPhone').value = d.drTargetPhone !== '' ? d.drTargetPhone : (DEFAULT_PHONE || '');
                document.getElementById('drAmount').value = d.drAmount !== '' ? d.drAmount : '';
                document.getElementById('drDueDate').value = d.drDueDate || '';
                document.getElementById('drFrequency').value = d.drFrequency || 'once';
                document.getElementById('drTime').value = d.drReminderTime || DEFAULT_TIME || '09:00';
                document.getElementById('drNotes').value = d.drNotes || '';
                document.getElementById('drSaveSchedule').checked = isScheduled;
                window.toggleDirectReminderScheduleFields();

                modal.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
                setTimeout(() => document.getElementById('drTitle')?.focus(), 50);
            };

            window.closeDirectReminderModal = function () {
                const modal = document.getElementById('directReminderModal');
                if (!modal || modal.classList.contains('hidden')) return;
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
                if (lastOpener && typeof lastOpener.focus === 'function') {
                    lastOpener.focus();
                }
            };

            function syncTriggerButtons(key, reminderData) {
                if (!key || !reminderData) return;
                document.querySelectorAll('[data-direct-reminder-trigger="1"]').forEach((btn) => {
                    if (btn.dataset.drKey !== key) return;

                    btn.dataset.drScheduled = reminderData.is_active ? '1' : '0';
                    btn.dataset.drTitle = reminderData.title || btn.dataset.drTitle;
                    btn.dataset.drChannel = reminderData.channel || btn.dataset.drChannel;
                    btn.dataset.drTargetPhone = reminderData.target_phone || '';
                    btn.dataset.drAmount = reminderData.amount ?? btn.dataset.drAmount;
                    btn.dataset.drDueDate = reminderData.due_date || btn.dataset.drDueDate;
                    btn.dataset.drFrequency = reminderData.frequency || btn.dataset.drFrequency;
                    btn.dataset.drReminderTime = reminderData.reminder_time || btn.dataset.drReminderTime;
                    btn.dataset.drNotes = reminderData.notes || btn.dataset.drNotes;

                    if (reminderData.is_active) {
                        btn.classList.remove('border-line', 'bg-panel', 'text-charcoal', 'hover:text-forest', 'hover:border-forest/40', 'hover:bg-cream');
                        btn.classList.add('border-emerald-700/40', 'dark:border-emerald-400/40', 'bg-emerald-50', 'dark:bg-emerald-950/30', 'text-emerald-700', 'dark:text-emerald-300');
                        const lbl = btn.querySelector('[data-dr-button-label]');
                        if (lbl) lbl.textContent = 'Terjadwal';
                    }
                });
            }

            function bindDirectReminderForm() {
                const form = document.getElementById('directReminderForm');
                if (!form || form.dataset.bound === '1') return;
                form.dataset.bound = '1';

                form.addEventListener('submit', async function (event) {
                    event.preventDefault();

                    const submitButtons = form.querySelectorAll('[data-dr-submit-btn]');
                    const actionValue = document.getElementById('drAction')?.value || 'send_now';
                    const titleInput = document.getElementById('drTitle');

                    if (!titleInput.value.trim()) {
                        renderOutcomeAlert({ message: 'Judul pengingat wajib diisi.' }, true);
                        titleInput.focus();
                        return;
                    }

                    resetAlert();
                    submitButtons.forEach((b) => {
                        b.disabled = true;
                        b.classList.add('opacity-60', 'pointer-events-none');
                    });

                    try {
                        const formData = new FormData(form);
                        formData.set('action', actionValue);
                        const submitUrl = form.getAttribute('action') || @json(route('reminders.direct'));
                        const response = await fetch(submitUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: formData,
                        });

                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            const firstError = data.errors
                                ? Object.values(data.errors).flat()[0]
                                : (data.message || 'Terjadi kesalahan saat memproses pengingat.');
                            renderOutcomeAlert({ message: firstError }, true);
                            return;
                        }

                        renderOutcomeAlert(data, false);
                        if (data.reminder) {
                            syncTriggerButtons(currentKey, data.reminder);
                            document.getElementById('drScheduledBadge')?.classList.toggle('hidden', !data.reminder.is_active);
                            const schedBtnLbl = document.querySelector('[data-dr-schedule-btn-label]');
                            if (schedBtnLbl) {
                                schedBtnLbl.textContent = data.reminder.is_active ? 'Perbarui Jadwal' : 'Simpan Jadwal';
                            }
                        }
                    } catch (err) {
                        renderOutcomeAlert({ message: 'Koneksi gagal. Silakan coba lagi.' }, true);
                    } finally {
                        submitButtons.forEach((b) => {
                            b.disabled = false;
                            b.classList.remove('opacity-60', 'pointer-events-none');
                        });
                    }
                });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', bindDirectReminderForm);
            } else {
                bindDirectReminderForm();
            }

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    window.closeDirectReminderModal();
                }
            });
        })();
    </script>
@endonce
