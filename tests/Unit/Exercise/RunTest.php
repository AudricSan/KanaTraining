<?php

namespace Tests\Unit\Exercise;

use App\Exercise\Mode;
use App\Exercise\Run;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RunTest extends TestCase
{
    use ExerciseFixtures;

    /** @return array{set_keys: list<string>, mode: string, size: int|null, seed: int} */
    private function config(string $mode = 'saisie', ?int $size = 10, int $seed = 7): array
    {
        return ['set_keys' => ['x'], 'mode' => $mode, 'size' => $size, 'seed' => $seed];
    }

    /** Joue `$count` réponses (bonnes puis une fausse sur trois) et renvoie l'état. */
    private function play(Run $run, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $q = $run->session()->current();
            $run->answer($i % 3 === 2 ? 'zzz' : ($q->mode === Mode::Saisie ? $q->acceptedAnswers[0] : $q->choices[$q->correctChoice]));
        }
    }

    public function test_meme_graine_et_memes_reponses_donnent_le_meme_etat(): void
    {
        foreach (['saisie', 'qcm', 'inverse'] as $mode) {
            $run = Run::start($this->config($mode), $this->kana(8));
            $this->play($run, 6);
            $run->finish();
            $this->assertTrue($run->retryOnErrors());
            $this->play($run, 1);

            $replayed = Run::fromState($run->state(), $this->kana(8));

            $this->assertSame($run->state(), $replayed->state());
            $this->assertSame(1, $replayed->stepIndex());
            $this->assertEquals($run->session()->current(), $replayed->session()->current());
            $this->assertEquals($run->session()->results(), $replayed->session()->results());
        }
    }

    public function test_graines_differentes_donnent_des_tirages_differents(): void
    {
        $prompts = [];
        for ($seed = 1; $seed <= 10; $seed++) {
            $prompts[] = Run::start($this->config(seed: $seed), $this->kana(8))->session()->current()->prompt;
        }
        $this->assertGreaterThan(1, count(array_unique($prompts)));
    }

    public function test_la_relance_ne_reprend_que_les_caracteres_rates(): void
    {
        $run = Run::start($this->config(size: 10), $this->kana(8));
        $this->play($run, 10); // 3 erreurs (rangs 2, 5, 8)
        $ids = array_unique(array_map(fn ($r) => $r->question->characterId, $run->session()->recap()));

        $this->assertTrue($run->retryOnErrors());
        $this->assertSame(count($ids), $run->session()->size());
        $this->assertSame(0, $run->answered());
        $this->assertFalse($run->retryOnErrors()); // étape de relance non terminée
    }

    public function test_etat_incoherent_leve_une_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Run::fromState(['config' => $this->config(), 'steps' => [['answers' => array_fill(0, 11, 'a'), 'finished' => false]]], $this->kana(8));
    }

    public function test_etat_invalide_leve_une_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Run::fromState(['config' => ['mode' => 'nimporte'], 'steps' => []], $this->kana(8));
    }
}
