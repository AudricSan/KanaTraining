<?php

namespace Tests\Feature;

use App\Exercise\Run;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\CharacterStat;
use App\Models\ExerciseSession;
use App\Models\User;
use App\Services\ExerciseCharacters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use Tests\TestCase;

class ProgressImportTest extends TestCase
{
    use RefreshDatabase;

    private const KANA = ['あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o'];

    private const IMPORT_ID = '3f1c2a52-7a8e-4d51-9b0e-2b6f1f0a9c11';

    /** @var array<int, Character> */
    private array $characters = [];

    protected function setUp(): void
    {
        parent::setUp();

        $set = CharacterSet::create(['key' => 'hira', 'label' => 'Jeu hira', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1]);
        $i = 0;
        foreach (self::KANA as $char => $romaji) {
            $this->characters[] = Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => ['romaji' => [$romaji]],
                'meanings' => [], 'active' => true, 'position' => ++$i,
            ]);
        }
    }

    /** Les tests qui envoient plusieurs requêtes à la suite désactivent le limiteur de débit. */
    private function unthrottled(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /** @return array<string, mixed> */
    private function sessionData(array $override = []): array
    {
        return $override + [
            'mode' => 'saisie', 'size' => 10,
            'started_at' => now()->subMinutes(10)->toIso8601String(),
            'ended_at' => now()->subMinutes(5)->toIso8601String(),
            'answered' => 10, 'correct' => 7,
        ];
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return $override + [
            'import_id' => self::IMPORT_ID,
            'stats' => [(string) $this->characters[0]->id => ['attempts' => 4, 'successes' => 2]],
            'sessions' => [$this->sessionData()],
        ];
    }

    private function assertNothingWritten(): void
    {
        $this->assertSame(0, CharacterStat::count());
        $this->assertSame(0, ExerciseSession::count());
        $this->assertSame(0, DB::table('progress_imports')->count());
    }

    public function test_requires_authentication(): void
    {
        $this->postJson(route('progress.import'), $this->payload())->assertUnauthorized();
        $this->post(route('progress.import'), $this->payload())->assertRedirect(route('home'));

        $this->assertNothingWritten();
    }

    public function test_applies_valid_import_with_204(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('progress.import'), $this->payload())->assertNoContent();

        $stat = CharacterStat::where('user_id', $user->id)->sole();
        $this->assertSame(4, $stat->attempts);
        $this->assertSame(2, $stat->successes);
        $this->assertDatabaseHas('sessions_exercice', ['user_id' => $user->id, 'source' => 'import', 'answered' => 10, 'correct' => 7]);
    }

    public function test_accepts_javascript_iso_dates_and_server_dates(): void
    {
        $user = User::factory()->create();
        $js = now()->subMinutes(3)->utc()->format('Y-m-d\TH:i:s.v\Z');
        $payload = $this->payload([
            'stats' => [(string) $this->characters[0]->id => [
                'attempts' => 1, 'successes' => 1, 'last_answered_at' => $js, 'last_correct' => true,
            ]],
            'sessions' => [
                $this->sessionData(),
                $this->sessionData(['started_at' => now()->subMinutes(20)->setTimezone('Europe/Paris')->toIso8601String(), 'ended_at' => $js]),
            ],
        ]);

        $this->actingAs($user)->postJson(route('progress.import'), $payload)->assertNoContent();

        $this->assertSame(2, ExerciseSession::count());
    }

    /** Un caractère retiré du jeu ne bloque pas le reste de l'import (PLAN.md D40). */
    public function test_ignores_unknown_or_inactive_character_and_imports_the_rest(): void
    {
        $user = User::factory()->create();
        $inactive = $this->characters[1];
        $inactive->update(['active' => false]);
        $entry = ['attempts' => 1, 'successes' => 1];

        $payload = $this->payload(['stats' => [
            (string) $this->characters[0]->id => $entry, (string) $inactive->id => $entry, '99999' => $entry,
        ]]);
        $this->actingAs($user)->postJson(route('progress.import'), $payload)->assertNoContent();

        $this->assertSame([$this->characters[0]->id], CharacterStat::where('user_id', $user->id)->pluck('character_id')->all());
        $this->assertSame(1, ExerciseSession::count());
    }

    /** Plus rien d'importable : le serveur confirme quand même, sinon le navigateur renverrait tout à chaque visite. */
    public function test_import_with_only_unknown_characters_is_confirmed(): void
    {
        $user = User::factory()->create();

        $payload = $this->payload(['stats' => ['99999' => ['attempts' => 1, 'successes' => 1]], 'sessions' => []]);
        $this->actingAs($user)->postJson(route('progress.import'), $payload)->assertNoContent();

        $this->assertSame(0, CharacterStat::count());
    }

    public function test_rejects_malformed_character_keys(): void
    {
        $user = User::factory()->create();
        $this->unthrottled();
        $entry = ['attempts' => 1, 'successes' => 1];

        foreach (['0', '-1', '007', '1.5', 'abc', '1e2', ' 1'] as $key) {
            $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => [$key => $entry]]))
                ->assertUnprocessable();
        }
        // Une liste JSON à la place d'un objet.
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => [$entry]]))->assertUnprocessable();

        $this->assertNothingWritten();
    }

    public function test_checks_all_characters_with_a_single_query(): void
    {
        $user = User::factory()->create();
        $stats = [];
        foreach ($this->characters as $c) {
            $stats[(string) $c->id] = ['attempts' => 1, 'successes' => 1];
        }
        $queries = 0;
        DB::listen(function ($query) use (&$queries) {
            if (preg_match('/from\s+["`]?characters\b/i', $query->sql)) {
                $queries++;
            }
        });

        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => $stats]))->assertNoContent();

        $this->assertSame(1, $queries);
    }

    public function test_rejects_successes_above_attempts(): void
    {
        $user = User::factory()->create();
        $id = (string) $this->characters[0]->id;
        $this->unthrottled();

        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => [$id => ['attempts' => 2, 'successes' => 3]]]))
            ->assertUnprocessable();
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => [$id => ['attempts' => 100001, 'successes' => 1]]]))
            ->assertUnprocessable();
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => [$id => ['attempts' => -1, 'successes' => 0]]]))
            ->assertUnprocessable();
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => [$id => ['attempts' => '2', 'successes' => 'x']]]))
            ->assertUnprocessable();
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['sessions' => [$this->sessionData(['answered' => 5, 'correct' => 6])]]))
            ->assertUnprocessable();
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['sessions' => [$this->sessionData(['answered' => 1001, 'correct' => 1])]]))
            ->assertUnprocessable();

        $this->assertNothingWritten();
    }

    public function test_rejects_oversized_payload(): void
    {
        $user = User::factory()->create();
        $this->unthrottled();

        $stats = [];
        for ($i = 1; $i <= 1001; $i++) {
            $stats[(string) $i] = ['attempts' => 1, 'successes' => 1];
        }
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => $stats]))
            ->assertUnprocessable()->assertJsonValidationErrors('stats');

        $sessions = array_fill(0, 201, $this->sessionData());
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['sessions' => $sessions]))
            ->assertUnprocessable()->assertJsonValidationErrors('sessions');

        $this->assertNothingWritten();
    }

    public function test_rejects_body_above_256_kb_even_with_extra_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['junk' => str_repeat('x', 300 * 1024)]))
            ->assertStatus(413);

        $this->assertNothingWritten();
    }

    public function test_rejects_invalid_sessions(): void
    {
        $user = User::factory()->create();
        $this->unthrottled();

        $bad = [
            ['mode' => 'libre'],
            ['mode' => 'Saisie'],
            ['size' => 15],
            ['size' => 0],
            ['size' => '10; DROP'],
            ['started_at' => 'tomorrow', 'ended_at' => 'now'],
            ['started_at' => '2026-11-29'],
            ['answered' => -1, 'correct' => 0],
            ['answered' => 'dix'],
        ];
        foreach ($bad as $override) {
            $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['sessions' => [$this->sessionData($override)]]))
                ->assertUnprocessable();
        }
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['import_id' => 'pas-un-uuid']))->assertUnprocessable();
        $this->actingAs($user)->postJson(route('progress.import'), ['stats' => [], 'sessions' => []])->assertUnprocessable();

        $this->assertNothingWritten();
    }

    public function test_accepts_free_session_with_null_size(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['sessions' => [$this->sessionData(['size' => null, 'mode' => 'inverse'])]]))
            ->assertNoContent();

        $this->assertDatabaseHas('sessions_exercice', ['mode' => 'inverse', 'size' => null]);
    }

    public function test_rejects_future_dates_and_inverted_range(): void
    {
        $user = User::factory()->create();
        $this->unthrottled();
        $id = (string) $this->characters[0]->id;

        $future = $this->sessionData(['started_at' => now()->addHours(1)->toIso8601String(), 'ended_at' => now()->addHours(2)->toIso8601String()]);
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['sessions' => [$future]]))->assertUnprocessable();

        $inverted = $this->sessionData(['started_at' => now()->subMinutes(1)->toIso8601String(), 'ended_at' => now()->subMinutes(9)->toIso8601String()]);
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['sessions' => [$inverted]]))->assertUnprocessable();

        $futureStat = ['attempts' => 1, 'successes' => 1, 'last_answered_at' => now()->addHours(1)->toIso8601String(), 'last_correct' => true];
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['stats' => [$id => $futureStat]]))->assertUnprocessable();

        // Tolérance d'une minute pour l'horloge du navigateur.
        $slightly = $this->sessionData(['started_at' => now()->subMinutes(5)->toIso8601String(), 'ended_at' => now()->addSeconds(30)->toIso8601String()]);
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload(['sessions' => [$slightly]]))->assertNoContent();
    }

    public function test_rejects_empty_import(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('progress.import'), ['import_id' => self::IMPORT_ID, 'stats' => [], 'sessions' => []])
            ->assertUnprocessable();

        $this->assertNothingWritten();
    }

    public function test_ignores_unknown_fields(): void
    {
        $user = User::factory()->create();
        $id = (string) $this->characters[0]->id;
        $payload = $this->payload([
            'seen' => ['x'], 'v' => 1, 'user_id' => 999,
            'stats' => [$id => ['attempts' => 1, 'successes' => 1, 'id' => 5, 'user_id' => 999]],
            'sessions' => [$this->sessionData(['source' => 'live', 'user_id' => 999])],
        ]);

        $this->actingAs($user)->postJson(route('progress.import'), $payload)->assertNoContent();

        $this->assertSame(0, CharacterStat::where('user_id', 999)->count());
        $this->assertDatabaseHas('sessions_exercice', ['user_id' => $user->id, 'source' => 'import']);
        $this->assertDatabaseMissing('sessions_exercice', ['user_id' => 999]);
    }

    public function test_replay_returns_200_without_double_counting(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('progress.import'), $this->payload())->assertNoContent();
        $this->travel(61)->seconds(); // le limiteur autorise une requête par minute
        $this->actingAs($user)->postJson(route('progress.import'), $this->payload())->assertOk();

        $this->assertSame(4, CharacterStat::where('user_id', $user->id)->sole()->attempts);
        $this->assertSame(1, ExerciseSession::count());
    }

    public function test_two_users_can_use_the_same_import_id(): void
    {
        $this->unthrottled();
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->actingAs($alice)->postJson(route('progress.import'), $this->payload())->assertNoContent();
        $this->actingAs($bob)->postJson(route('progress.import'), $this->payload())->assertNoContent();

        $this->assertSame(4, CharacterStat::where('user_id', $bob->id)->sole()->attempts);
        $this->assertSame(2, DB::table('progress_imports')->count());
    }

    public function test_second_import_within_a_minute_is_throttled(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('progress.import'), $this->payload())->assertNoContent();
        $other = $this->payload(['import_id' => '7b0d1c9e-1f3a-4c55-8d2e-0a9f5e6b4c22']);
        $this->actingAs($user)->postJson(route('progress.import'), $other)->assertStatus(429);

        $this->assertSame(4, CharacterStat::where('user_id', $user->id)->sole()->attempts);
    }

    // --- Critère d'acceptation de M4 : un invité devient un utilisateur sans rien perdre. ---

    private function currentRun(): Run
    {
        $state = session('exercise');

        return Run::fromState($state, app(ExerciseCharacters::class)->load($state['config']['set_keys']));
    }

    /** Lit un attribut `data-*` d'un fragment HTML. */
    private function attribute(string $html, string $name): string
    {
        $this->assertSame(1, preg_match('/'.preg_quote($name, '/').'="([^"]*)"/', $html, $m), "Attribut $name introuvable.");

        return html_entity_decode($m[1]);
    }

    public function test_guest_becomes_user_without_losing_progress(): void
    {
        $this->unthrottled();

        // 1. L'invité joue une session de 10 réponses (3 fausses, 7 justes) ; on reconstitue ce que progress.js stockerait.
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => '10'])
            ->assertRedirect(route('exercise.show'));
        $stats = [];
        $expected = [];
        for ($i = 0; $i < 10; $i++) {
            $run = $this->currentRun();
            $question = $run->session()->current();
            $right = $i >= 3;
            $this->post(route('exercise.answer'), [
                'etape' => (string) $run->stepIndex(), 'rang' => (string) $run->answered(),
                'reponse' => $right ? $question->acceptedAnswers[0] : 'zzz',
            ])->assertRedirect(route('exercise.show'));

            $html = $this->get(route('exercise.show'))->assertOk()->getContent();
            $characterId = (int) $this->attribute($html, 'data-character-id');
            $correct = $this->attribute($html, 'data-correct') === '1';
            $this->assertSame($right, $correct);
            $stats[$characterId] ??= ['attempts' => 0, 'successes' => 0];
            $stats[$characterId]['attempts']++;
            $stats[$characterId]['successes'] += $correct ? 1 : 0;
            $stats[$characterId]['last_answered_at'] = now()->toIso8601String();
            $stats[$characterId]['last_correct'] = $correct;
            $expected[$characterId] = $stats[$characterId];
        }
        $recap = $this->get(route('exercise.recap'))->assertOk()->getContent();
        $sessions = [[
            'mode' => $this->attribute($recap, 'data-mode'),
            'size' => (int) $this->attribute($recap, 'data-size'),
            'started_at' => $this->attribute($recap, 'data-started-at'),
            'ended_at' => $this->attribute($recap, 'data-ended-at'),
            'answered' => (int) $this->attribute($recap, 'data-answered'),
            'correct' => (int) $this->attribute($recap, 'data-correct'),
        ]];
        $this->assertDatabaseCount('character_stats', 0); // l'invité n'écrit rien en base

        // 2. Connexion simulée avec Socialite (comme SocialLoginTest).
        $socialUser = (new SocialUser)->setRaw(['email_verified' => true])->map([
            'id' => 'g-42', 'name' => 'Kana', 'nickname' => 'Kana', 'email' => 'kana@example.test',
        ]);
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($socialUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        $this->get('/connexion/google/retour')->assertRedirect(route('home'));
        $user = User::where('email', 'kana@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);

        // 3. Import de la progression stockée par l'invité (corps envoyé par progress.js : sans `seen`).
        $this->postJson(route('progress.import'), ['import_id' => self::IMPORT_ID, 'stats' => $stats, 'sessions' => $sessions])
            ->assertNoContent();

        // 4. Compteurs et session en base.
        $this->assertSame(10, (int) $user->characterStats()->sum('attempts'));
        $this->assertSame(7, (int) $user->characterStats()->sum('successes'));
        foreach ($expected as $characterId => $values) {
            $this->assertDatabaseHas('character_stats', [
                'user_id' => $user->id, 'character_id' => $characterId,
                'attempts' => $values['attempts'], 'successes' => $values['successes'],
            ]);
        }
        $this->assertDatabaseCount('sessions_exercice', 1);
        $this->assertDatabaseHas('sessions_exercice', [
            'user_id' => $user->id, 'mode' => 'saisie', 'size' => 10, 'answered' => 10, 'correct' => 7, 'source' => 'import',
        ]);

        // 5. Rejouer le même envoi (ex. réponse perdue) ne compte rien de plus.
        $this->postJson(route('progress.import'), ['import_id' => self::IMPORT_ID, 'stats' => $stats, 'sessions' => $sessions])
            ->assertOk();
        $this->assertSame(10, (int) $user->characterStats()->sum('attempts'));
    }
}
