<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le client de test annonce « en-us » : on le neutralise pour tester l'interface française par défaut.
        $this->withHeader('Accept-Language', '');
    }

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
            ->assertSee('GNU AGPL 3.0')
            ->assertSee('localStorage', false);
    }

    public function test_attributions_et_polices_en_francais(): void
    {
        $this->fill();

        $response = $this->get('/mentions-legales')->assertOk()
            ->assertSee('<html lang="fr">', false)
            ->assertSeeText('Significations des kanji : KANJIDIC2, © Electronic Dictionary Research and Development Group, licence CC BY-SA 4.0, https://www.edrdg.org/wiki/index.php/KANJIDIC_Project ; les significations anglaises et françaises en sont dérivées.')
            ->assertSee('href="https://www.edrdg.org/wiki/index.php/KANJIDIC_Project"', false)
            ->assertSee('href="https://creativecommons.org/licenses/by-sa/4.0/"', false)
            ->assertSeeText('Jonathan Waller')->assertSeeText('licence CC BY')->assertSeeText('JLPT_Vocabulary')
            ->assertSeeText('kanjiapi.dev')
            ->assertSeeText('Noto Sans JP')->assertSeeText('SIL Open Font License 1.1 (OFL 1.1)')
            ->assertSeeText('Les sauvegardes de la base sont conservées 14 jours')
            ->assertSeeText('RGPD')->assertSeeText('Retour à l\'accueil');

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_page_complete_en_anglais(): void
    {
        $this->fill();

        $response = $this->withUnencryptedCookie('locale', 'en')->get('/mentions-legales')->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('Kanji meanings: KANJIDIC2, © Electronic Dictionary Research and Development Group, licence CC BY-SA 4.0, https://www.edrdg.org/wiki/index.php/KANJIDIC_Project; the English and French meanings are derived from it.')
            ->assertSee('href="https://www.edrdg.org/wiki/index.php/KANJIDIC_Project"', false)
            ->assertSeeText('Jonathan Waller')->assertSeeText('CC BY licence')->assertSeeText('MIT licence')
            ->assertSeeText('Noto Sans JP')->assertSeeText('OFL 1.1')
            ->assertSeeText('Publisher')->assertSeeText('Host')->assertSeeText('Data we process')
            ->assertSeeText('Retention period')->assertSeeText('Your rights')->assertSeeText('GDPR')
            ->assertSeeText('GNU AGPL 3.0')->assertSee('localStorage', false)
            ->assertSee('Jeanne Exemple')->assertSee('contact@example.test')->assertSee('Back to home')
            ->assertSeeText('Database backups are kept for 14 days')
            ->assertDontSee('Éditeur')->assertDontSee('Hébergeur')->assertDontSee('Tes droits')->assertDontSee('Retour à');

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_valeurs_vides_en_anglais_et_echappement_des_valeurs_configurees(): void
    {
        config(['legal.publisher.name' => '', 'legal.publisher.address' => '', 'legal.contact.email' => '', 'legal.contact.url' => '']);
        $this->withUnencryptedCookie('locale', 'en')->get('/mentions-legales')->assertOk()
            ->assertSee('Information not provided')->assertDontSee('mailto:', false)
            ->assertSee('write to the site publisher');

        config(['legal.contact.email' => '"><script>x</script>@example.test']);
        $this->get('/mentions-legales')->assertOk()->assertDontSee('<script>x', false);
    }

    public function test_la_page_reste_propre_si_les_valeurs_sont_vides_en_production(): void
    {
        config(['legal.publisher.name' => '', 'legal.publisher.address' => '', 'legal.contact.email' => '', 'legal.contact.url' => '']);
        $this->app['env'] = 'production';

        $this->get('/mentions-legales')
            ->assertOk()
            ->assertSee('Information non communiquée')
            ->assertDontSee('mailto:', false);
    }

    public function test_le_pied_de_page_contient_le_lien(): void
    {
        $this->withHeader('Accept-Language', '')->get('/')->assertOk()->assertSee(route('legal'), false)->assertSee('Mentions légales');
    }

    public function test_legal_check_liste_les_valeurs_manquantes(): void
    {
        config(['legal.publisher.name' => '', 'legal.publisher.address' => '', 'legal.contact.email' => '', 'legal.contact.url' => '']);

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

    /** PLAN.md D42 : une page de contact remplace l'adresse e-mail. */
    public function test_la_page_de_contact_remplace_l_e_mail(): void
    {
        $this->fill();
        config(['legal.contact.url' => 'https://exemple.test/contact']);

        $this->get('/mentions-legales')->assertOk()
            ->assertSee('<a href="https://exemple.test/contact" rel="noopener">https://exemple.test/contact</a>', false)
            ->assertSeeText('utilise la page de contact : https://exemple.test/contact.')
            ->assertDontSee('mailto:', false)
            ->assertDontSee('contact@example.test');

        $this->withUnencryptedCookie('locale', 'en')->get('/mentions-legales')->assertOk()
            ->assertSeeText('To exercise it, use the contact page: https://exemple.test/contact.');
    }

    public function test_legal_check_accepte_une_page_de_contact_sans_e_mail(): void
    {
        $this->fill();
        config(['legal.contact.email' => '', 'legal.contact.url' => 'https://exemple.test/contact']);

        $this->artisan('legal:check')->assertExitCode(0);
    }
}
