<?php

use Illuminate\Support\Facades\Schedule;

// Sauvegarde quotidienne de la base (rotation de 14 jours), déclenchée par `schedule:run` (cron).
Schedule::command('backup:database')->dailyAt('03:00');
