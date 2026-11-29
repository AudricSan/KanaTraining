<?php

namespace App\Providers;

use App\Support\Mascot;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Random\Randomizer;
use SocialiteProviders\Discord\DiscordExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Twitch\TwitchExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Choix de la mascotte (D26) : un seul service par requête, configuré par config/mascot.php.
        $this->app->singleton(Mascot::class, fn () => new Mascot(
            new Randomizer,
            config('mascot.sets'),
            (string) config('mascot.mode'),
            public_path(),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Discord et Twitch ne sont pas dans Socialite de base (paquets SocialiteProviders).
        Event::listen(SocialiteWasCalled::class, DiscordExtendSocialite::class.'@handle');
        Event::listen(SocialiteWasCalled::class, TwitchExtendSocialite::class.'@handle');
    }
}
