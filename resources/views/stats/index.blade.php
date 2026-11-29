@extends('layouts.app')

@section('title', __('Statistiques'))
@section('page', 'mid')

@section('content')
    @php
        $fmt = \App\Support\Format::class;
        // Pastille « taux » : rouge sous 50 %, vert à partir de 90 % (jamais seule : le pourcentage est écrit).
        $level = fn (int $percent) => $percent < 50 ? ' rate--low' : ($percent >= 90 ? ' rate--high' : '');
    @endphp

    <div class="stack stack--loose">
        <h1>{{ __('Statistiques') }}</h1>

        @if ($stats['characters'] === 0)
            <div class="empty">
                <x-mascot context="boite_vide" class="mascot--empty" />
                <h2 data-autofocus tabindex="-1">{{ __('Aucune réponse enregistrée pour l\'instant') }}</h2>
                <p class="muted">{{ __('Lance une session : tes statistiques apparaîtront ici.') }}</p>
                <a class="btn btn--primary" href="{{ route('home') }}">{{ __('Commencer') }}</a>
            </div>
        @else
            <p class="lead lead--flush" data-autofocus tabindex="-1">{{ __('Les caractères les plus faibles passent en premier : ce sont eux que tu verras le plus souvent.') }}</p>

            <div class="tiles-stats">
                <div class="card stat"><b>{{ $fmt::number($stats['characters']) }}</b><span>{{ trans_choice('caractère travaillé|caractères travaillés', $stats['characters']) }}</span></div>
                <div class="card stat"><b>{{ $fmt::number($stats['attempts']) }}</b><span>{{ trans_choice('essai|essais', $stats['attempts']) }}</span></div>
                <div class="card stat"><b>{{ $fmt::percent($stats['percent']) }}</b><span>{{ __('de réussite') }}</span></div>
            </div>

            @foreach ($stats['sets'] as $set)
                <section class="stack" aria-labelledby="set-{{ $loop->index }}">
                    <h2 id="set-{{ $loop->index }}">
                        {{ $set['label'] }}
                        @if ($set['unseen'] > 0)
                            <span class="muted h2-note">— {{ trans_choice(':count jamais vu|:count jamais vus', $set['unseen'], ['count' => $fmt::number($set['unseen'])]) }}</span>
                        @endif
                    </h2>
                    <div class="table-wrap" tabindex="0" role="region" aria-label="{{ __('Statistiques : :set', ['set' => $set['label']]) }}">
                        <table class="table">
                            <caption class="sr-only">{{ __('Statistiques par caractère : :set', ['set' => $set['label']]) }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Caractère') }}</th>
                                    <th scope="col" class="num">{{ __('Essais') }}</th>
                                    <th scope="col" class="num">{{ __('Réussites') }}</th>
                                    <th scope="col" class="num">{{ __('Taux') }}</th>
                                    <th scope="col">{{ __('Dernière') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($set['rows'] as $row)
                                    <tr>
                                        <th scope="row" class="c"{!! \App\Support\Japanese::attr($row['character']) !!}>{{ $row['character'] }}</th>
                                        <td class="num">{{ $fmt::number($row['attempts']) }}</td>
                                        <td class="num">{{ $fmt::number($row['successes']) }}</td>
                                        <td>
                                            <div class="rate{{ $level($row['percent']) }}">
                                                <span class="num">{{ $fmt::percent($row['percent']) }}</span>
                                                <progress class="meter" max="100" value="{{ $row['percent'] }}" aria-hidden="true"></progress>
                                            </div>
                                        </td>
                                        <td>
                                            @if ($row['last_answered_at'])
                                                <span class="last last--{{ $row['last_correct'] ? 'ok' : 'ko' }}">
                                                    <span aria-hidden="true">{{ $row['last_correct'] ? '✓' : '✗' }}</span>
                                                    {{ $row['last_correct'] ? __('juste') : __('faux') }}
                                                </span>
                                                <time class="muted" datetime="{{ $row['last_answered_at']->toDateString() }}">{{ $fmt::date($row['last_answered_at']) }}</time>
                                            @else
                                                <span aria-hidden="true">—</span><span class="sr-only">{{ __('Aucune réponse') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        @endif
    </div>
@endsection
