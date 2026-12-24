<?php

use App\Services\DatabaseBackup;
use Illuminate\Support\Facades\Schedule;

// Sauvegarde quotidienne de la base (rotation de 14 jours), déclenchée par `schedule:run` (cron).
// Pas de dailyAt('03:00') : il exige un passage du cron à 03:00 pile, ce qu'OVH ne garantit pas. La sauvegarde
// part donc au premier passage après 03:00, une seule fois par jour (PLAN.md D40).
Schedule::command('backup:database')->everyMinute()
    ->when(fn () => now()->hour >= 3 && ! DatabaseBackup::existsFor(storage_path('app/backups'), now()));
