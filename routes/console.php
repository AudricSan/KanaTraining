<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sauvegarde quotidienne de la base (rotation de 14 jours), déclenchée par `schedule:run` (cron).
Schedule::command('backup:database')->dailyAt('03:00');
