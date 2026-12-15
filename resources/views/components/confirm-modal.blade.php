<div
    id="arusConfirmModal"
    class="fixed inset-0 z-[70] bg-charcoal/55 dark:bg-black/75 flex items-start sm:items-center justify-center p-3 sm:p-4 overflow-y-auto hidden"
    role="dialog"
    aria-modal="true"
    aria-labelledby="arusConfirmTitle"
    aria-describedby="arusConfirmMessage"
    onclick="if (event.target === this) closeArusConfirmModal()"
>
    <div
        class="panel-card bg-panel border border-line rounded-xl max-w-md w-full p-5 sm:p-6 shadow-xl space-y-4 my-auto max-h-[calc(100dvh-1.5rem)] overflow-y-auto"
        onclick="event.stopPropagation()"
    >
        <div class="flex items-start justify-between gap-3 border-b border-line pb-3.5">
            <div class="flex items-center gap-2.5 min-w-0">
                <span
                    id="arusConfirmIconBadge"
                    class="w-8 h-8 rounded-lg bg-rose-500/15 text-red flex items-center justify-center shrink-0"
                    aria-hidden="true"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                </span>
                <h3 id="arusConfirmTitle" class="font-serif text-xl font-normal text-charcoal leading-tight">
                    Konfirmasi Tindakan
                </h3>
            </div>
            <button
                type="button"
                data-modal-close
                onclick="closeArusConfirmModal()"
                class="min-w-[44px] min-h-[44px] sm:min-w-[34px] sm:min-h-[34px] -mr-2 -mt-1 sm:mr-0 sm:mt-0 rounded-lg border border-line text-muted hover:text-charcoal hover:bg-cream transition inline-flex items-center justify-center cursor-pointer text-base shrink-0"
                aria-label="Tutup dialog konfirmasi"
            >
                &times;
            </button>
        </div>

        <p id="arusConfirmMessage" class="text-xs sm:text-[13.5px] text-muted leading-relaxed"></p>

        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-line">
            <button
                type="button"
                id="arusConfirmCancelBtn"
                data-modal-close
                onclick="closeArusConfirmModal()"
                class="btn-arus-secondary min-h-[44px] sm:min-h-[38px] w-full sm:w-auto justify-center px-4 text-xs font-bold cursor-pointer"
            >
                Batal
            </button>
            <button
                type="button"
                id="arusConfirmSubmitBtn"
                class="btn-arus-danger-solid min-h-[44px] sm:min-h-[38px] w-full sm:w-auto justify-center px-5 text-xs font-bold cursor-pointer"
            >
                Ya, Lanjutkan
            </button>
        </div>
    </div>
</div>
