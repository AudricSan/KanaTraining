<?php

namespace Tests\Feature;

use App\Exercise\Run;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Services\ExerciseCharacters;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Balisage du récapitulatif de fin de session (docs/maquettes/recap*.html, PLAN.md D22). */
class RecapMarkupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le client de test annonce « en-us » : on le neutralise pour tester l'interface française par défaut.
        $this->withHeader('Accept-Language', '');

        $set = CharacterSet::create(['key' => 'hira', 'label' => 'Jeu hira', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1]);
        $i = 0;
        foreach (['あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o', 'か' => 'ka', 'き' => 'ki', 'く' => 'ku', 'け' => 'ke', 'こ' => 'ko'] as $char => $romaji) {
            Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => ['romaji' => [$romaji]],
                'meanings' => [], 'active' => true, 'position' => ++$i,
            ]);
        }
    }

    private function run_(): Run
    {
        $state = session('exercise');

        return Run::fromState($state, app(ExerciseCharacters::class)->load($state['config']['set_keys']));
    }

    /** Joue la session en cours : une réponse juste ou fausse par entrée de $pattern. */
    private function play(array $pattern): void
    {
        foreach ($pattern as $right) {
            $run = $this->run_();
            $q = $run->session()->current();
            $this->post(route('exercise.answer'), [
                'etape' => (string) $run->stepIndex(), 'rang' => (string) $run->answered(),
                'reponse' => $right ? $q->acceptedAnswers[0] : 'zzz',
            ])->assertRedirect(route('exercise.show'));
        }
    }

    /** @return list<bool> $wrong fautes parmi 10 questions : les rangs listés sont faux, les autres justes. */
    private function pattern(array $wrong, int $total = 10): array
    {
        return array_map(fn ($i) => ! in_array($i, $wrong, true), range(0, $total - 1));
    }

    /** Nombre de caractères distincts ratés dans l'étape courante. */
    private function distinctMistakes(): int
    {
        return collect($this->run_()->session()->recap())->pluck('question.characterId')->unique()->count();
    }

    private function start(int $size): void
    {
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => (string) $size])
            ->assertRedirect(route('exercise.show'));
    }

    public function test_recap_avec_erreurs_en_deux_colonnes(): void
    {
        $this->start(10);
        $this->play($this->pattern([0, 9]));
        $distinct = $this->distinctMistakes();

        $response = $this->get(route('exercise.recap'))->assertOk()
            ->assertSee('page--mid', false)
            ->assertSee('class="recap"', false)
            ->assertSee('class="score__value" data-autofocus tabindex="-1">8/10', false)
            ->assertSeeText(Format::percent(80))
            ->assertSee('<progress class="meter" max="100" value="80" aria-hidden="true">', false)
            ->assertSee('class="table-wrap" tabindex="0" role="region" aria-label="Tableau des erreurs"', false)
            ->assertSeeText('Erreurs')->assertSeeText($distinct.' '.($distinct > 1 ? 'caractères' : 'caractère').' à revoir')
            ->assertSee('<th scope="col">Attendue</th>', false)
            ->assertSee('action="'.route('exercise.retry').'"', false)
            ->assertSee('Relancer sur les erreurs')->assertSee('Nouvelle session')
            ->assertDontSee('Aucune erreur')->assertDontSee('badge')
            ->assertDontSee('style=', false);

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        // Cibles : une seule colonne gauche (score puis actions), tableau dans la colonne de droite.
        $response->assertSeeInOrder(['recap__side', 'score__value', 'actions', 'recap__main', 'table-wrap'], false);
    }

    public function test_recap_parfait_sans_tableau_ni_relance(): void
    {
        $this->start(10);
        $this->play($this->pattern([]));

        $response = $this->get(route('exercise.recap'))->assertOk()
            ->assertSee('page--narrow', false)
            ->assertSee('recap--perfect', false)
            ->assertSee('10/10')->assertSeeText(Format::percent(100))
            ->assertSee('<p class="alert alert--ok" role="status">Aucune erreur, bravo !</p>', false)
            ->assertSee('btn btn--primary btn--block" href="'.route('home').'"', false)
            ->assertDontSee('table-wrap', false)->assertDontSee('Relancer sur les erreurs')
            ->assertDontSee('exercise/relance', false);

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_recap_de_relance_affiche_le_badge_et_le_nombre_restant(): void
    {
        $this->start(10);
        $this->play($this->pattern([4]));
        $this->post(route('exercise.retry'), ['etape' => '0'])->assertRedirect(route('exercise.show'));
        $this->play([false]);

        $response = $this->get(route('exercise.recap'))->assertOk()
            ->assertSee('<span class="badge">Relance sur les erreurs</span>', false)
            ->assertSee('0/1')->assertSeeText('1 caractère à revoir')
            ->assertSee('name="etape" value="1"', false);

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_recap_en_anglais(): void
    {
        $this->start(10);
        $this->play($this->pattern([0]));

        $this->withUnencryptedCookie('locale', 'en')->get(route('exercise.recap'))->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('Summary')->assertSeeText('Mistakes')->assertSeeText('1 character to review')
            ->assertSeeText('90%')->assertSee('aria-label="Mistakes table"', false)
            ->assertSee('Retry the mistakes')->assertSee('New session')
            ->assertDontSee('Récapitulatif')->assertDontSee('Erreurs');
    }
}
