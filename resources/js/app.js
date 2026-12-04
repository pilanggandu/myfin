import $ from 'jquery';
import Chart from 'chart.js/auto';
import { initIndonesianDatePickers } from './date-picker-id.js';
import { initSearchablePickers } from './category-picker.js';
import { initAdvancedSearch } from './advanced-search.js';
window.$ = window.jQuery = $;
window.Chart = Chart;

function applyTheme(theme) {
    const isDark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    if (isDark) {
        document.documentElement.classList.add('dark');
        document.documentElement.setAttribute('data-theme', 'dark');
    } else {
        document.documentElement.classList.remove('dark');
        document.documentElement.setAttribute('data-theme', 'light');
    }
    window.dispatchEvent(new CustomEvent('themeChanged', { detail: { isDark } }));
}

function updateThemeUI(theme) {
    document.querySelectorAll('[data-theme-value]').forEach(el => {
        const val = el.getAttribute('data-theme-value');
        const isActive = val === theme;
        if (el.tagName === 'INPUT' && el.type === 'radio') {
            el.checked = isActive;
        } else {
            if (isActive) {
                el.classList.add('active-theme', 'font-bold', 'bg-forest-light', 'text-forest');
                el.setAttribute('aria-selected', 'true');
                el.setAttribute('aria-checked', 'true');
            } else {
                el.classList.remove('active-theme', 'font-bold', 'bg-forest-light', 'text-forest');
                el.setAttribute('aria-selected', 'false');
                el.setAttribute('aria-checked', 'false');
            }
        }
    });

    const labelEl = document.getElementById('currentThemeLabel');
    if (labelEl) {
        labelEl.textContent = theme === 'dark' ? 'Gelap' : (theme === 'light' ? 'Terang' : 'Sistem');
    }
    const iconEl = document.getElementById('currentThemeIcon');
    if (iconEl) {
        iconEl.textContent = theme === 'dark' ? '🌙' : (theme === 'light' ? '☀️' : '💻');
    }
}

window.setArusTheme = function(theme) {
    try {
        localStorage.setItem('arus-theme', theme);
    } catch (e) {}

    applyTheme(theme);
    updateThemeUI(theme);

    const dropdown = document.getElementById('themeMenu');
    if (dropdown) {
        dropdown.classList.add('hidden');
    }
};

window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function(e) {
    const saved = localStorage.getItem('arus-theme') || 'system';
    if (saved === 'system') {
        applyTheme('system');
    }
});

function initSidebarLiveClock() {
    function tick() {
        const dateEl = document.getElementById('sidebarLiveDate');
        const timeEl = document.getElementById('sidebarLiveTime');
        if (!dateEl && !timeEl) return;
        
        const now = new Date();
        if (dateEl) {
            const dateStr = now.toLocaleDateString('id-ID', {
                weekday: 'long',
                day: 'numeric',
                month: 'short',
                year: 'numeric'
            });
            dateEl.textContent = dateStr;
        }
        if (timeEl) {
            const hours = String(now.getHours()).padStart(2, '0');
            const minutes = String(now.getMinutes()).padStart(2, '0');
            const seconds = String(now.getSeconds()).padStart(2, '0');
            timeEl.textContent = `${hours}:${minutes}:${seconds}`;
        }
    }
    tick();
    setInterval(tick, 1000);
}

function isElementVisible(el) {
    if (!el || el.classList.contains('hidden')) return false;
    const style = window.getComputedStyle(el);
    return style.display !== 'none' && style.visibility !== 'hidden';
}

function getFocusableElements(container) {
    const selector = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    return Array.from(container.querySelectorAll(selector)).filter((el) => {
        if (el.offsetParent === null && window.getComputedStyle(el).position !== 'fixed') {
            return false;
        }
        return window.getComputedStyle(el).visibility !== 'hidden';
    });
}

