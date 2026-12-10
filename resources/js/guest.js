import { initTheme } from './theme.js';

function updateGuestIcon() {
    const isDark = document.documentElement.classList.contains('dark');
    const icon = document.getElementById('guestThemeIcon');
    if (icon) {
        icon.textContent = isDark ? '☀️' : '🌙';
    }
}

function toggleGuestTheme() {
    const isDark = document.documentElement.classList.contains('dark');
    const next = isDark ? 'light' : 'dark';
    if (window.setArusTheme) {
        window.setArusTheme(next);
    }
    updateGuestIcon();
}

window.toggleGuestTheme = toggleGuestTheme;

document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    updateGuestIcon();

    const themeBtn = document.getElementById('guestThemeBtn');
    if (themeBtn) {
        themeBtn.addEventListener('click', toggleGuestTheme);
    }
});
