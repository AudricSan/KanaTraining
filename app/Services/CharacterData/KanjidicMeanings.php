<?php

namespace App\Services\CharacterData;

use RuntimeException;
use XMLReader;

/**
 * Extrait les significations anglaises d'un fichier KANJIDIC2 (EDRDG, CC BY-SA 4.0).
 * Le fichier est une donnée non fiable : lecture en flux, sans réseau ni DTD externe.
 */
final class KanjidicMeanings
{
    /**
     * @param  list<string>  $characters  kanji à retenir (les autres sont ignorés)
     * @return array<string, list<string>> caractère => significations anglaises, dans l'ordre du fichier
     */
    public function extract(string $xmlPath, array $characters): array
    {
        $wanted = array_flip($characters);
        $reader = new XMLReader;
        if (! is_file($xmlPath) || ! $reader->open($xmlPath, null, LIBXML_NONET)) {
            throw new RuntimeException("Fichier KANJIDIC2 illisible : {$xmlPath}");
        }

        $found = [];
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->name !== 'character') {
                continue;
            }
            $entry = simplexml_load_string($reader->readOuterXml(), options: LIBXML_NONET);
            $literal = $entry === false ? '' : (string) $entry->literal;
            if (! isset($wanted[$literal])) {
                continue;
            }
            $list = [];
            foreach ($entry->reading_meaning->rmgroup->meaning ?? [] as $meaning) {
                // Sans attribut m_lang = anglais ; les autres langues (fr, es, pt) sont ignorées.
                if (! isset($meaning['m_lang']) && trim((string) $meaning) !== '') {
                    $list[] = trim((string) $meaning);
                }
            }
            if ($list !== []) {
                $found[$literal] = $list;
            }
        }
        $reader->close();

        return $found;
    }
}