function initModalA11y() {
    const dialogStack = [];
    const returnFocusMap = new WeakMap();

    function getOpenDialogs() {
        return Array.from(document.querySelectorAll('[role="dialog"][aria-modal="true"]')).filter(isElementVisible);
    }

    function getTopDialog() {
        for (let i = dialogStack.length - 1; i >= 0; i--) {
            if (isElementVisible(dialogStack[i])) {
                return dialogStack[i];
            }
        }
        const open = getOpenDialogs();
        return open.length > 0 ? open[open.length - 1] : null;
    }

    function handleDialogOpened(dialog) {
        if (!dialogStack.includes(dialog)) {
            dialogStack.push(dialog);
        }
        if (!returnFocusMap.has(dialog) && document.activeElement && !dialog.contains(document.activeElement)) {
            returnFocusMap.set(dialog, document.activeElement);
        }
        if (dialog.id === 'globalAdvancedSearchModal') {
            return;
        }
        setTimeout(() => {
            if (!isElementVisible(dialog)) return;
            if (dialog.contains(document.activeElement)) return;
            const focusables = getFocusableElements(dialog);
            if (focusables.length > 0) {
                focusables[0].focus();
            } else {
                if (!dialog.hasAttribute('tabindex')) {
                    dialog.setAttribute('tabindex', '-1');
                }
                dialog.focus();
            }
        }, 20);
    }

    function handleDialogClosed(dialog) {
        const idx = dialogStack.indexOf(dialog);
        if (idx !== -1) {
            dialogStack.splice(idx, 1);
        }
        if (dialog.id === 'globalAdvancedSearchModal') {
            returnFocusMap.delete(dialog);
            return;
        }
        const opener = returnFocusMap.get(dialog);
        returnFocusMap.delete(dialog);
        if (opener && typeof opener.focus === 'function' && document.contains(opener)) {
            opener.focus();
        }
    }

    const trackedDialogs = document.querySelectorAll('[role="dialog"][aria-modal="true"]');
    const visibilityState = new WeakMap();
    trackedDialogs.forEach((d) => visibilityState.set(d, isElementVisible(d)));

    const observer = new MutationObserver((mutations) => {
        mutations.forEach((m) => {
            const target = m.target;
            if (!(target instanceof HTMLElement)) return;
            if (target.getAttribute('role') !== 'dialog' || target.getAttribute('aria-modal') !== 'true') return;
            const wasVisible = Boolean(visibilityState.get(target));
            const nowVisible = isElementVisible(target);
            if (!wasVisible && nowVisible) {
                visibilityState.set(target, true);
                handleDialogOpened(target);
            } else if (wasVisible && !nowVisible) {
                visibilityState.set(target, false);
                handleDialogClosed(target);
            }
        });
    });

    trackedDialogs.forEach((dialog) => {
        observer.observe(dialog, { attributes: true, attributeFilter: ['class', 'style'] });
    });

    document.addEventListener('keydown', (e) => {
        const topDialog = getTopDialog();
        if (!topDialog) return;

        if (e.key === 'Tab') {
            const focusables = getFocusableElements(topDialog);
            if (focusables.length === 0) return;
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (e.shiftKey && (document.activeElement === first || !topDialog.contains(document.activeElement))) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && (document.activeElement === last || !topDialog.contains(document.activeElement))) {
                e.preventDefault();
                first.focus();
            }
            return;
        }

        if (e.key === 'Escape' && !e.defaultPrevented) {
            if (topDialog.id === 'globalAdvancedSearchModal') return;
            const openPopover = document.querySelector('.arus-category-popover:not(.hidden), .arus-calendar-popup:not(.hidden)');
            if (openPopover && window.getComputedStyle(openPopover).display !== 'none') {
                return;
            }
            const closeTrigger = topDialog.querySelector('[data-modal-close], button[aria-label*="Tutup"]');
            if (closeTrigger && typeof closeTrigger.click === 'function') {
                e.preventDefault();
                closeTrigger.click();
            } else {
                e.preventDefault();
                topDialog.classList.add('hidden');
            }
        }
    });
}

