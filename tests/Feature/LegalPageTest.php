<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPageTest extends TestCase
{
    use RefreshDatabase;

    private function fill(): void
    {
        config([
            'legal.publisher.name' => 'Jeanne Exemple',
            'legal.publisher.address' => '1 rue du Test, 1000 Bruxelles',
            'legal.contact.email' => 'contact@example.test',
        ]);
    }

    public function test_la_page_affiche_les_informations_configurees(): void
    {
        $this->fill();

        $this->get('/mentions-legales')
            ->assertOk()
            ->assertSee('Jeanne Exemple')
            ->assertSee('1 rue du Test, 1000 Bruxelles')
            ->assertSee('contact@example.test')
            ->assertSee('OVH SAS')
            ->assertSee('PolyForm Noncommercial 1.0.0')
            ->assertSee('localStorage', false);
    }

    public function test_la_page_reste_propre_si_les_valeurs_sont_vides_en_production(): void
    {
        config(['legal.publisher.name' => '', 'legal.publisher.address' => '', 'legal.contact.email' => '']);
        $this->app['env'] = 'production';

        $this->get('/mentions-legales')
            ->assertOk()
            ->assertSee('Information non communiquée')
            ->assertDontSee('mailto:', false);
    }

    public function test_le_pied_de_page_contient_le_lien(): void
    {
        $this->get('/')->assertOk()->assertSee(route('legal'), false)->assertSee('Mentions légales');
    }

    public function test_legal_check_liste_les_valeurs_manquantes(): void
    {
        config(['legal.publisher.name' => '', 'legal.publisher.address' => '', 'legal.contact.email' => '']);

        $this->artisan('legal:check')
            ->expectsOutputToContain('LEGAL_PUBLISHER_NAME')
            ->expectsOutputToContain('LEGAL_PUBLISHER_ADDRESS')
            ->expectsOutputToContain('LEGAL_CONTACT_EMAIL')
            ->assertExitCode(1);
    }

    public function test_legal_check_reussit_quand_tout_est_renseigne(): void
    {
        $this->fill();

        $this->artisan('legal:check')->assertExitCode(0);
    }

    public function test_l_hebergeur_a_des_valeurs_par_defaut(): void
    {
        $this->assertSame('OVH SAS', config('legal.host.name'));
        $this->assertSame('2 rue Kellermann, 59100 Roubaix, France', config('legal.host.address'));
    }
}
