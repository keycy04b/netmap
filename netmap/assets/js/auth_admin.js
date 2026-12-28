(() => {
    'use strict';

    const key = 'netmap-theme';
    const button = document.getElementById('authThemeToggle');
    let dark = true;

    try {
        const savedTheme = localStorage.getItem(key);
        if (savedTheme !== null) dark = savedTheme === 'dark';
    } catch (error) {
        dark = true;
    }

    const applyTheme = () => {
        document.documentElement.classList.toggle('netmap-dark', dark);
        if (button) {
            button.textContent = dark ? '☀ Modo claro' : '☾ Modo oscuro';
            button.setAttribute('aria-pressed', String(dark));
        }
    };

    applyTheme();
    button?.addEventListener('click', () => {
        dark = !dark;
        applyTheme();
        try {
            localStorage.setItem(key, dark ? 'dark' : 'light');
        } catch (error) {
            return;
        }
    });
})();
