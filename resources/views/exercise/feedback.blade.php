@extends('layouts.app')

@section('title', $feedback['correct'] ? __('Juste') : __('Faux'))
@section('page', 'narrow')

@section('content')
    @php
        $correct = $feedback['correct'];
        $romaji = $feedback['romaji'];
        $hasChoices = $feedback['mode'] !== 'saisie';
        $inverse = $feedback['mode'] === 'inverse';
        $expected = $feedback['expected'];
        $long = $feedback['mode'] === 'qcm' && collect($feedback['choices'])->contains(fn ($c) => mb_strlen($c) > 6);
        $legend = $inverse ? __('Quel est le bon caractère ?') : __('Quelle est la bonne lecture ?');
        $japanese = fn (string $text) => \App\Support\Japanese::attrReading($text, $romaji);

        // Annonce pour les lecteurs d'écran (région role="status", visuellement masquée).
        if ($correct) {
            $announce = __('Juste !');
        } elseif ($inverse) {
            $announce = __('Faux. La bonne réponse est le caractère :answer.', ['answer' => $expected[0]]);
        } elseif ($hasChoices) {
            $announce = __('Faux. La bonne réponse est la lecture :answer.', ['answer' => $expected[0]]);
        } else {
            $announce = __('Faux. Voici la bonne réponse.');
        }
    @endphp
    <div class="run">
        @include('exercise._top', ['current' => $feedback['rang'] + 1, 'size' => $size, 'etape' => $etape])
        @include('exercise._glyph', ['prompt' => $feedback['prompt'], 'state' => $correct ? 'ok' : 'ko', 'romaji' => $romaji])

        <div class="answer">
            @if ($hasChoices)
                <fieldset class="choices{{ $long ? ' choices--long' : '' }}" disabled>
                    <legend>{{ $legend }}</legend>
                    @foreach ($feedback['choices'] as $i => $choice)
                        @php
                            $isRight = $i === $feedback['correctChoice'];
                            $isGiven = $i === $feedback['chosen'];
                            $state = $isRight ? 'ok' : ($isGiven ? 'ko' : 'dim');
                        @endphp
                        <div class="choice{{ $inverse ? ' choice--glyph' : '' }} choice--{{ $state }}" aria-disabled="true"{!! $japanese($choice) !!}>
                            <span class="key" aria-hidden="true">{{ $i + 1 }}</span>{{ $choice }}
                            @if ($isRight || $isGiven)
                                <span class="mark mark--{{ $state }}">
                                    @include('exercise._icon', ['ok' => $isRight])
                                    <span class="sr-only">{{ $isRight ? ($isGiven ? __('Bonne réponse, celle que tu as choisie') : __('Bonne réponse')) : __('Ta réponse (fausse)') }}</span>
                                </span>
                            @endif
                        </div>
                    @endforeach
                </fieldset>
            @else
                <p class="field-label">{{ __('Ta réponse') }}</p>
                <div class="input-result input-result--{{ $correct ? 'ok' : 'ko' }}">
                    <span class="input-result__v"{!! $japanese($feedback['response']) !!}>{{ $feedback['response'] }}</span>
                    @include('exercise._icon', ['ok' => $correct])
                    <span class="sr-only">{{ $correct ? __('Juste') : __('Faux') }}</span>
                </div>
                @unless ($correct)
                    <p class="correction">
                        <span class="correction__l">{{ __('Correction') }}</span>
                        <span class="correction__v">
                            @include('exercise._icon', ['ok' => true])
                            <strong{!! $japanese($expected[0]) !!}>{{ $expected[0] }}</strong>
                            @if (count($expected) > 1)
                                <span class="muted">{{ __('ou') }} {{ implode(', ', array_slice($expected, 1)) }}</span>
                            @endif
                        </span>
                    </p>
                @endunless
            @endif

            <p class="sr-only" role="status" aria-live="polite"
                @guest data-progress-answer data-character-id="{{ $feedback['characterId'] }}" data-correct="{{ $correct ? 1 : 0 }}" data-event="{{ $feedback['seed'] }}:{{ $etape }}:{{ $feedback['rang'] }}" @endguest>{{ $announce }}</p>

            @if ($finished)
                <a class="btn btn--primary btn--block" href="{{ route('exercise.recap') }}" autofocus data-autofocus>{{ __('Voir le récapitulatif') }} <span class="kbd" aria-hidden="true">{{ __('Entrée') }}</span></a>
            @else
                <a class="btn btn--primary btn--block" href="{{ route('exercise.show') }}" autofocus data-autofocus data-next>{{ __('Suivant') }} <span class="kbd" aria-hidden="true">{{ __('Entrée') }}</span></a>
            @endif
        </div>
    </div>
@endsection
