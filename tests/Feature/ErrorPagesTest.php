<?php

namespace Tests\Feature;

use App\Http\Controllers\ExerciseController;
use App\Models\Character;
use App\Models\CharacterSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

/** Pages d'erreur (docs/maquettes/erreur-*.html) et états (etats.html) : traduits, sans détail technique. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le client de test annonce « en-us » : on le neutralise pour tester l'interface française par défaut.
        $this->withHeader('Accept-Language', '');
    }

    private function makeSet(): void
    {
        $set = CharacterSet::create(['key' => 'hira', 'label' => 'Jeu hira', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1]);
        Character::create([
            'character_set_id' => $set->id, 'character' => 'あ', 'readings' => ['romaji' => ['a']],
            'meanings' => [], 'active' => true, 'position' => 1,
        ]);
    }

    private function boomRoute(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_test/boom', fn () => throw new \RuntimeException('detail-secret-interne'));
    }

    public function test_404_en_francais(): void
    {
        $response = $this->get('/cette-page-n-existe-pas')->assertNotFound()
            ->assertSee('<html lang="fr">', false)
            ->assertSee('<h1 data-autofocus tabindex="-1">Page introuvable</h1>', false)
            ->assertSee('class="err__code" aria-hidden="true">404', false)
            ->assertSee('href="'.url('/').'"', false)->assertSee('Retour à l\'accueil')
            ->assertSee('data-history-back hidden', false)
            ->assertSee('class="site-header"', false);

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_404_en_anglais_par_cookie_et_par_accept_language(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->get('/nope')->assertNotFound()
            ->assertSee('<html lang="en">', false)->assertSee('Page not found')->assertSee('Back to home')
            ->assertSee('Previous page')->assertDontSee('Page introuvable');

        $this->withHeader('Accept-Language', 'en-GB,en;q=0.8')->get('/nope')->assertNotFound()
            ->assertSee('Page not found');
    }

    public function test_une_adresse_connue_avec_un_autre_verbe_reste_en_405(): void
    {
        $this->get('/deconnexion')->assertStatus(405);
    }

    public function test_500_utilise_le_gabarit_minimal_sans_detail_technique(): void
    {
        $this->boomRoute();

        $response = $this->get('/_test/boom')->assertStatus(500)
            ->assertSee('<html lang="fr">', false)
            ->assertSee('<h1 data-autofocus tabindex="-1">Un problème de notre côté</h1>', false)
            ->assertSee('Ta progression est enregistrée')
            ->assertSee('class="err__code" aria-hidden="true">500', false)
            ->assertDontSee('detail-secret-interne')->assertDontSee('RuntimeException')
            ->assertDontSee('Stack trace', false)->assertDontSee('ErrorPagesTest')
            // Gabarit minimal : ni jeton CSRF, ni menu de compte, ni sélecteur de langue.
            ->assertDontSee('csrf-token', false)->assertDontSee('lang-switch', false)->assertDontSee('menu__panel', false);

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_500_en_anglais(): void
    {
        $this->boomRoute();

        $this->withUnencryptedCookie('locale', 'en')->get('/_test/boom')->assertStatus(500)
            ->assertSee('<html lang="en">', false)->assertSee('Something went wrong on our side')
            ->assertDontSee('detail-secret-interne');
    }

    public function test_500_fonctionne_sans_la_feuille_de_style(): void
    {
        // Manifeste Vite introuvable : la page d'erreur ne doit pas elle-même échouer.
        Vite::useBuildDirectory('build-absent');
        $this->boomRoute();

        $this->get('/_test/boom')->assertStatus(500)->assertSee('Un problème de notre côté')
            ->assertDontSee('detail-secret-interne');
    }

    public function test_419_session_expiree(): void
    {
        Route::middleware('web')->get('/_test/expire', fn () => abort(419));

        $this->get('/_test/expire')->assertStatus(419)
            ->assertSee('<h1 data-autofocus tabindex="-1">Page expirée</h1>', false)
            ->assertSee('Recharge la page puis réessaie');

        $this->withUnencryptedCookie('locale', 'en')->get('/_test/expire')->assertStatus(419)
            ->assertSee('Page expired')->assertSee('Reload the page and try again');
    }

    public function test_429_trop_de_requetes(): void
    {
        Route::middleware('web')->get('/_test/rapide', fn () => abort(429));

        $this->get('/_test/rapide')->assertStatus(429)->assertSee('Trop de requêtes');
        $this->withUnencryptedCookie('locale', 'en')->get('/_test/rapide')->assertStatus(429)->assertSee('Too many requests');
    }

    public function test_session_expiree_est_une_note_sur_l_accueil(): void
    {
        $this->makeSet();

        $this->followingRedirects()->get(route('exercise.show'))->assertOk()
            ->assertSee('<div class="card note" role="status">', false)
            ->assertSee('<strong>Ta session a expiré.</strong>', false)
            ->assertSee(e(__(ExerciseController::EXPIRED)), false)
            ->assertDontSee('alert--error', false);

        $this->withUnencryptedCookie('locale', 'en')->followingRedirects()->get(route('exercise.show'))->assertOk()
            ->assertSee('Your session has expired.')
            ->assertSee('choose your characters again to start over');
    }

    public function test_erreur_de_validation_est_une_alerte_avec_titre(): void
    {
        $this->makeSet();

        $this->from(route('home'))->followingRedirects()->post(route('exercise.start'), ['mode' => 'saisie', 'size' => '10'])
            ->assertOk()
            ->assertSee('<div class="alert alert--error" role="alert">', false)
            ->assertSee('<strong>Il manque une information.</strong>', false)
            ->assertSee('Choisis au moins un jeu de caractères.')
            ->assertDontSee('card note', false);
    }

    public function test_message_invite_des_statistiques_est_traduit(): void
    {
        $this->get(route('stats'))->assertRedirect(route('home'));
        $this->followingRedirects()->get(route('stats'))->assertSee('Connecte-toi pour voir tes statistiques par caractère.');

        $this->withUnencryptedCookie('locale', 'en')->followingRedirects()->get(route('stats'))
            ->assertSee('Sign in to see your statistics by character.');
    }
}
