<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @auth
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @endauth
    <title>@yield('title', 'KanaTraining') — KanaTraining</title>
    <meta name="theme-color" content="#f4efe4" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#15130f" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    {{-- Thème mémorisé appliqué avant le rendu : fichier externe synchrone (compatible CSP, pas de script inline). --}}
    <script src="{{ asset('theme-init.js') }}"></script>
    {{-- Tranches de Noto Sans JP les plus sollicitées : latin et kana (graisse 400). --}}
    <link rel="preload" href="{{ Vite::asset('resources/fonts/noto-sans-jp-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ Vite::asset('resources/fonts/noto-sans-jp-119-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body @auth data-import-url="{{ route('progress.import') }}" @endauth>
    <a class="skip-link" href="#contenu">{{ __('Aller au contenu') }}</a>
    <header class="site-header">
        <div class="site-header__in">
            <a class="brand" href="{{ route('home') }}">
                @include('partials.logo')
                <span>KanaTraining</span>
            </a>
            <nav class="nav" aria-label="{{ __('Compte et préférences') }}">
                @auth
                    <a class="btn btn--ghost" href="{{ route('stats') }}">{{ __('Statistiques') }}</a>
                    <details class="menu">
                        <summary class="btn" aria-label="{{ __('Menu du compte') }}">
                            <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}</span>
                            <span>{{ Auth::user()->name }}</span>
                        </summary>
                        <div class="menu__panel">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn">{{ __('Se déconnecter') }}</button>
                            </form>
                        </div>
                    </details>
                @else
                    @php($loginProviders = \App\Http\Controllers\Auth\SocialLoginController::enabledProviders())
                    {{-- Un fournisseur sans clés est masqué ; sans aucun fournisseur, tout le menu l'est. --}}
                    @if ($loginProviders !== [])
                        <details class="menu">
                            <summary class="btn" aria-label="{{ __('Se connecter') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                                <span>{{ __('Se connecter') }}</span>
                            </summary>
                            <div class="menu__panel">
                                <p class="menu__title">{{ __('Ta progression sera enregistrée') }}</p>
                                @if (in_array('google', $loginProviders, true))
                                    <a class="btn" href="{{ route('login.redirect', 'google') }}">{{ __('Continuer avec Google') }}</a>
                                @endif
                                @if (in_array('discord', $loginProviders, true))
                                    <a class="btn" href="{{ route('login.redirect', 'discord') }}">{{ __('Continuer avec Discord') }}</a>
                                @endif
                                @if (in_array('twitch', $loginProviders, true))
                                    <a class="btn" href="{{ route('login.redirect', 'twitch') }}">{{ __('Continuer avec Twitch') }}</a>
                                @endif
                            </div>
                        </details>
                    @endif
                @endauth
                <form class="lang-switch" method="POST" action="{{ route('locale.update') }}" role="group" aria-label="{{ __('Choisir la langue') }}">
                    @csrf
                    @foreach (config('locales') as $code => $info)
                        <button type="submit" name="locale" value="{{ $code }}" class="btn btn--ghost"
                                lang="{{ $code }}" title="{{ $info['label'] }}"
                                @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $info['code'] }}</button>
                    @endforeach
                </form>
                {{-- Masqué sans JavaScript (il serait inerte) ; theme.js l'affiche et tient aria-pressed à jour. --}}
                <button type="button" class="btn btn--ghost btn--icon" data-theme-toggle hidden aria-pressed="false" aria-label="{{ __('Thème sombre') }}">
                    <svg class="theme-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                    <svg class="theme-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
            </nav>
        </div>
    </header>
    <main id="contenu" class="page @hasSection('page') page--{{ trim($__env->yieldContent('page')) }} @endif" tabindex="-1">
        @if (session('error'))
            <div class="alert alert--error" role="alert">{{ session('error') }}</div>
        @endif
        @yield('content')
    </main>
    <footer class="site-footer">
        <nav class="site-footer__links" aria-label="{{ __('Informations') }}">
            <a href="{{ route('legal') }}">{{ __('Mentions légales') }}</a>
            <a href="{{ config('site.issues') }}" rel="noopener" target="_blank">{{ __('Signaler un problème') }}</a>
            <a href="{{ config('site.repository') }}" rel="noopener" target="_blank">GitHub</a>
            <a href="{{ config('site.author_site') }}" rel="noopener" target="_blank">audricrosier.be</a>
        </nav>
        <p class="site-footer__meta">
            © {{ date('Y') }} KanaTraining · {{ __('Licence :license', ['license' => 'AGPL 3.0']) }}
            · {{ __('Version :version', ['version' => config('site.version')]) }}
        </p>
    </footer>
</body>
</html>
