<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @auth
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @endauth
    <title>@yield('title', 'KanaTraining') — KanaTraining</title>
    {{-- Applique le thème mémorisé avant le rendu (pas de flash). --}}
    <script>try{var t=localStorage.getItem('theme');if(t==='light'||t==='dark')document.documentElement.dataset.theme=t}catch(e){}</script>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body @auth data-import-url="{{ route('progress.import') }}" @endauth>
    <a class="skip-link" href="#contenu">Aller au contenu</a>
    <header class="site-header">
        <a class="brand" href="{{ route('home') }}">KanaTraining</a>
        <nav class="account" aria-label="Compte">
            @auth
                <span class="account__name">{{ Auth::user()->name }}</span>
                <a class="btn btn--secondary" href="{{ route('stats') }}">Statistiques</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn--secondary">Se déconnecter</button>
                </form>
            @else
                <a class="btn btn--secondary" href="{{ route('login.redirect', 'google') }}">Se connecter avec Google</a>
                <a class="btn btn--secondary" href="{{ route('login.redirect', 'discord') }}">Se connecter avec Discord</a>
                <a class="btn btn--secondary" href="{{ route('login.redirect', 'twitch') }}">Se connecter avec Twitch</a>
            @endauth
        </nav>
        <button type="button" class="btn btn--ghost" data-theme-toggle aria-label="Basculer entre thème clair et thème sombre">
            <span aria-hidden="true" data-theme-icon>◐</span>
            <span class="theme-label" data-theme-label>Thème</span>
        </button>
    </header>
    <main id="contenu" class="container" tabindex="-1">
        @if (session('error'))
            <div class="alert alert--error" role="alert">{{ session('error') }}</div>
        @endif
        @yield('content')
    </main>
    <footer class="site-footer">
        <a href="{{ route('legal') }}">Mentions légales</a>
    </footer>
</body>
</html>
