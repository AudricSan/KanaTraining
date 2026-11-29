<?php

namespace Tests\Feature;

use App\Exercise\Run;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\User;
use App\Services\ExerciseCharacters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Balisage `data-progress-*` : présent pour un invité (progression en localStorage), absent pour un connecté. */
class GuestMarkupTest extends TestCase
{
    use RefreshDatabase;

    private function makeSet(): void
    {
        $set = CharacterSet::create([
            'key' => 'hira', 'label' => 'Jeu hira', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1,
        ]);
        $i = 0;
        foreach (['あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o'] as $char => $romaji) {
            Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => ['romaji' => [$romaji]],
                'meanings' => [], 'active' => true, 'position' => ++$i,
            ]);
        }
    }

    private function currentRun(): Run
    {
        $state = session('exercise');

        return Run::fromState($state, app(ExerciseCharacters::class)->load($state['config']['set_keys']));
    }

    private function start(string $size): void
    {
        $this->makeSet();
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => $size])
            ->assertRedirect(route('exercise.show'));
    }

    /** Répond (juste ou faux) à la question courante et suit la redirection vers l'écran de retour. */
    private function answerAndShow(bool $right)
    {
        $run = $this->currentRun();
        $q = $run->session()->current();
        $this->post(route('exercise.answer'), [
            'etape' => (string) $run->stepIndex(),
            'rang' => (string) $run->answered(),
            'reponse' => $right ? $q->acceptedAnswers[0] : 'zzz',
        ])->assertRedirect(route('exercise.show'));

        return $this->get(route('exercise.show'))->assertOk();
    }

    public function test_guest_feedback_has_progress_attributes(): void
    {
        $this->start('10');
        $characterId = $this->currentRun()->session()->current()->characterId;
        $seed = session('exercise.config.seed');

        $this->answerAndShow(true)
            ->assertSee('data-progress-answer', false)
            ->assertSee('data-character-id="'.$characterId.'"', false)
            ->assertSee('data-correct="1"', false)
            ->assertSee('data-event="'.$seed.':0:0"', false);

        $second = $this->currentRun()->session()->current()->characterId;
        $this->answerAndShow(false)
            ->assertSee('data-character-id="'.$second.'"', false)
            ->assertSee('data-correct="0"', false)
            ->assertSee('data-event="'.$seed.':0:1"', false);
    }

    public function test_authenticated_feedback_has_no_progress_attributes(): void
    {
        $this->actingAs(User::factory()->create());
        $this->start('10');

        $this->answerAndShow(true)
            ->assertDontSee('data-progress-answer', false)
            ->assertDontSee('data-character-id', false)
            ->assertDontSee('data-event', false);
    }

    public function test_guest_recap_has_session_attributes(): void
    {
        $this->start('10');
        $seed = session('exercise.config.seed');
        $startedAt = session('exercise_started.0');

        for ($i = 0; $i < 10; $i++) {
            $this->answerAndShow($i >= 3);
        }

        $this->get(route('exercise.recap'))->assertOk()
            ->assertSee('data-progress-session', false)
            ->assertSee('data-mode="saisie"', false)
            ->assertSee('data-size="10"', false)
            ->assertSee('data-started-at="'.$startedAt.'"', false)
            ->assertSee('data-ended-at="', false)
            ->assertSee('data-answered="10"', false)
            ->assertSee('data-correct="7"', false)
            ->assertSee('data-event="'.$seed.':0:session"', false);
    }

    public function test_guest_recap_of_free_session_has_empty_size(): void
    {
        $this->start('libre');
        $this->answerAndShow(true);
        $this->post(route('exercise.finish'), ['etape' => '0'])->assertRedirect(route('exercise.recap'));

        $this->get(route('exercise.recap'))->assertOk()
            ->assertSee('data-progress-session', false)
            ->assertSee('data-size=""', false)
            ->assertSee('data-answered="1"', false);
    }

    public function test_authenticated_recap_has_no_session_attributes(): void
    {
        $this->actingAs(User::factory()->create());
        $this->start('10');
        for ($i = 0; $i < 10; $i++) {
            $this->answerAndShow(true);
        }

        $this->get(route('exercise.recap'))->assertOk()
            ->assertDontSee('data-progress-session', false)
            ->assertDontSee('data-event', false);
    }
}
