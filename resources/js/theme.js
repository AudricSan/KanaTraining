/** Bascule clair/sombre. Le thème initial est appliqué par un script inline dans le <head>. */
const KEY = 'theme';

function systemTheme() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function currentTheme() {
    return document.documentElement.dataset.theme || systemTheme();
}

function refreshButton(button) {
    const dark = currentTheme() === 'dark';
    const label = button.querySelector('[data-theme-label]');
    if (label) {
        label.textContent = dark ? 'Thème clair' : 'Thème sombre';
    }
    button.setAttribute('aria-pressed', String(dark));
}

export function initTheme() {
    const button = document.querySelector('[data-theme-toggle]');
    if (!button) {
        return;
    }
    refreshButton(button);
    button.addEventListener('click', () => {
        const next = currentTheme() === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;
        try {
            localStorage.setItem(KEY, next);
        } catch (e) {
            // Stockage indisponible : le thème vaut pour la page seulement.
        }
        refreshButton(button);
    });
}
