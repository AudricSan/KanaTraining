<?php

namespace Tests\Feature;

use App\Exercise\Run;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\ExerciseSession;
use App\Models\User;
use App\Services\ExerciseCharacters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Accueil refondu (PLAN.md, D22 et D23) : objectifs, reprise, personnalisation repliée, anglais. */
class HomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le client de test annonce « en-us » : on le neutralise pour tester l'interface française par défaut.
        $this->withHeader('Accept-Language', '');
    }

    /** Crée un jeu de $count caractères actifs ; la lecture est unique pour que le QCM ait 4 choix distincts. */
    private function makeSet(string $key, string $kind, ?string $script, int $count = 6, ?int $level = null): CharacterSet
    {
        static $next = 0x4E00;
        $set = CharacterSet::create([
            'key' => $key, 'label' => $key, 'kind' => $kind, 'script' => $script,
            'jlpt_level' => $level, 'position' => CharacterSet::count() + 1,
        ]);
        for ($i = 1; $i <= $count; $i++) {
            Character::create([
                'character_set_id' => $set->id, 'character' => mb_chr($next++), 'readings' => ['romaji' => ['r'.$next]],
                'meanings' => [], 'active' => true, 'position' => $i,
            ]);
        }

        return $set;
    }

    private function seedAll(): void
    {
        foreach (['hiragana', 'katakana'] as $script) {
            foreach (['base', 'dakuten', 'combo', 'combo-dakuten'] as $variant) {
                $this->makeSet($script.'-'.$variant, 'kana', $script);
            }
        }
        $this->makeSet('kanji-n5', 'kanji', null, 79, 5);
        $this->makeSet('kanji-n4', 'kanji', null, 8, 4);
    }

    /** Formulaires de la section « Que veux-tu faire ? » : titre et champs cachés. */
    private function goalForms(string $html): array
    {
        $this->assertSame(1, preg_match('/<ul class="goals">(.*?)<\/ul>/s', $html, $block));
        preg_match_all('/<form[^>]*action="([^"]+)"[^>]*>(.*?)<\/form>/s', $block[1], $forms, PREG_SET_ORDER);

        return array_map(function ($form) {
            preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)"/', $form[2], $fields, PREG_SET_ORDER);
            $data = ['set_keys' => []];
            foreach ($fields as [, $name, $value]) {
                $name === 'set_keys[]' ? $data['set_keys'][] = $value : $data[$name] = $value;
            }
            preg_match('/<strong>(.*?)<\/strong>/s', $form[2], $title);

            return ['action' => html_entity_decode($form[1]), 'title' => html_entity_decode($title[1]), 'data' => $data];
        }, $forms);
    }

    public function test_les_quatre_objectifs_demarrent_la_bonne_session(): void
    {
        $this->seedAll();

        $forms = $this->goalForms($this->get(route('home'))->assertOk()->getContent());

        $this->assertSame(
            ['Apprendre les hiragana', 'Apprendre les katakana', 'Kanji N5', 'Tout mélanger'],
            array_column($forms, 'title')
        );
        $expected = [
            ['hiragana-base', 'hiragana-dakuten'], ['katakana-base', 'katakana-dakuten'], ['kanji-n5'],
            ['hiragana-base', 'hiragana-dakuten', 'katakana-base', 'katakana-dakuten'],
        ];
        $modes = ['saisie', 'saisie', 'qcm', 'qcm'];
        $sizes = [10, 10, 10, null];

        foreach ($forms as $i => $form) {
            $this->assertSame(route('exercise.start'), $form['action']);
            $this->post($form['action'], $form['data'])->assertRedirect(route('exercise.show'));

            $config = session('exercise.config');
            $keys = $expected[$i];
            sort($keys);
            $this->assertSame($keys, $config['set_keys'], $form['title']);
            $this->assertSame($modes[$i], $config['mode'], $form['title']);
            $this->assertSame($sizes[$i], $config['size'], $form['title']);
            $this->get(route('exercise.show'))->assertOk();
        }
    }

    public function test_resume_des_objectifs_avec_effectif_reel_des_kanji(): void
    {
        $this->seedAll();

        $this->get(route('home'))->assertSee('79 kanji')->assertSee('Base + dakuten · Saisie · 10 questions', false)
            ->assertSee('Tous les kana · QCM · Session libre', false);
    }

    public function test_un_objectif_dont_un_jeu_manque_est_masque(): void
    {
        $this->makeSet('hiragana-base', 'kana', 'hiragana');
        $this->makeSet('hiragana-dakuten', 'kana', 'hiragana');

        $forms = $this->goalForms($this->get(route('home'))->assertOk()->getContent());

        $this->assertSame(['Apprendre les hiragana'], array_column($forms, 'title'));
    }

    public function test_accueil_sans_jeu_en_base(): void
    {
        $html = $this->get(route('home'))->assertOk()
            ->assertSee('Aucun jeu de caractères')
            ->assertDontSee('Que veux-tu faire')
            ->assertDontSee('<details class="custom"', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_un_seul_h1_et_personnalisation_fermee_par_defaut(): void
    {
        $this->seedAll();

        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertMatchesRegularExpression('/<details class="custom"\s*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<details class="custom"[^>]*\bopen\b/', $html);
        // Sans JavaScript, le formulaire reste soumettable : aucun bouton désactivé dans le HTML serveur.
        $this->assertStringNotContainsString('disabled', $html);
        // Valeurs par défaut : hiragana base + dakuten, saisie, 10 questions.
        $this->assertMatchesRegularExpression('/value="hiragana-base"[^>]*checked/s', $html);
        $this->assertMatchesRegularExpression('/value="saisie"[^>]*checked/s', $html);
        $this->assertMatchesRegularExpression('/name="size" value="10"[^>]*checked/s', $html);
    }

    public function test_la_personnalisation_s_ouvre_apres_une_erreur_de_validation(): void
    {
        $this->seedAll();

        $this->from(route('home'))->post(route('exercise.start'), ['mode' => 'saisie', 'size' => '10'])
            ->assertRedirect(route('home'));

        $html = $this->get(route('home'))->assertSee('Choisis au moins un jeu de caractères.')->getContent();
        $this->assertMatchesRegularExpression('/<details class="custom"\s+open/', $html);
    }

    public function test_la_carte_reprendre_est_reservee_aux_comptes_avec_une_session_passee(): void
    {
        $this->seedAll();
        $this->get(route('home'))->assertDontSee('resume-t', false);

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('home'))->assertDontSee('resume-t', false);

        ExerciseSession::create([
            'user_id' => $user->id, 'mode' => 'qcm', 'set_keys' => ['kanji-n5'], 'size' => null,
            'started_at' => now()->subHours(3), 'ended_at' => now()->subHours(2), 'answered' => 10, 'correct' => 7,
            'source' => 'live',
        ]);

        $html = $this->actingAs($user)->get(route('home'))->assertOk()
            ->assertSee('id="resume-t"', false)
            ->assertSee('Kanji JLPT · N5')
            ->assertSee('QCM · Session libre')
            ->assertSee('7/10')
            ->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));

        // Le bouton relance la même configuration.
        preg_match('/<section class="resume.*?<\/section>/s', $html, $card);
        $this->assertStringContainsString('name="set_keys[]" value="kanji-n5"', $card[0]);
        $this->assertStringContainsString('name="mode" value="qcm"', $card[0]);
        $this->assertStringContainsString('name="size" value="libre"', $card[0]);
        $this->post(route('exercise.start'), $this->hiddenFields($card[0]))->assertRedirect(route('exercise.show'));
        $this->assertSame(['kanji-n5'], session('exercise.config.set_keys'));
        $this->assertNull(session('exercise.config.size'));
    }

    /** Une relance sur les erreurs (taille = nombre d'erreurs) ne doit jamais devenir la configuration de reprise. */
    public function test_la_reprise_ignore_les_relances_sur_les_erreurs(): void
    {
        $this->seedAll();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('exercise.start'), ['set_keys' => ['hiragana-base'], 'mode' => 'saisie', 'size' => '10'])
            ->assertRedirect(route('exercise.show'));

        $answer = function (bool $right) {
            $state = session('exercise');
            $run = Run::fromState($state, app(ExerciseCharacters::class)->load($state['config']['set_keys']));
            $this->post(route('exercise.answer'), [
                'etape' => (string) $run->stepIndex(), 'rang' => (string) $run->answered(),
                'reponse' => $right ? $run->session()->current()->acceptedAnswers[0] : 'zzz',
            ])->assertRedirect(route('exercise.show'));
            $this->get(route('exercise.show'))->assertOk();
        };
        foreach ([false, false, false, true, true, true, true, true, true, true] as $right) {
            $answer($right);
        }
        $this->post(route('exercise.retry'), ['etape' => '0'])->assertRedirect(route('exercise.show'));
        foreach ([true, true, true] as $right) {
            $answer($right);
        }
        $this->assertSame(2, ExerciseSession::where('user_id', $user->id)->count());

        $html = $this->get(route('home'))->assertSee('id="resume-t"', false)->getContent();
        preg_match('/<section class="resume.*?<\/section>/s', $html, $card);
        $fields = $this->hiddenFields($card[0]);
        $this->assertSame('10', $fields['size']);
        $this->post(route('exercise.start'), $fields)->assertRedirect(route('exercise.show'));
    }

    /** Champs cachés d'un formulaire (HTML rendu), comme le navigateur les enverrait. */
    private function hiddenFields(string $html): array
    {
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)"/', $html, $fields, PREG_SET_ORDER);
        $data = ['set_keys' => []];
        foreach ($fields as [, $name, $value]) {
            $name === 'set_keys[]' ? $data['set_keys'][] = $value : $data[$name] = $value;
        }

        return $data;
    }

    public function test_la_carte_reprendre_ignore_les_jeux_disparus(): void
    {
        $this->seedAll();
        $user = User::factory()->create();
        $base = ['user_id' => $user->id, 'mode' => 'saisie', 'size' => 10, 'started_at' => now(), 'answered' => 1, 'correct' => 1, 'source' => 'live'];
        ExerciseSession::create($base + ['set_keys' => ['jeu-disparu'], 'ended_at' => now()]);

        $this->actingAs($user)->get(route('home'))->assertOk()->assertDontSee('resume-t', false);
    }

    public function test_une_session_terminee_memorise_ses_jeux_pour_la_reprise(): void
    {
        $this->seedAll();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('exercise.start'), ['set_keys' => ['hiragana-base'], 'mode' => 'saisie', 'size' => 'libre'])
            ->assertRedirect(route('exercise.show'));
        $this->post(route('exercise.finish'), ['etape' => '0']);

        $session = ExerciseSession::where('user_id', $user->id)->first();
        $this->assertNotNull($session);
        $this->assertSame(['hiragana-base'], $session->set_keys);
        $this->get(route('home'))->assertSee('id="resume-t"', false)->assertSee('Hiragana · Base');
    }

    public function test_accueil_en_anglais_sans_cle_manquante(): void
    {
        $this->seedAll();
        $user = User::factory()->create();
        ExerciseSession::create([
            'user_id' => $user->id, 'mode' => 'saisie', 'set_keys' => ['hiragana-base', 'katakana-dakuten'], 'size' => 10,
            'started_at' => now()->subHours(3), 'ended_at' => now()->subHours(2), 'answered' => 10, 'correct' => 7, 'source' => 'live',
        ]);

        $response = $this->actingAs($user)->withUnencryptedCookie('locale', 'en')->get(route('home'))->assertOk();
        $response->assertSee('<html lang="en">', false)
            ->assertSee('Learn hiragana')->assertSee('What would you like to do?')->assertSee('Customise my session')
            ->assertSee('Free session')->assertSee('79 kanji')->assertSee('6 characters')
            ->assertSee('Hiragana · Base, Katakana · Dakuten')->assertSee('last session')->assertSee('hours ago')
            ->assertDontSee('Que veux-tu faire')->assertDontSee('caractères')->assertDontSee('Personnaliser')
            ->assertDontSee('dernière session');
    }

    /** Chaque texte de l'accueil existe dans les deux langues (la vue et le catalogue n'ont aucun texte en dur). */
    public function test_les_textes_de_l_accueil_existent_dans_toutes_les_langues(): void
    {
        $sources = file_get_contents(resource_path('views/exercise/home.blade.php'))
            .file_get_contents(app_path('Exercise/HomeCatalog.php'))
            .file_get_contents(app_path('Http/Requests/StartExerciseRequest.php'))
            .file_get_contents(app_path('Http/Controllers/ExerciseController.php'));
        preg_match_all('/(?:__|trans_choice)\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/', $sources, $matches);
        $keys = array_map(fn ($literal) => stripcslashes(substr($literal, 1, -1)), $matches[1]);
        // Textes passés au `__()` par variable dans le catalogue (constantes GOALS et VARIANTS).
        $keys = array_merge($keys, ['Apprendre les hiragana', 'Apprendre les katakana', 'Kanji N5', 'Tout mélanger', 'Base', 'Dakuten', 'Combinaisons', 'Comb. dakuten']);

        $this->assertGreaterThan(40, count($keys));
        foreach (['fr', 'en'] as $locale) {
            $strings = json_decode(file_get_contents(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);
            foreach (array_unique($keys) as $key) {
                $this->assertArrayHasKey($key, $strings, "Clé manquante en $locale : $key");
            }
        }
    }

    public function test_les_gabarits_pluriels_anglais_ont_deux_formes(): void
    {
        $en = json_decode(file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach (array_keys($en) as $key) {
            if (str_contains($key, '|')) {
                $this->assertCount(2, explode('|', $en[$key]), $key);
            }
        }
    }

    /** Le nombre de requêtes ne dépend pas du nombre de jeux (une base distante rend chaque requête coûteuse). */
    public function test_accueil_ne_fait_pas_une_requete_par_jeu(): void
    {
        $this->seedAll();
        $queries = 0;
        DB::listen(function ($query) use (&$queries) {
            if (preg_match('/["`]characters["`]/', $query->sql)) {
                $queries++;
            }
        });

        $this->get(route('home'))->assertOk();

        $this->assertLessThanOrEqual(2, $queries);
    }

    public function test_echantillon_montre_les_trois_premiers_caracteres_actifs(): void
    {
        $set = $this->makeSet('hiragana-base', 'kana', 'hiragana');
        $chars = $set->characters()->pluck('character');
        $set->characters()->first()->update(['active' => false]);

        $this->get(route('home'))->assertOk()->assertSee($chars->slice(1, 3)->implode(' '));
    }
}
