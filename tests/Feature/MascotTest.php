<?php

namespace Tests\Feature;

use App\Exercise\Run;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\User;
use App\Services\ExerciseCharacters;
use App\Support\Mascot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Poses exportées et placement des mascottes (PLAN.md D25, D26, D34). */
class MascotTest extends TestCase
{
    use RefreshDatabase;

    private const POSES = [
        'salut_accueil', 'setire', 'boite_vide', 'recherche_vide', 'court', 'pointeuse_horloge',
        'encourage', 'heureux', 'fete_jalon', 'decu', 'saute', 'http404', 'http500',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Accept-Language', '');
    }

    private function makeSet(): void
    {
        $set = CharacterSet::create(['key' => 'hira', 'label' => 'Jeu hira', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1]);
        $i = 0;
        foreach (['あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o', 'か' => 'ka', 'き' => 'ki', 'く' => 'ku', 'け' => 'ke', 'こ' => 'ko'] as $char => $romaji) {
            Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => ['romaji' => [$romaji]],
                'meanings' => [], 'active' => true, 'position' => ++$i,
            ]);
        }
    }

    /** Lance une session de 10 questions et répond à chacune (juste ou faux). */
    private function play(bool $right): void
    {
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => '10'])
            ->assertRedirect(route('exercise.show'));

        for ($i = 0; $i < 10; $i++) {
            $state = session('exercise');
            $run = Run::fromState($state, app(ExerciseCharacters::class)->load($state['config']['set_keys']));
            $this->post(route('exercise.answer'), [
                'etape' => (string) $run->stepIndex(), 'rang' => (string) $run->answered(),
                'reponse' => $right ? $run->session()->current()->acceptedAnswers[0] : 'zzz',
            ])->assertRedirect(route('exercise.show'));
        }
    }

    /** Fige un jeu pour rendre les tests déterministes. */
    private function freeze(string $set = 'kitsune'): void
    {
        config(['mascot.mode' => $set]);
        $this->app->forgetInstance(Mascot::class);
    }

    public function test_les_poses_existent_pour_les_deux_jeux_en_png_transparent(): void
    {
        foreach (['kitsune', 'tanuki'] as $set) {
            foreach (self::POSES as $pose) {
                $file = public_path("assets/img/mascot/$set/$pose.png");
                $this->assertFileExists($file);

                [$width, $height, $type] = getimagesize($file);
                $this->assertSame(IMAGETYPE_PNG, $type, "$set/$pose");
                $this->assertSame(in_array($pose, ['http404', 'http500'], true) ? 480 : 240, $height, "$set/$pose");
                $this->assertGreaterThan(0, $width);

                $image = imagecreatefrompng($file);
                $this->assertSame(127, (imagecolorat($image, 0, 0) >> 24) & 0x7F, "$set/$pose : coin non transparent");
            }
        }
    }

    public function test_l_accueil_affiche_une_mascotte_decorative(): void
    {
        $this->makeSet();
        $this->freeze();

        $this->get(route('home'))->assertOk()
            ->assertSee('class="mascot mascot--hero"', false)
            ->assertSee('assets/img/mascot/kitsune/salut_accueil.png', false)
            ->assertSee('alt=""', false)
            ->assertDontSee('loading="lazy"', false);
    }

    public function test_l_accueil_connecte_affiche_la_pose_setire(): void
    {
        $this->makeSet();
        $this->freeze();

        $this->actingAs(User::factory()->create())->get(route('home'))->assertOk()
            ->assertSee('assets/img/mascot/kitsune/setire.png', false);
    }

    public function test_l_accueil_sans_jeu_affiche_recherche_vide(): void
    {
        $this->freeze('tanuki');

        $this->get(route('home'))->assertOk()
            ->assertSee('assets/img/mascot/tanuki/recherche_vide.png', false);
    }

    public function test_le_recap_parfait_affiche_fete_jalon(): void
    {
        $this->makeSet();
        $this->freeze();

        $this->play(true);

        $this->get(route('exercise.recap'))->assertOk()
            ->assertSee('assets/img/mascot/kitsune/fete_jalon.png', false)
            ->assertSee('mascot mascot--score', false);
    }

    public function test_le_recap_avec_erreur_affiche_encourage(): void
    {
        $this->makeSet();
        $this->freeze('tanuki');

        $this->play(false);

        $this->get(route('exercise.recap'))->assertOk()
            ->assertSee('assets/img/mascot/tanuki/encourage.png', false);
    }

    public function test_les_statistiques_vides_affichent_boite_vide(): void
    {
        $this->freeze();

        $this->actingAs(User::factory()->create())->get(route('stats'))->assertOk()
            ->assertSee('assets/img/mascot/kitsune/boite_vide.png', false);
    }

    public function test_les_pages_d_erreur_affichent_une_mascotte(): void
    {
        $this->freeze();

        $this->get('/page-qui-n-existe-pas')->assertNotFound()
            ->assertSee('assets/img/mascot/kitsune/http404.png', false)
            ->assertSee('alt=""', false);
    }

    public function test_jamais_de_mascotte_sur_la_question_ni_le_retour(): void
    {
        $this->makeSet();
        $this->freeze();

        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => '10']);

        $this->get(route('exercise.show'))->assertOk()
            ->assertDontSee('assets/img/mascot', false)->assertDontSee('class="mascot', false);

        $this->post(route('exercise.answer'), ['etape' => '0', 'rang' => '0', 'reponse' => 'zzz'])
            ->assertRedirect(route('exercise.show'));
        $this->get(route('exercise.show'))->assertOk()
            ->assertSeeText('Faux')
            ->assertDontSee('assets/img/mascot', false)->assertDontSee('class="mascot', false);
    }

    public function test_aucune_csp_ne_bloque_les_images_de_meme_origine(): void
    {
        // SecurityHeaders n'envoie pas de Content-Security-Policy : les images de même origine restent autorisées.
        $this->makeSet();

        $this->get(route('home'))->assertHeaderMissing('Content-Security-Policy');
    }
}
