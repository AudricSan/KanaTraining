<?php

namespace App\Services\CharacterData;

use App\Models\Character;
use App\Models\CharacterSet;
use Illuminate\Support\Facades\DB;

/**
 * Importe un jeu déjà validé en base. Idempotent : upsert sur (set, caractère).
 */
final class CharacterImporter
{
    /** @var array<string, array<string, list<string>>> */
    private array $meanings = [];

    /**
     * @param  list<array<string, mixed>>  $kanaSets
     * @param  list<array<string, mixed>>  $kanjiSets
     * @param  array<string, array<string, list<string>>>  $meanings  langue => [caractère => significations]
     */
    public function import(array $kanaSets, array $kanjiSets, bool $fresh = false, array $meanings = []): void
    {
        $this->meanings = $meanings;

        DB::transaction(function () use ($kanaSets, $kanjiSets, $fresh) {
            if ($fresh) {
                Character::query()->delete();
                CharacterSet::query()->delete();
            }

            $position = 0;
            foreach ($kanaSets as $set) {
                $this->importSet($set, 'kana', ++$position);
            }
            foreach ($kanjiSets as $set) {
                $this->importSet($set, 'kanji', ++$position);
            }
        });
    }

    /** Significations d'un kanji sous la forme `{"fr":[...],"en":[...]}` (les langues sans traduction sont omises). */
    private function encodeMeanings(string $char): string
    {
        $byLang = [];
        foreach ($this->meanings as $lang => $table) {
            if (isset($table[$char]) && $table[$char] !== []) {
                $byLang[$lang] = array_values($table[$char]);
            }
        }

        return json_encode((object) $byLang, JSON_UNESCAPED_UNICODE);
    }

    /** @param  array<string, mixed>  $set */
    private function importSet(array $set, string $kind, int $position): void
    {
        $model = CharacterSet::updateOrCreate(['key' => $set['key']], [
            'label' => $set['label'],
            'kind' => $kind,
            'script' => $set['script'] ?? null,
            'jlpt_level' => $set['level'] ?? null,
            'position' => $position,
        ]);

        $now = now();
        $rows = [];
        foreach ($set['characters'] as $i => $c) {
            $rows[] = [
                'character_set_id' => $model->id,
                'character' => $c['character'],
                'readings' => json_encode(
                    $kind === 'kana' ? ['romaji' => $c['romaji']] : ['on' => $c['on'], 'kun' => $c['kun']],
                    JSON_UNESCAPED_UNICODE
                ),
                'meanings' => $kind === 'kanji' ? $this->encodeMeanings($c['character']) : null,
                'active' => $c['active'] ?? true,
                'position' => $i + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            Character::upsert(
                $chunk,
                ['character_set_id', 'character'],
                ['readings', 'meanings', 'active', 'position', 'updated_at']
            );
        }
    }
}
