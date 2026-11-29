<?php

namespace App\Services\CharacterData;

use JsonException;

/**
 * Valide le jeu de données kana + kanji. Pure : ni HTTP, ni base.
 * Retourne une liste de messages d'erreur (vide si le jeu est conforme).
 */
final class DatasetValidator
{
    private const SCRIPT_PATTERNS = [
        'hiragana' => '/^[\x{3041}-\x{3096}]{1,2}$/u',
        'katakana' => '/^[\x{30A1}-\x{30FA}\x{30FC}]{1,2}$/u',
    ];

    private const ON_PATTERN = '/^[\x{30A1}-\x{30FA}\x{30FC}\-]+$/u';

    private const KUN_PATTERN = '/^[\x{3041}-\x{3096}\x{30FC}.\-]+$/u';

    /** @var list<string> */
    private array $errors = [];

    /** @var array<string, string> caractère => emplacement de la première occurrence */
    private array $seen = [];

    /** @var array<string, array<string, string>> script => [romaji canonique => caractère] */
    private array $canonical = [];

    /** @var array<string, int> */
    private array $setKeys = [];

    /** @var list<string> caractères des sets kanji (pour contrôler les fichiers de significations) */
    private array $kanjiChars = [];

    /**
     * @param  array<string, array{entries: int, active: int}>  $expected
     * @param  array<string, string>|null  $meanings  contenu brut des fichiers `meanings/<langue>.json`, indexé par langue ; null = non contrôlé
     * @param  string  $fallback  langue de repli : son fichier doit exister et couvrir tous les kanji
     * @return list<string>
     */
    public function validate(
        string $kanaJson,
        string $kanjiJson,
        array $expected = DatasetReference::COUNTS,
        ?array $meanings = null,
        string $fallback = 'fr',
    ): array {
        $this->errors = [];
        $this->seen = [];
        $this->canonical = [];
        $this->setKeys = [];
        $this->kanjiChars = [];

        $kana = $this->decode($kanaJson, 'kana.json');
        $kanji = $this->decode($kanjiJson, 'kanji.json');

        foreach ($kana ?? [] as $i => $set) {
            $this->checkKanaSet($set, "kana.json sets[{$i}]");
        }
        foreach ($kanji ?? [] as $i => $set) {
            $this->checkKanjiSet($set, "kanji.json sets[{$i}]");
        }

        if ($kana !== null && $kanji !== null) {
            if ($expected !== []) {
                $this->checkCounts(array_merge($kana, $kanji), $expected);
            }
        }

        if ($meanings !== null) {
            $this->checkMeanings($meanings, $fallback);
        }

        return $this->errors;
    }

    /**
     * Fichiers de significations : objets `{ "caractère": ["sens", ...] }`, sans clé hors jeu.
     * La langue de repli doit être complète ; les autres langues peuvent être partielles.
     *
     * @param  array<string, string>  $files
     */
    private function checkMeanings(array $files, string $fallback): void
    {
        if (! isset($files[$fallback])) {
            $this->errors[] = "meanings/{$fallback}.json : fichier de la langue de repli absent.";
        }
        $known = array_flip($this->kanjiChars);

        foreach ($files as $lang => $json) {
            $file = "meanings/{$lang}.json";
            if (! preg_match('/^[a-z]{2,5}$/', (string) $lang)) {
                $this->errors[] = "{$file} : code de langue invalide (2 à 5 minuscules attendues).";

                continue;
            }
            try {
                $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                $this->errors[] = "{$file} : JSON invalide ({$e->getMessage()}).";

                continue;
            }
            if (! is_array($data) || ($data !== [] && array_is_list($data))) {
                $this->errors[] = "{$file} : un objet « caractère » => liste de significations est attendu.";

                continue;
            }
            foreach ($data as $char => $list) {
                $char = (string) $char;
                if (! isset($known[$char])) {
                    $this->errors[] = "{$file} : « {$char} » ne fait pas partie du jeu de kanji.";

                    continue;
                }
                $values = $this->stringList($list, "{$file} ({$char})");
                if ($values === [] && is_array($list) && $list === []) {
                    $this->errors[] = "{$file} ({$char}) : la liste ne doit pas être vide (retirer la clé pour retomber sur la langue de repli).";
                }
            }
            if ($lang === $fallback) {
                foreach (array_diff_key($known, $data) as $char => $_) {
                    $this->errors[] = "{$file} : signification manquante pour « {$char} » (langue de repli, jeu complet requis).";
                }
            }
        }
    }

