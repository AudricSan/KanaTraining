<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\CharacterStat;
use App\Models\User;
use App\Support\Format;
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

        // Le client de test annonce « en-us » : on le neutralise pour tester l'interface française par défaut.
        $this->withHeader('Accept-Language', '');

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
        $response = $this->actingAs(User::factory()->create())->get(route('stats'))
            ->assertOk()->assertSee('Aucune réponse enregistrée')
            ->assertSee('class="empty"', false)->assertSee(route('home'), false)
            ->assertDontSee('table-wrap', false);

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_stats_page_lists_weakest_first_and_counts_unseen(): void
    {
        $user = User::factory()->create();
        $this->stat($user, 'あ', 10, 10);
        $this->stat($user, 'い', 10, 2, false);
        $other = User::factory()->create();
        $this->stat($other, 'う', 4, 4);

        $response = $this->actingAs($user)->get(route('stats'))->assertOk();

        $response->assertSeeInOrder(['い', '10', '2', Format::percent(20), 'あ', '10', '10', Format::percent(100)]);
        $response->assertSeeText('3 jamais vus'); // う, e, お (la stat d'un autre compte est ignorée)
        $response->assertSeeTextInOrder(['2', 'caractères travaillés', '20', 'essais', Format::percent(60), 'de réussite']);
        $response->assertSeeText(Format::date(now())); // pas de format « d/m/Y » en dur
        $response->assertDontSee(now()->format('d/m/Y'));
    }

    public function test_stats_markup_is_accessible_and_has_one_heading(): void
    {
        $user = User::factory()->create();
        $this->stat($user, 'あ', 10, 10);

        $response = $this->actingAs($user)->get(route('stats'))->assertOk()
            ->assertSee('page--mid', false)
            ->assertSee('class="table-wrap" tabindex="0" role="region" aria-label="Statistiques : Hiragana · Jeu hira"', false)
            ->assertSee('<caption class="sr-only">Statistiques par caractère : Hiragana · Jeu hira</caption>', false)
            ->assertSee('<th scope="col">Caractère</th>', false)
            ->assertSee('<html lang="fr">', false)
            ->assertDontSee('style=', false);

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_stats_page_is_formatted_and_translated_in_english(): void
    {
        $user = User::factory()->create();
        $this->stat($user, 'い', 1500, 750, false);

        $response = $this->actingAs($user)->withUnencryptedCookie('locale', 'en')->get(route('stats'))->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('Statistics')->assertSeeText('Attempts')->assertSeeText('Successes')
            ->assertSeeTextInOrder(['1', 'character practised', '1,500', 'attempts', '50%', 'success rate'])
            ->assertSeeText('4 never seen')
            ->assertSeeText(now()->locale('en')->isoFormat('LL'))
            ->assertSee('aria-label="Statistics: Hiragana · Jeu hira"', false)
            ->assertDontSee('Réussites')->assertDontSee('essai');

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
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
