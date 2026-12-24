<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_en_tetes_de_base_sont_envoyes(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Permissions-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_seulement_en_production_et_en_https(): void
    {
        $this->get('https://localhost/')->assertHeaderMissing('Strict-Transport-Security');

        $this->app['env'] = 'production';
        $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
    }

    public function test_les_invites_accedent_a_l_accueil_et_a_l_exercice(): void
    {
        $this->get('/')->assertOk();

        // Sans session d'exercice, /exercice renvoie à l'accueil avec le message d'expiration (pas d'exigence de compte).
        $this->get('/exercice')->assertRedirect(route('home'))->assertSessionHasErrors('session');
        $this->assertGuest();
    }

    /** Derrière Vercel, le HTTPS du visiteur n'est connu que par X-Forwarded-Proto (PLAN.md D41). */
    public function test_mandataire_declare_https_reconnu(): void
    {
        config(['trustedproxy.proxies' => '*']);
        $this->app->detectEnvironment(fn () => 'production');

        $this->get('http://kana.test/mentions-legales', ['X-Forwarded-Proto' => 'https'])
            ->assertHeader('Strict-Transport-Security')
            ->assertSee('https://kana.test/', false);
    }

    public function test_sans_mandataire_declare_les_en_tetes_transmis_sont_ignores(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->get('http://kana.test/mentions-legales', ['X-Forwarded-Proto' => 'https'])
            ->assertHeaderMissing('Strict-Transport-Security')
            ->assertDontSee('https://kana.test/', false);
    }
}
