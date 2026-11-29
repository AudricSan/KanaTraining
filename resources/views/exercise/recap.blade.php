@extends('layouts.app')

@section('title', 'Récapitulatif')

@section('content')
    @guest
        <div hidden data-progress-session data-mode="{{ $mode }}" data-size="{{ $size }}" data-started-at="{{ $startedAt }}" data-ended-at="{{ $endedAt }}" data-answered="{{ $answered }}" data-correct="{{ $correct }}" data-event="{{ $eventKey }}"></div>
    @endguest

    <h1>Récapitulatif</h1>

    <p class="score" data-autofocus tabindex="-1">
        <span class="score-value">{{ $correct }}/{{ $answered }}</span>
        <span class="score-percent">{{ $percent }} %</span>
    </p>

    @if (count($mistakes) > 0)
        <h2>Erreurs</h2>
        <table class="table">
            <thead>
                <tr><th scope="col">Caractère</th><th scope="col">Ta réponse</th><th scope="col">Attendue</th></tr>
            </thead>
            <tbody>
                @foreach ($mistakes as $result)
                    <tr>
                        <th scope="row"{!! \App\Support\Japanese::attr($result->question->prompt) !!}>{{ $result->question->prompt }}</th>
                        <td{!! \App\Support\Japanese::attr($result->response) !!}>{{ $result->response }}</td>
                        <td{!! \App\Support\Japanese::attrAny($result->question->acceptedAnswers) !!}>{{ implode(', ', $result->question->acceptedAnswers) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="alert alert--ok">Aucune erreur, bravo !</p>
    @endif

    <div class="stack">
        @if (count($mistakes) > 0)
            <form method="POST" action="{{ route('exercise.retry') }}">
                @csrf
                <input type="hidden" name="etape" value="{{ $etape }}">
                <button type="submit" class="btn btn--primary btn--block">Relancer sur les erreurs</button>
            </form>
        @endif
        <a class="btn btn--secondary btn--block" href="{{ route('home') }}">Nouvelle session</a>
    </div>
@endsection
