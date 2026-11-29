<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Détermine la langue de l'interface : préférence du compte, puis cookie `locale`,
 * puis en-tête Accept-Language, puis langue par défaut. Toute valeur hors de
 * config/locales.php est ignorée.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->resolve($request));

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        $available = array_keys(config('locales', []));

        $candidates = [
            $request->user()?->locale,
            $request->cookie('locale'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && in_array($candidate, $available, true)) {
                return $candidate;
            }
        }

        // Accept-Language : langues triées par préférence ; « fr_CA » se rabat sur « fr ».
        $languages = $request->headers->has('Accept-Language') ? $request->getLanguages() : [];
        foreach ($languages as $language) {
            $base = strtolower(strtok($language, '_-'));
            if (in_array($base, $available, true)) {
                return $base;
            }
        }

        return config('app.default_locale');
    }
}
