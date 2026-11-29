<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    private function langue(string $url = '/mentions-legales'): string
    {
        // Le client de test envoie « en-us,en » par défaut : on le neutralise.
        $this->withHeader('Accept-Language', '')->get($url)->assertOk();

        return app()->getLocale();
    }

    public function test_la_langue_par_defaut_est_celle_de_la_configuration(): void
    {
        $this->assertSame('fr', $this->langue());
        $this->withHeader('Accept-Language', '')->get('/')->assertSee('<html lang="fr">', false);
    }

    public function test_accept_language_choisit_la_meilleure_correspondance(): void
    {
        $this->withHeader('Accept-Language', 'de;q=0.9, en;q=0.8, fr;q=0.5')->get('/')->assertSee('<html lang="en">', false);
        $this->assertSame('en', app()->getLocale());

        $this->withHeader('Accept-Language', 'en-GB,fr;q=0.2')->get('/');
        $this->assertSame('en', app()->getLocale());

        $this->withHeader('Accept-Language', 'fr-CA,en;q=0.2')->get('/');
        $this->assertSame('fr', app()->getLocale());
    }

    public function test_accept_language_sans_correspondance_garde_le_defaut(): void
    {
        config(['app.default_locale' => 'en']);

        $this->withHeader('Accept-Language', 'de,es;q=0.5')->get('/');
        $this->assertSame('en', app()->getLocale());
    }

    public function test_le_cookie_prime_sur_accept_language(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->withHeader('Accept-Language', 'fr')->get('/')
            ->assertSee('<html lang="en">', false);
        $this->assertSame('en', app()->getLocale());
    }

    public function test_la_langue_du_compte_prime_sur_le_cookie(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);

        $this->actingAs($user)->withUnencryptedCookie('locale', 'en')->withHeader('Accept-Language', 'en')->get('/');
        $this->assertSame('fr', app()->getLocale());
    }

    public function test_un_compte_sans_preference_retombe_sur_le_cookie(): void
    {
        $user = User::factory()->create(['locale' => null]);

        $this->actingAs($user)->withUnencryptedCookie('locale', 'en')->get('/');
        $this->assertSame('en', app()->getLocale());
    }

    public function test_une_valeur_invalide_est_ignoree(): void
    {
        $user = User::factory()->create(['locale' => 'xx']);

        $this->actingAs($user)->withUnencryptedCookie('locale', 'de')->withHeader('Accept-Language', 'en')->get('/');
        $this->assertSame('en', app()->getLocale());

        $this->withUnencryptedCookie('locale', '../etc')->withHeader('Accept-Language', '')->get('/');
        $this->assertSame('fr', app()->getLocale());
    }

    public function test_post_langue_pose_le_cookie_pour_un_invite(): void
    {
        $response = $this->from('/mentions-legales')->post(route('locale.update'), ['locale' => 'en']);

        $response->assertRedirect('/mentions-legales')->assertCookie('locale', 'en', false);
        $cookie = $response->getCookie('locale', false);
        $this->assertEqualsWithDelta(time() + 60 * 60 * 24 * 365, $cookie->getExpiresTime(), 10);
    }

    public function test_post_langue_enregistre_la_colonne_pour_un_utilisateur_connecte(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('locale.update'), ['locale' => 'en'])->assertCookie('locale', 'en', false);

        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_post_langue_refuse_une_langue_inconnue(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('locale.update'), ['locale' => 'de'])->assertSessionHasErrors('locale');
        $this->post(route('locale.update'), [])->assertSessionHasErrors('locale');

        $this->assertNull($user->fresh()->locale);
    }

    public function test_le_cookie_pose_est_relu_a_la_requete_suivante(): void
    {
        $cookie = $this->post(route('locale.update'), ['locale' => 'en'])->getCookie('locale', false);

        $this->withUnencryptedCookie('locale', $cookie->getValue())->withHeader('Accept-Language', 'fr')->get('/')
            ->assertSee('<html lang="en">', false);
    }

    public function test_le_selecteur_marque_la_langue_active(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->get('/')
            ->assertSee(route('locale.update'), false)
            ->assertSeeInOrder(['value="fr"', 'value="en"', 'aria-current="true"'], false)
            ->assertSee('Choose the language');
    }
}
