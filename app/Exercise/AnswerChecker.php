<?php

namespace App\Exercise;

use Normalizer;

/**
 * Détermine les réponses acceptées pour un caractère et vérifie une réponse.
 * Comparaison insensible à la casse, aux accents (lettres latines) et aux espaces de bord.
 */
final class AnswerChecker
{
    /**
     * Lectures d'un caractère : kana = tous les romaji ; kanji = on/kun en hiragana,
     * sans « - » ni « . ».
     *
     * @return list<string>
     */
    public function readings(CharacterItem $item): array
    {
        if ($item->isKana()) {
            return array_values($item->readings['romaji']);
        }

        $out = [];
        foreach (array_merge($item->readings['on'] ?? [], $item->readings['kun'] ?? []) as $reading) {
            $clean = $this->normalize(str_replace(['-', '.'], '', $reading));
            if ($clean !== '' && ! in_array($clean, $out, true)) {
                $out[] = $clean;
            }
        }

        return $out;
    }

    /**
     * Réponses acceptées en saisie : lectures, plus significations d'un kanji dans la langue courante seulement
     * (celle des `meanings` de l'élément, déjà résolue avec repli).
     *
     * @return list<string>
     */
    public function acceptedAnswers(CharacterItem $item): array
    {
        return array_values(array_unique(array_merge($this->readings($item), $item->meanings)));
    }

    /** @param  list<string>  $accepted */
    public function matches(array $accepted, string $response): bool
    {
        $response = $this->normalize($response);
        if ($response === '') {
            return false;
        }
        foreach ($accepted as $answer) {
            if ($this->normalize($answer) === $response) {
                return true;
            }
        }

        return false;
    }

    public function isCorrect(Question $question, string $response): bool
    {
        // Mode à choix : le texte du choix est comparé tel quel (あ et ア restent distincts).
        if ($question->mode->hasChoices()) {
            return in_array($response, $question->acceptedAnswers, true);
        }

        return $this->matches($question->acceptedAnswers, $response);
    }

    /** Minuscules, sans accents latins, katakana converti en hiragana, espaces de bord retirés. */
    public function normalize(string $text): string
    {
        $text = preg_replace('/^\s+|\s+$/u', '', $text) ?? $text;
        $text = mb_strtolower($text);
        // Les marques combinantes ne sont retirées que sur les lettres latines :
        // le dakuten japonais (が = か + ゙) doit être conservé.
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        if ($decomposed !== false) {
            $decomposed = preg_replace('/(?<=\p{Latin})\p{Mn}+/u', '', $decomposed) ?? $decomposed;
            $text = Normalizer::normalize($decomposed, Normalizer::FORM_C) ?: $decomposed;
        }

        return mb_convert_kana($text, 'c');
    }
}
