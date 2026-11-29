/**
 * Progression des invités, conservée dans le `localStorage` du navigateur (PLAN.md, D14).
 * Le serveur balise l'écran de retour et le récapitulatif (`data-progress-*`) pour les invités seulement.
 * Rien ici ne doit casser la page : stockage absent, plein ou navigation privée sont ignorés.
 */

export const STORAGE_KEY = 'kanatraining.progress.v1';
export const MAX_SEEN = 200;
export const MAX_SESSIONS = 200;

/** Progression vide. */
export function emptyProgress() {
    return { v: 1, stats: {}, sessions: [], seen: [] };
}

/** Valide la forme lue ; renvoie une progression vide si le contenu est inexploitable. */
export function normalize(value) {
    if (
        !value ||
        typeof value !== 'object' ||
        value.v !== 1 ||
        !value.stats ||
        typeof value.stats !== 'object' ||
        Array.isArray(value.stats) ||
        !Array.isArray(value.sessions) ||
        !Array.isArray(value.seen)
    ) {
        return emptyProgress();
    }
    return value;
}

/** Ajoute une clé d'événement à `seen`, bornée aux plus récentes. */
function markSeen(seen, event) {
    return [...seen, event].slice(-MAX_SEEN);
}

/**
 * Applique une réponse : `{ event, characterId, correct, at }`. Fonction pure.
 * Un événement déjà vu (rechargement, retour arrière) est ignoré.
 */
export function applyAnswer(progress, answer) {
    if (progress.seen.includes(answer.event)) {
        return progress;
    }
    const id = String(answer.characterId);
    const previous = progress.stats[id] ?? { attempts: 0, successes: 0 };
    return {
        ...progress,
        stats: {
            ...progress.stats,
            [id]: {
                attempts: previous.attempts + 1,
                successes: previous.successes + (answer.correct ? 1 : 0),
                last_answered_at: answer.at,
                last_correct: Boolean(answer.correct),
            },
        },
        seen: markSeen(progress.seen, answer.event),
    };
}

/**
 * Applique une session terminée : `{ event, mode, size, started_at, ended_at, answered, correct }`.
 * `size` vaut null pour une session libre. Fonction pure, dédoublonnée comme `applyAnswer`.
 */
export function applySession(progress, session) {
    if (progress.seen.includes(session.event)) {
        return progress;
    }
    const entry = {
        mode: session.mode,
        size: session.size,
        started_at: session.started_at,
        ended_at: session.ended_at,
        answered: session.answered,
        correct: session.correct,
    };
    return {
        ...progress,
        sessions: [...progress.sessions, entry].slice(-MAX_SESSIONS),
        seen: markSeen(progress.seen, session.event),
    };
}

/** Lit la progression ; null si le stockage est indisponible ou si rien n'est enregistré. */
export function readProgress() {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (raw === null) {
            return null;
        }
        return normalize(JSON.parse(raw));
    } catch {
        return null;
    }
}

function writeProgress(progress) {
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(progress));
    } catch {
        // Stockage plein ou interdit : on abandonne en silence.
    }
}

/** Efface la progression locale (utilisé après un import réussi). */
export function clearProgress() {
    try {
        window.localStorage.removeItem(STORAGE_KEY);
    } catch {
        // Rien à faire.
    }
}

function parseCount(value) {
    const n = Number.parseInt(value ?? '', 10);
    return Number.isFinite(n) && n >= 0 ? n : null;
}

/** Lit les attributs d'une réponse ; null s'ils sont incomplets. */
export function answerFromElement(el) {
    const characterId = parseCount(el.dataset.characterId);
    const event = el.dataset.event;
    if (characterId === null || !event) {
        return null;
    }
    return { event, characterId, correct: el.dataset.correct === '1', at: new Date().toISOString() };
}

/** Lit les attributs d'une session ; null s'ils sont incomplets. */
export function sessionFromElement(el) {
    const answered = parseCount(el.dataset.answered);
    const correct = parseCount(el.dataset.correct);
    const event = el.dataset.event;
    if (answered === null || correct === null || !event || !el.dataset.mode) {
        return null;
    }
    return {
        event,
        mode: el.dataset.mode,
        size: el.dataset.size ? parseCount(el.dataset.size) : null,
        started_at: el.dataset.startedAt,
        ended_at: el.dataset.endedAt,
        answered,
        correct,
    };
}

/** Enregistre la réponse ou la session portée par la page, si l'on est invité. */
export function initGuestProgress() {
    try {
        const answerEl = document.querySelector('[data-progress-answer]');
        const sessionEl = document.querySelector('[data-progress-session]');
        if (!answerEl && !sessionEl) {
            return;
        }

        let progress = readProgress() ?? emptyProgress();
        if (answerEl) {
            const answer = answerFromElement(answerEl);
            if (answer) {
                progress = applyAnswer(progress, answer);
            }
        }
        if (sessionEl) {
            const session = sessionFromElement(sessionEl);
            if (session) {
                progress = applySession(progress, session);
            }
        }
        writeProgress(progress);
    } catch {
        // Ne jamais casser la page.
    }
}

