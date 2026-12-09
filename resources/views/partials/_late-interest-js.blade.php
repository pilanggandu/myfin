<script>
    window.ArusLateInterest = window.ArusLateInterest || {
        calculate(baseAmount, dueDateStr, payDateStr, type, rate, graceDays) {
            const base = Number(baseAmount) || 0;
            const rateNum = Number(rate) || 0;
            const grace = Math.max(0, parseInt(graceDays, 10) || 0);

            if (!dueDateStr || !payDateStr || !type || type === 'none' || rateNum <= 0 || base <= 0) {
                return { daysOverdue: 0, chargeableDays: 0, monthsCharged: 0, amount: 0 };
            }

            const due = new Date(dueDateStr.substring(0, 10) + 'T00:00:00');
            const paid = new Date(payDateStr.substring(0, 10) + 'T00:00:00');
            if (isNaN(due.getTime()) || isNaN(paid.getTime()) || paid <= due) {
                return { daysOverdue: 0, chargeableDays: 0, monthsCharged: 0, amount: 0 };
            }

            const daysOverdue = Math.round((paid - due) / 86400000);
            const chargeableDays = Math.max(0, daysOverdue - grace);
            if (chargeableDays <= 0) {
                return { daysOverdue, chargeableDays: 0, monthsCharged: 0, amount: 0 };
            }

            let monthsCharged = 0;
            let amount = 0;
            if (type === 'daily') {
                amount = Math.round(base * (rateNum / 100) * chargeableDays * 100) / 100;
            } else if (type === 'monthly') {
                monthsCharged = Math.ceil(chargeableDays / 30);
                amount = Math.round(base * (rateNum / 100) * monthsCharged * 100) / 100;
            } else if (type === 'fixed_once') {
                amount = Math.round(base * (rateNum / 100) * 100) / 100;
            } else if (type === 'fixed_amount') {
                amount = Math.round(rateNum * 100) / 100;
            }

            return { daysOverdue, chargeableDays, monthsCharged, amount: Math.max(0, amount) };
        },

        calculateForItems(items, payDateStr, type, rate, graceDays, baseResolver) {
            let autoTotal = 0;
            let overdueCount = 0;
            let maxDaysOverdue = 0;
            let anyInGrace = false;

            if (!Array.isArray(items) || !type || type === 'none' || !(Number(rate) > 0) || !payDateStr) {
                return { total: 0, overdueCount: 0, maxDaysOverdue: 0, anyInGrace: false };
            }

            for (const item of items) {
                const base = typeof baseResolver === 'function' ? Number(baseResolver(item)) : (Number(item.principal_amount) || 0);
                if (base <= 0) continue;

                const res = this.calculate(base, item.due_date, payDateStr, type, rate, graceDays);
                if (res.daysOverdue > maxDaysOverdue) {
                    maxDaysOverdue = res.daysOverdue;
                }
                if (res.daysOverdue > 0 && res.chargeableDays <= 0) {
                    anyInGrace = true;
                }
                if (res.amount > 0) {
                    overdueCount++;
                    if (type === 'fixed_amount') {
                        autoTotal = res.amount;
                    } else {
                        autoTotal += res.amount;
                    }
                }
            }

            return {
                total: Math.round(autoTotal * 100) / 100,
                overdueCount,
                maxDaysOverdue,
                anyInGrace,
            };
        },

        _panels: {},

        registerPanel(key, config) {
            this._panels[key] = {
                ...config,
                manualOpen: Boolean(config.initialManualOpen),
                lastAutoTotal: 0,
            };
        },

        resetPanel(key) {
            const panel = this._panels[key];
            if (!panel) return;
            panel.manualOpen = false;
            panel.lastAutoTotal = 0;
            const waiveBox = document.getElementById(panel.waiveId);
            const input = document.getElementById(panel.inputId);
            if (waiveBox) waiveBox.checked = false;
            if (input) {
                input.disabled = false;
                input.value = 0;
            }
        },

        syncPanel(key, options = {}) {
            const panel = this._panels[key];
            if (!panel) return;

            const autoTotal = Number(options.autoTotal) || 0;
            const autoNotice = options.autoNotice || '';
            const suppressed = Boolean(options.suppressed);

            const box = document.getElementById(panel.boxId);
            const toggleWrap = document.getElementById(panel.toggleWrapId);
            const toggleBtn = document.getElementById(panel.toggleBtnId);
            const closeBtn = document.getElementById(panel.closeBtnId);
            const notice = document.getElementById(panel.noticeId);
            const input = document.getElementById(panel.inputId);
            const waiveBox = document.getElementById(panel.waiveId);
            if (!box || !input) return;

            if (suppressed) {
                box.classList.add('hidden');
                if (toggleWrap) toggleWrap.classList.add('hidden');
                if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
                input.value = 0;
                this.updatePanelSummary(key);
                return;
            }

            const hasAuto = autoTotal > 0;
            panel.lastAutoTotal = autoTotal;

            if (hasAuto) {
                box.classList.remove('hidden');
                if (toggleWrap) toggleWrap.classList.add('hidden');
                if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
                if (closeBtn) closeBtn.classList.add('hidden');
                if (notice) {
                    notice.textContent = autoNotice;
                }
                if (!waiveBox || !waiveBox.checked) {
                    input.disabled = false;
                    input.value = autoTotal;
                }
            } else if (panel.manualOpen) {
                box.classList.remove('hidden');
                if (toggleWrap) toggleWrap.classList.add('hidden');
                if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
                if (closeBtn) closeBtn.classList.remove('hidden');
                if (notice) {
                    notice.textContent = autoNotice || 'Isi nominal denda atau bunga keterlambatan manual sesuai tagihan riil.';
                }
            } else {
                box.classList.add('hidden');
                if (toggleWrap) toggleWrap.classList.remove('hidden');
                if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
                if (closeBtn) closeBtn.classList.add('hidden');
                if (!waiveBox || !waiveBox.checked) {
                    input.disabled = false;
                    input.value = 0;
                }
            }

            this.updatePanelSummary(key);
        },

        openManualPanel(key, focusInput = true) {
            const panel = this._panels[key];
            if (!panel) return;
            panel.manualOpen = true;
            const box = document.getElementById(panel.boxId);
            const toggleWrap = document.getElementById(panel.toggleWrapId);
            const toggleBtn = document.getElementById(panel.toggleBtnId);
            const closeBtn = document.getElementById(panel.closeBtnId);
            const notice = document.getElementById(panel.noticeId);
            const input = document.getElementById(panel.inputId);
            const waiveBox = document.getElementById(panel.waiveId);

            if (waiveBox) waiveBox.checked = false;
            if (input) input.disabled = false;
            if (box) box.classList.remove('hidden');
            if (toggleWrap) toggleWrap.classList.add('hidden');
            if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
            if (closeBtn) closeBtn.classList.toggle('hidden', panel.lastAutoTotal > 0);
            if (notice && !notice.textContent.trim()) {
                notice.textContent = 'Isi nominal denda atau bunga keterlambatan manual sesuai tagihan riil.';
            }

            this.updatePanelSummary(key);
            if (focusInput && input) {
                setTimeout(() => {
                    input.focus();
                    input.select();
                }, 30);
            }
        },

        closeManualPanel(key) {
            const panel = this._panels[key];
            if (!panel || panel.lastAutoTotal > 0) return;
            panel.manualOpen = false;
            const box = document.getElementById(panel.boxId);
            const toggleWrap = document.getElementById(panel.toggleWrapId);
            const toggleBtn = document.getElementById(panel.toggleBtnId);
            const input = document.getElementById(panel.inputId);
            const waiveBox = document.getElementById(panel.waiveId);

            if (waiveBox) waiveBox.checked = false;
            if (input) {
                input.disabled = false;
                input.value = 0;
            }
            if (box) box.classList.add('hidden');
            if (toggleWrap) toggleWrap.classList.remove('hidden');
            if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
            this.updatePanelSummary(key);
            if (toggleBtn) {
                toggleBtn.focus();
            }
        },

        toggleWaive(key, checked, recalculateFn) {
            const panel = this._panels[key];
            if (!panel) return;
            const input = document.getElementById(panel.inputId);
            if (!input) return;
            if (checked) {
                input.value = 0;
                input.disabled = true;
            } else {
                input.disabled = false;
                if (typeof recalculateFn === 'function') {
                    recalculateFn();
                }
            }
            this.updatePanelSummary(key);
        },

        updatePanelSummary(key) {
            const panel = this._panels[key];
            if (!panel) return;
            const base = typeof panel.getBaseAmount === 'function' ? (Number(panel.getBaseAmount()) || 0) : 0;
            const waive = document.getElementById(panel.waiveId)?.checked;
            const late = waive ? 0 : (Number(document.getElementById(panel.inputId)?.value) || 0);
            const totalEl = document.getElementById(panel.totalOutflowId);
            if (totalEl) {
                totalEl.textContent = this.formatCurrency(base + late);
            }
        },

        formatCurrency(value) {
            const num = Number(value) || 0;
            const hasDecimals = Math.abs(num % 1) > 0.001;
            return 'Rp ' + num.toLocaleString('id-ID', {
                minimumFractionDigits: hasDecimals ? 2 : 0,
                maximumFractionDigits: hasDecimals ? 2 : 0,
            });
        }
    };
</script>
