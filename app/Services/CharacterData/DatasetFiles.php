<?php

namespace App\Services\CharacterData;

use RuntimeException;

/** Accès aux fichiers versionnés du jeu de données (kana, kanji, significations par langue). */
final class DatasetFiles
{
    public static function kanaPath(): string
    {
        return database_path('data/kana.json');
    }

    public static function kanjiPath(): string
    {
        return database_path('data/kanji.json');
    }

    /** Dossier des significations : un fichier `<langue>.json` par langue. */
    public static function meaningsDir(): string
    {
        return database_path('data/meanings');
    }

    public static function meaningsPath(string $lang): string
    {
        return self::meaningsDir().DIRECTORY_SEPARATOR.$lang.'.json';
    }

    /**
     * Contenu brut de chaque fichier de significations présent, indexé par code de langue.
     * Ajouter une langue = déposer un fichier `xx.json` dans le dossier.
     *
     * @return array<string, string>
     */
    public static function readMeanings(): array
    {
        $files = glob(self::meaningsDir().DIRECTORY_SEPARATOR.'*.json') ?: [];
        sort($files);
        $out = [];
        foreach ($files as $file) {
            $out[basename($file, '.json')] = self::read($file);
        }

        return $out;
    }

    public static function read(string $path): string
    {
        $content = is_file($path) ? file_get_contents($path) : false;
        if ($content === false) {
            throw new RuntimeException("Fichier illisible : {$path}");
        }

        return $content;
    }
}
