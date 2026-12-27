<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class LegalCheck extends Command
{
    protected $signature = 'legal:check';

    protected $description = 'Vérifie que les informations des mentions légales (LEGAL_*) sont renseignées';

    /** Clé de config => variable d'environnement. */
    public const REQUIRED = [
        'publisher.name' => 'LEGAL_PUBLISHER_NAME',
        'publisher.address' => 'LEGAL_PUBLISHER_ADDRESS',
        'contact.email' => 'LEGAL_CONTACT_EMAIL',
        'host.name' => 'LEGAL_HOST_NAME',
        'host.address' => 'LEGAL_HOST_ADDRESS',
    ];

    public function handle(): int
    {
        $missing = [];
        foreach (self::REQUIRED as $key => $env) {
            // Une page de contact dispense d'afficher une adresse e-mail.
            if ($key === 'contact.email' && trim((string) config('legal.contact.url')) !== '') {
                continue;
            }
            if (trim((string) config('legal.'.$key)) === '') {
                $missing[] = $env;
            }
        }

        if ($missing === []) {
            $this->info('Mentions légales : toutes les valeurs sont renseignées.');

            return self::SUCCESS;
        }

        $this->error('Mentions légales : valeurs manquantes.');
        foreach ($missing as $env) {
            $this->line(' - '.$env);
        }

        return self::FAILURE;
    }
}
