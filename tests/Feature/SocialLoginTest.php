<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le client de test annonce « en-us » : on le neutralise pour tester l'interface française par défaut.
        $this->withHeader('Accept-Language', '');
    }

    /** @param array<string, mixed> $raw */
    private function fakeProvider(string $provider, string $id, ?string $email, array $raw = [], string $name = 'Kana'): void
    {
        $socialUser = (new SocialUser)->setRaw($raw)->map([
            'id' => $id,
            'name' => $name,
            'nickname' => $name,
            'email' => $email,
        ]);

        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($socialUser);
        Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);
    }

    public function test_first_login_creates_user_and_social_account(): void
    {
        $this->fakeProvider('google', 'g-1', 'kana@example.test', ['email_verified' => true]);

        $this->get('/connexion/google/retour')->assertRedirect(route('home'));

        $user = User::firstOrFail();
        $this->assertSame('kana@example.test', $user->email);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-1']);
    }

    public function test_shared_callback_uses_provider_stored_in_session(): void
    {
        $this->fakeProvider('discord', 'd-1', 'kana@example.test', ['verified' => true]);

        $this->withSession(['oauth_provider' => 'discord'])
            ->get('/callback')->assertRedirect(route('home'));

        $this->assertDatabaseHas('social_accounts', ['provider' => 'discord', 'provider_id' => 'd-1']);
    }

    public function test_shared_callback_without_session_provider_is_refused(): void
    {
        $this->get('/callback')->assertRedirect(route('home'))->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_second_login_reuses_same_user(): void
    {
        $this->fakeProvider('google', 'g-1', 'kana@example.test', ['email_verified' => true]);
        $this->get('/connexion/google/retour');
        auth()->logout();

        $this->get('/connexion/google/retour');

        $this->assertSame(1, User::count());
        $this->assertSame(1, SocialAccount::count());
        $this->assertAuthenticated();
    }

    public function test_verified_email_links_existing_user(): void
    {
        $existing = User::factory()->create(['email' => 'kana@example.test']);
        $this->fakeProvider('google', 'g-2', 'kana@example.test', ['email_verified' => true]);

        $this->get('/connexion/google/retour');

        $this->assertSame(1, User::count());
        $this->assertAuthenticatedAs($existing);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $existing->id, 'provider_id' => 'g-2']);
    }

    public function test_unverified_email_never_links_existing_user(): void
    {
        $existing = User::factory()->create(['email' => 'kana@example.test', 'name' => 'Original']);
        $this->fakeProvider('discord', 'd-1', 'kana@example.test', ['verified' => false]);

        $this->get('/connexion/discord/retour');

        $this->assertSame(2, User::count());
        $new = User::where('id', '!=', $existing->id)->firstOrFail();
        $this->assertNull($new->email);
        $this->assertAuthenticatedAs($new);
        $this->assertSame('kana@example.test', $existing->fresh()->email);
        $this->assertSame('Original', $existing->fresh()->name);
        $this->assertSame(0, $existing->socialAccounts()->count());
    }

    public function test_twitch_without_email_creates_account(): void
    {
        $this->fakeProvider('twitch', 't-1', null, [], 'Streamer');

        $this->get('/connexion/twitch/retour')->assertRedirect(route('home'));

        $user = User::firstOrFail();
        $this->assertNull($user->email);
        $this->assertSame('Streamer', $user->name);
        $this->assertAuthenticatedAs($user);
    }

    public function test_unknown_provider_returns_404(): void
    {
        $this->get('/connexion/facebook')->assertNotFound();
        $this->get('/connexion/facebook/retour')->assertNotFound();
    }

    public function test_login_regenerates_session_id(): void
    {
        $this->startSession();
        $before = session()->getId();
        $this->fakeProvider('google', 'g-3', 'a@example.test', ['email_verified' => true]);

        $this->get('/connexion/google/retour');

        $this->assertNotSame($before, session()->getId());
    }

    public function test_logout_requires_post_and_logs_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/deconnexion')->assertStatus(405);
        $this->assertAuthenticated();

        $this->actingAs($user)->post('/deconnexion')->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_declined_login_redirects_home_with_error(): void
    {
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->get('/connexion/google/retour')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error', 'Connexion annulée ou refusée.');
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    /** @return array<string, array{TransferException}> */
    public static function providerFailures(): array
    {
        $request = new Request('POST', 'https://fournisseur.test/token');

        return [
            'injoignable' => [new ConnectException('Délai dépassé', $request)],
            'erreur 500' => [new ServerException('Panne', $request, new Response(503))],
        ];
    }

    #[DataProvider('providerFailures')]
    public function test_provider_outage_redirects_home_with_error(TransferException $failure): void
    {
        Exceptions::fake();
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andThrow($failure);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->get('/connexion/google/retour')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error', 'Le service de connexion ne répond pas. Réessaie dans quelques minutes.');

        Exceptions::assertReported($failure::class);
        $this->assertGuest();
    }
}
