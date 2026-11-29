<?php

namespace Tests\Feature;

use App\Exercise\Run;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Services\ExerciseCharacters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Balisage de l'écran de question et du retour sur place (D22) : accessibilité, sans JavaScript, FR et EN. */
class ExerciseMarkupTest extends TestCase
{
    use RefreshDatabase;

    private const KANA = ['あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o',
        'か' => 'ka', 'き' => 'ki', 'く' => 'ku', 'け' => 'ke', 'こ' => 'ko'];

    protected function setUp(): void
    {
        parent::setUp();

        // Le client de test annonce « en-us » : on le neutralise pour tester le français par défaut.
        $this->withHeader('Accept-Language', '');

        $set = CharacterSet::create([
            'key' => 'hira', 'label' => 'Jeu hira', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1,
        ]);
        $i = 0;
        foreach (self::KANA as $char => $romaji) {
            Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => ['romaji' => [$romaji]],
                'meanings' => [], 'active' => true, 'position' => ++$i,
            ]);
        }
    }

    private function start(string $mode, string $size = '10'): void
    {
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => $mode, 'size' => $size])
            ->assertRedirect(route('exercise.show'));
    }

    private function currentRun(): Run
    {
        $state = session('exercise');

        return Run::fromState($state, app(ExerciseCharacters::class)->load($state['config']['set_keys']));
    }

    /** Répond à la question courante puis affiche l'écran de retour. */
    private function answerAndShow(bool $right): TestResponse
    {
        $run = $this->currentRun();
        $q = $run->session()->current();
        $body = ['etape' => (string) $run->stepIndex(), 'rang' => (string) $run->answered()];
        if ($q->mode->hasChoices()) {
            $wrong = collect(array_keys($q->choices))->first(fn ($i) => $i !== $q->correctChoice);
            $body['choix'] = (string) ($right ? $q->correctChoice : $wrong);
        } else {
            $body['reponse'] = $right ? $q->acceptedAnswers[0] : 'zzz';
        }
        $this->post(route('exercise.answer'), $body)->assertRedirect(route('exercise.show'));

        return $this->get(route('exercise.show'))->assertOk();
    }

    private function assertOneHeading(TestResponse $response): void
    {
        $this->assertSame(1, substr_count($response->getContent(), '<h1'), 'Un seul <h1> par écran.');
    }

    public static function modes(): array
    {
        return ['saisie' => ['saisie'], 'qcm' => ['qcm'], 'inverse' => ['inverse']];
    }

    #[DataProvider('modes')]
    public function test_question_balisage(string $mode): void
    {
        $this->start($mode);
        $response = $this->get(route('exercise.show'))->assertOk();

        $this->assertOneHeading($response);
        $response->assertSeeText('Question 1 sur 10')
            ->assertSee('<progress class="meter" max="10" value="0"', false)
            ->assertSee('class="glyph"', false)
            ->assertSee('action="'.route('exercise.answer').'"', false)
            ->assertSee('name="etape"', false)
            ->assertDontSee('Terminer la session');

        if ($mode === 'saisie') {
            $response->assertSee('for="reponse"', false)
                ->assertSee('name="reponse"', false)
                ->assertSee('autofocus', false)
                ->assertSeeText('Valider')
                ->assertSee('lang="ja"', false);
        } else {
            $response->assertSee('<fieldset class="choices', false)
                ->assertSee('<legend>', false)
                ->assertSee('name="choix" value="3"', false)
                ->assertSee('data-choice-key="4"', false)
                ->assertDontSee('name="reponse"', false);
            $this->assertSame(4, substr_count($response->getContent(), 'type="submit" name="choix"'));
        }
        if ($mode === 'inverse') {
            $response->assertSee('lang="ja-Latn"', false)->assertSee('choice--glyph', false);
        }
    }

    public function test_question_saisie_vide_affiche_l_erreur_liee_au_champ(): void
    {
        $this->start('saisie');
        $run = $this->currentRun();
        $this->post(route('exercise.answer'), ['etape' => '0', 'rang' => '0', 'reponse' => '  '])
            ->assertRedirect(route('exercise.show'));

        $this->followingRedirects()->get(route('exercise.show'))
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="erreur-reponse"', false)
            ->assertSee('id="erreur-reponse" role="alert"', false)
            ->assertSeeText('Écris une réponse avant de valider.');
        $this->assertSame(0, $run->answered());
    }

    public function test_session_libre_affiche_le_compteur_et_terminer(): void
    {
        $this->start('qcm', 'libre');
        $response = $this->get(route('exercise.show'))->assertOk();

        $this->assertOneHeading($response);
        $response->assertSeeText('Question 1')->assertDontSeeText('sur')
            ->assertSee('action="'.route('exercise.finish').'"', false)
            ->assertSeeText('Terminer la session')
            ->assertDontSee('<progress', false);

        $this->answerAndShow(true)->assertSeeText('Terminer la session')->assertSeeText('Suivant');
    }

    #[DataProvider('modes')]
    public function test_retour_juste(string $mode): void
    {
        $this->start($mode);
        $response = $this->answerAndShow(true);

        $this->assertOneHeading($response);
        $response->assertSeeText('Question 1 sur 10')
            ->assertSee('class="glyph glyph--ok"', false)
            ->assertSee('role="status"', false)
            ->assertSee('class="sr-only" role="status"', false)
            ->assertSeeText('Juste !')
            ->assertSee('data-next', false)
            ->assertSeeText('Suivant')
            ->assertDontSeeText('Voir le récapitulatif')
            ->assertDontSee('name="choix"', false)
            ->assertDontSee('name="reponse"', false)
            ->assertDontSee('alert--', false);

        if ($mode === 'saisie') {
            $response->assertSee('input-result--ok', false)->assertSee('<span class="sr-only">Juste</span>', false)
                ->assertDontSee('class="correction"', false);
        } else {
            $response->assertSee('<fieldset class="choices', false)->assertSee(' disabled>', false)
                ->assertSee('choice--ok', false)->assertSee('choice--dim', false)
                ->assertDontSee('choice--ko', false)
                ->assertSee('aria-disabled="true"', false)
                ->assertSee('Bonne réponse, celle que tu as choisie');
            $this->assertSame(3, substr_count($response->getContent(), 'choice--dim'));
        }
    }

    #[DataProvider('modes')]
    public function test_retour_faux(string $mode): void
    {
        $this->start($mode);
        $q = $this->currentRun()->session()->current();
        $response = $this->answerAndShow(false);

        $this->assertOneHeading($response);
        $response->assertSee('class="glyph glyph--ko"', false)
            ->assertSee('class="sr-only" role="status"', false)
            ->assertSee('data-next', false)
            ->assertDontSee('name="choix"', false);

        if ($mode === 'saisie') {
            $response->assertSee('input-result--ko', false)->assertSee('<span class="sr-only">Faux</span>', false)
                ->assertSeeText('Correction')->assertSeeText($q->acceptedAnswers[0])
                ->assertSeeText('Faux. Voici la bonne réponse.')
                ->assertSeeText('zzz');
        } else {
            $response->assertSee('choice--ok', false)->assertSee('choice--ko', false)
                ->assertSee('Ta réponse (fausse)')->assertSee('<span class="sr-only">Bonne réponse</span>', false)
                ->assertSee(' disabled>', false);
            $this->assertSame(2, substr_count($response->getContent(), 'choice--dim'));
            $this->assertSame(2, substr_count($response->getContent(), 'class="mark mark--'));
            $answer = $mode === 'inverse' ? 'le caractère '.$q->acceptedAnswers[0] : 'la lecture '.$q->acceptedAnswers[0];
            $response->assertSeeText('Faux. La bonne réponse est '.$answer.'.');
        }
    }

    public function test_derniere_question_propose_le_recapitulatif(): void
    {
        $this->start('saisie');
        for ($i = 0; $i < 9; $i++) {
            $this->answerAndShow(true);
        }
        $response = $this->answerAndShow(false);

        $this->assertOneHeading($response);
        $response->assertSeeText('Question 10 sur 10')
            ->assertSee('href="'.route('exercise.recap').'"', false)
            ->assertSeeText('Voir le récapitulatif')
            ->assertDontSee('data-next', false);
    }

    public function test_relance_sur_les_erreurs_affiche_le_badge(): void
    {
        $this->start('saisie');
        for ($i = 0; $i < 10; $i++) {
            $this->answerAndShow($i > 0);
        }
        $this->post(route('exercise.retry'), ['etape' => '0'])->assertRedirect(route('exercise.show'));

        $this->get(route('exercise.show'))->assertSeeText('Question 1 sur 1')->assertSeeText('Relance sur les erreurs');
    }

    #[DataProvider('modes')]
    public function test_rendu_en_anglais_sans_cle_manquante(string $mode): void
    {
        $this->withUnencryptedCookie('locale', 'en');
        $this->start($mode);

        $question = $this->get(route('exercise.show'))->assertOk()->assertSee('<html lang="en">', false)
            ->assertSeeText('Question 1 of 10');
        $feedbackRight = $this->answerAndShow(true)->assertSeeText('Correct!')->assertSeeText('Next');
        $feedbackWrong = $this->answerAndShow(false)->assertSeeText('Wrong.')->assertSeeText('Next');

        $french = ['Suivant', 'Juste', 'Faux', 'Valider', 'Ta réponse', 'Bonne réponse', 'Quelle est', 'Quel est',
            'Question 1 sur', 'Lecture (', 'Progression', 'Entrée', 'Relance', 'Terminer'];
        foreach ([$question, $feedbackRight, $feedbackWrong] as $response) {
            foreach ($french as $text) {
                $this->assertStringNotContainsString($text, $response->getContent(), "Texte français « $text » en anglais.");
            }
        }
    }

    public function test_les_fichiers_de_langue_ont_les_memes_cles(): void
    {
        $fr = json_decode(file_get_contents(lang_path('fr.json')), true, flags: JSON_THROW_ON_ERROR);
        $en = json_decode(file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([], array_values(array_diff(array_keys($fr), array_keys($en))), 'Clés absentes de en.json.');
        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($fr))), 'Clés absentes de fr.json.');
    }
}
