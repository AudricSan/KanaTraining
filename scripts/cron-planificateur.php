<?php

use Illuminate\Contracts\Console\Kernel;

/**
 * Tâche cron OVH (au plus fréquent possible, au minimum chaque heure) :
 * exécute le planificateur Laravel (sauvegarde quotidienne) puis vide la file d'attente.
 * Déclarer avec le chemin `kana/scripts/cron-planificateur.php`.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$status = $kernel->call('schedule:run');
$kernel->call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50]);

exit($status);
