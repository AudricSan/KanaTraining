<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\CharacterStat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatsTest extends TestCase
{
    use RefreshDatabase;

    private const KANA = ['あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o'];

    /** @var array<string, Character> */
    private array $chars = [];

    protected function setUp(): void
    {
        parent::setUp();

        $set = CharacterSet::create(['key' => 'hira', 'label' => 'Jeu hira', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1]);
        $i = 0;
        foreach (self::KANA as $char => $romaji) {
            $this->chars[$char] = Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => ['romaji' => [$romaji]],
                'meanings' => [], 'active' => true, 'position' => ++$i,
            ]);
        }
    }

    private function stat(User $user, string $char, int $attempts, int $successes, bool $last = true): void
    {
        CharacterStat::create([
            'user_id' => $user->id, 'character_id' => $this->chars[$char]->id, 'attempts' => $attempts,
            'successes' => $successes, 'last_answered_at' => now(), 'last_correct' => $last,
        ]);
    }

    public function test_guest_is_redirected_home_with_a_message(): void
    {
        $this->get(route('stats'))->assertRedirect(route('home'))->assertSessionHas('error');
    }

    public function test_empty_stats_page_invites_to_play(): void
    {
        $this->actingAs(User::factory()->create())->get(route('stats'))
            ->assertOk()->assertSee('Aucune réponse enregistrée');
    }

    public function test_stats_page_lists_weakest_first_and_counts_unseen(): void
    {
        $user = User::factory()->create();
        $this->stat($user, 'あ', 10, 10);
        $this->stat($user, 'い', 10, 2, false);
        $other = User::factory()->create();
        $this->stat($other, 'う', 4, 4);

        $response = $this->actingAs($user)->get(route('stats'))->assertOk();

        $response->assertSeeInOrder(['い', '2/10', '20 %', 'あ', '10/10', '100 %']);
        $response->assertSee('3 caractère(s) pas encore vu(s)'); // う, え, お (la stat d'un autre compte est ignorée)
        $response->assertSee('2 caractère(s) travaillé(s)');
        $response->assertSee('60 % de réussite');
    }

    public function test_connected_start_freezes_weights_for_known_characters_only(): void
    {
        $user = User::factory()->create();
        $this->stat($user, 'い', 10, 2, false);

        $this->actingAs($user)->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => '10'])
            ->assertRedirect(route('exercise.show'));

        $weights = session('exercise.config.weights');
        $this->assertSame([$this->chars['い']->id], array_keys($weights));
        $this->assertGreaterThan(4.0, $weights[$this->chars['い']->id]);
    }

    public function test_guest_start_has_no_weights(): void
    {
        $this->post(route('exercise.start'), ['set_keys' => ['hira'], 'mode' => 'saisie', 'size' => '10'])
            ->assertRedirect(route('exercise.show'));

        $this->assertNull(session('exercise.config.weights'));
    }
}
