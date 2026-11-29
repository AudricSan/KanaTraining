@extends('layouts.app')

@php
    $hasMistakes = count($mistakes) > 0;
    // Caractères distincts à revoir (en session libre, un même caractère peut être raté plusieurs fois).
    // Pose de mascotte (D25, D34) : fête si tout est juste, content après une relance, encouragement sinon.
    $pose = ! $hasMistakes ? 'fete_jalon' : ($etape > 0 ? 'heureux' : 'encourage');
    $toReview = collect($mistakes)->pluck('question.characterId')->unique()->count();
@endphp

@section('title', __('Récapitulatif'))
@section('page', $hasMistakes ? 'mid' : 'narrow')

@section('content')
    @guest
        <div hidden data-progress-session data-mode="{{ $mode }}" data-size="{{ $size }}" data-started-at="{{ $startedAt }}" data-ended-at="{{ $endedAt }}" data-answered="{{ $answered }}" data-correct="{{ $correct }}" data-event="{{ $eventKey }}"></div>
    @endguest

    <div class="recap{{ $hasMistakes ? '' : ' recap--perfect' }}">
        <div class="recap__side">
            <h1>
                {{ __('Récapitulatif') }}
                @if ($etape > 0)
                    <span class="badge">{{ __('Relance sur les erreurs') }}</span>
                @endif
            </h1>

            <section class="card score" aria-label="{{ __('Score') }}">
                <x-mascot :context="$pose" class="mascot--score" />
                <span class="score__value" data-autofocus tabindex="-1">{{ $correct }}/{{ $answered }}</span>
                <span class="score__pct">{{ \App\Support\Format::percent($percent) }}</span>
                <progress class="meter" max="100" value="{{ $percent }}" aria-hidden="true"></progress>
            </section>

            @unless ($hasMistakes)
                <p class="alert alert--ok" role="status">{{ __('Aucune erreur, bravo !') }}</p>
            @endunless

            <div class="actions">
                @if ($hasMistakes)
                    <form method="POST" action="{{ route('exercise.retry') }}">
                        @csrf
                        <input type="hidden" name="etape" value="{{ $etape }}">
                        <button type="submit" class="btn btn--primary btn--block">{{ __('Relancer sur les erreurs') }}</button>
                    </form>
                    <a class="btn btn--secondary btn--block" href="{{ route('home') }}">{{ __('Nouvelle session') }}</a>
                @else
                    <a class="btn btn--primary btn--block" href="{{ route('home') }}">{{ __('Nouvelle session') }}</a>
                @endif
            </div>
        </div>

        @if ($hasMistakes)
            <section class="recap__main stack" aria-labelledby="erreurs">
                <h2 id="erreurs">
                    {{ __('Erreurs') }}
                    <span class="muted h2-note">{{ trans_choice(':count caractère à revoir|:count caractères à revoir', $toReview) }}</span>
                </h2>
                <div class="table-wrap" tabindex="0" role="region" aria-label="{{ __('Tableau des erreurs') }}">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Caractère') }}</th>
                                <th scope="col">{{ __('Ta réponse') }}</th>
                                <th scope="col">{{ __('Attendue') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($mistakes as $result)
                                <tr>
                                    <th scope="row" class="c"{!! \App\Support\Japanese::attr($result->question->prompt) !!}>{{ $result->question->prompt }}</th>
                                    <td{!! \App\Support\Japanese::attr($result->response) !!}>{{ $result->response }}</td>
                                    <td{!! \App\Support\Japanese::attrAny($result->question->acceptedAnswers) !!}>{{ implode(', ', $result->question->acceptedAnswers) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection
