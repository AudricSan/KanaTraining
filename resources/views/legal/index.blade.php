@extends('layouts.app')

@section('title', 'Mentions légales')

@section('content')
    @php($unknown = 'Information non communiquée')
    <h1>Mentions légales</h1>

    <section class="group">
        <h2>Éditeur</h2>
        <p>
            {{ $legal['publisher']['name'] ?: $unknown }}<br>
            {{ $legal['publisher']['address'] ?: $unknown }}
        </p>
    </section>

    <section class="group">
        <h2>Hébergeur</h2>
        <p>
            {{ $legal['host']['name'] ?: $unknown }}<br>
            {{ $legal['host']['address'] ?: $unknown }}
        </p>
    </section>

    <section class="group">
        <h2>Contact</h2>
        <p>
            @if ($legal['contact']['email'])
                <a href="mailto:{{ $legal['contact']['email'] }}">{{ $legal['contact']['email'] }}</a>
            @else
                {{ $unknown }}
            @endif
        </p>
    </section>

    <section class="group">
        <h2>Données traitées</h2>
        <ul>
            <li>Connexion facultative via Google, Discord ou Twitch : nom, adresse e-mail et identifiant externe fournis par le service choisi.</li>
            <li>Pour les comptes connectés : statistiques par caractère (réussites, tentatives, date de dernière réponse).</li>
            <li>Stockage local du navigateur (<code>localStorage</code>) : progression de l'invité et thème clair ou sombre. Ces données restent sur ton appareil.</li>
            <li>Cookie de session, nécessaire au fonctionnement du site.</li>
        </ul>
        <p>Le site ne contient ni publicité ni traceur tiers.</p>
    </section>

    <section class="group">
        <h2>Durée de conservation</h2>
        <p>
            Les données d'un compte sont conservées tant que le compte existe, puis supprimées à ta demande.
            Les sauvegardes de la base sont conservées 14 jours.
        </p>
    </section>

    <section class="group">
        <h2>Tes droits</h2>
        <p>
            Conformément au RGPD, tu disposes d'un droit d'accès, de rectification et d'effacement de tes données.
            Pour l'exercer, écris à
            @if ($legal['contact']['email'])
                <a href="mailto:{{ $legal['contact']['email'] }}">{{ $legal['contact']['email'] }}</a>.
            @else
                l'éditeur du site.
            @endif
        </p>
    </section>

    <section class="group">
        <h2>Licence du code</h2>
        <p>
            Le code source est publié sous licence
            <a href="https://polyformproject.org/licenses/noncommercial/1.0.0/" rel="noopener">PolyForm Noncommercial 1.0.0</a> :
            lisible par tous, usage commercial par des tiers interdit.
        </p>
    </section>

    <a class="btn btn--secondary" href="{{ route('home') }}">Retour à l'accueil</a>
@endsection
