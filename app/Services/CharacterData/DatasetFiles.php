<?php

namespace App\Services\CharacterData;

use RuntimeException;

/** Accès aux deux fichiers versionnés du jeu de données. */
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

    public static function read(string $path): string
    {
        $content = is_file($path) ? file_get_contents($path) : false;
        if ($content === false) {
            throw new RuntimeException("Fichier illisible : {$path}");
        }

        return $content;
    }
}
