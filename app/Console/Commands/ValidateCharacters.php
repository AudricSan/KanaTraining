<?php

namespace App\Console\Commands;

use App\Services\CharacterData\DatasetFiles;
use App\Services\CharacterData\DatasetReference;
use App\Services\CharacterData\DatasetValidator;
use Illuminate\Console\Command;

class ValidateCharacters extends Command
{
    protected $signature = 'characters:validate';

    protected $description = 'Valide le jeu de données kana et kanji (database/data/*.json)';

    public function handle(DatasetValidator $validator): int
    {
        $kanaJson = DatasetFiles::read(DatasetFiles::kanaPath());
        $kanjiJson = DatasetFiles::read(DatasetFiles::kanjiPath());
        $meaningFiles = DatasetFiles::readMeanings();

        $errors = $validator->validate(
            $kanaJson,
            $kanjiJson,
            DatasetReference::COUNTS,
            $meaningFiles,
            (string) config('app.fallback_locale'),
        );

        $sets = array_merge(
            json_decode($kanaJson, true)['sets'] ?? [],
            json_decode($kanjiJson, true)['sets'] ?? [],
        );
        $rows = [];
        foreach (DatasetValidator::counts($sets) as $key => $count) {
            $rows[] = [$key, $count['entries'], $count['active']];
        }
        $this->table(['Set', 'Entrées', 'Actives'], $rows);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }
            $this->error(count($errors).' erreur(s) : jeu de données non conforme.');

            return self::FAILURE;
        }

        $this->info('Jeu de données conforme.');

        return self::SUCCESS;
    }
}
