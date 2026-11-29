<?php

namespace App\Progress;

/** Poids de tirage d'un caractère selon ses statistiques (PLAN.md, D15). Fonctions pures. */
final class Weighting
{
    /** Poids d'un caractère jamais vu (équivaut à 0 essai). */
    public const UNSEEN = 3.0;

    /** Poids d'un caractère travaillé : 1 (maîtrisé) à 5, plus 1 si la dernière réponse était fausse. */
    public static function weight(int $attempts, int $successes, ?bool $lastCorrect = null): float
    {
        $attempts = max(0, $attempts);
        $successes = min(max(0, $successes), $attempts);
        $weight = 1 + 4 * (($attempts - $successes + 1) / ($attempts + 2));

        return $lastCorrect === false ? $weight + 1 : $weight;
    }

    /**
     * Poids par identifiant de caractère, pour les seuls caractères ayant des statistiques.
     *
     * @param  iterable<array{character_id: int, attempts: int, successes: int, last_correct: bool|null}>  $stats
     * @return array<int, float>
     */
    public static function forStats(iterable $stats): array
    {
        $weights = [];
        foreach ($stats as $stat) {
            $weights[(int) $stat['character_id']] = round(
                self::weight((int) $stat['attempts'], (int) $stat['successes'], $stat['last_correct'] ?? null),
                3
            );
        }

        return $weights;
    }
}
