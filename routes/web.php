<?php

use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\ExerciseController;
use App\Http\Controllers\FallbackController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ProgressImportController;
use App\Http\Controllers\StatsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ExerciseController::class, 'home'])->name('home');

Route::controller(ExerciseController::class)->prefix('exercice')->name('exercise.')->group(function () {
    Route::post('/', 'start')->name('start');
    Route::get('/', 'show')->name('show');
    Route::post('/reponse', 'answer')->name('answer');
    Route::post('/terminer', 'finish')->name('finish');
    Route::get('/recap', 'recap')->name('recap');
    Route::post('/relance', 'retry')->name('retry');
});

Route::post('/langue', [LocaleController::class, 'update'])->name('locale.update');

Route::get('/statistiques', [StatsController::class, 'index'])->name('stats');

Route::get('/mentions-legales', [LegalController::class, 'index'])->name('legal');

Route::post('/progression/import', [ProgressImportController::class, 'store'])
    ->middleware(['auth', 'throttle:1,1'])->name('progress.import');

Route::get('/connexion/{provider}', [SocialLoginController::class, 'redirect'])
    ->whereIn('provider', SocialLoginController::PROVIDERS)->name('login.redirect');
Route::get('/connexion/{provider}/retour', [SocialLoginController::class, 'callback'])
    ->whereIn('provider', SocialLoginController::PROVIDERS)->name('login.callback');
Route::get('/callback', [SocialLoginController::class, 'sharedCallback'])->name('login.callback.shared');
Route::post('/deconnexion', [SocialLoginController::class, 'logout'])->name('logout');

// URL inconnue : passer par le groupe « web » (session, langue) pour que la page 404 soit dans la langue du visiteur.
Route::fallback(FallbackController::class);
