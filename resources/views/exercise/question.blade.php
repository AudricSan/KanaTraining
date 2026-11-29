@extends('layouts.app')

@section('title', 'Question')

@section('content')
    <p class="progress">
        Question {{ $rang + 1 }}@if ($size !== null) sur {{ $size }}@endif
        @if ($etape > 0) <span class="badge">Relance sur les erreurs</span> @endif
    </p>

    @if ($errors->any())
        <div class="alert alert--error" role="alert">{{ $errors->first() }}</div>
    @endif

    <p class="prompt"{!! \App\Support\Japanese::attr($question->prompt) !!}>{{ $question->prompt }}</p>

    <form method="POST" action="{{ route('exercise.answer') }}" class="stack" data-exercise-form>
        @csrf
        <input type="hidden" name="etape" value="{{ $etape }}">
        <input type="hidden" name="rang" value="{{ $rang }}">

        @if ($question->mode->hasChoices())
            <fieldset class="choices">
                <legend>{{ $question->mode->value === 'inverse' ? 'Quel est le bon caractère ?' : 'Quelle est la bonne lecture ?' }}</legend>
                @foreach ($question->choices as $i => $choice)
                    <button type="submit" name="choix" value="{{ $i }}" class="btn btn--choice" data-choice-key="{{ $i + 1 }}"{!! \App\Support\Japanese::attr($choice) !!}>
                        <span class="key" aria-hidden="true" lang="fr">{{ $i + 1 }}</span>
                        <span class="choice-text">{{ $choice }}</span>
                    </button>
                @endforeach
            </fieldset>
        @else
            <label for="reponse" class="field-label">Lecture (romaji, kana ou signification)</label>
            <input id="reponse" name="reponse" type="text" class="input" autocomplete="off" autocapitalize="none"
                   autocorrect="off" spellcheck="false" required data-autofocus>
            <button type="submit" class="btn btn--primary btn--block">Valider</button>
        @endif
    </form>

    @if ($size === null)
        <form method="POST" action="{{ route('exercise.finish') }}" class="stack">
            @csrf
            <input type="hidden" name="etape" value="{{ $etape }}">
            <button type="submit" class="btn btn--secondary btn--block">Terminer</button>
        </form>
    @endif
@endsection
