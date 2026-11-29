@extends('layouts.app')

@section('title', $feedback['correct'] ? 'Juste' : 'Faux')

@section('content')
    <div class="feedback {{ $feedback['correct'] ? 'feedback--ok' : 'feedback--ko' }}" role="status" aria-live="polite" tabindex="-1" data-autofocus
        @guest data-progress-answer data-character-id="{{ $feedback['characterId'] }}" data-correct="{{ $feedback['correct'] ? 1 : 0 }}" data-event="{{ $feedback['seed'] }}:{{ $etape }}:{{ $feedback['rang'] }}" @endguest>
        <h1>{{ $feedback['correct'] ? 'Juste !' : 'Faux' }}</h1>
    </div>

    <p class="prompt"{!! \App\Support\Japanese::attr($feedback['prompt']) !!}>{{ $feedback['prompt'] }}</p>

    <dl class="answers">
        <dt>Ta réponse</dt>
        <dd{!! \App\Support\Japanese::attr($feedback['response']) !!}>{{ $feedback['response'] }}</dd>
        @unless ($feedback['correct'])
            <dt>{{ count($feedback['expected']) > 1 ? 'Réponses attendues' : 'Réponse attendue' }}</dt>
            <dd{!! \App\Support\Japanese::attrAny($feedback['expected']) !!}>{{ implode(', ', $feedback['expected']) }}</dd>
        @endunless
    </dl>

    @if ($finished)
        <a class="btn btn--primary btn--block" href="{{ route('exercise.recap') }}">Voir le récapitulatif</a>
    @else
        <a class="btn btn--primary btn--block" href="{{ route('exercise.show') }}" data-next>Suivant</a>
    @endif

    @if ($size === null && ! $finished)
        <form method="POST" action="{{ route('exercise.finish') }}" class="stack">
            @csrf
            <input type="hidden" name="etape" value="{{ $etape }}">
            <button type="submit" class="btn btn--secondary btn--block">Terminer</button>
        </form>
    @endif
@endsection
