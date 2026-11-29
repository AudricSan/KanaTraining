<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database {--keep=14 : Nombre de jours de sauvegardes conservées}';

    protected $description = 'Sauvegarde la base de données en SQL compressé (storage/app/backups) avec rotation';

    public function handle(DatabaseBackup $backup): int
    {
        $keep = (int) $this->option('keep');
        if ($keep < 1) {
            $this->error('--keep doit être un entier supérieur ou égal à 1.');

            return self::FAILURE;
        }

        $directory = storage_path('app/backups');

        try {
            $path = $backup->create($directory, now());
            $deleted = $backup->rotate($directory, $keep, now());
        } catch (\Throwable $e) {
            $this->error('Échec de la sauvegarde : '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->info('Sauvegarde créée : '.$path);
        if ($deleted !== []) {
            $this->line(count($deleted).' ancienne(s) sauvegarde(s) supprimée(s).');
        }

        return self::SUCCESS;
    }
}
