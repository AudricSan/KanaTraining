<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\SocialUserResolver;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

class SocialLoginController extends Controller
{
    /** Liste blanche des fournisseurs (D14). */
    public const PROVIDERS = ['google', 'discord', 'twitch'];

    /**
     * Fournisseurs dont les clés (identifiant et secret) sont renseignées : seuls ceux-là
     * sont proposés, pour ne jamais afficher un bouton qui ne peut pas aboutir.
     *
     * @return list<string>
     */
    public static function enabledProviders(): array
    {
        return array_values(array_filter(
            self::PROVIDERS,
            fn (string $provider) => filled(config("services.{$provider}.client_id"))
                && filled(config("services.{$provider}.client_secret")),
        ));
    }

    public function redirect(Request $request, string $provider): SymfonyRedirect
    {
        abort_unless(in_array($provider, self::enabledProviders(), true), 404);

        // L'URL de retour commune « /callback » ne porte pas le fournisseur : on le garde en session.
        $request->session()->put('oauth_provider', $provider);

        return Socialite::driver($provider)->redirect();
    }

    /** URL de retour unique (/callback) : le fournisseur est lu en session. */
    public function sharedCallback(Request $request, SocialUserResolver $resolver): RedirectResponse
    {
        $provider = $request->session()->pull('oauth_provider');
        if (! in_array($provider, self::PROVIDERS, true)) {
            return redirect()->route('home')->with('error', __('Connexion annulée ou refusée.'));
        }

        return $this->callback($request, $provider, $resolver);
    }

    public function callback(Request $request, string $provider, SocialUserResolver $resolver): RedirectResponse
    {
        try {
            if ($request->has('error')) {
                throw new InvalidStateException;
            }
            $socialUser = Socialite::driver($provider)->user();
        } catch (InvalidStateException|ClientException) {
            return redirect()->route('home')->with('error', __('Connexion annulée ou refusée.'));
        } catch (TransferException $e) {
            // Fournisseur injoignable ou en panne : rien à corriger côté visiteur, mais on garde une trace.
            report($e);

            return redirect()->route('home')->with('error', __('Le service de connexion ne répond pas. Réessaie dans quelques minutes.'));
        }

        Auth::login($resolver->resolve($provider, $socialUser), true);
        $request->session()->regenerate();

        return redirect()->route('home');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
