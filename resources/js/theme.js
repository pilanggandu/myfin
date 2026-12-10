export function applyTheme(theme) {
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

export function updateThemeUI(theme) {
    document.querySelectorAll('[data-theme-value]').forEach((el) => {
        const val = el.getAttribute('data-theme-value');
        const isActive = val === theme;
        if (el.tagName === 'INPUT' && el.type === 'radio') {
            el.checked = isActive;
        } else if (isActive) {
            el.classList.add('active-theme', 'font-bold', 'bg-forest-light', 'text-forest');
            el.setAttribute('aria-selected', 'true');
            el.setAttribute('aria-checked', 'true');
        } else {
            el.classList.remove('active-theme', 'font-bold', 'bg-forest-light', 'text-forest');
            el.setAttribute('aria-selected', 'false');
            el.setAttribute('aria-checked', 'false');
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

export function initTheme() {
    window.setArusTheme = function (theme) {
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

    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
        const saved = localStorage.getItem('arus-theme') || 'system';
        if (saved === 'system') {
            applyTheme('system');
        }
    });

    const saved = localStorage.getItem('arus-theme') || 'system';
    applyTheme(saved);
    updateThemeUI(saved);
}
