<?php

namespace App\Progress;

use App\Exercise\Mode;
use App\Models\CharacterStat;
use App\Models\ExerciseSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Import de la progression d'un invité vers un compte (PLAN.md, D14).
 *
 * Les données arrivent déjà validées par `ImportProgressRequest` ; l'importeur reste défensif
 * (mode connu, dates présentes) car il est le dernier rempart avant la base. Tout ou rien.
 */
class ProgressImporter
{
    /**
     * @param  array<int, array{attempts: int, successes: int, last_answered_at?: mixed, last_correct?: mixed}>  $stats  clé = identifiant du caractère
     * @param  array<int, array{mode: string, size: ?int, started_at: mixed, ended_at: mixed, answered: int, correct: int}>  $sessions
     * @return bool true si l'import est appliqué, false si cet `import_id` a déjà été traité pour cet utilisateur
     */
    public function import(User $user, string $importId, array $stats, array $sessions): bool
    {
        try {
            DB::transaction(function () use ($user, $importId, $stats, $sessions) {
                // L'unicité (user_id, import_id) sert de verrou : un import concurrent identique échoue ici.
                DB::table('progress_imports')->insert([
                    'user_id' => $user->id,
                    'import_id' => $importId,
                    'created_at' => now(),
                ]);

                // Ordre stable des identifiants : évite les interblocages entre imports concurrents.
                ksort($stats);
                foreach ($stats as $characterId => $stat) {
                    $this->addStat($user, (int) $characterId, $stat);
                }
                foreach ($sessions as $session) {
                    $this->addSession($user, $session);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /** @param array{attempts: int, successes: int, last_answered_at?: mixed, last_correct?: mixed} $stat */
    private function addStat(User $user, int $characterId, array $stat): void
    {
        $attempts = (int) $stat['attempts'];
        $successes = (int) $stat['successes'];
        if ($attempts < 0 || $successes < 0 || $successes > $attempts) {
            throw new InvalidArgumentException('Compteurs de caractère invalides.');
        }

        $answeredAt = $this->date($stat['last_answered_at'] ?? null, true);
        $lastCorrect = $answeredAt !== null && isset($stat['last_correct']) ? (bool) $stat['last_correct'] : null;
        $now = now();

        // Incrément SQL sans lecture préalable, comme ProgressRecorder::recordAnswer.
        CharacterStat::upsert(
            [[
                'user_id' => $user->id,
                'character_id' => $characterId,
                'attempts' => $attempts,
                'successes' => $successes,
                'last_answered_at' => $answeredAt,
                'last_correct' => $lastCorrect,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_id', 'character_id'],
            [
                'attempts' => DB::raw('attempts + '.$attempts),
                'successes' => DB::raw('successes + '.$successes),
                'updated_at' => $now,
            ],
        );

        // Dernière réponse : seulement si l'import est plus récent (jamais écrasée par une date plus ancienne).
        if ($answeredAt !== null) {
            CharacterStat::where('user_id', $user->id)
                ->where('character_id', $characterId)
                ->where(fn ($query) => $query->whereNull('last_answered_at')->orWhere('last_answered_at', '<', $answeredAt))
                ->update(['last_answered_at' => $answeredAt, 'last_correct' => $lastCorrect]);
        }
    }

    /** @param array{mode: string, size: ?int, started_at: mixed, ended_at: mixed, answered: int, correct: int} $session */
    private function addSession(User $user, array $session): void
    {
        $mode = Mode::tryFrom((string) ($session['mode'] ?? ''));
        $startedAt = $this->date($session['started_at'] ?? null);
        $endedAt = $this->date($session['ended_at'] ?? null);
        if ($mode === null || $startedAt === null || $endedAt === null) {
            throw new InvalidArgumentException('Session importée invalide.');
        }

        ExerciseSession::create([
            'user_id' => $user->id,
            'mode' => $mode->value,
            'size' => isset($session['size']) ? (int) $session['size'] : null,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'answered' => (int) $session['answered'],
            'correct' => (int) $session['correct'],
            'source' => 'import',
        ]);
    }

    /**
     * Date en fuseau de l'application : Laravel écrit l'heure telle quelle, sans conversion,
     * il faut donc convertir avant l'écriture.
     */
    private function date(mixed $value, bool $nullable = false): ?Carbon
    {
        if ($value === null || $value === '') {
            if ($nullable) {
                return null;
            }
            throw new InvalidArgumentException('Date manquante.');
        }

        return Carbon::parse($value)->setTimezone(config('app.timezone'));
    }
}
