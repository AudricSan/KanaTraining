<?php

namespace Tests\Unit\Progress;

use App\Exercise\Mode;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Models\CharacterStat;
use App\Models\User;
use App\Progress\ProgressRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProgressRecorderTest extends TestCase
{
    use RefreshDatabase;

    private function makeCharacter(): Character
    {
        $set = CharacterSet::create(['key' => 'hira', 'label' => 'Hiragana', 'kind' => 'kana', 'script' => 'hiragana', 'position' => 1]);

        return Character::create([
            'character_set_id' => $set->id, 'character' => 'あ', 'readings' => ['romaji' => ['a']],
            'meanings' => [], 'active' => true, 'position' => 1,
        ]);
    }

    public function test_record_answer_creates_then_increments(): void
    {
        $user = User::factory()->create();
        $character = $this->makeCharacter();
        $recorder = new ProgressRecorder;

        $recorder->recordAnswer($user, $character->id, true);
        $stat = CharacterStat::where('user_id', $user->id)->sole();
        $this->assertSame(1, $stat->attempts);
        $this->assertSame(1, $stat->successes);
        $this->assertTrue($stat->last_correct);
        $this->assertNotNull($stat->last_answered_at);

        $recorder->recordAnswer($user, $character->id, false);
        $stat = CharacterStat::where('user_id', $user->id)->sole();
        $this->assertSame(2, $stat->attempts);
        $this->assertSame(1, $stat->successes);
        $this->assertFalse($stat->last_correct);

        $recorder->recordAnswer($user, $character->id, true);
        $stat = CharacterStat::where('user_id', $user->id)->sole();
        $this->assertSame(3, $stat->attempts);
        $this->assertSame(2, $stat->successes);
        $this->assertTrue($stat->last_correct);
    }

    public function test_record_session_stores_counts(): void
    {
        $user = User::factory()->create();
        $start = Carbon::parse('2026-11-29 10:00:00');
        $end = Carbon::parse('2026-11-29 10:05:00');

        $session = (new ProgressRecorder)->recordSession($user, Mode::Qcm, 10, $start, $end, 10, 7);

        $this->assertDatabaseHas('sessions_exercice', [
            'id' => $session->id, 'user_id' => $user->id, 'mode' => 'qcm', 'size' => 10,
            'answered' => 10, 'correct' => 7, 'source' => 'live',
        ]);
        $this->assertTrue($session->fresh()->started_at->equalTo($start));
        $this->assertTrue($session->fresh()->ended_at->equalTo($end));

        $free = (new ProgressRecorder)->recordSession($user, Mode::Saisie, null, $start, $end, 4, 4);
        $this->assertNull($free->fresh()->size);
    }
}
