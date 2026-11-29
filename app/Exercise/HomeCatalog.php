<?php

namespace App\Exercise;

use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\ExerciseSession;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Contenu de l'écran d'accueil (PLAN.md, D22 et D23) : objectifs prêts à lancer, jeux groupés pour la
 * personnalisation, carte « Reprendre ». Les objectifs ne sont définis qu'ici : ce sont des configurations
 * préremplies de `exercise.start`, sans appel nouveau au moteur. Les textes passent tous par `__()`.
 */
final class HomeCatalog
{
    /** Objectif : jeux (clés réelles de la base), mode, taille ('libre' ou nombre) et nature du résumé. */
    private const GOALS = [
        'hiragana' => [
            'glyph' => 'あ', 'title' => 'Apprendre les hiragana', 'summary' => 'base_dakuten',
            'set_keys' => ['hiragana-base', 'hiragana-dakuten'], 'mode' => 'saisie', 'size' => '10',
        ],
        'katakana' => [
            'glyph' => 'ア', 'title' => 'Apprendre les katakana', 'summary' => 'base_dakuten',
            'set_keys' => ['katakana-base', 'katakana-dakuten'], 'mode' => 'saisie', 'size' => '10',
        ],
        'kanji-n5' => [
            'glyph' => '日', 'title' => 'Kanji N5', 'summary' => 'kanji_count',
            'set_keys' => ['kanji-n5'], 'mode' => 'qcm', 'size' => '10',
        ],
        'mix' => [
            'glyph' => '混', 'title' => 'Tout mélanger', 'summary' => 'all_kana',
            'set_keys' => ['hiragana-base', 'hiragana-dakuten', 'katakana-base', 'katakana-dakuten'],
            'mode' => 'qcm', 'size' => 'libre',
        ],
    ];

    /** Nom de la variante d'un jeu de kana (fin de la clé après « hiragana- » ou « katakana- »). */
    private const VARIANTS = [
        'base' => 'Base',
        'dakuten' => 'Dakuten',
        'combo' => 'Combinaisons',
        'combo-dakuten' => 'Comb. dakuten',
    ];

    /** @param  Collection<int, CharacterSet>  $sets  jeux avec `active_count` */
    public function __construct(private readonly Collection $sets) {}

    /**
     * Objectifs dont tous les jeux existent en base (les autres sont masqués).
     *
     * @return list<array{id: string, glyph: string, title: string, summary: string, set_keys: list<string>, mode: string, size: string}>
     */
    public function goals(): array
    {
        $byKey = $this->sets->keyBy('key');
        $goals = [];
        foreach (self::GOALS as $id => $goal) {
            if (collect($goal['set_keys'])->contains(fn ($key) => ! $byKey->has($key))) {
                continue;
            }
            $summary = match ($goal['summary']) {
                'base_dakuten' => __('Base + dakuten'),
                'kanji_count' => trans_choice(':count kanji', (int) $byKey[$goal['set_keys'][0]]->active_count),
                default => __('Tous les kana'),
            };
            $goals[] = [
                'id' => $id,
                'glyph' => $goal['glyph'],
                'title' => __($goal['title']),
                'summary' => implode(' · ', [$summary, self::modeLabel($goal['mode']), self::sizeLabel($goal['size'])]),
                'set_keys' => $goal['set_keys'],
                'mode' => $goal['mode'],
                'size' => $goal['size'],
            ];
        }

        return $goals;
    }

    /**
     * Jeux de la personnalisation, par ligne (Hiragana, Katakana, Kanji), avec un échantillon de caractères.
     *
     * @return list<array{title: string, sets: list<array{key: string, variant: string, label: string, sample: string, count: int}>}>
     */
    public function groups(): array
    {
        $rows = [
            [__('Hiragana'), $this->sets->where('kind', 'kana')->where('script', 'hiragana')],
            [__('Katakana'), $this->sets->where('kind', 'kana')->where('script', 'katakana')],
            [__('Kanji JLPT'), $this->sets->where('kind', 'kanji')],
        ];

        $groups = [];
        foreach ($rows as [$title, $sets]) {
            if ($sets->isEmpty()) {
                continue;
            }
            $groups[] = ['title' => $title, 'sets' => $sets->map(fn (CharacterSet $set) => [
                'key' => $set->key,
                'variant' => $this->variant($set),
                'label' => $title.' · '.$this->variant($set),
                'sample' => $this->sample($set),
                'count' => (int) $set->active_count,
            ])->values()->all()];
        }

        return $groups;
    }

