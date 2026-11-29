<?php

namespace Tests\Unit;

use App\Services\CharacterData\DatasetValidator;
use PHPUnit\Framework\TestCase;

class DatasetValidatorTest extends TestCase
{
    private function kana(array $characters, string $script = 'hiragana', string $key = 'hiragana-base'): string
    {
        return json_encode(['sets' => [['key' => $key, 'script' => $script, 'label' => 'Test', 'characters' => $characters]]]);
    }

    private function kanji(array $characters): string
    {
        return json_encode(['sets' => [['key' => 'kanji-n5', 'label' => 'Test', 'level' => 5, 'characters' => $characters]]]);
    }

    private function validKanji(string $char = '日'): array
    {
        return ['character' => $char, 'on' => ['ニチ'], 'kun' => ['ひ', '-び']];
    }

    private function validKana(): string
    {
        return $this->kana([['character' => 'あ', 'romaji' => ['a'], 'active' => true]]);
    }

    /** Valide sans référentiel de comptes, sauf si $expected est fourni. */
    private function validate(string $kana, string $kanji, array $expected = []): array
    {
        return (new DatasetValidator)->validate($kana, $kanji, $expected);
    }

    private function assertErrorContains(array $errors, string $needle): void
    {
        $found = array_filter($errors, fn (string $e) => str_contains($e, $needle));
        $this->assertNotEmpty($found, "Aucune erreur ne contient « {$needle} » : ".implode(' | ', $errors));
    }

    public function test_les_vrais_fichiers_sont_conformes(): void
    {
        $meanings = [];
        foreach (glob(__DIR__.'/../../database/data/meanings/*.json') as $file) {
            $meanings[basename($file, '.json')] = file_get_contents($file);
        }
        $this->assertArrayHasKey('fr', $meanings);
        $this->assertArrayHasKey('en', $meanings);

        $errors = (new DatasetValidator)->validate(
            file_get_contents(__DIR__.'/../../database/data/kana.json'),
            file_get_contents(__DIR__.'/../../database/data/kanji.json'),
            meanings: $meanings,
        );

        $this->assertSame([], $errors);
    }

    /** @param  array<string, string>  $meanings */
    private function validateMeanings(array $meanings): array
    {
        return (new DatasetValidator)->validate($this->validKana(), $this->kanji([$this->validKanji()]), [], $meanings);
    }

    public function test_significations_valides_avec_langue_partielle(): void
    {
        $this->assertSame([], $this->validateMeanings(['fr' => '{"日":["jour"]}', 'en' => '{}']));
    }

    public function test_significations_cle_hors_jeu_rejetee(): void
    {
        $errors = $this->validateMeanings(['fr' => '{"日":["jour"]}', 'en' => '{"月":["moon"]}']);

        $this->assertErrorContains($errors, 'meanings/en.json : « 月 » ne fait pas partie du jeu');
    }

    public function test_significations_langue_de_repli_doit_etre_complete(): void
    {
        $this->assertErrorContains($this->validateMeanings(['fr' => '{}']), 'signification manquante pour « 日 »');
        $this->assertErrorContains($this->validateMeanings(['en' => '{"日":["day"]}']), 'langue de repli absent');
    }

    public function test_significations_json_et_valeurs_invalides(): void
    {
        $this->assertErrorContains($this->validateMeanings(['fr' => '{"日":["jour"]}', 'en' => '{pas du json']), 'JSON invalide');
        $this->assertErrorContains($this->validateMeanings(['fr' => '{"日":["jour"]}', 'en' => '["day"]']), 'objet');
        $this->assertErrorContains($this->validateMeanings(['fr' => '{"日":[]}']), 'ne doit pas être vide');
        $this->assertErrorContains($this->validateMeanings(['fr' => '{"日":["jour"]}', 'EN' => '{}']), 'code de langue invalide');
    }

    public function test_petit_jeu_valide(): void
    {
        $this->assertSame([], $this->validate($this->validKana(), $this->kanji([$this->validKanji()])));
    }

