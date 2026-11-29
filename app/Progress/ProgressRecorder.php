<?php

namespace App\Progress;

use App\Exercise\Mode;
use App\Models\CharacterStat;
use App\Models\ExerciseSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Écriture de la progression d'un utilisateur connecté (PLAN.md, D14). */
class ProgressRecorder
{
    /**
     * Compte une réponse : upsert atomique (incrément SQL, aucune lecture préalable),
     * identique en SQLite et en MySQL grâce à la contrainte unique (user_id, character_id).
     */
    public function recordAnswer(User $user, int $characterId, bool $correct): void
    {
        $now = now();

        CharacterStat::upsert(
            [[
                'user_id' => $user->id,
                'character_id' => $characterId,
                'attempts' => 1,
                'successes' => $correct ? 1 : 0,
                'last_answered_at' => $now,
                'last_correct' => $correct,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_id', 'character_id'],
            [
                'attempts' => DB::raw('attempts + 1'),
                'successes' => DB::raw('successes + '.($correct ? 1 : 0)),
                'last_answered_at' => $now,
                'last_correct' => $correct,
                'updated_at' => $now,
            ],
        );
    }

    /** Enregistre une session terminée écrite par le serveur. */
    public function recordSession(
        User $user,
        Mode $mode,
        ?int $size,
        CarbonInterface $startedAt,
        CarbonInterface $endedAt,
        int $answered,
        int $correct,
    ): ExerciseSession {
        return ExerciseSession::create([
            'user_id' => $user->id,
            'mode' => $mode->value,
            'size' => $size,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'answered' => $answered,
            'correct' => $correct,
            'source' => 'live',
        ]);
    }
}
