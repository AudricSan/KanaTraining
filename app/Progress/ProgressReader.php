<?php

namespace App\Progress;

use App\Exercise\HomeCatalog;
use App\Models\CharacterSet;
use App\Models\CharacterStat;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Lecture de la progression d'un utilisateur connecté : poids de tirage et statistiques (PLAN.md, D15). */
class ProgressReader
{
    /**
     * Poids figés pour un exercice, limités aux caractères des jeux choisis.
     *
     * @param  list<int|string>  $characterIds
     * @return array<int, float>
     */
    public function weightsFor(User $user, array $characterIds): array
    {
        if ($characterIds === []) {
            return [];
        }

        $weights = [];
        foreach (array_chunk($characterIds, 500) as $chunk) {
            $rows = CharacterStat::query()
                ->where('user_id', $user->id)
                ->whereIn('character_id', $chunk)
                ->get(['character_id', 'attempts', 'successes', 'last_correct'])
                ->map(fn (CharacterStat $s) => $s->only(['character_id', 'attempts', 'successes', 'last_correct']));
            $weights += Weighting::forStats($rows);
        }

        return $weights;
    }

    /**
     * Statistiques par jeu de caractères : caractères travaillés (plus faibles d'abord) et nombre de jamais vus.
     *
     * @return array{
     *     characters: int, attempts: int, successes: int, percent: int|null,
     *     sets: list<array{key: string, label: string, unseen: int, rows: list<array{
     *         character: string, attempts: int, successes: int, percent: int, last_answered_at: ?Carbon, last_correct: ?bool
     *     }>}>
     * }
     */
    public function overview(User $user): array
    {
        $sets = CharacterSet::query()->orderBy('position')->get();
        $active = DB::table('characters')->where('active', true)
            ->selectRaw('character_set_id, count(*) as total')->groupBy('character_set_id')
            ->pluck('total', 'character_set_id');

        $stats = CharacterStat::query()
            ->where('character_stats.user_id', $user->id)
            ->join('characters', 'characters.id', '=', 'character_stats.character_id')
            ->where('character_stats.attempts', '>', 0)
            ->orderBy('characters.position')
            ->get([
                'characters.character_set_id', 'characters.character', 'characters.position',
                'character_stats.attempts', 'character_stats.successes',
                'character_stats.last_answered_at', 'character_stats.last_correct',
            ])
            ->groupBy('character_set_id');

        $totalAttempts = 0;
        $totalSuccesses = 0;
        $totalCharacters = 0;
        $result = [];

        foreach ($sets as $set) {
            $rows = ($stats[$set->id] ?? collect())
                ->map(fn ($s) => [
                    'character' => $s->character,
                    'attempts' => (int) $s->attempts,
                    'successes' => (int) $s->successes,
                    'percent' => (int) round(100 * $s->successes / $s->attempts),
                    'last_answered_at' => $s->last_answered_at,
                    'last_correct' => $s->last_correct,
                    'position' => (int) $s->position,
                ])
                // Plus faibles d'abord (taux, puis plus d'essais), puis ordre du jeu.
                ->sortBy([['percent', 'asc'], ['attempts', 'desc'], ['position', 'asc']])
                ->values();

            if ($rows->isEmpty()) {
                continue;
            }

            $totalCharacters += $rows->count();
            $totalAttempts += $rows->sum('attempts');
            $totalSuccesses += $rows->sum('successes');
            $result[] = [
                'key' => $set->key,
                'label' => HomeCatalog::setLabel($set),
                'unseen' => max(0, (int) ($active[$set->id] ?? 0) - $rows->count()),
                'rows' => $rows->map(fn (array $r) => array_diff_key($r, ['position' => 1]))->all(),
            ];
        }

        return [
            'characters' => $totalCharacters,
            'attempts' => $totalAttempts,
            'successes' => $totalSuccesses,
            'percent' => $totalAttempts > 0 ? (int) round(100 * $totalSuccesses / $totalAttempts) : null,
            'sets' => $result,
        ];
    }
}
