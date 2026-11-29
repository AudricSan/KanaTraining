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

    /** Attribut pour une liste de textes (au moins un contient du japonais). */
    public static function attrAny(array $texts): string
    {
        return self::attr(implode(' ', $texts));
    }
}
