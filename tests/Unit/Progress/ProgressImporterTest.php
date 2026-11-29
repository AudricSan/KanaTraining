<?php

namespace Tests\Unit\Progress;

use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\CharacterStat;
use App\Models\ExerciseSession;
use App\Models\User;
use App\Progress\ProgressImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

class ProgressImporterTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '3f1c2a52-7a8e-4d51-9b0e-2b6f1f0a9c11';

    private function makeCharacter(): Character
    {
        $set = CharacterSet::create(['key' => 'hira', 'label' => 'Hiragana', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1]);

        return Character::create([
            'character_set_id' => $set->id, 'character' => 'あ', 'readings' => ['romaji' => ['a']],
            'meanings' => [], 'active' => true, 'position' => 1,
        ]);
    }

    /** @return array<string, mixed> */
    private function sessionData(array $override = []): array
    {
        return $override + [
            'mode' => 'saisie', 'size' => 10, 'started_at' => '2026-11-29T10:00:00+00:00',
            'ended_at' => '2026-11-29T10:05:00+00:00', 'answered' => 10, 'correct' => 7,
        ];
    }

    /** @param array<int, array<string, mixed>> $sessions */
    private function assertImportFails(User $user, array $stats, array $sessions): void
    {
        try {
            (new ProgressImporter)->import($user, self::ID, $stats, $sessions);
            $this->fail('Cet import doit échouer.');
        } catch (AssertionFailedError $e) {
            throw $e;
        } catch (\Throwable) {
            // Échec attendu.
        }
    }

    public function test_import_adds_to_existing_counters(): void
    {
        $user = User::factory()->create();
        $character = $this->makeCharacter();
        CharacterStat::create(['user_id' => $user->id, 'character_id' => $character->id, 'attempts' => 5, 'successes' => 3]);

        $applied = (new ProgressImporter)->import($user, self::ID, [$character->id => ['attempts' => 4, 'successes' => 2]], []);

        $this->assertTrue($applied);
        $stat = CharacterStat::where('user_id', $user->id)->sole();
        $this->assertSame(9, $stat->attempts);
        $this->assertSame(5, $stat->successes);
    }

    public function test_same_import_id_applies_once(): void
    {
        $user = User::factory()->create();
        $character = $this->makeCharacter();
        $importer = new ProgressImporter;
        $stats = [$character->id => ['attempts' => 4, 'successes' => 2]];

        $this->assertTrue($importer->import($user, self::ID, $stats, [$this->sessionData()]));
        $this->assertFalse($importer->import($user, self::ID, $stats, [$this->sessionData()]));

        $this->assertSame(4, CharacterStat::where('user_id', $user->id)->sole()->attempts);
        $this->assertSame(1, ExerciseSession::count());
        $this->assertSame(1, DB::table('progress_imports')->count());
    }

    public function test_same_import_id_is_allowed_for_two_users(): void
    {
        $character = $this->makeCharacter();
        $importer = new ProgressImporter;
        $stats = [$character->id => ['attempts' => 1, 'successes' => 1]];

        $this->assertTrue($importer->import(User::factory()->create(), self::ID, $stats, []));
        $this->assertTrue($importer->import(User::factory()->create(), self::ID, $stats, []));

        $this->assertSame(2, CharacterStat::count());
    }

    public function test_failure_rolls_back_everything(): void
    {
        $user = User::factory()->create();
        $character = $this->makeCharacter();

        $this->assertImportFails(
            $user,
            [$character->id => ['attempts' => 4, 'successes' => 2]],
            [$this->sessionData(), $this->sessionData(['started_at' => null])],
        );

        $this->assertSame(0, CharacterStat::count());
        $this->assertSame(0, ExerciseSession::count());
        $this->assertSame(0, DB::table('progress_imports')->count());
    }

    public function test_unknown_mode_fails_and_rolls_back(): void
    {
        $user = User::factory()->create();
        $character = $this->makeCharacter();

        $this->assertImportFails(
            $user,
            [$character->id => ['attempts' => 1, 'successes' => 1]],
            [$this->sessionData(['mode' => 'bogus'])],
        );

        $this->assertSame(0, CharacterStat::count());
        $this->assertSame(0, ExerciseSession::count());
        $this->assertSame(0, DB::table('progress_imports')->count());
    }

    public function test_sessions_are_stored_with_import_source(): void
    {
        $user = User::factory()->create();

        (new ProgressImporter)->import($user, self::ID, [], [$this->sessionData(), $this->sessionData(['size' => null, 'mode' => 'qcm'])]);

        $this->assertSame(2, ExerciseSession::where('user_id', $user->id)->where('source', 'import')->count());
        $this->assertDatabaseHas('sessions_exercice', ['mode' => 'qcm', 'size' => null, 'answered' => 10, 'correct' => 7]);
    }

    public function test_older_import_never_overwrites_a_newer_last_answer(): void
    {
        $user = User::factory()->create();
        $character = $this->makeCharacter();
        CharacterStat::create([
            'user_id' => $user->id, 'character_id' => $character->id, 'attempts' => 5, 'successes' => 3,
            'last_answered_at' => '2026-11-29 12:00:00', 'last_correct' => true,
        ]);

        (new ProgressImporter)->import($user, self::ID, [$character->id => [
            'attempts' => 1, 'successes' => 0, 'last_answered_at' => '2026-11-29T11:00:00Z', 'last_correct' => false,
        ]], []);

        $stat = CharacterStat::where('user_id', $user->id)->sole();
        $this->assertSame(6, $stat->attempts);
        $this->assertTrue($stat->last_correct);
        $this->assertSame('2026-11-29 12:00:00', $stat->last_answered_at->format('Y-m-d H:i:s'));
    }

    public function test_newer_import_updates_last_answer(): void
    {
        $user = User::factory()->create();
        $character = $this->makeCharacter();
        CharacterStat::create([
            'user_id' => $user->id, 'character_id' => $character->id, 'attempts' => 5, 'successes' => 3,
            'last_answered_at' => '2026-11-29 12:00:00', 'last_correct' => true,
        ]);

        (new ProgressImporter)->import($user, self::ID, [$character->id => [
            'attempts' => 1, 'successes' => 0, 'last_answered_at' => '2026-11-29T13:30:00+00:00', 'last_correct' => false,
        ]], []);

        $stat = CharacterStat::where('user_id', $user->id)->sole();
        $this->assertFalse($stat->last_correct);
        $this->assertSame('2026-11-29 13:30:00', $stat->last_answered_at->format('Y-m-d H:i:s'));
    }

    public function test_new_character_takes_import_dates(): void
    {
        $user = User::factory()->create();
        $character = $this->makeCharacter();

        (new ProgressImporter)->import($user, self::ID, [$character->id => [
            'attempts' => 2, 'successes' => 1, 'last_answered_at' => '2026-11-29T10:00:00+00:00', 'last_correct' => true,
        ]], []);

        $stat = CharacterStat::where('user_id', $user->id)->sole();
        $this->assertSame('2026-11-29 10:00:00', $stat->last_answered_at->format('Y-m-d H:i:s'));
        $this->assertTrue($stat->last_correct);
    }
}