// --- Import de la progression invité après connexion (tâche 5) ---

export const IMPORT_ID_KEY = 'kanatraining.import-id';
export const MAX_IMPORT_STATS = 1000;

let importInFlight = false;

function isCount(value) {
    return Number.isInteger(value) && value >= 0;
}

/**
 * Corps envoyé au serveur : uniquement import_id, stats et sessions, champs connus seulement
 * (ni `v` ni `seen`). Fonction pure. Le serveur revalide tout : ce filtre évite seulement d'envoyer du bruit.
 */
export function buildImportPayload(progress, importId) {
    const stats = {};
    let count = 0;
    for (const [id, entry] of Object.entries(progress?.stats ?? {})) {
        if (count >= MAX_IMPORT_STATS || !/^[1-9][0-9]*$/.test(id) || !entry || !isCount(entry.attempts) || !isCount(entry.successes)) {
            continue;
        }
        const item = { attempts: entry.attempts, successes: entry.successes };
        if (typeof entry.last_answered_at === 'string') {
            item.last_answered_at = entry.last_answered_at;
            item.last_correct = Boolean(entry.last_correct);
        }
        stats[id] = item;
        count += 1;
    }

    const sessions = (Array.isArray(progress?.sessions) ? progress.sessions : [])
        .filter((s) => s && typeof s.mode === 'string' && isCount(s.answered) && isCount(s.correct))
        .slice(-MAX_SESSIONS)
        .map((s) => ({
            mode: s.mode,
            size: s.size ?? null,
            started_at: s.started_at,
            ended_at: s.ended_at,
            answered: s.answered,
            correct: s.correct,
        }));

    return { import_id: importId, stats, sessions };
}

/**
 * Identifiant d'import mémorisé avant l'envoi avec l'empreinte du contenu : une nouvelle tentative du MÊME
 * contenu réutilise l'identifiant (rejeu sans double comptage) ; un contenu différent reçoit un nouvel identifiant,
 * sinon le serveur répondrait « déjà traité » et les nouvelles données seraient perdues.
 */
function ensureImportId(fingerprint) {
    try {
        const stored = JSON.parse(window.localStorage.getItem(IMPORT_ID_KEY) ?? 'null');
        if (stored && typeof stored.id === 'string' && stored.fingerprint === fingerprint) {
            return stored.id;
        }
    } catch {
        // Valeur illisible : on en génère une nouvelle.
    }
    const id = window.crypto.randomUUID();
    window.localStorage.setItem(IMPORT_ID_KEY, JSON.stringify({ id, fingerprint }));
    return id;
}

/**
 * Retire de la progression locale ce que le serveur a confirmé (fonction pure) : les parties jouées
 * pendant l'envoi restent. `sent` est le corps envoyé (stats cumulées, sessions).
 */
export function subtractImported(progress, sent) {
    const stats = {};
    for (const [id, entry] of Object.entries(progress.stats)) {
        const done = sent.stats[id];
        if (!done) {
            stats[id] = entry;
            continue;
        }
        const attempts = entry.attempts - done.attempts;
        if (attempts > 0) {
            stats[id] = { ...entry, attempts, successes: Math.max(0, Math.min(entry.successes - done.successes, attempts)) };
        }
    }
    const sentKeys = new Set(sent.sessions.map((s) => JSON.stringify(s)));
    const sessions = progress.sessions.filter((s) => !sentKeys.delete(JSON.stringify(buildSession(s))));
    return { ...progress, stats, sessions };
}

function buildSession(s) {
    return { mode: s.mode, size: s.size ?? null, started_at: s.started_at, ended_at: s.ended_at, answered: s.answered, correct: s.correct };
}

/**
 * Pour un utilisateur connecté (`data-import-url` sur <body>), envoie la progression locale au serveur.
 * Sur 200 ou 204 : vide la progression locale. Sur toute autre réponse ou erreur : ne touche à rien, sans bruit.
 */
export async function initProgressImport() {
    if (importInFlight) {
        return;
    }
    try {
        const url = document.body?.dataset.importUrl;
        if (!url) {
            return;
        }
        const progress = readProgress();
        if (!progress || (Object.keys(progress.stats).length === 0 && progress.sessions.length === 0)) {
            return;
        }

        importInFlight = true;
        const sent = buildImportPayload(progress, '');
        const importId = ensureImportId(JSON.stringify({ stats: sent.stats, sessions: sent.sessions }));
        sent.import_id = importId;
        const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
            },
            body: JSON.stringify(sent),
        });
        if (response.status === 200 || response.status === 204) {
            // Relire : des réponses ont pu s'ajouter pendant l'envoi, on ne retire que ce qui est confirmé.
            const rest = subtractImported(readProgress() ?? progress, sent);
            if (Object.keys(rest.stats).length === 0 && rest.sessions.length === 0) {
                clearProgress();
            } else {
                writeProgress(rest);
            }
            window.localStorage.removeItem(IMPORT_ID_KEY);
        }
    } catch {
        // Réseau, stockage ou crypto indisponible : on garde tout pour une prochaine visite.
    } finally {
        importInFlight = false;
    }
}
