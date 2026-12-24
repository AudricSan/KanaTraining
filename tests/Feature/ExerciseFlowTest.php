<?php

namespace Tests\Feature;

use App\Exercise\Question;
use App\Exercise\Run;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Services\ExerciseCharacters;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExerciseFlowTest extends TestCase
{
    use RefreshDatabase;

    private const KANA = ['あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o',
        'か' => 'ka', 'き' => 'ki', 'く' => 'ku', 'け' => 'ke', 'こ' => 'ko'];

    protected function setUp(): void
    {
        parent::setUp();

        // Le client de test annonce « en-us » : on le neutralise pour tester l'interface française par défaut.
        $this->withHeader('Accept-Language', '');
    }

    private function makeSet(string $key, int $count = 10, int $position = 1, int $offset = 0): CharacterSet
    {
        $set = CharacterSet::create([
            'key' => $key, 'label' => 'Jeu '.$key, 'kind' => 'kana', 'script' => 'hiragana', 'position' => $position,
        ]);
        $i = 0;
        foreach (array_slice(self::KANA, $offset, $count, true) as $char => $romaji) {
            Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => ['romaji' => [$romaji]],
                'meanings' => [], 'active' => true, 'position' => ++$i,
            ]);
        }

        return $set;
    }

    private function start(string $mode, string|int $size = 10, array $sets = ['hira']): void
    {
        $this->post(route('exercise.start'), ['set_keys' => $sets, 'mode' => $mode, 'size' => (string) $size])
            ->assertRedirect(route('exercise.show'));
    }

    private function currentRun(): Run
    {
        $state = session('exercise');

        return Run::fromState($state, app(ExerciseCharacters::class)->load($state['config']['set_keys']));
    }

    /** Champs cachés de l'étape en cours. */
    private function hidden(): array
    {
        $run = $this->currentRun();

        return ['etape' => (string) $run->stepIndex(), 'rang' => (string) $run->answered()];
    }

    /** Corps de formulaire pour une bonne ou mauvaise réponse à la question courante. */
    private function payload(Question $q, bool $right): array
    {
        if ($q->mode->hasChoices()) {
            $wrong = collect(array_keys($q->choices))->first(fn ($i) => $i !== $q->correctChoice);

            return ['choix' => (string) ($right ? $q->correctChoice : $wrong)];
        }

        return ['reponse' => $right ? $q->acceptedAnswers[0] : 'zzz'];
    }

    private function play(bool $right): TestResponse
    {
        $q = $this->currentRun()->session()->current();

        return $this->post(route('exercise.answer'), $this->hidden() + $this->payload($q, $right));
    }

    public function test_accueil_liste_les_sets_importes(): void
    {
        $this->makeSet('hira', 5);
        $this->makeSet('kata', 3, 2, 3);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Hiragana · Jeu hira')
            ->assertSee('5 caractères')
            ->assertSee('Jeu kata')
            ->assertSee('3 caractères')
            ->assertSee('name="mode"', false)
            ->assertSee('name="set_keys[]" value="hira"', false);
    }

    #[DataProvider('modes')]
    public function test_parcours_complet_dans_chaque_mode(string $mode): void
    {
        $this->makeSet('hira');
        $this->start($mode);

        $this->get(route('exercise.show'))->assertOk()->assertSeeText('Question 1 sur 10');

        for ($i = 0; $i < 10; $i++) {
            $right = $i >= 3; // 3 erreurs puis 7 réussites
            $this->play($right)->assertRedirect(route('exercise.show'));
            $feedback = $this->get(route('exercise.show'))->assertOk();
            $right ? $feedback->assertSee('Juste !') : $feedback->assertSee('Faux. ', false);
            $i < 9 ? $feedback->assertSee('Suivant') : $feedback->assertSee('Voir le récapitulatif');
        }

        $this->get(route('exercise.show'))->assertRedirect(route('exercise.recap'));
        $this->get(route('exercise.recap'))->assertOk()->assertSee('7/10')->assertSee(Format::percent(70))
            ->assertSee('Relancer sur les erreurs')->assertSee('Nouvelle session');

        $this->post(route('exercise.retry'), ['etape' => '0'])->assertRedirect(route('exercise.show'));
        $this->get(route('exercise.show'))->assertSeeText('Question 1 sur 3')->assertSee('Relance sur les erreurs');
        for ($i = 0; $i < 3; $i++) {
            $this->play(true);
        }
        $this->get(route('exercise.recap'))->assertOk()->assertSee('3/3')->assertSee(Format::percent(100))
            ->assertSee('Aucune erreur')->assertDontSee('Relancer sur les erreurs');

        // Pas de relance sans erreur, et la relance de l'étape 0 est périmée.
        $this->post(route('exercise.retry'), ['etape' => '1'])->assertRedirect(route('exercise.recap'));
        $this->post(route('exercise.retry'), ['etape' => '0'])->assertRedirect(route('exercise.show'));
        $this->assertSame(1, $this->currentRun()->stepIndex());
    }

    /** @return array<string, array{string}> */
    public static function modes(): array
    {
        return ['saisie' => ['saisie'], 'qcm' => ['qcm'], 'inverse' => ['inverse']];
    }

    public function test_session_libre_et_terminer(): void
    {
        $this->makeSet('hira');
        $this->start('saisie', 'libre');

        for ($i = 0; $i < 12; $i++) { // au-delà de la taille d'un jeu : la session libre continue
            $this->play($i % 4 !== 0);
        }
        $this->get(route('exercise.show'))->assertOk()->assertSee('Terminer')->assertDontSee('Voir le récapitulatif');
        $this->assertNull($this->currentRun()->session()->size());

        $this->post(route('exercise.finish'), ['etape' => '0'])->assertRedirect(route('exercise.recap'));
        $this->get(route('exercise.recap'))->assertOk()->assertSee('9/12')->assertSee(Format::percent(75));
        $this->get(route('exercise.show'))->assertRedirect(route('exercise.recap'));
    }

    public function test_terminer_est_ignore_pour_une_session_a_taille_fixe(): void
    {
        $this->makeSet('hira');
        $this->start('saisie');

        $this->post(route('exercise.finish'), ['etape' => '0'])->assertRedirect(route('exercise.show'));
        $this->assertFalse($this->currentRun()->session()->isFinished());
    }

    public function test_validation_de_la_configuration(): void
    {
        $this->makeSet('hira');

        $this->from(route('home'))->post(route('exercise.start'), ['mode' => 'saisie', 'size' => '10'])
            ->assertRedirect(route('home'))->assertSessionHasErrors(['set_keys' => 'Choisis au moins un jeu de caractères.']);
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => '15'])
            ->assertSessionHasErrors(['size' => 'La taille de la session doit être 10, 20 ou libre.']);
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'x', 'size' => '10'])
            ->assertSessionHasErrors('mode');
        $this->post(route('exercise.start'), ['set_keys' => ['inconnu'], 'mode' => 'saisie', 'size' => '10'])
            ->assertSessionHasErrors('set_keys.0');
        $this->assertNull(session('exercise'));
    }

    public function test_qcm_et_inverse_refusent_moins_de_quatre_caracteres(): void
    {
        $this->makeSet('hira', 3);

        foreach (['qcm', 'inverse'] as $mode) {
            $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => $mode, 'size' => '10'])
                ->assertSessionHasErrors('set_keys');
            $this->assertStringContainsString('au moins 4 caractères actifs', session('errors')->first('set_keys'));
        }
        $this->assertNull(session('exercise'));

        $this->start('saisie'); // la saisie reste possible avec 3 caractères
    }

    public function test_sets_combinables(): void
    {
        $this->makeSet('hira', 3);
        $this->makeSet('kata', 3, 2, 3);

        $this->start('qcm', 10, ['hira', 'kata']);
        $this->get(route('exercise.show'))->assertOk();
    }

    public function test_session_expiree_renvoie_a_l_accueil(): void
    {
        $this->makeSet('hira');

        foreach ([
            ['get', 'exercise.show'], ['get', 'exercise.recap'], ['post', 'exercise.answer'],
            ['post', 'exercise.finish'], ['post', 'exercise.retry'],
        ] as [$method, $route]) {
            $this->$method(route($route))
                ->assertRedirect(route('home'))
                ->assertSessionHasErrors('session');
        }
        $this->get(route('home'))->assertOk();
    }

    public function test_etat_corrompu_equivaut_a_une_session_expiree(): void
    {
        $this->makeSet('hira');
        $this->withSession(['exercise' => ['config' => ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => 10, 'seed' => 1],
            'steps' => [['answers' => array_fill(0, 11, 'a'), 'finished' => false]]]])
            ->get(route('exercise.show'))->assertRedirect(route('home'));
    }

    public function test_double_envoi_de_la_meme_reponse_est_ignore(): void
    {
        $this->makeSet('hira');
        $this->start('saisie');

        $q = $this->currentRun()->session()->current();
        $body = $this->hidden() + $this->payload($q, true);

        $this->post(route('exercise.answer'), $body)->assertRedirect(route('exercise.show'));
        $this->post(route('exercise.answer'), $body)->assertRedirect(route('exercise.show')); // périmé

        $this->assertSame(1, $this->currentRun()->answered());
        $this->assertSame(1, $this->currentRun()->session()->correctCount());
    }

    public function test_reponse_invalide_ne_compte_pas(): void
    {
        $this->makeSet('hira');
        $this->start('qcm');

        $this->post(route('exercise.answer'), $this->hidden() + ['choix' => '9'])
            ->assertSessionHasErrors('reponse');
        $this->post(route('exercise.answer'), $this->hidden())->assertSessionHasErrors('reponse');
        $this->assertSame(0, $this->currentRun()->answered());

        $this->start('saisie');
        $this->post(route('exercise.answer'), $this->hidden() + ['reponse' => '  '])
            ->assertSessionHasErrors('reponse');
        $this->assertSame(0, $this->currentRun()->answered());
    }

    public function test_rechargement_du_retour_immediat_affiche_la_question_suivante(): void
    {
        $this->makeSet('hira');
        $this->start('saisie');
        $this->play(true);

        $this->followingRedirects()->get(route('exercise.show'))->assertSee('Juste !');
        $this->get(route('exercise.show'))->assertSeeText('Question 2 sur 10')->assertDontSee('Juste !');
    }
}
