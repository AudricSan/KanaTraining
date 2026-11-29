<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterSet;
use App\Services\CharacterData\DatasetFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CharacterImportTest extends TestCase
{
    use RefreshDatabase;

    /** Total des entrées des deux fichiers, calculé et non écrit en dur. */
    private function expectedTotal(): int
    {
        $total = 0;
        foreach ([DatasetFiles::kanaPath(), DatasetFiles::kanjiPath()] as $path) {
            foreach (json_decode(DatasetFiles::read($path), true)['sets'] as $set) {
                $total += count($set['characters']);
            }
        }

        return $total;
    }

    public function test_validate_retourne_zero_sur_les_vrais_fichiers(): void
    {
        $this->artisan('characters:validate')->assertExitCode(0);
    }

    public function test_import_cree_tous_les_caracteres(): void
    {
        $this->artisan('characters:import')->assertExitCode(0);

        $this->assertSame(11, CharacterSet::count());
        $this->assertSame($this->expectedTotal(), Character::count());

        $kanji = Character::where('character', '日')->firstOrFail();
        $this->assertContains('ニチ', $kanji->readings['on']);
        $this->assertSame(['jour', 'soleil'], $kanji->meanings['fr']);
        $this->assertContains('sun', $kanji->meanings['en']);

        $kana = Character::where('character', 'あ')->firstOrFail();
        $this->assertSame(['a'], $kana->readings['romaji']);
        $this->assertNull($kana->meanings);
    }

    public function test_import_stocke_les_deux_langues_pour_chaque_kanji(): void
    {
        $this->artisan('characters:import')->assertExitCode(0);

        foreach (Character::whereHas('characterSet', fn ($q) => $q->where('kind', 'kanji'))->get() as $kanji) {
            $this->assertNotEmpty($kanji->meanings['fr'] ?? [], "fr manquant pour {$kanji->character}");
            $this->assertNotEmpty($kanji->meanings['en'] ?? [], "en manquant pour {$kanji->character}");
        }
    }

    public function test_import_est_idempotent(): void
    {
        $this->artisan('characters:import')->assertExitCode(0);
        $this->artisan('characters:import')->assertExitCode(0);

        $this->assertSame(11, CharacterSet::count());
        $this->assertSame($this->expectedTotal(), Character::count());
    }

    public function test_import_met_a_jour_libelles_et_positions(): void
    {
        $this->artisan('characters:import');
        CharacterSet::where('key', 'kanji-n5')->update(['label' => 'obsolète']);
        Character::where('character', '日')->update(['position' => 999]);

        $this->artisan('characters:import');

        $this->assertSame('Kanji JLPT N5', CharacterSet::where('key', 'kanji-n5')->value('label'));
        $this->assertSame(1, Character::where('character', '日')->value('position'));
    }

    public function test_option_fresh_vide_puis_reimporte(): void
    {
        $this->artisan('characters:import');
        CharacterSet::create(['key' => 'orphelin', 'label' => 'X', 'kind' => 'kana', 'position' => 99]);

        $this->artisan('characters:import', ['--fresh' => true])->assertExitCode(0);

        $this->assertSame(11, CharacterSet::count());
        $this->assertSame($this->expectedTotal(), Character::count());
    }
}
