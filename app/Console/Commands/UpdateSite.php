<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Met la base au niveau du code livré : migrations, puis jeu de caractères (PLAN.md D40).
 * Idempotent. Jamais de `--fresh` ici : vider les caractères effacerait la progression des comptes.
 */
class UpdateSite extends Command
{
    protected $signature = 'site:update';

    protected $description = 'Applique les migrations puis réimporte le jeu de caractères (à lancer après chaque livraison)';

    public function handle(): int
    {
        foreach (['migrate' => ['--force' => true], 'characters:import' => []] as $command => $options) {
            $status = $this->call($command, $options);
            if ($status !== self::SUCCESS) {
                return $status;
            }
        }

        return self::SUCCESS;
    }
}
