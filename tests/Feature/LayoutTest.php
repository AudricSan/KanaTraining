<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le client de test annonce « en-us » : on le neutralise pour tester l'interface française par défaut.
        $this->withHeader('Accept-Language', '');
    }

    public function test_structure_commune_a_toutes_les_pages(): void
    {
        foreach (['/', '/mentions-legales'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'class="skip-link"'), $url);
            $this->assertStringContainsString('href="#contenu"', $html);
            $this->assertSame(1, substr_count($html, 'id="contenu"'), $url);
            $this->assertMatchesRegularExpression('/<main id="contenu"[^>]*tabindex="-1"/', $html);
            $this->assertSame(1, substr_count($html, '<h1'), $url);
            $this->assertMatchesRegularExpression('/<footer class="site-footer">.*<\/footer>\s*<\/body>/s', $html);
        }
    }

    public function test_icone_et_couleur_du_navigateur(): void
    {
        $this->get('/')
            ->assertSee('<link rel="icon" href="'.asset('favicon.svg').'" type="image/svg+xml">', false)
            ->assertSee(asset('favicon.ico'), false)
            ->assertSee('<meta name="theme-color" content="#f4efe4" media="(prefers-color-scheme: light)">', false)
            ->assertSee('<meta name="theme-color" content="#15130f" media="(prefers-color-scheme: dark)">', false)
            ->assertSee(asset('theme-init.js'), false);

        $this->assertFileExists(public_path('favicon.svg'));
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
        $this->assertFileExists(public_path('theme-init.js'));
    }

    public function test_pas_de_script_inline(): void
    {
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)[^>]*>/', $this->get('/')->getContent());
    }

    public function test_interrupteur_de_theme(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertMatchesRegularExpression('/<button[^>]*data-theme-toggle[^>]*aria-pressed="false"/', $html);
        $this->assertStringContainsString('aria-label="Thème sombre"', $html);
        $this->assertStringNotContainsString('aria-checked', $html);
    }

    private function configurerFournisseurs(string ...$providers): void
    {
        foreach ($providers as $provider) {
            config(["services.{$provider}.client_id" => 'id', "services.{$provider}.client_secret" => 'secret']);
        }
    }

    public function test_fournisseur_sans_cles_est_masque_et_son_url_introuvable(): void
    {
        $this->configurerFournisseurs('google');
        config(['services.discord.client_id' => 'id', 'services.discord.client_secret' => '']);
        config(['services.twitch.client_id' => null, 'services.twitch.client_secret' => null]);

        $this->get('/')->assertOk()
            ->assertSee(route('login.redirect', 'google'), false)
            ->assertDontSee(route('login.redirect', 'discord'), false)
            ->assertDontSee(route('login.redirect', 'twitch'), false);
        $this->get(route('login.redirect', 'discord'))->assertNotFound();
    }

    public function test_sans_aucune_cle_le_menu_de_connexion_est_masque(): void
    {
        foreach (['google', 'discord', 'twitch'] as $provider) {
            config(["services.{$provider}.client_id" => null, "services.{$provider}.client_secret" => null]);
        }

        $this->get('/')->assertOk()
            ->assertDontSee('<details class="menu">', false)
            ->assertDontSee('Se connecter');
    }

    public function test_invite_voit_le_menu_de_connexion_avec_les_trois_fournisseurs(): void
    {
        $this->configurerFournisseurs('google', 'discord', 'twitch');
        $response = $this->get('/')->assertOk();

        $response->assertSee('<details class="menu">', false)
            ->assertSee('Se connecter')
            ->assertSee(route('login.redirect', 'google'), false)
            ->assertSee(route('login.redirect', 'discord'), false)
            ->assertSee(route('login.redirect', 'twitch'), false)
            ->assertDontSee(route('stats'), false)
            ->assertDontSee('Se déconnecter');
    }

    public function test_connecte_voit_statistiques_et_son_compte(): void
    {
        $user = User::factory()->create(['name' => 'Haruka']);

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee(route('stats'), false)
            ->assertSee('Haruka')
            ->assertSee('Se déconnecter')
            ->assertSee(route('logout'), false)
            ->assertDontSee(route('login.redirect', 'google'), false);
    }

    public function test_le_selecteur_de_langue_est_dans_l_en_tete(): void
    {
        $this->get('/')
            ->assertSee('class="lang-switch"', false)
            ->assertSeeInOrder(['value="fr"', 'value="en"'], false);
    }

    public function test_les_textes_du_gabarit_sont_traduits_en_anglais(): void
    {
        $this->configurerFournisseurs('google');
        $this->withUnencryptedCookie('locale', 'en')->get('/')
            ->assertSee('Skip to content')
            ->assertSee('Sign in')
            ->assertSee('Continue with Google')
            ->assertSee('Dark theme')
            ->assertSee('Legal notice')
            ->assertDontSee('Se connecter');
    }

    public function test_largeur_choisie_par_la_vue(): void
    {
        $this->get('/mentions-legales')->assertSee('page--narrow', false);
    }
}
