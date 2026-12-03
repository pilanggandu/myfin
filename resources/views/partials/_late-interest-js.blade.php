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
            }

            return { daysOverdue, chargeableDays, monthsCharged, amount: Math.max(0, amount) };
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
