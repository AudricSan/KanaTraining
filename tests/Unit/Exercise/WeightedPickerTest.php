<?php

namespace Tests\Unit\Exercise;

use App\Exercise\CharacterItem;
use App\Exercise\Mode;
use App\Exercise\QuestionPicker;
use App\Exercise\Run;
use App\Progress\Weighting;
use PHPUnit\Framework\TestCase;

class WeightedPickerTest extends TestCase
{
    use ExerciseFixtures;

    /** @return list<CharacterItem> 20 caractères : ids 1 à 20 */
    private function twenty(): array
    {
        $items = [];
        for ($i = 1; $i <= 20; $i++) {
            $items[] = new CharacterItem($i, 'c'.$i, ['romaji' => ['r'.$i]]);
        }

        return $items;
    }

    /** @return array<int, float> ids 1 à 5 faibles, 6 à 20 maîtrisés */
    private function weights(): array
    {
        $weights = [];
        for ($i = 1; $i <= 5; $i++) {
            $weights[$i] = Weighting::weight(10, 2, false); // 20 % sur 10 essais
        }
        for ($i = 6; $i <= 20; $i++) {
            $weights[$i] = Weighting::weight(20, 20, true); // 100 % sur 20 essais
        }

        return $weights;
    }

    /** @return array<int, int> fréquence de tirage par id sur $sessions sessions de 5 questions */
    private function frequencies(?array $weights, int $sessions = 2000): array
    {
        $freq = array_fill(1, 20, 0);
        for ($seed = 1; $seed <= $sessions; $seed++) {
            $picker = new QuestionPicker($this->twenty(), Mode::Saisie, $this->randomizer($seed), weights: $weights);
            for ($q = 0; $q < 5; $q++) {
                $freq[$picker->next()->characterId]++;
            }
        }

        return $freq;
    }

    public function test_weak_characters_come_out_at_least_twice_as_often(): void
    {
        $freq = $this->frequencies($this->weights());

        $weak = array_sum(array_slice($freq, 0, 5, true)) / 5;
        $strong = array_sum(array_slice($freq, 5, 15, true)) / 15;

        $this->assertGreaterThanOrEqual(2 * $strong, $weak, sprintf('faible %.1f, maîtrisé %.1f', $weak, $strong));
    }

    public function test_without_weights_frequencies_are_comparable(): void
    {
        $freq = $this->frequencies(null);

        $weak = array_sum(array_slice($freq, 0, 5, true)) / 5;
        $strong = array_sum(array_slice($freq, 5, 15, true)) / 15;

        $this->assertGreaterThan(0.85, $weak / $strong);
        $this->assertLessThan(1.15, $weak / $strong);
    }

    public function test_no_repeat_within_a_cycle_even_when_weighted(): void
    {
        $picker = new QuestionPicker($this->twenty(), Mode::Saisie, $this->randomizer(3), weights: $this->weights());

        $ids = [];
        for ($i = 0; $i < 20; $i++) {
            $ids[] = $picker->next()->characterId;
        }

        $this->assertCount(20, array_unique($ids));
    }

    public function test_unknown_id_uses_unseen_weight_and_is_still_drawn(): void
    {
        $picker = new QuestionPicker($this->twenty(), Mode::Saisie, $this->randomizer(5), weights: [1 => 1.0]);

        $ids = [];
        for ($i = 0; $i < 20; $i++) {
            $ids[] = $picker->next()->characterId;
        }

        $this->assertCount(20, array_unique($ids));
    }

    public function test_replay_with_frozen_weights_is_deterministic(): void
    {
        $config = ['set_keys' => ['x'], 'mode' => 'saisie', 'size' => 10, 'seed' => 99, 'weights' => $this->weights()];

        $a = Run::start($config, $this->twenty());
        $first = [];
        for ($i = 0; $i < 4; $i++) {
            $first[] = $a->session()->current()->characterId;
            $a->answer('x');
        }

        $b = Run::fromState($a->state(), $this->twenty());
        $this->assertSame($a->session()->current()->characterId, $b->session()->current()->characterId);
        $this->assertSame(
            $first,
            array_map(fn ($r) => $r->question->characterId, $b->session()->results())
        );
    }

    public function test_retry_keeps_the_weights(): void
    {
        $picker = new QuestionPicker($this->twenty(), Mode::Saisie, $this->randomizer(8), weights: $this->weights());

        $retry = $picker->restrictedTo([1, 2, 3]);
        $ids = [$retry->next()->characterId, $retry->next()->characterId, $retry->next()->characterId];
        sort($ids);

        $this->assertSame([1, 2, 3], $ids);
    }
}
