<?php

namespace App\Console\Commands;

use App\Services\CharacterData\DatasetFiles;
use App\Services\CharacterData\KanjidicMeanings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class BuildEnglishMeanings extends Command
{
    private const URL = 'http://www.edrdg.org/kanjidic/kanjidic2.xml.gz';

    protected $signature = 'characters:build-meanings-en
        {--dir= : Dossier de travail pour le fichier téléchargé (défaut : dossier temporaire du système)}
        {--file= : Fichier kanjidic2.xml déjà extrait (évite le téléchargement)}';

    protected $description = 'Construit database/data/meanings/en.json à partir de KANJIDIC2 (EDRDG, CC BY-SA 4.0)';

    public function handle(KanjidicMeanings $extractor): int
    {
        $chars = $this->datasetKanji();
        $xml = $this->option('file') ?: $this->download();
        if ($xml === null) {
            return self::FAILURE;
        }

        $meanings = $extractor->extract($xml, $chars);

        $path = DatasetFiles::meaningsPath('en');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        $lines = [];
        foreach ($chars as $char) {
            if (isset($meanings[$char])) {
                $lines[] = '  '.json_encode($char, JSON_UNESCAPED_UNICODE).': '
                    .json_encode($meanings[$char], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        file_put_contents($path, "{\n".implode(",\n", $lines)."\n}\n");

        $missing = array_values(array_diff($chars, array_keys($meanings)));
        $this->info(sprintf('%d kanji sur %d avec une signification anglaise.', count($meanings), count($chars)));
        if ($missing !== []) {
            $this->warn('Sans signification anglaise (repli sur le français) : '.implode(' ', $missing));
        }

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function datasetKanji(): array
    {
        $chars = [];
        foreach (json_decode(DatasetFiles::read(DatasetFiles::kanjiPath()), true)['sets'] as $set) {
            foreach ($set['characters'] as $c) {
                $chars[] = $c['character'];
            }
        }

        return $chars;
    }

    /** Télécharge et décompresse KANJIDIC2 hors du dépôt ; retourne le chemin du XML. */
    private function download(): ?string
    {
        $dir = rtrim((string) ($this->option('dir') ?: sys_get_temp_dir().DIRECTORY_SEPARATOR.'kanatraining-kanjidic2'), '/'.chr(92));
        if (! is_dir($dir) && ! mkdir($dir, 0775, true)) {
            $this->error("Dossier illisible : {$dir}");

            return null;
        }
        $gz = $dir.DIRECTORY_SEPARATOR.'kanjidic2.xml.gz';
        $xml = $dir.DIRECTORY_SEPARATOR.'kanjidic2.xml';

        $this->info('Téléchargement de '.self::URL);
        $response = Http::timeout(180)->withOptions(['sink' => $gz])->get(self::URL);
        if (! $response->successful()) {
            $this->error('Téléchargement échoué (HTTP '.$response->status().').');

            return null;
        }
        $data = gzdecode((string) file_get_contents($gz));
        // Le DOCTYPE (DTD interne) précède la racine : on cherche large.
        if ($data === false || ! str_contains(substr($data, 0, 200000), '<kanjidic2>')) {
            $this->error('Fichier téléchargé inattendu (ce n\'est pas du KANJIDIC2).');

            return null;
        }
        file_put_contents($xml, $data);

        return $xml;
    }
}
