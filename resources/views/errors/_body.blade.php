{{-- Corps commun des pages d'erreur. Aucune trace ni détail technique : seuls le code et un texte traduit s'affichent. --}}
<div class="err">
    {{-- $mascot : pose de la mascotte (D25), décorative ; 480 px de haut pour 404 et 500. --}}
    @isset($mascot)
        <x-mascot :context="$mascot" class="mascot--err" eager />
    @endisset
    <p class="err__code" aria-hidden="true">{{ $code }}</p>
    <h1 data-autofocus tabindex="-1">{{ $title }}</h1>
    <p class="lead">{{ $text }}</p>
    <div class="err__actions">
        <a class="btn btn--primary" href="{{ url('/') }}">{{ __('Retour à l\'accueil') }}</a>
        {{-- Bouton affiché par exercise.js : sans JavaScript il serait inerte. --}}
        <button type="button" class="btn" data-history-back hidden>{{ __('Page précédente') }}</button>
    </div>
</div>
