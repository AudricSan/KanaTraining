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
    /**
     * @param  list<array<string, mixed>>  $kanaSets
     * @param  list<array<string, mixed>>  $kanjiSets
     */
    public function import(array $kanaSets, array $kanjiSets, bool $fresh = false): void
    {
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
                'meanings' => $kind === 'kanji' ? json_encode($c['meanings_fr'], JSON_UNESCAPED_UNICODE) : null,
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
