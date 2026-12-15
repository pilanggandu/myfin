import { initTheme, getThemeIconSvg } from './theme.js';

function updateGuestIcon() {
    const isDark = document.documentElement.classList.contains('dark');
    const icon = document.getElementById('guestThemeIcon');
    const label = document.getElementById('guestThemeLabel');
    if (icon) {
        icon.innerHTML = getThemeIconSvg(isDark ? 'light' : 'dark');
    }
    if (label) {
        label.textContent = isDark ? 'Mode Terang' : 'Mode Gelap';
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
