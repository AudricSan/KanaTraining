<?php

namespace Tests\Feature;

use App\Exercise\Question;
use App\Exercise\Run;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\User;
use App\Services\ExerciseCharacters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthenticatedProgressTest extends TestCase
{
    use RefreshDatabase;

    private const KANA = ['あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o',
        'か' => 'ka', 'き' => 'ki', 'く' => 'ku', 'け' => 'ke', 'こ' => 'ko'];

    protected function setUp(): void
    {
        parent::setUp();

        $set = CharacterSet::create(['key' => 'hira', 'label' => 'Jeu hira', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1]);
        $i = 0;
        foreach (self::KANA as $char => $romaji) {
            Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => ['romaji' => [$romaji]],
                'meanings' => [], 'active' => true, 'position' => ++$i,
            ]);
        }
    }

    private function start(string $mode = 'saisie', string $size = '10'): void
    {
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => $mode, 'size' => $size])
            ->assertRedirect(route('exercise.show'));
    }

    private function currentRun(): Run
    {
        $state = session('exercise');

        return Run::fromState($state, app(ExerciseCharacters::class)->load($state['config']['set_keys']));
    }

    /** @return array<string, string> */
    private function hidden(): array
    {
        $run = $this->currentRun();

        return ['etape' => (string) $run->stepIndex(), 'rang' => (string) $run->answered()];
    }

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

    private function totalAttempts(User $user): int
    {
        return (int) $user->characterStats()->sum('attempts');
    }

    public function test_each_answer_updates_stats(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->start();

        for ($i = 0; $i < 10; $i++) {
            $this->play($i >= 3); // 3 erreurs puis 7 réussites
        }

        $this->assertSame(10, $this->totalAttempts($user));
        $this->assertSame(7, (int) $user->characterStats()->sum('successes'));
        $this->assertDatabaseCount('sessions_exercice', 1);
        $this->assertDatabaseHas('sessions_exercice', [
            'user_id' => $user->id, 'mode' => 'saisie', 'size' => 10, 'answered' => 10, 'correct' => 7, 'source' => 'live',
        ]);
    }

    public function test_stale_double_submit_counts_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->start();

        $q = $this->currentRun()->session()->current();
        $form = $this->hidden() + $this->payload($q, true);
        $this->post(route('exercise.answer'), $form);
        $this->post(route('exercise.answer'), $form);

        $this->assertSame(1, $this->totalAttempts($user));
    }

    public function test_finished_session_recorded_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->start();

        for ($i = 0; $i < 10; $i++) {
            $this->play(true);
        }
        $this->get(route('exercise.recap'))->assertOk();
        $this->get(route('exercise.recap'))->assertOk();
        $this->get(route('exercise.show'));

        $this->assertDatabaseCount('sessions_exercice', 1);
        $this->assertSame(10, $this->totalAttempts($user));
    }

    public function test_free_session_recorded_once_on_finish(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->start('saisie', 'libre');

        for ($i = 0; $i < 5; $i++) {
            $this->play(true);
        }
        $this->post(route('exercise.finish'), ['etape' => '0']);
        $this->post(route('exercise.finish'), ['etape' => '0']);

        $this->assertDatabaseCount('sessions_exercice', 1);
        $this->assertDatabaseHas('sessions_exercice', ['size' => null, 'answered' => 5, 'correct' => 5]);
    }

    public function test_abandoned_session_keeps_stats_without_session_row(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->start();

        for ($i = 0; $i < 4; $i++) {
            $this->play(true);
        }

        $this->assertSame(4, $this->totalAttempts($user));
        $this->assertDatabaseCount('sessions_exercice', 0);
    }

    public function test_guest_writes_nothing_to_database(): void
    {
        $this->start();
        for ($i = 0; $i < 10; $i++) {
            $this->play(true);
        }
        $this->get(route('exercise.recap'))->assertOk();

        $this->assertDatabaseCount('character_stats', 0);
        $this->assertDatabaseCount('sessions_exercice', 0);
        $this->assertNotEmpty(session('exercise_started')); // l'heure de début est mémorisée pour tous
    }

    public function test_retry_step_is_recorded_as_its_own_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->start();

        for ($i = 0; $i < 10; $i++) {
            $this->play($i >= 3);
        }
        $this->post(route('exercise.retry'), ['etape' => '0'])->assertRedirect(route('exercise.show'));
        for ($i = 0; $i < 3; $i++) {
            $this->play(true);
        }
        $this->get(route('exercise.recap'));

        $this->assertDatabaseCount('sessions_exercice', 2);
        $this->assertDatabaseHas('sessions_exercice', ['answered' => 10, 'correct' => 7]);
        $this->assertDatabaseHas('sessions_exercice', ['answered' => 3, 'correct' => 3]);
        $this->assertSame(13, $this->totalAttempts($user));
    }

    public function test_new_start_resets_tracking_keys(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->start();
        for ($i = 0; $i < 10; $i++) {
            $this->play(true);
        }
        $this->start();
        $this->assertSame([], session('exercise_recorded'));
        $this->assertSame([0], array_keys(session('exercise_started')));

        for ($i = 0; $i < 10; $i++) {
            $this->play(true);
        }
        $this->assertDatabaseCount('sessions_exercice', 2);
    }
}