    /**
     * Comptes par set d'un tableau de sets décodé.
     *
     * @param  list<mixed>  $sets
     * @return array<string, array{entries: int, active: int}>
     */
    public static function counts(array $sets): array
    {
        $result = [];
        foreach ($sets as $set) {
            if (! is_array($set) || ! is_string($set['key'] ?? null) || ! is_array($set['characters'] ?? null)) {
                continue;
            }
            $active = 0;
            foreach ($set['characters'] as $c) {
                if (is_array($c) && ($c['active'] ?? true) === true) {
                    $active++;
                }
            }
            $result[$set['key']] = ['entries' => count($set['characters']), 'active' => $active];
        }

        return $result;
    }

    /** @return list<mixed>|null */
    private function decode(string $json, string $file): ?array
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->errors[] = "{$file} : JSON invalide ({$e->getMessage()}).";

            return null;
        }
        if (! is_array($data) || ! is_array($data['sets'] ?? null) || ! array_is_list($data['sets'])) {
            $this->errors[] = "{$file} : la clé « sets » doit être une liste.";

            return null;
        }

        return $data['sets'];
    }

    private function checkSetCommon(mixed $set, string $where): bool
    {
        if (! is_array($set)) {
            $this->errors[] = "{$where} : un set doit être un objet.";

            return false;
        }
        $ok = true;
        foreach (['key', 'label'] as $field) {
            if (! is_string($set[$field] ?? null) || trim($set[$field]) === '') {
                $this->errors[] = "{$where} : « {$field} » doit être une chaîne non vide.";
                $ok = false;
            }
        }
        if (! is_array($set['characters'] ?? null) || ! array_is_list($set['characters'])) {
            $this->errors[] = "{$where} : « characters » doit être une liste.";
            $ok = false;
        }
        if ($ok) {
            $this->setKeys[$set['key']] = ($this->setKeys[$set['key']] ?? 0) + 1;
            if ($this->setKeys[$set['key']] === 2) {
                $this->errors[] = "{$where} : clé de set en double « {$set['key']} ».";
            }
        }

        return $ok;
    }

    private function checkKanaSet(mixed $set, string $where): void
    {
        if (! $this->checkSetCommon($set, $where)) {
            return;
        }
        $script = $set['script'] ?? null;
        if (! is_string($script) || ! isset(self::SCRIPT_PATTERNS[$script])) {
            $this->errors[] = "{$where} ({$set['key']}) : « script » doit valoir hiragana ou katakana.";

            return;
        }

        foreach ($set['characters'] as $j => $c) {
            $at = "{$set['key']}[{$j}]";
            if (! is_array($c) || ! is_string($c['character'] ?? null) || $c['character'] === '') {
                $this->errors[] = "{$at} : « character » doit être une chaîne non vide.";

                continue;
            }
            $char = $c['character'];
            if (! preg_match(self::SCRIPT_PATTERNS[$script], $char)) {
                $this->errors[] = "{$at} : « {$char} » n'est pas du {$script} valide (1 ou 2 signes).";
            }
            $this->checkDuplicate($char, $at);
            if (! is_bool($c['active'] ?? null)) {
                $this->errors[] = "{$at} ({$char}) : « active » doit être un booléen.";
            }
            $this->checkRomaji($c['romaji'] ?? null, $char, $at, $script, ($c['active'] ?? null) === true);
        }
    }

    private function checkRomaji(mixed $romaji, string $char, string $at, string $script, bool $active): void
    {
        if (! is_array($romaji) || $romaji === [] || ! array_is_list($romaji)) {
            $this->errors[] = "{$at} ({$char}) : « romaji » doit être une liste non vide.";

            return;
        }
        foreach ($romaji as $r) {
            if (! is_string($r) || ! preg_match('/^[a-z]+$/', $r)) {
                $this->errors[] = "{$at} ({$char}) : romaji invalide (minuscules a-z attendues).";

                return;
            }
        }
        if (! $active) {
            return;
        }
        $canon = $romaji[0];
        if (isset($this->canonical[$script][$canon])) {
            $other = $this->canonical[$script][$canon];
            $this->errors[] = "{$at} ({$char}) : romaji canonique « {$canon} » déjà pris par « {$other} » (même script, actifs).";
        } else {
            $this->canonical[$script][$canon] = $char;
        }
    }

    private function checkKanjiSet(mixed $set, string $where): void
    {
        if (! $this->checkSetCommon($set, $where)) {
            return;
        }
        if (! is_int($set['level'] ?? null)) {
            $this->errors[] = "{$where} ({$set['key']}) : « level » doit être un entier.";
        }

        foreach ($set['characters'] as $j => $c) {
            $at = "{$set['key']}[{$j}]";
            if (! is_array($c) || ! is_string($c['character'] ?? null) || $c['character'] === '') {
                $this->errors[] = "{$at} : « character » doit être une chaîne non vide.";

                continue;
            }
            $char = $c['character'];
            if (! preg_match('/^\p{Han}$/u', $char)) {
                $this->errors[] = "{$at} : « {$char} » doit être un seul idéogramme.";
            }
            $this->checkDuplicate($char, $at);
            $this->kanjiChars[] = $char;

            $on = $this->stringList($c['on'] ?? null, "{$at} ({$char}) : « on »");
            $kun = $this->stringList($c['kun'] ?? null, "{$at} ({$char}) : « kun »");
            if ($on === [] && $kun === []) {
                $this->errors[] = "{$at} ({$char}) : au moins une lecture on ou kun est requise.";
            }
            foreach ($on as $r) {
                if (! preg_match(self::ON_PATTERN, $r)) {
                    $this->errors[] = "{$at} ({$char}) : lecture on « {$r} » non katakana.";
                }
            }
            foreach ($kun as $r) {
                if (! preg_match(self::KUN_PATTERN, $r)) {
                    $this->errors[] = "{$at} ({$char}) : lecture kun « {$r} » non hiragana.";
                }
            }
        }
    }

    /** @return list<string> */
    private function stringList(mixed $value, string $label): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $this->errors[] = "{$label} doit être une liste.";

            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (! is_string($item) || trim($item) === '') {
                $this->errors[] = "{$label} contient une valeur vide ou non textuelle.";

                continue;
            }
            $out[] = $item;
        }

        return $out;
    }

    private function checkDuplicate(string $char, string $at): void
    {
        if (isset($this->seen[$char])) {
            $this->errors[] = "{$at} : « {$char} » est en double (déjà présent en {$this->seen[$char]}).";
        } else {
            $this->seen[$char] = $at;
        }
    }

    /**
     * @param  list<mixed>  $sets
     * @param  array<string, array{entries: int, active: int}>  $expected
     */
    private function checkCounts(array $sets, array $expected): void
    {
        $actual = self::counts($sets);
        foreach ($expected as $key => $want) {
            if (! isset($actual[$key])) {
                $this->errors[] = "Set attendu absent : {$key}.";

                continue;
            }
            if ($actual[$key] !== $want) {
                $this->errors[] = "Set {$key} : {$actual[$key]['entries']} entrées / {$actual[$key]['active']} actives, attendu {$want['entries']} / {$want['active']}.";
            }
        }
        foreach (array_diff_key($actual, $expected) as $key => $_) {
            $this->errors[] = "Set inattendu hors référentiel : {$key}.";
        }
    }
}
