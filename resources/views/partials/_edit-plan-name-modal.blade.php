<div
    id="editPlanNameModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="editPlanNameModalTitle"
    onclick="if (event.target === this) window.closeEditPlanNameModal()"
    class="hidden fixed inset-0 z-50 flex items-start sm:items-center justify-center p-3 sm:p-4 overflow-y-auto bg-charcoal/60 backdrop-blur-xs"
>
    <div class="panel-card bg-panel w-full max-w-md rounded-2xl border border-line shadow-2xl p-4 sm:p-6 relative my-3 sm:my-0 max-h-[calc(100dvh-1.5rem)] sm:max-h-[90dvh] overflow-y-auto">
        <div class="flex items-center justify-between gap-2 pb-3 border-b border-line mb-4">
            <div class="min-w-0">
                <h3 id="editPlanNameModalTitle" class="font-serif text-lg text-charcoal font-medium">Edit Nama Cicilan</h3>
                <p class="text-xs text-muted">Perbarui nama barang atau keterangan agar lebih mudah dikenali.</p>
            </div>
            <button
                type="button"
                onclick="window.closeEditPlanNameModal()"
                class="w-11 h-11 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-muted hover:text-charcoal hover:bg-cream cursor-pointer shrink-0"
                aria-label="Tutup modal"
            >
                <span aria-hidden="true">&times;</span>
            </button>
        </div>

        <form id="editPlanNameForm" method="POST" action="" class="space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="redirect_to" id="edit_plan_redirect_to" value="show">
            <input type="hidden" name="tab" id="edit_plan_tab" value="">
            <input type="hidden" name="q" id="edit_plan_q" value="">
            <input type="hidden" name="account_id" id="edit_plan_account_id" value="">

            <div>
                <label for="edit_plan_name_input" class="block text-xs font-semibold text-charcoal mb-1">
                    Nama Barang / Rencana Cicilan <span class="text-red">*</span>
                </label>
                <input
                    type="text"
                    name="name"
                    id="edit_plan_name_input"
                    required
                    maxlength="255"
                    placeholder="Contoh: ChatGPT Plus atau Tagihan Listrik PLN"
                    class="field-input w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 text-xs text-charcoal"
                >
            </div>

            <div>
                <label for="edit_plan_notes_input" class="block text-xs font-semibold text-charcoal mb-1">
                    Catatan <span class="text-muted font-normal">(Opsional)</span>
                </label>
                <textarea
                    name="notes"
                    id="edit_plan_notes_input"
                    rows="2"
                    maxlength="1000"
                    placeholder="Catatan tambahan..."
                    class="field-input w-full px-3 py-2 text-xs text-charcoal"
                ></textarea>
            </div>

            <div class="pt-3 border-t border-line flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2">
                <button
                    type="button"
                    onclick="window.closeEditPlanNameModal()"
                    class="btn-arus-secondary w-full sm:w-auto min-h-[44px] sm:min-h-[38px] cursor-pointer"
                >
                    Batal
                </button>
                <button
                    type="submit"
                    id="btnSavePlanName"
                    class="btn-arus-primary w-full sm:w-auto min-h-[44px] sm:min-h-[38px] cursor-pointer"
                >
                    Simpan Nama
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    if (typeof window.openEditPlanNameModal !== 'function') {
        window.openEditPlanNameModal = function (trigger) {
            const modal = document.getElementById('editPlanNameModal');
            const form = document.getElementById('editPlanNameForm');
            const nameInput = document.getElementById('edit_plan_name_input');
            const notesInput = document.getElementById('edit_plan_notes_input');
            const saveBtn = document.getElementById('btnSavePlanName');
            if (!modal || !form || !nameInput) return;

            const d = trigger?.dataset || {};
            form.action = '/credit/plans/' + (d.planId || '') + '/name';
            nameInput.value = d.planName || '';
            if (notesInput) notesInput.value = d.planNotes || '';
            document.getElementById('edit_plan_redirect_to').value = d.redirectTo || 'show';
            document.getElementById('edit_plan_tab').value = d.tab || '';
            document.getElementById('edit_plan_q').value = d.q || '';
            document.getElementById('edit_plan_account_id').value = d.accountId || '';

            if (saveBtn) {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Simpan Nama';
            }

            modal.classList.remove('hidden');
            setTimeout(() => {
                nameInput.focus();
                nameInput.select();
            }, 40);
        };

        window.closeEditPlanNameModal = function () {
            const modal = document.getElementById('editPlanNameModal');
            if (modal) modal.classList.add('hidden');
        };

        document.getElementById('editPlanNameForm')?.addEventListener('submit', function () {
            const saveBtn = document.getElementById('btnSavePlanName');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = 'Menyimpan...';
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('editPlanNameModal');
                if (modal && !modal.classList.contains('hidden')) {
                    window.closeEditPlanNameModal();
                }
            }
        });
    }
</script>
