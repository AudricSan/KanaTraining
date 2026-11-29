/** Améliorations de l'écran d'exercice : focus, raccourcis 1-4, anti double envoi. */
export function initExercise() {
    const target = document.querySelector('[data-autofocus]');
    if (target) {
        target.focus({ preventScroll: true });
    }

    const form = document.querySelector('[data-exercise-form]');
    if (form) {
        form.addEventListener('submit', (event) => {
            if (form.dataset.sent) {
                event.preventDefault();
                return;
            }
            form.dataset.sent = '1';
        });
    }

    // Page restaurée depuis le cache de navigation : le formulaire doit de nouveau être utilisable.
    window.addEventListener('pageshow', () => {
        if (form) {
            delete form.dataset.sent;
        }
    });

    const choices = document.querySelectorAll('[data-choice-key]');
    const next = document.querySelector('[data-next]');
    if (choices.length === 0 && !next) {
        return;
    }
    document.addEventListener('keydown', (event) => {
        if (event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        const choice = [...choices].find((c) => c.dataset.choiceKey === event.key);
        if (choice) {
            event.preventDefault();
            choice.click();
        } else if (next && event.key === 'Enter' && document.activeElement?.tagName !== 'A') {
            event.preventDefault();
            next.click();
        }
    });
}
