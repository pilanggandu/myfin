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

        _round2(value) {
            return Math.round((Number(value) || 0) * 100) / 100;
        },

        _getTotalInput(key, panel) {
            return document.getElementById(panel?.totalInputId || (key + '_late_total_amount'));
        },

        _getTotalWarn(key, panel) {
            return document.getElementById(panel?.totalWarnId || (key + '_late_total_warn'));
        },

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
            const totalInput = this._getTotalInput(key, panel);
            const totalWarn = this._getTotalWarn(key, panel);
            if (waiveBox) waiveBox.checked = false;
            if (input) {
                input.disabled = false;
                input.value = 0;
            }
            if (totalInput) {
                totalInput.disabled = false;
                totalInput.value = this._round2(typeof panel.getBaseAmount === 'function' ? panel.getBaseAmount() : 0);
            }
            if (totalWarn) {
                totalWarn.classList.add('hidden');
                totalWarn.textContent = '';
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
            const totalInput = this._getTotalInput(key, panel);
            const totalWarn = this._getTotalWarn(key, panel);
            const waiveBox = document.getElementById(panel.waiveId);
            if (!box || !input) return;

            if (suppressed) {
                box.classList.add('hidden');
                if (toggleWrap) toggleWrap.classList.add('hidden');
                if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
                input.value = 0;
                if (totalWarn) {
                    totalWarn.classList.add('hidden');
                    totalWarn.textContent = '';
                }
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
                    if (totalInput) totalInput.disabled = false;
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
                    if (totalInput) totalInput.disabled = false;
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
            const totalInput = this._getTotalInput(key, panel);
            const waiveBox = document.getElementById(panel.waiveId);

            if (waiveBox) waiveBox.checked = false;
            if (input) input.disabled = false;
            if (totalInput) totalInput.disabled = false;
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
            const totalInput = this._getTotalInput(key, panel);
            const totalWarn = this._getTotalWarn(key, panel);
            const waiveBox = document.getElementById(panel.waiveId);

            if (waiveBox) waiveBox.checked = false;
            if (input) {
                input.disabled = false;
                input.value = 0;
            }
            if (totalInput) totalInput.disabled = false;
            if (totalWarn) {
                totalWarn.classList.add('hidden');
                totalWarn.textContent = '';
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
            const totalInput = this._getTotalInput(key, panel);
            const totalWarn = this._getTotalWarn(key, panel);
            if (!input) return;
            if (checked) {
                input.value = 0;
                input.disabled = true;
                if (totalInput) totalInput.disabled = true;
                if (totalWarn) {
                    totalWarn.classList.add('hidden');
                    totalWarn.textContent = '';
                }
            } else {
                input.disabled = false;
                if (totalInput) totalInput.disabled = false;
                if (typeof recalculateFn === 'function') {
                    recalculateFn();
                }
            }
            this.updatePanelSummary(key);
        },

        onLateInputChanged(key) {
            const panel = this._panels[key];
            if (!panel) return;
            const totalWarn = this._getTotalWarn(key, panel);
            if (totalWarn) {
                totalWarn.classList.add('hidden');
                totalWarn.textContent = '';
            }
            this.updatePanelSummary(key, { source: 'late' });
        },

        onTotalInputChanged(key) {
            const panel = this._panels[key];
            if (!panel) return;
            const input = document.getElementById(panel.inputId);
            const totalInput = this._getTotalInput(key, panel);
            const totalWarn = this._getTotalWarn(key, panel);
            const waiveBox = document.getElementById(panel.waiveId);
            if (!input || !totalInput) return;

            if (waiveBox && waiveBox.checked) {
                waiveBox.checked = false;
                input.disabled = false;
            }

            const base = this._round2(typeof panel.getBaseAmount === 'function' ? panel.getBaseAmount() : 0);
            const raw = totalInput.value;

            if (raw === '' || isNaN(Number(raw))) {
                input.value = 0;
                if (totalWarn) {
                    totalWarn.classList.remove('hidden');
                    totalWarn.textContent = 'Minimal sebesar tagihan ' + this.formatCurrency(base) + '.';
                }
                this.updatePanelSummary(key, { source: 'total' });
                return;
            }

            const totalVal = Number(raw);
            if (totalVal < base) {
                input.value = 0;
                if (totalWarn) {
                    totalWarn.classList.remove('hidden');
                    totalWarn.textContent = 'Kurang dari tagihan pokok (' + this.formatCurrency(base) + '); ubah nominal di atas jika bayar sebagian.';
                }
            } else {
                if (totalWarn) {
                    totalWarn.classList.add('hidden');
                    totalWarn.textContent = '';
                }
                input.value = this._round2(totalVal - base);
            }

            this.updatePanelSummary(key, { source: 'total' });
        },

        onTotalInputBlur(key) {
            const panel = this._panels[key];
            if (!panel) return;
            const input = document.getElementById(panel.inputId);
            const totalInput = this._getTotalInput(key, panel);
            const totalWarn = this._getTotalWarn(key, panel);
            const waive = document.getElementById(panel.waiveId)?.checked;
            if (!input || !totalInput) return;

            const base = this._round2(typeof panel.getBaseAmount === 'function' ? panel.getBaseAmount() : 0);
            const late = waive ? 0 : Math.max(0, this._round2(input.value));
            totalInput.value = this._round2(base + late);
            if (totalWarn) {
                totalWarn.classList.add('hidden');
                totalWarn.textContent = '';
            }
            this.updatePanelSummary(key, { source: 'late' });
        },

        updatePanelSummary(key, options = {}) {
            const panel = this._panels[key];
            if (!panel) return;
            const base = this._round2(typeof panel.getBaseAmount === 'function' ? panel.getBaseAmount() : 0);
            const waive = document.getElementById(panel.waiveId)?.checked;
            const late = waive ? 0 : Math.max(0, this._round2(document.getElementById(panel.inputId)?.value));
            const total = this._round2(base + late);

            const totalEl = document.getElementById(panel.totalOutflowId);
            if (totalEl) {
                totalEl.textContent = this.formatCurrency(total);
            }

            const totalInput = this._getTotalInput(key, panel);
            if (totalInput && options.source !== 'total' && document.activeElement !== totalInput) {
                totalInput.value = total;
                totalInput.disabled = Boolean(waive);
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
