const THEME_ICONS = {
    light: '<svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" /></svg>',
    dark: '<svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" /></svg>',
    system: '<svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25A2.25 2.25 0 0 1 5.25 3h13.5A2.25 2.25 0 0 1 21 5.25Z" /></svg>',
};

export function getThemeIconSvg(theme) {
    return THEME_ICONS[theme] || THEME_ICONS.system;
}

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
            el.classList.add('active-theme', 'font-bold', 'bg-forest-light', 'text-forest', 'border-forest');
            el.setAttribute('aria-selected', 'true');
            el.setAttribute('aria-checked', 'true');
        } else {
            el.classList.remove('active-theme', 'font-bold', 'bg-forest-light', 'text-forest', 'border-forest');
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
        iconEl.innerHTML = getThemeIconSvg(theme);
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
