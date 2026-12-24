<?php

use Illuminate\Contracts\Console\Kernel;

/**
 * Tâche cron OVH (horaire) : applique les migrations, réimporte le jeu de caractères et vide les caches.
 *
 * L'offre mutualisée n'a pas de SSH : on ne peut pas lancer `php artisan` à la main.
 * Idempotent, donc sans danger à répéter. À déclarer dans le manager OVH
 * (Hébergements > Tâches planifiées) avec le chemin `kana/scripts/cron-migrer.php`.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$status = $kernel->call('site:update');
$kernel->call('optimize:clear');

exit($status);
