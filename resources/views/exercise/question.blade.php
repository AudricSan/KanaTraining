@extends('layouts.app')

@section('title', __('Question'))
@section('page', 'narrow')

@section('content')
    @php
        $number = $rang + 1;
        $legend = $question->mode->value === 'inverse' ? __('Quel est le bon caractère ?') : __('Quelle est la bonne lecture ?');
        $long = $question->mode->value === 'qcm' && collect($question->choices)->contains(fn ($c) => mb_strlen($c) > 6);
        $error = $errors->first('reponse');
    @endphp
    <div class="run">
        @include('exercise._top', ['current' => $number, 'size' => $size, 'etape' => $etape])
        @include('exercise._glyph', ['prompt' => $question->prompt, 'state' => '', 'romaji' => $romaji])

        <form method="POST" action="{{ route('exercise.answer') }}" class="answer" data-exercise-form>
            @csrf
            <input type="hidden" name="etape" value="{{ $etape }}">
            <input type="hidden" name="rang" value="{{ $rang }}">

            @if ($question->mode->hasChoices())
                <fieldset class="choices{{ $long ? ' choices--long' : '' }}"@if ($error !== '') aria-describedby="erreur-reponse" @endif>
                    <legend>{{ $legend }}</legend>
                    @foreach ($question->choices as $i => $choice)
                        <button type="submit" name="choix" value="{{ $i }}" class="choice{{ $question->mode->value === 'inverse' ? ' choice--glyph' : '' }}" data-choice-key="{{ $i + 1 }}"{!! \App\Support\Japanese::attrReading($choice, $romaji) !!}>
                            <span class="key" aria-hidden="true">{{ $i + 1 }}</span>{{ $choice }}
                        </button>
                    @endforeach
                </fieldset>
                @if ($error !== '')
                    <p class="field-error" id="erreur-reponse" role="alert">@include('exercise._icon', ['ok' => false])<span>{{ $error }}</span></p>
                @endif
                <p class="hint" data-js-only hidden>{{ __('Raccourcis clavier : touches 1 à 4.') }}</p>
            @else
                <label class="field-label" for="reponse">{{ __('Lecture (romaji, kana ou signification)') }}</label>
                <input id="reponse" name="reponse" type="text" class="input" autocomplete="off" autocapitalize="none"
                       autocorrect="off" spellcheck="false" required autofocus data-autofocus
                       @if ($error !== '') aria-invalid="true" aria-describedby="erreur-reponse" @endif>
                @if ($error !== '')
                    <p class="field-error" id="erreur-reponse" role="alert">@include('exercise._icon', ['ok' => false])<span>{{ $error }}</span></p>
                @endif
                <button type="submit" class="btn btn--primary btn--block">{{ __('Valider') }} <span class="kbd" aria-hidden="true">{{ __('Entrée') }}</span></button>
            @endif
        </form>
    </div>
@endsection
