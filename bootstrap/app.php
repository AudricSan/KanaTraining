<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Pas de page de connexion dédiée : un invité redirigé par `auth` revient à l'accueil.
        $middleware->append(SecurityHeaders::class);
        // Le cookie de langue n'a rien de sensible : lisible sans déchiffrement.
        $middleware->encryptCookies(except: ['locale']);
        // Après EncryptCookies et StartSession (donc l'utilisateur et le cookie sont lisibles).
        $middleware->web(append: [SetLocale::class]);
        $middleware->redirectGuestsTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
