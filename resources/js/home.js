/**
 * Accueil : tient à jour le récapitulatif de « Personnaliser ma session » (amélioration progressive).
 * Sans JavaScript, le récapitulatif rendu par le serveur reste valable et le formulaire se soumet normalement ;
 * la validation reste faite côté serveur.
 */
export function initHome() {
    const form = document.querySelector('[data-home-form]');
    if (!form) {
        return;
    }

    const plural = new Intl.PluralRules(form.dataset.locale || document.documentElement.lang || 'fr');
    // Gabarits « forme singulière|forme plurielle » fournis par le serveur (trans_choice).
    const format = (template, count) => {
        const [one, other] = template.split('|');
        return (plural.select(count) === 'one' ? one : other ?? one).replace(':count', String(count));
    };
    const target = (name) => form.querySelector(`[data-sum="${name}"]`);
    const submit = form.querySelector('[data-sum-submit]');
    const hint = form.querySelector('[data-sum-hint]');

    const update = () => {
        const sets = [...form.querySelectorAll('input[name="set_keys[]"]:checked')];
        const count = sets.reduce((total, input) => total + Number(input.dataset.count || 0), 0);
        const mode = form.querySelector('input[name="mode"]:checked')?.dataset.label ?? '';
        const size = form.querySelector('input[name="size"]:checked')?.dataset.label ?? '';
        const none = sets.length === 0;

        target('sets').textContent = none ? form.dataset.none : sets.map((input) => input.dataset.label).join(', ');
        target('count').textContent = String(count);
        target('mode').textContent = mode;
        target('size').textContent = size;
        target('sets').classList.toggle('muted', none);
        target('count').classList.toggle('muted', none);
        target('line-main').textContent = none ? form.dataset.noneLine : format(form.dataset.charsTpl, count);
        target('line-rest').textContent = `${none ? '' : ` · ${format(form.dataset.setsTpl, sets.length)}`} · ${mode} · ${size}`;

        // Sans jeu choisi, le bouton est désactivé et l'aide expliquée (le serveur refuserait de toute façon).
        submit.disabled = none;
        // Zone de statut toujours présente dans le DOM : le message est annoncé quand il apparaît.
        hint.textContent = none ? hint.dataset.text : '';
    };

    form.addEventListener('change', update);
    // Navigation arrière : les cases restaurées par le navigateur peuvent différer du rendu serveur.
    window.addEventListener('pageshow', update);
    update();
}
