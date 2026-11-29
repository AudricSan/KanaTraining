<?php

namespace Tests\Unit\Exercise;

use App\Exercise\CharacterItem;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Jeux de données et aléa déterministe partagés par les tests du moteur. */
trait ExerciseFixtures
{
    protected function randomizer(int $seed = 42): Randomizer
    {
        return new Randomizer(new Mt19937($seed));
    }

    /** @return list<CharacterItem> */
    protected function kana(int $count = 6): array
    {
        $all = [
            ['あ', ['a']], ['い', ['i']], ['う', ['u']], ['え', ['e']], ['お', ['o']],
            ['し', ['shi', 'si']], ['ち', ['chi', 'ti']], ['つ', ['tsu', 'tu']],
        ];
        $items = [];
        foreach (array_slice($all, 0, $count) as $i => [$char, $romaji]) {
            $items[] = new CharacterItem($i + 1, $char, ['romaji' => $romaji]);
        }

        return $items;
    }

    /** @return list<CharacterItem> */
    protected function kanji(): array
    {
        return [
            new CharacterItem(101, '日', ['on' => ['ニチ', 'ジツ'], 'kun' => ['ひ', '-び', '-か']], ['jour', 'soleil']),
            new CharacterItem(102, '一', ['on' => ['イチ', 'イツ'], 'kun' => ['ひと-', 'ひと.つ']], ['un']),
            new CharacterItem(103, '月', ['on' => ['ゲツ', 'ガツ'], 'kun' => ['つき']], ['lune', 'mois']),
            new CharacterItem(104, '火', ['on' => ['カ'], 'kun' => ['ひ', '-び']], ['feu']),
            new CharacterItem(105, '水', ['on' => ['スイ'], 'kun' => ['みず']], ['eau']),
        ];
    }
}
