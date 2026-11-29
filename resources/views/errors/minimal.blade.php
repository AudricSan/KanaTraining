{{-- Gabarit minimal des erreurs graves (500, 503) : ni base de données, ni session, ni route nommée, ni utilisateur. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — KanaTraining</title>
    <meta name="theme-color" content="#f4efe4" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#15130f" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <script src="{{ asset('theme-init.js') }}"></script>
    {{-- Si la feuille de style est introuvable (build absent), la page reste lisible sans mise en forme. --}}
    {!! rescue(fn () => app(\Illuminate\Foundation\Vite::class)(['resources/scss/app.scss', 'resources/js/app.js']), '', false) !!}
</head>
<body>
    <a class="skip-link" href="#contenu">{{ __('Aller au contenu') }}</a>
    <header class="site-header">
        <div class="site-header__in">
            <a class="brand" href="{{ url('/') }}">
                @include('partials.logo')
                <span>KanaTraining</span>
            </a>
        </div>
    </header>
    <main id="contenu" class="page page--narrow" tabindex="-1">
        @yield('content')
    </main>
</body>
</html>
