@extends('layouts.app')

@section('title', __('Mentions légales'))
@section('page', 'narrow')

@section('content')
    @php
        // Valeurs de config/legal.php (LEGAL_*) : échappées avant d'entrer dans une phrase qui contient du HTML.
        $unknown = __('Information non communiquée');
        $email = $legal['contact']['email'];
        $mailto = $email ? '<a href="mailto:'.e($email).'">'.e($email).'</a>' : null;
        $link = fn (string $url, string $label) => '<a href="'.e($url).'" rel="noopener">'.e($label).'</a>';
        $contactPage = $legal['contact']['url'] ? $link($legal['contact']['url'], $legal['contact']['url']) : null;
    @endphp

    <article class="prose">
        <h1>{{ __('Mentions légales') }}</h1>

        <section>
            <h2>{{ __('Éditeur') }}</h2>
            <p>
                {{ $legal['publisher']['name'] ?: $unknown }}<br>
                {{ $legal['publisher']['address'] ?: $unknown }}
            </p>
        </section>

        <section>
            <h2>{{ __('Hébergeur') }}</h2>
            <p>
                {{ $legal['host']['name'] ?: $unknown }}<br>
                {{ $legal['host']['address'] ?: $unknown }}
            </p>
        </section>

        <section>
            <h2>{{ __('Contact') }}</h2>
            <p>{!! $contactPage ?? $mailto ?? e($unknown) !!}</p>
        </section>

        <section>
            <h2>{{ __('Données traitées') }}</h2>
            <ul>
                <li>{{ __('Connexion facultative via Google, Discord ou Twitch : nom, adresse e-mail et identifiant externe fournis par le service choisi.') }}</li>
                <li>{{ __('Pour les comptes connectés : statistiques par caractère (réussites, tentatives, date de dernière réponse) et sessions terminées.') }}</li>
                <li>{!! __('Stockage local du navigateur (:storage) : progression de l\'invité, thème clair ou sombre et langue. Ces données restent sur ton appareil.', ['storage' => '<code>localStorage</code>']) !!}</li>
                <li>{{ __('Cookies nécessaires au fonctionnement du site : session et choix de la langue.') }}</li>
            </ul>
            <p>{{ __('Le site ne contient ni publicité ni traceur tiers.') }}</p>
        </section>

        <section>
            <h2>{{ __('Durée de conservation') }}</h2>
            <p>{{ __('Les données d\'un compte sont conservées tant que le compte existe, puis supprimées à ta demande. Les sauvegardes de la base sont conservées 14 jours.') }}</p>
        </section>

        <section>
            <h2>{{ __('Tes droits') }}</h2>
            <p>
                @if ($contactPage)
                    {!! __('Conformément au RGPD, tu disposes d\'un droit d\'accès, de rectification et d\'effacement de tes données. Pour l\'exercer, utilise la page de contact : :contact.', ['contact' => $contactPage]) !!}
                @elseif ($mailto)
                    {!! __('Conformément au RGPD, tu disposes d\'un droit d\'accès, de rectification et d\'effacement de tes données. Pour l\'exercer, écris à :contact.', ['contact' => $mailto]) !!}
                @else
                    {{ __('Conformément au RGPD, tu disposes d\'un droit d\'accès, de rectification et d\'effacement de tes données. Pour l\'exercer, écris à l\'éditeur du site.') }}
                @endif
            </p>
        </section>

        <section>
            <h2>{{ __('Licence du code') }}</h2>
            <p>{!! __('Le code source est publié sous licence :license : libre d’utilisation, de modification et de redistribution, à condition de publier le code de toute version modifiée, y compris lorsqu’elle est proposée en ligne.', ['license' => $link('https://www.gnu.org/licenses/agpl-3.0.html', 'GNU AGPL 3.0')]) !!}</p>
            @if (config('app.source_url'))
                <p>{!! __('Code source de ce service : :url', ['url' => $link(config('app.source_url'), config('app.source_url'))]) !!}</p>
            @endif
        </section>

        <section>
            <h2>{{ __('Données pédagogiques') }}</h2>
            <ul>
                <li>{!! __('Significations des kanji : KANJIDIC2, © Electronic Dictionary Research and Development Group, licence :license, :url ; les significations anglaises et françaises en sont dérivées.', [
                    'license' => $link('https://creativecommons.org/licenses/by-sa/4.0/', 'CC BY-SA 4.0'),
                    'url' => $link('https://www.edrdg.org/wiki/index.php/KANJIDIC_Project', 'https://www.edrdg.org/wiki/index.php/KANJIDIC_Project'),
                ]) !!}</li>
                <li>{!! __('Lectures on et kun des kanji : KANJIDIC2 (même attribution et même licence), obtenues via :source.', ['source' => $link('https://kanjiapi.dev', 'kanjiapi.dev')]) !!}</li>
                <li>{!! __('Listes de kanji JLPT N5 à N1 : :author, :site, licence CC BY, récupérées via le dépôt JLPT_Vocabulary de Bluskyo (licence MIT).', [
                    'author' => e('Jonathan Waller'),
                    'site' => $link('https://www.tanos.co.uk/jlpt/', 'tanos.co.uk'),
                ]) !!}</li>
            </ul>
        </section>

        <section>
            <h2>{{ __('Police de caractères') }}</h2>
            <p>{!! __('Noto Sans JP (Google / Adobe), licence :license, auto-hébergée : aucune requête vers un service de polices externe.', ['license' => $link('https://openfontlicense.org/', 'SIL Open Font License 1.1 (OFL 1.1)')]) !!}</p>
        </section>

        <a class="btn btn--secondary" href="{{ route('home') }}">{{ __('Retour à l\'accueil') }}</a>
    </article>
@endsection
