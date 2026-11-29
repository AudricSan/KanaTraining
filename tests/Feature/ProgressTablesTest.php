<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\CharacterStat;
use App\Models\ExerciseSession;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgressTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_have_stats_sessions_and_social_account(): void
    {
        // Compte créé par un fournisseur sans e-mail (Twitch) : ni e-mail ni mot de passe.
        $user = User::create(['name' => 'Apprenant']);
        $this->assertNull($user->fresh()->email);
        $this->assertNull($user->fresh()->password);

        $set = CharacterSet::create([
            'key' => 'test', 'label' => 'Test', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1,
        ]);
        $character = Character::create([
            'character_set_id' => $set->id, 'character' => 'あ', 'readings' => ['romaji' => ['a']], 'position' => 1,
        ]);

        $social = SocialAccount::create(['user_id' => $user->id, 'provider' => 'twitch', 'provider_id' => '42']);
        $stat = CharacterStat::create([
            'user_id' => $user->id, 'character_id' => $character->id,
            'attempts' => 3, 'successes' => 2, 'last_answered_at' => now(), 'last_correct' => true,
        ]);
        $session = ExerciseSession::create([
            'user_id' => $user->id, 'mode' => 'saisie', 'size' => null,
            'started_at' => now()->subMinute(), 'ended_at' => now(),
            'answered' => 3, 'correct' => 2, 'source' => 'live',
        ]);

        $this->assertTrue($user->socialAccounts->first()->is($social));
        $this->assertTrue($user->characterStats->first()->is($stat));
        $this->assertTrue($user->exerciseSessions->first()->is($session));
        $this->assertTrue($stat->user->is($user));
        $this->assertTrue($stat->character->is($character));
        $this->assertTrue($stat->last_correct);
        $this->assertSame('sessions_exercice', $session->getTable());

        $this->expectException(QueryException::class);
        CharacterStat::create([
            'user_id' => $user->id, 'character_id' => $character->id, 'attempts' => 1, 'successes' => 0,
        ]);
    }

    public function test_social_account_is_unique_per_provider_identifier(): void
    {
        $a = User::create(['name' => 'A']);
        $b = User::create(['name' => 'B']);
        SocialAccount::create(['user_id' => $a->id, 'provider' => 'google', 'provider_id' => '1']);

        $this->expectException(QueryException::class);
        SocialAccount::create(['user_id' => $b->id, 'provider' => 'google', 'provider_id' => '1']);
    }

    public function test_email_stays_unique_when_present(): void
    {
        User::create(['name' => 'A', 'email' => 'a@example.test']);
        // Plusieurs e-mails nuls restent permis.
        User::create(['name' => 'B']);
        User::create(['name' => 'C']);

        $this->expectException(QueryException::class);
        User::create(['name' => 'D', 'email' => 'a@example.test']);
    }
}
