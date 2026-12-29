/**
 * PocketSplit - Interactive UI Helpers
 */
document.addEventListener('DOMContentLoaded', () => {
    const html = document.documentElement;
    const currencySym = html.getAttribute('data-currency') || '$';

    // 1. Mobile sidebar toggle
    const sidebar = document.getElementById('appSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const menuToggle = document.getElementById('menuToggle');

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (overlay) overlay.classList.remove('open');
    }

    if (menuToggle && sidebar && overlay) {
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            overlay.classList.toggle('open');
        });
        overlay.addEventListener('click', closeSidebar);
    }

    // 2. Light / dark theme quick toggle (persists in localStorage for instant UX)
    const themeToggle = document.getElementById('themeToggle');
    const savedTheme = localStorage.getItem('ps_theme');
    if (savedTheme === 'dark' || savedTheme === 'light') {
        html.setAttribute('data-theme', savedTheme);
    }
    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', next);
            localStorage.setItem('ps_theme', next);
        });
    }

    // 3. Dismissible flash alerts
    document.querySelectorAll('.flash-item .alert-close').forEach((btn) => {
        btn.addEventListener('click', () => {
            const box = btn.closest('.flash-item');
            if (box) box.remove();
        });
    });

    // Auto-dismiss info/success alerts after 6 seconds
    setTimeout(() => {
        document.querySelectorAll('.flash-item.alert-success, .flash-item.alert-info').forEach((el) => {
            el.style.transition = 'opacity 0.35s ease';
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 350);
        });
    }, 6000);

    // 4. Confirm prompts for destructive actions
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('submit', (e) => {
            if (!window.confirm(el.getAttribute('data-confirm') || 'Are you sure?')) {
                e.preventDefault();
            }
        });
        if (el.tagName === 'A' || el.tagName === 'BUTTON') {
            el.addEventListener('click', (e) => {
                if (!window.confirm(el.getAttribute('data-confirm') || 'Are you sure?')) {
                    e.preventDefault();
                }
            });
        }
    });

    // 5. Live Paycheck Split Calculator on add_transaction.php
    const paycheckAmount = document.getElementById('paycheckAmount');
    const splitInputs = document.querySelectorAll('.split-pct-input');
    const splitPctTotalEl = document.getElementById('splitPctTotal');
    const splitCashTotalEl = document.getElementById('splitCashTotal');

    function fmt(n) {
        return currencySym + Number(n || 0).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function recalcSplit() {
        if (!paycheckAmount || splitInputs.length === 0) return;
        const totalIncome = parseFloat(paycheckAmount.value) || 0;
        let pctSum = 0;
        let cashSum = 0;

        splitInputs.forEach((input) => {
            const pct = Math.max(0, parseFloat(input.value) || 0);
            const share = (totalIncome * pct) / 100;
            pctSum += pct;
            cashSum += share;

            const outId = input.getAttribute('data-target');
            const outEl = outId ? document.getElementById(outId) : null;
            if (outEl) outEl.textContent = fmt(share);
        });

        if (splitPctTotalEl) {
            splitPctTotalEl.textContent = pctSum.toFixed(1).replace(/\.0$/, '') + '%';
            splitPctTotalEl.className = Math.abs(pctSum - 100) < 0.05 ? 'text-success' : 'text-warning';
        }
        if (splitCashTotalEl) {
            splitCashTotalEl.textContent = fmt(cashSum);
        }
    }

    if (paycheckAmount && splitInputs.length > 0) {
        paycheckAmount.addEventListener('input', recalcSplit);
        splitInputs.forEach((input) => input.addEventListener('input', recalcSplit));
        recalcSplit();
    }

    // 6. Auto-fill paycheck amount from remaining/quick buttons
    document.querySelectorAll('[data-fill-amount]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (paycheckAmount) {
                paycheckAmount.value = btn.getAttribute('data-fill-amount');
                recalcSplit();
            }
        });
    });
});