    /**
     * Jeux cochés au départ : hiragana base + dakuten, s'ils existent.
     *
     * @return list<string>
     */
    public function defaultKeys(): array
    {
        return $this->sets->pluck('key')->intersect(['hiragana-base', 'hiragana-dakuten'])->values()->all();
    }

    /**
     * Dernière session du compte, avec sa configuration relançable (jeux encore présents en base).
     *
     * @return array{title: string, details: string, set_keys: list<string>, mode: string, size: string}|null
     */
    public function resume(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $session = ExerciseSession::query()->where('user_id', $user->id)->whereNotNull('set_keys')
            ->orderByDesc('ended_at')->orderByDesc('id')->first();
        if ($session === null || Mode::tryFrom($session->mode) === null) {
            return null;
        }

        $byKey = $this->sets->keyBy('key');
        $keys = array_values(array_filter($session->set_keys, fn ($key) => $byKey->has($key)));
        if ($keys === []) {
            return null;
        }

        $labels = collect($keys)->map(fn ($key) => $this->setLabel($byKey[$key]));
        $size = $session->size === null ? 'libre' : (string) $session->size;
        $when = $session->ended_at->copy()->locale(app()->getLocale())->diffForHumans();

        return [
            'title' => $labels->count() > 3 ? trans_choice(':count jeux de caractères', $labels->count()) : $labels->implode(', '),
            'details' => __(':config · dernière session :when (:score)', [
                'config' => self::modeLabel($session->mode).' · '.self::sizeLabel($size),
                'when' => $when,
                'score' => $session->correct.'/'.$session->answered,
            ]),
            'set_keys' => $keys,
            'mode' => $session->mode,
            'size' => $size,
        ];
    }

    public static function modeLabel(string $mode): string
    {
        return match ($mode) {
            'qcm' => __('QCM'),
            'inverse' => __('Inverse'),
            default => __('Saisie'),
        };
    }

    public static function sizeLabel(string $size): string
    {
        return $size === 'libre' ? __('Session libre') : trans_choice(':count question|:count questions', (int) $size);
    }

    /** Nom court de la variante (Base, Dakuten, N5…), repli sur le libellé enregistré. */
    public static function variant(CharacterSet $set): string
    {
        if ($set->kind === 'kanji' && $set->jlpt_level) {
            return 'N'.$set->jlpt_level;
        }
        $name = preg_replace('/^(hiragana|katakana)-/', '', $set->key);

        return isset(self::VARIANTS[$name]) ? __(self::VARIANTS[$name]) : $set->label;
    }

    /** Libellé localisé d'un jeu (« Hiragana · Base »), partagé par l'accueil et les statistiques. */
    public static function setLabel(CharacterSet $set): string
    {
        $group = match (true) {
            $set->kind === 'kanji' => __('Kanji JLPT'),
            $set->script === 'katakana' => __('Katakana'),
            default => __('Hiragana'),
        };

        return $group.' · '.self::variant($set);
    }

    /** Quelques caractères du jeu (2 pour les combinaisons, qui sont plus larges), séparés par une espace. */
    private function sample(CharacterSet $set): string
    {
        $chars = Character::query()->where('character_set_id', $set->id)->where('active', true)
            ->orderBy('position')->limit(3)->pluck('character');
        if ($chars->contains(fn ($c) => mb_strlen($c) > 1)) {
            $chars = $chars->take(2);
        }

        return $chars->implode(' ');
    }
}
