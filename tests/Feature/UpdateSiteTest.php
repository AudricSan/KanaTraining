<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterStat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mise à jour de la base après une livraison (PLAN.md D40). */
class UpdateSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_corrige_les_caracteres_sans_toucher_a_la_progression(): void
    {
        $this->artisan('site:update')->assertSuccessful();
        $kana = Character::where('character', 'あ')->firstOrFail();
        $user = User::factory()->create();
        CharacterStat::create(['user_id' => $user->id, 'character_id' => $kana->id, 'attempts' => 3, 'successes' => 2]);
        $kana->update(['readings' => ['romaji' => ['faux']]]);

        $this->artisan('site:update')->assertSuccessful();

        $this->assertSame(['a'], $kana->fresh()->readings['romaji']);
        $this->assertSame(3, CharacterStat::where('character_id', $kana->id)->sole()->attempts);
    }

    public function test_echec_de_l_import_donne_un_code_d_erreur(): void
    {
        config(['app.fallback_locale' => 'zz']); // langue de repli sans traduction : jeu de données refusé

        $this->artisan('site:update')->assertFailed();
    }
}