    public function test_json_invalide(): void
    {
        $this->assertErrorContains($this->validate('{pas du json', $this->kanji([$this->validKanji()])), 'JSON invalide');
    }

    public function test_structure_invalide(): void
    {
        $this->assertErrorContains($this->validate('{"foo":1}', $this->kanji([$this->validKanji()])), '« sets »');
    }

    public function test_doublon_entre_sets_kana_et_kanji(): void
    {
        $kanji = json_encode(['sets' => [
            ['key' => 'kanji-n5', 'label' => 'A', 'level' => 5, 'characters' => [$this->validKanji('日')]],
            ['key' => 'kanji-n4', 'label' => 'B', 'level' => 4, 'characters' => [$this->validKanji('日')]],
        ]]);

        $this->assertErrorContains($this->validate($this->validKana(), $kanji), 'en double');
    }

    public function test_romaji_canonique_en_double_parmi_les_actifs(): void
    {
        $kana = $this->kana([
            ['character' => 'じ', 'romaji' => ['ji'], 'active' => true],
            ['character' => 'ぢ', 'romaji' => ['ji'], 'active' => true],
        ]);

        $this->assertErrorContains($this->validate($kana, $this->kanji([$this->validKanji()])), 'romaji canonique');
    }

    public function test_romaji_canonique_identique_tolere_si_inactif(): void
    {
        $kana = $this->kana([
            ['character' => 'じ', 'romaji' => ['ji'], 'active' => true],
            ['character' => 'ぢ', 'romaji' => ['ji'], 'active' => false],
        ]);

        $this->assertSame([], $this->validate($kana, $this->kanji([$this->validKanji()])));
    }

    public function test_romaji_invalide(): void
    {
        $kana = $this->kana([['character' => 'あ', 'romaji' => ['A'], 'active' => true]]);

        $this->assertErrorContains($this->validate($kana, $this->kanji([$this->validKanji()])), 'romaji invalide');
    }

    public function test_mauvais_script(): void
    {
        $kana = $this->kana([['character' => 'ア', 'romaji' => ['a'], 'active' => true]]);

        $this->assertErrorContains($this->validate($kana, $this->kanji([$this->validKanji()])), 'hiragana valide');
    }

    public function test_kanji_multi_caracteres(): void
    {
        $this->assertErrorContains($this->validate($this->validKana(), $this->kanji([$this->validKanji('日月')])), 'un seul idéogramme');
    }

    public function test_kanji_lectures_et_significations_invalides(): void
    {
        $bad = ['character' => '月', 'on' => ['つき'], 'kun' => ['ツキ']];

        $errors = $this->validate($this->validKana(), $this->kanji([$bad]));

        $this->assertErrorContains($errors, 'non katakana');
        $this->assertErrorContains($errors, 'non hiragana');
    }

    public function test_kanji_sans_aucune_lecture(): void
    {
        $bad = ['character' => '月', 'on' => [], 'kun' => []];

        $this->assertErrorContains($this->validate($this->validKana(), $this->kanji([$bad])), 'au moins une lecture');
    }

    public function test_compte_non_conforme(): void
    {
        $expected = ['hiragana-base' => ['entries' => 2, 'active' => 2], 'kanji-n5' => ['entries' => 1, 'active' => 1]];

        $errors = $this->validate($this->validKana(), $this->kanji([$this->validKanji()]), $expected);

        $this->assertCount(1, $errors);
        $this->assertErrorContains($errors, 'Set hiragana-base : 1 entrées');
    }

    public function test_cle_de_set_en_double(): void
    {
        $set = ['key' => 'kanji-n5', 'label' => 'A', 'level' => 5, 'characters' => [$this->validKanji()]];

        $this->assertErrorContains(
            $this->validate($this->validKana(), json_encode(['sets' => [$set, $set]])),
            'clé de set en double'
        );
    }
}
