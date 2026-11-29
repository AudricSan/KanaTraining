<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Dernière route du groupe « web » : une URL inconnue passe ainsi par la session et le choix de la langue,
 * ce qui permet d'afficher la page 404 dans la langue du visiteur. Une URL qui n'existe que pour un autre
 * verbe HTTP (ex. GET sur une route POST) garde sa réponse 405.
 */
class FallbackController extends Controller
{
    public function __invoke(Request $request): never
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            // Même adresse, autre verbe : 405 plutôt que 404.
            if (! $route->isFallback && $route->matches($request, false)) {
                throw new MethodNotAllowedHttpException($route->methods());
            }
        }

        throw new NotFoundHttpException;
    }
}
