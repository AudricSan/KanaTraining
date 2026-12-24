import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    applyAnswer,
    applySession,
    buildImportPayload,
    emptyProgress,
    MAX_IMPORT_STATS,
    MAX_SEEN,
    MAX_SESSIONS,
    normalize,
    subtractImported,
} from '../../resources/js/progress.js';

const at = '2026-01-01T10:00:00.000Z';
const answer = (event, correct = true, characterId = 7) => ({ event, characterId, correct, at });
const session = (event) => ({ event, mode: 'qcm', size: 10, started_at: at, ended_at: at, answered: 10, correct: 8 });

test('normalize : un contenu inexploitable donne une progression vide', () => {
    for (const value of [null, 'x', {}, { v: 2, stats: {}, sessions: [], seen: [] }, { v: 1, stats: [], sessions: [], seen: [] }]) {
        assert.deepEqual(normalize(value), emptyProgress());
    }
    const valid = applyAnswer(emptyProgress(), answer('a'));
    assert.equal(normalize(valid), valid);
});

test('applyAnswer : cumule sans modifier la progression reçue', () => {
    const start = emptyProgress();
    const once = applyAnswer(start, answer('a', true));
    const twice = applyAnswer(once, answer('b', false));

    assert.deepEqual(start, emptyProgress());
    assert.deepEqual(twice.stats['7'], { attempts: 2, successes: 1, last_answered_at: at, last_correct: false });
});

test('applyAnswer et applySession : un événement déjà vu est ignoré', () => {
    const answered = applyAnswer(emptyProgress(), answer('a'));
    assert.equal(applyAnswer(answered, answer('a')), answered);

    const played = applySession(emptyProgress(), session('s'));
    assert.equal(applySession(played, session('s')), played);
    assert.equal(played.sessions.length, 1);
});

test('les historiques sont bornés aux plus récents', () => {
    let progress = emptyProgress();
    for (let i = 0; i < MAX_SESSIONS + 5; i += 1) {
        progress = applySession(progress, session(`s${i}`));
    }
    assert.equal(progress.sessions.length, MAX_SESSIONS);
    assert.equal(progress.seen.length, MAX_SEEN);
    assert.equal(progress.seen.at(-1), `s${MAX_SESSIONS + 4}`);
});

test("buildImportPayload : n'envoie que les champs connus et les entrées valides", () => {
    const progress = applySession(applyAnswer(emptyProgress(), answer('a')), session('s'));
    progress.stats['007'] = { attempts: 1, successes: 1 };
    progress.stats['8'] = { attempts: -1, successes: 0 };
    progress.stats['9'] = { attempts: 1, successes: 1, extra: 'x' };

    const payload = buildImportPayload(progress, 'id');

    assert.deepEqual(Object.keys(payload).sort(), ['import_id', 'sessions', 'stats']);
    assert.deepEqual(Object.keys(payload.stats), ['7', '9']);
    assert.deepEqual(payload.stats['9'], { attempts: 1, successes: 1 });
    assert.equal('event' in payload.sessions[0], false);
});

test('un import au-delà de la limite se poursuit au passage suivant, sans perte', () => {
    const progress = emptyProgress();
    for (let id = 1; id <= MAX_IMPORT_STATS + 3; id += 1) {
        progress.stats[id] = { attempts: 1, successes: 1 };
    }
    const sent = buildImportPayload(progress, 'id');
    assert.equal(Object.keys(sent.stats).length, MAX_IMPORT_STATS);
    assert.equal(Object.keys(subtractImported(progress, sent).stats).length, 3);
});

test("subtractImported : garde ce qui a été joué pendant l'envoi", () => {
    const before = applySession(applyAnswer(emptyProgress(), answer('a')), session('s1'));
    const sent = buildImportPayload(before, 'id');
    const later = { ...session('s2'), correct: 3 };
    const during = applySession(applyAnswer(before, answer('b', false)), later);

    const rest = subtractImported(during, sent);

    assert.equal(rest.stats['7'].attempts, 1);
    assert.equal(rest.stats['7'].successes, 0);
    assert.deepEqual(rest.sessions.map((s) => s.correct), [3]);
    assert.deepEqual(subtractImported(before, sent).stats, {});
});
