<?php

namespace Tests\Unit\Exercise;

use App\Exercise\AnswerChecker;
use App\Exercise\CharacterItem;
use App\Exercise\Mode;
use App\Exercise\Question;
use PHPUnit\Framework\TestCase;

class AnswerCheckerTest extends TestCase
{
    use ExerciseFixtures;

    private function saisie(CharacterItem $item): Question
    {
        $checker = new AnswerChecker;

        return new Question($item->id, Mode::Saisie, $item->character, [], $checker->acceptedAnswers($item));
    }

    public function test_kana_accepte_tous_les_romaji_de_la_liste(): void
    {
        $checker = new AnswerChecker;
        $question = $this->saisie($this->kana(8)[5]); // し : shi, si

        $this->assertTrue($checker->isCorrect($question, 'shi'));
        $this->assertTrue($checker->isCorrect($question, 'si'));
        $this->assertFalse($checker->isCorrect($question, 'ci'));
        $this->assertFalse($checker->isCorrect($question, ''));
    }

    public function test_insensible_a_la_casse_et_aux_espaces_de_bord(): void
    {
        $checker = new AnswerChecker;
        $question = $this->saisie($this->kana()[0]);

        $this->assertTrue($checker->isCorrect($question, '  A '));
        $this->assertTrue($checker->isCorrect($question, "\tA\n"));
        $this->assertFalse($checker->isCorrect($question, 'a b'));
    }

    public function test_insensible_aux_accents(): void
    {
        $checker = new AnswerChecker;
        $question = $this->saisie($this->kanji()[3]); // 火 : feu

        $this->assertTrue($checker->isCorrect($question, 'fEu'));
        $eau = $this->saisie($this->kanji()[4]);
        $this->assertTrue($checker->isCorrect($eau, 'éau'));
        $this->assertTrue($checker->isCorrect($eau, 'EAU'));
        // Réponse accentuée dans les données, saisie sans accent.
        $item = new CharacterItem(1, '年', ['on' => ['ネン'], 'kun' => ['とし']], ['année']);
        $this->assertTrue($checker->isCorrect($this->saisie($item), 'annee'));
    }

    public function test_kanji_accepte_lectures_on_et_kun_et_significations(): void
    {
        $checker = new AnswerChecker;
        $question = $this->saisie($this->kanji()[0]); // 日

        foreach (['ひ', 'にち', 'じつ', 'jour', 'Soleil'] as $ok) {
            $this->assertTrue($checker->isCorrect($question, $ok), $ok);
        }
        $this->assertFalse($checker->isCorrect($question, 'lune'));
    }

    public function test_katakana_converti_en_hiragana(): void
    {
        $checker = new AnswerChecker;
        $question = $this->saisie($this->kanji()[0]);

        $this->assertContains('にち', $question->acceptedAnswers);
        $this->assertTrue($checker->isCorrect($question, 'にち'));
        $this->assertTrue($checker->isCorrect($question, 'ニチ'));
    }

    public function test_tirets_et_points_retires_des_lectures(): void
    {
        $checker = new AnswerChecker;
        $question = $this->saisie($this->kanji()[1]); // 一 : ひと-, ひと.つ

        $this->assertTrue($checker->isCorrect($question, 'ひと'));
        $this->assertTrue($checker->isCorrect($question, 'ひとつ'));
        $this->assertFalse($checker->isCorrect($question, 'ひと.つ'));
        $this->assertSame(['いち', 'いつ', 'ひと', 'ひとつ', 'un'], $question->acceptedAnswers);
        // Lecture « -び » de 日 : acceptée sans le tiret.
        $this->assertTrue($checker->isCorrect($this->saisie($this->kanji()[0]), 'び'));
    }

    public function test_le_dakuten_n_est_pas_confondu_avec_un_accent(): void
    {
        $checker = new AnswerChecker;
        $question = $this->saisie($this->kanji()[0]);

        $this->assertTrue($checker->isCorrect($question, 'び'));
        $this->assertFalse($checker->isCorrect($question, 'ぴ'));
        $this->assertNotSame($checker->normalize('が'), $checker->normalize('か'));
    }

    public function test_en_mode_a_choix_la_comparaison_est_exacte(): void
    {
        $checker = new AnswerChecker;
        $question = new Question(1, Mode::Inverse, 'a', ['あ', 'ア', 'い', 'う'], ['あ'], 0);

        $this->assertTrue($checker->isCorrect($question, 'あ'));
        $this->assertFalse($checker->isCorrect($question, 'ア'));
    }
}
