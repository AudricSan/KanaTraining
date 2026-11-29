<?php

namespace Tests\Unit\Exercise;

use App\Exercise\CharacterItem;
use App\Exercise\Mode;
use App\Exercise\NotEnoughChoicesException;
use App\Exercise\Question;
use App\Exercise\QuestionPicker;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QuestionPickerTest extends TestCase
{
    use ExerciseFixtures;

    /** @return list<Question> */
    private function draw(QuestionPicker $picker, int $n): array
    {
        return array_map(fn () => $picker->next(), range(1, $n));
    }

    public function test_mode_saisie(): void
    {
        $picker = new QuestionPicker($this->kana(), Mode::Saisie, $this->randomizer());
        $q = $picker->next();

        $this->assertSame(Mode::Saisie, $q->mode);
        $this->assertSame([], $q->choices);
        $this->assertNull($q->correctChoice);
        $this->assertContains($q->prompt, array_map(fn ($c) => $c->character, $this->kana()));
        $this->assertNotSame([], $q->acceptedAnswers);
    }

    public function test_mode_qcm_quatre_choix_dont_une_bonne(): void
    {
        $picker = new QuestionPicker($this->kana(), Mode::Qcm, $this->randomizer());

        foreach ($this->draw($picker, 12) as $q) {
            $item = $this->kana()[$q->characterId - 1];
            $this->assertSame($item->character, $q->prompt);
            $this->assertCount(4, $q->choices);
            $this->assertSame($item->readings['romaji'][0], $q->choices[$q->correctChoice]);
            $this->assertCount(4, array_unique($q->choices));
        }
    }

    public function test_mode_inverse_lecture_affichee_et_quatre_caracteres(): void
    {
        $picker = new QuestionPicker($this->kana(), Mode::Inverse, $this->randomizer());

        foreach ($this->draw($picker, 12) as $q) {
            $item = $this->kana()[$q->characterId - 1];
            $this->assertSame($item->readings['romaji'][0], $q->prompt);
            $this->assertCount(4, $q->choices);
            $this->assertSame($item->character, $q->choices[$q->correctChoice]);
            $this->assertCount(4, array_unique($q->choices));
        }
    }

    public function test_les_choix_sont_melanges(): void
    {
        $picker = new QuestionPicker($this->kana(8), Mode::Qcm, $this->randomizer());
        $positions = array_map(fn (Question $q) => $q->correctChoice, $this->draw($picker, 16));

        $this->assertGreaterThan(1, count(array_unique($positions)));
    }

    public function test_qcm_kanji_sans_doublon_meme_si_deux_kanji_partagent_une_lecture(): void
    {
        // 日 et 火 ont tous deux la lecture « ひ » : jamais ensemble dans les choix.
        $picker = new QuestionPicker($this->kanji(), Mode::Qcm, $this->randomizer());

        foreach ($this->draw($picker, 10) as $q) {
            $this->assertCount(4, array_unique($q->choices));
            if ($q->characterId === 101) {
                $this->assertNotContains('ひ', array_diff_key($q->choices, [$q->correctChoice => 1]));
            }
        }
    }

    public function test_tirage_sans_repetition_tant_que_le_set_n_est_pas_epuise(): void
    {
        $picker = new QuestionPicker($this->kana(8), Mode::Saisie, $this->randomizer());
        $ids = array_map(fn (Question $q) => $q->characterId, $this->draw($picker, 8));

        $this->assertCount(8, array_unique($ids));
    }

    public function test_nouveau_cycle_apres_epuisement(): void
    {
        $picker = new QuestionPicker($this->kana(5), Mode::Saisie, $this->randomizer());
        $ids = array_map(fn (Question $q) => $q->characterId, $this->draw($picker, 15));

        foreach (array_chunk($ids, 5) as $cycle) {
            $this->assertCount(5, array_unique($cycle));
        }
        // Pas deux fois de suite le même caractère, y compris à la jonction des cycles.
        for ($i = 1; $i < 15; $i++) {
            $this->assertNotSame($ids[$i - 1], $ids[$i]);
        }
    }

    public function test_determinisme_avec_seed_fixe(): void
    {
        $a = $this->draw(new QuestionPicker($this->kana(), Mode::Qcm, $this->randomizer(7)), 10);
        $b = $this->draw(new QuestionPicker($this->kana(), Mode::Qcm, $this->randomizer(7)), 10);
        $c = $this->draw(new QuestionPicker($this->kana(), Mode::Qcm, $this->randomizer(8)), 10);

        $this->assertEquals($a, $b);
        $this->assertNotEquals($a, $c);
    }

    public function test_seuls_les_caracteres_actifs_sont_tires(): void
    {
        $items = $this->kana();
        $items[] = new CharacterItem(99, 'ゐ', ['romaji' => ['wi']], [], false);
        $picker = new QuestionPicker($items, Mode::Qcm, $this->randomizer());

        foreach ($this->draw($picker, 30) as $q) {
            $this->assertNotSame(99, $q->characterId);
            $this->assertNotContains('wi', $q->choices);
        }
    }

    public function test_qcm_avec_moins_de_quatre_caracteres_actifs_leve_une_exception(): void
    {
        $this->expectException(NotEnoughChoicesException::class);

        new QuestionPicker($this->kana(3), Mode::Qcm, $this->randomizer());
    }

    public function test_inverse_avec_moins_de_quatre_caracteres_actifs_leve_une_exception(): void
    {
        $items = array_merge($this->kana(3), [new CharacterItem(9, 'ゐ', ['romaji' => ['wi']], [], false)]);

        $this->expectException(NotEnoughChoicesException::class);

        new QuestionPicker($items, Mode::Inverse, $this->randomizer());
    }

    public function test_saisie_fonctionne_avec_moins_de_quatre_caracteres(): void
    {
        $picker = new QuestionPicker($this->kana(2), Mode::Saisie, $this->randomizer());

        $this->assertCount(2, array_unique(array_map(fn (Question $q) => $q->characterId, $this->draw($picker, 2))));
    }

    public function test_aucun_caractere_actif_leve_une_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new QuestionPicker([new CharacterItem(1, 'あ', ['romaji' => ['a']], [], false)], Mode::Saisie, $this->randomizer());
    }

    public function test_choix_impossible_a_composer_leve_une_exception(): void
    {
        // Quatre caractères mais lectures identiques : pas de 4 choix distincts.
        $items = [];
        foreach (['あ', 'い', 'う', 'え'] as $i => $c) {
            $items[] = new CharacterItem($i, $c, ['romaji' => ['a']]);
        }
        $picker = new QuestionPicker($items, Mode::Qcm, $this->randomizer());

        $this->expectException(NotEnoughChoicesException::class);

        $picker->next();
    }
}
