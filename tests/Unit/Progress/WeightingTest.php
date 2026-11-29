<?php

namespace Tests\Unit\Progress;

use App\Progress\Weighting;
use PHPUnit\Framework\TestCase;

class WeightingTest extends TestCase
{
    public function test_zero_attempts_equals_unseen_weight(): void
    {
        $this->assertEqualsWithDelta(Weighting::UNSEEN, Weighting::weight(0, 0), 1e-9);
    }

    public function test_weight_decreases_with_successes_and_stays_in_range(): void
    {
        $weak = Weighting::weight(10, 1);
        $mid = Weighting::weight(10, 6);
        $strong = Weighting::weight(30, 30);

        $this->assertGreaterThan($mid, $weak);
        $this->assertGreaterThan($strong, $mid);
        $this->assertGreaterThanOrEqual(1.0, $strong);
        $this->assertLessThanOrEqual(5.0, $weak);
    }

    public function test_wrong_last_answer_adds_one(): void
    {
        $this->assertEqualsWithDelta(Weighting::weight(10, 5) + 1, Weighting::weight(10, 5, false), 1e-9);
        $this->assertEqualsWithDelta(Weighting::weight(10, 5), Weighting::weight(10, 5, true), 1e-9);
    }

    public function test_inconsistent_counts_are_clamped(): void
    {
        $this->assertEqualsWithDelta(Weighting::weight(5, 5), Weighting::weight(5, 99), 1e-9);
        $this->assertEqualsWithDelta(Weighting::UNSEEN, Weighting::weight(-3, -1), 1e-9);
    }

    public function test_for_stats_maps_by_character_id(): void
    {
        $weights = Weighting::forStats([
            ['character_id' => 7, 'attempts' => 10, 'successes' => 10, 'last_correct' => true],
            ['character_id' => 9, 'attempts' => 10, 'successes' => 0, 'last_correct' => false],
        ]);

        $this->assertSame([7, 9], array_keys($weights));
        $this->assertGreaterThan($weights[7], $weights[9]);
    }
}
