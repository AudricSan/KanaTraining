/**
 * Interrupteur clair/sombre. Le thème mémorisé est appliqué avant le rendu par public/theme-init.js ;
 * sans choix mémorisé, on suit le thème du système (y compris s'il change pendant la visite).
 */
const KEY = 'theme';
const THEME_COLORS = { light: '#f4efe4', dark: '#15130f' };

function systemQuery() {
    return window.matchMedia('(prefers-color-scheme: dark)');
}

function currentTheme() {
    return document.documentElement.dataset.theme || (systemQuery().matches ? 'dark' : 'light');
}

function stored() {
    try {
        const value = localStorage.getItem(KEY);
        return value === 'light' || value === 'dark' ? value : null;
    } catch (e) {
        return null;
    }
}

function syncMetaColor(theme) {
    document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => {
        meta.setAttribute('content', THEME_COLORS[theme]);
        meta.removeAttribute('media');
    });
}

function refreshButton(button) {
    // Le libellé reste « Thème sombre » : c'est l'état (aria-pressed) qui dit s'il est actif.
    button.setAttribute('aria-pressed', String(currentTheme() === 'dark'));
}

export function initTheme() {
    const button = document.querySelector('[data-theme-toggle]');
    if (!button) {
        return;
    }
    button.hidden = false; // sans JavaScript, l'interrupteur resterait inerte : il est masqué dans le HTML
    refreshButton(button);

    button.addEventListener('click', () => {
        const next = currentTheme() === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;
        try {
            localStorage.setItem(KEY, next);
        } catch (e) {
            // Stockage indisponible : le thème vaut pour la page seulement.
        }
        syncMetaColor(next);
        refreshButton(button);
    });

    // Sans choix mémorisé, le thème du système fait foi.
    systemQuery().addEventListener('change', () => {
        if (stored() === null && !document.documentElement.dataset.theme) {
            refreshButton(button);
        }
    });
}
