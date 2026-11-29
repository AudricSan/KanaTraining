<?php

namespace Tests\Feature;

use App\Http\Controllers\ExerciseController;
use Tests\TestCase;

/** Garde-fou D24 : tout texte passé à `__()` ou `trans_choice()` dans les vues existe dans chaque langue. */
class ScreensI18nTest extends TestCase
{
    /** @return list<string> */
    private function keysOf(string $directory): array
    {
        $keys = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            preg_match_all('/(?:__|trans_choice)\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/', file_get_contents($file->getPathname()), $matches);
            foreach ($matches[1] as $literal) {
                $keys[] = stripcslashes(substr($literal, 1, -1));
            }
        }

        return array_values(array_unique($keys));
    }

    public function test_les_textes_de_toutes_les_vues_existent_dans_toutes_les_langues(): void
    {
        $keys = [...$this->keysOf(resource_path('views')), ExerciseController::EXPIRED];
        $this->assertGreaterThan(100, count($keys));

        foreach (array_keys(config('locales')) as $locale) {
            $strings = json_decode(file_get_contents(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $strings, "Clé manquante en $locale : $key");
                $this->assertNotSame('', trim($strings[$key]), "Traduction vide en $locale : $key");
            }
        }
    }

    public function test_les_deux_langues_ont_les_memes_cles(): void
    {
        $fr = json_decode(file_get_contents(lang_path('fr.json')), true, flags: JSON_THROW_ON_ERROR);
        $en = json_decode(file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([], array_diff(array_keys($fr), array_keys($en)), 'Clés absentes de en.json');
        $this->assertSame([], array_diff(array_keys($en), array_keys($fr)), 'Clés absentes de fr.json');
    }

    public function test_les_vues_n_ont_pas_de_texte_francais_en_dur(): void
    {
        // Une lettre accentuée hors commentaire Blade et hors appel `__()` / `trans_choice()` trahit du français écrit en dur.
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = file_get_contents($file->getPathname());
            $source = preg_replace(['/\{\{--.*?--\}\}/s', '~^\s*//.*$~m'], '', $source); // commentaires Blade et PHP
            $source = preg_replace('/(?:__|trans_choice)\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/', '', $source);
            if (preg_match('/[àâçéèêëîïôùûüœÀÉÈÊ]/u', $source)) {
                $offenders[] = $file->getFilename();
            }
        }

        $this->assertSame([], $offenders, 'Texte français en dur dans resources/views');
    }
}
