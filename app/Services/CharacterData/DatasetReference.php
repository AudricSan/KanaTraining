<?php

namespace App\Services\CharacterData;

/**
 * Référentiel des comptes attendus par jeu de caractères.
 *
 * Source des kanji : listes JLPT de Tanos (tanos.co.uk/jlpt), N5 = 79, N4 = 166, N3 = 367, N2 = 367, N1 = 1 232.
 * Kana : « entries » compte toutes les entrées du jeu, « active » seulement celles
 * tirées dans les exercices (les inactives sont conservées mais non tirées).
 */
final class DatasetReference
{
    /** @var array<string, array{entries: int, active: int}> */
    public const COUNTS = [
        'hiragana-base' => ['entries' => 48, 'active' => 46],
        'hiragana-dakuten' => ['entries' => 26, 'active' => 25],
        'hiragana-combo' => ['entries' => 21, 'active' => 21],
        'hiragana-combo-dakuten' => ['entries' => 15, 'active' => 12],
        'katakana-base' => ['entries' => 46, 'active' => 46],
        'katakana-dakuten' => ['entries' => 25, 'active' => 25],
        'katakana-combo' => ['entries' => 21, 'active' => 21],
        'katakana-combo-dakuten' => ['entries' => 12, 'active' => 12],
        'kanji-n5' => ['entries' => 79, 'active' => 79],
        'kanji-n4' => ['entries' => 166, 'active' => 166],
        'kanji-n3' => ['entries' => 367, 'active' => 367],
        'kanji-n2' => ['entries' => 367, 'active' => 367],
        'kanji-n1' => ['entries' => 1232, 'active' => 1232],
    ];
}
