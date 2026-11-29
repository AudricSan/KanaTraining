<?php

namespace Tests\Feature;

use App\Exercise\AnswerChecker;
use App\Exercise\CharacterItem;
use App\Exercise\Mode;
use App\Exercise\Question;
use App\Models\Character;
use App\Models\CharacterSet;
use App\Services\ExerciseCharacters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Significations de kanji par langue : langue courante, repli, saisie (PLAN.md D24). */
class KanjiMeaningsLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.fallback_locale' => 'fr']);
        $set = CharacterSet::create(['key' => 'k', 'label' => 'K', 'kind' => 'kanji', 'jlpt_level' => 5, 'position' => 1]);
        $rows = [
            '日' => ['on' => ['ニチ'], 'kun' => ['ひ']],
            '月' => ['on' => ['ゲツ'], 'kun' => ['つき']],
        ];
        $meanings = [
            '日' => ['fr' => ['jour', 'soleil'], 'en' => ['day', 'sun']],
            '月' => ['fr' => ['lune']], // pas de traduction anglaise
        ];
        $i = 0;
        foreach ($rows as $char => $readings) {
            Character::create([
                'character_set_id' => $set->id, 'character' => $char, 'readings' => $readings,
                'meanings' => $meanings[$char], 'active' => true, 'position' => ++$i,
            ]);
        }
    }

    /** @return array<string, CharacterItem> */
    private function items(string $locale): array
    {
        app()->setLocale($locale);
        $out = [];
        foreach (app(ExerciseCharacters::class)->load(['k']) as $item) {
            $out[$item->character] = $item;
        }

        return $out;
    }

    private function saisie(CharacterItem $item): Question
    {
        return new Question($item->id, Mode::Saisie, $item->character, [], (new AnswerChecker)->acceptedAnswers($item));
    }

    public function test_le_chargement_ne_garde_que_la_langue_courante(): void
    {
        $this->assertSame(['jour', 'soleil'], $this->items('fr')['日']->meanings);
        $this->assertSame(['day', 'sun'], $this->items('en')['日']->meanings);
    }

    public function test_langue_sans_traduction_retombe_sur_la_langue_de_repli(): void
    {
        $this->assertSame(['lune'], $this->items('en')['月']->meanings);
    }

    public function test_langue_inconnue_retombe_sur_la_langue_de_repli(): void
    {
        $this->assertSame(['jour', 'soleil'], $this->items('de')['日']->meanings);
    }

    public function test_saisie_acceptee_uniquement_dans_la_langue_courante(): void
    {
        $checker = new AnswerChecker;

        $fr = $this->saisie($this->items('fr')['日']);
        $this->assertTrue($checker->isCorrect($fr, 'jour'));
        $this->assertFalse($checker->isCorrect($fr, 'day'));

        $en = $this->saisie($this->items('en')['日']);
        $this->assertTrue($checker->isCorrect($en, 'day'));
        $this->assertFalse($checker->isCorrect($en, 'jour'));
    }
}
