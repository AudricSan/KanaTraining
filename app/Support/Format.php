<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * Formats d'affichage selon la langue courante (nombres, pourcentages, dates) :
 * un seul endroit, aucun format écrit en dur dans les vues (PLAN.md, D24).
 */
final class Format
{
    public static function number(int|float $value): string
    {
        return (string) Number::format($value, locale: app()->getLocale());
    }

    /** Pourcentage entier : « 70 % » (avec espace insécable fine) en français, « 70% » en anglais. */
    public static function percent(int|float $value): string
    {
        return (string) Number::percentage($value, precision: 0, locale: app()->getLocale());
    }

    /** Date longue : « 29 novembre 2026 » / « November 29, 2026 ». */
    public static function date(Carbon $date): string
    {
        return $date->copy()->locale(app()->getLocale())->isoFormat('LL');
    }
}
