<?php

namespace App\Console\Commands;

use App\Models\Character;
use App\Models\CharacterSet;
use App\Services\CharacterData\CharacterImporter;
use App\Services\CharacterData\DatasetFiles;
use App\Services\CharacterData\DatasetReference;
use App\Services\CharacterData\DatasetValidator;
use Illuminate\Console\Command;

class ImportCharacters extends Command
{
    protected $signature = 'characters:import {--fresh : Vide les tables avant l\'import}';

    protected $description = 'Valide puis importe le jeu de données kana, kanji et significations en base (idempotent)';

    public function handle(DatasetValidator $validator, CharacterImporter $importer): int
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
        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }
            $this->error('Import refusé : jeu de données non conforme.');

            return self::FAILURE;
        }

        $importer->import(
            json_decode($kanaJson, true)['sets'],
            json_decode($kanjiJson, true)['sets'],
            (bool) $this->option('fresh'),
            array_map(fn (string $json) => json_decode($json, true), $meaningFiles),
        );

        $this->info(sprintf(
            'Import terminé : %d sets, %d caractères.',
            CharacterSet::count(),
            Character::count(),
        ));

        return self::SUCCESS;
    }
}
