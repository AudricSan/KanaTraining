<?php

namespace App\Support;

/** Aide d'affichage : balise `lang="ja"` sur les textes contenant du japonais. */
final class Japanese
{
    public static function contains(string $text): bool
    {
        return preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $text) === 1;
    }

    /** Attribut HTML prêt à insérer (échappé : valeur constante). */
    public static function attr(string $text): string
    {
        return self::contains($text) ? ' lang="ja"' : '';
    }

    /** Vrai si le texte n'est composé que de kana (un kana ou une lecture en kana, sans kanji). */
    public static function isKana(string $text): bool
    {
        return preg_match('/^[\p{Hiragana}\p{Katakana}ー]+$/u', $text) === 1;
    }

    /**
     * Attribut `lang` d'une lecture : `ja` si elle contient du japonais, `ja-Latn` si c'est du romaji
     * (question de kana), sinon aucun (le texte suit la langue de l'interface, ex. une signification).
     */
    public static function attrReading(string $text, bool $romaji): string
    {
        if (self::contains($text)) {
            return ' lang="ja"';
        }

        return $romaji ? ' lang="ja-Latn"' : '';
    }

    /** Attribut pour une liste de textes (au moins un contient du japonais). */
    public static function attrAny(array $texts): string
    {
        return self::attr(implode(' ', $texts));
    }
}