function initConfirmDialogs() {
    const modal = document.getElementById('arusConfirmModal');
    const titleEl = document.getElementById('arusConfirmTitle');
    const msgEl = document.getElementById('arusConfirmMessage');
    const badgeEl = document.getElementById('arusConfirmIconBadge');
    const submitBtn = document.getElementById('arusConfirmSubmitBtn');

    if (!modal || !titleEl || !msgEl || !submitBtn) {
        return;
    }

    let pendingAction = null;

    function closeConfirmDialog() {
        pendingAction = null;
        modal.classList.add('hidden');
    }

    function openConfirmDialog({ title, message, confirmLabel, tone, onConfirm }) {
        titleEl.textContent = title || 'Konfirmasi Tindakan';
        msgEl.textContent = message || '';
        submitBtn.textContent = confirmLabel || 'Ya, Lanjutkan';

        const isPrimary = tone === 'primary';
        submitBtn.className = (isPrimary ? 'btn-arus-primary' : 'btn-arus-danger-solid') +
            ' min-h-[44px] sm:min-h-[38px] w-full sm:w-auto justify-center px-5 text-xs font-bold cursor-pointer';
        if (badgeEl) {
            badgeEl.className = isPrimary
                ? 'w-8 h-8 rounded-lg bg-forest-light text-forest flex items-center justify-center shrink-0'
                : 'w-8 h-8 rounded-lg bg-rose-500/15 text-red flex items-center justify-center shrink-0';
        }

        pendingAction = typeof onConfirm === 'function' ? onConfirm : null;
        modal.classList.remove('hidden');
    }

    window.openArusConfirmModal = openConfirmDialog;
    window.closeArusConfirmModal = closeConfirmDialog;

    submitBtn.addEventListener('click', () => {
        const action = pendingAction;
        closeConfirmDialog();
        if (action) {
            action();
        }
    });

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        const message = form.getAttribute('data-confirm-message');
        if (!message) {
            return;
        }
        if (form.dataset.arusConfirmed === 'true') {
            delete form.dataset.arusConfirmed;
            return;
        }

        e.preventDefault();
        openConfirmDialog({
            title: form.getAttribute('data-confirm-title') || 'Konfirmasi Tindakan',
            message,
            confirmLabel: form.getAttribute('data-confirm-ok') || 'Ya, Lanjutkan',
            tone: form.getAttribute('data-confirm-tone') || 'danger',
            onConfirm: () => {
                form.dataset.arusConfirmed = 'true';
                HTMLFormElement.prototype.submit.call(form);
            },
        });
    });

    document.addEventListener('click', (e) => {
        const trigger = e.target instanceof Element
            ? e.target.closest('[data-confirm-target][data-confirm-message]')
            : null;
        if (!trigger) {
            return;
        }

        e.preventDefault();
        const targetId = trigger.getAttribute('data-confirm-target');
        const targetForm = targetId ? document.getElementById(targetId) : null;
        if (!(targetForm instanceof HTMLFormElement)) {
            return;
        }

        openConfirmDialog({
            title: trigger.getAttribute('data-confirm-title') || 'Konfirmasi Tindakan',
            message: trigger.getAttribute('data-confirm-message'),
            confirmLabel: trigger.getAttribute('data-confirm-ok') || 'Ya, Lanjutkan',
            tone: trigger.getAttribute('data-confirm-tone') || 'danger',
            onConfirm: () => {
                HTMLFormElement.prototype.submit.call(targetForm);
            },
        });
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const saved = localStorage.getItem('arus-theme') || 'system';
    applyTheme(saved);
    updateThemeUI(saved);
    initSidebarLiveClock();
    initIndonesianDatePickers();
    initSearchablePickers();
    initAdvancedSearch();
    initModalA11y();
    initConfirmDialogs();
});
