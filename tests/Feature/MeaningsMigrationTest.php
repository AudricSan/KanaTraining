<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MeaningsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_11_29_400000_convert_characters_meanings_to_per_language.php');
    }

    public function test_la_liste_francaise_devient_un_objet_par_langue_puis_revient(): void
    {
        $setId = DB::table('character_sets')->insertGetId([
            'key' => 'k', 'label' => 'K', 'kind' => 'kanji', 'position' => 1,
        ]);
        $base = ['character_set_id' => $setId, 'readings' => '{"on":["ニチ"],"kun":[]}', 'active' => true];
        DB::table('characters')->insert([
            $base + ['character' => '日', 'position' => 1, 'meanings' => '["jour","soleil"]'],
            $base + ['character' => '月', 'position' => 2, 'meanings' => '[]'],
            $base + ['character' => '火', 'position' => 3, 'meanings' => null],
        ]);

        $this->migration()->up();
        $this->migration()->up(); // idempotent

        $this->assertSame(['fr' => ['jour', 'soleil']], $this->meanings('日'));
        $this->assertSame([], $this->meanings('月'));
        $this->assertNull($this->meanings('火'));

        $this->migration()->down();

        $this->assertSame(['jour', 'soleil'], $this->meanings('日'));
    }

    /** Contenu décodé : le type JSON natif de MySQL et TiDB réécrit les espaces. */
    private function meanings(string $character): mixed
    {
        $json = DB::table('characters')->where('character', $character)->value('meanings');

        return $json === null ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
