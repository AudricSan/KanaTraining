@extends('layouts.app')

@section('title', __('Accueil'))

@section('content')
    @php
        // Récapitulatif rendu côté serveur (valable sans JavaScript) ; home.js le tient à jour ensuite.
        $allSets = collect($groups)->flatMap(fn ($g) => $g['sets']);
        $chosen = $allSets->whereIn('key', $selected);
        $charCount = $chosen->sum('count');
        $modeLabel = \App\Exercise\HomeCatalog::modeLabel($mode);
        $sizeLabel = \App\Exercise\HomeCatalog::sizeLabel($size);
        $charsLabel = trans_choice(':count caractère|:count caractères', $charCount);
        $setsLabel = trans_choice(':count jeu|:count jeux', $chosen->count());
        $modes = [
            'saisie' => ['demo' => 'あ → a', 'title' => __('Saisie'), 'text' => __('Tu tapes la lecture du caractère affiché.')],
            'qcm' => ['demo' => 'あ → ①', 'title' => __('QCM'), 'text' => __('Tu choisis la lecture parmi 4.')],
            'inverse' => ['demo' => 'a → ⓐ', 'title' => __('Inverse'), 'text' => __('Tu choisis le caractère parmi 4.')],
        ];
    @endphp

    <div class="hero">
        <div>
            <h1>{{ __('Entraîne-toi aux kana et aux kanji') }}</h1>
            <p class="lead">{{ __('Lance une session en un clic, ou compose la tienne. Tu peux commencer sans compte.') }}</p>
        </div>
        {{-- Héros d'accueil (D25) : salut pour un visiteur, étirement pour un compte connecté. --}}
        <x-mascot :context="auth()->check() ? 'setire' : 'salut_accueil'" class="mascot--hero" eager />
    </div>

    {{-- États (maquette etats.html) : session expirée en note, erreurs de saisie en alerte avec titre. --}}
    @if ($errors->has('session'))
        <div class="card note" role="status">
            <x-mascot context="pointeuse_horloge" class="mascot--note" />
            <div>
                <strong>{{ __('Ta session a expiré.') }}</strong>
                <p class="muted">{{ $errors->first('session') }}</p>
            </div>
        </div>
    @endif
    @if ($errors->any() && $errors->keys() !== ['session'])
        <div class="alert alert--error" role="alert">
            <div>
                <strong>{{ __('Il manque une information.') }}</strong>
                <ul>
                    @foreach (collect($errors->messages())->except('session')->flatten() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @unless ($hasSets)
        <div class="empty">
            <x-mascot context="recherche_vide" class="mascot--empty" />
            <p>{{ __("Aucun jeu de caractères n'est disponible pour le moment.") }}</p>
            <p class="hint">{{ __('Lance php artisan characters:import pour importer les caractères.') }}</p>
        </div>
    @else
        @if ($resume)
            <section class="resume card" aria-labelledby="resume-t">
                <div class="resume__txt">
                    <p class="resume__k">{{ __('Reprendre') }}</p>
                    <h2 id="resume-t">{{ $resume['title'] }}</h2>
                    <p class="muted">{{ $resume['details'] }}</p>
                </div>
                <form method="POST" action="{{ route('exercise.start') }}">
                    @csrf
                    @foreach ($resume['set_keys'] as $key)
                        <input type="hidden" name="set_keys[]" value="{{ $key }}">
                    @endforeach
                    <input type="hidden" name="mode" value="{{ $resume['mode'] }}">
                    <input type="hidden" name="size" value="{{ $resume['size'] }}">
                    <button type="submit" class="btn btn--primary">{{ __('Commencer') }} <span aria-hidden="true">→</span></button>
                </form>
            </section>
        @endif

        @if ($goals)
            <section class="goals-wrap" aria-labelledby="goals-t">
                <h2 id="goals-t" class="h-sm">{{ __('Que veux-tu faire ?') }}</h2>
                <ul class="goals">
                    @foreach ($goals as $goal)
                        <li>
                            <form method="POST" action="{{ route('exercise.start') }}">
                                @csrf
                                @foreach ($goal['set_keys'] as $key)
                                    <input type="hidden" name="set_keys[]" value="{{ $key }}">
                                @endforeach
                                <input type="hidden" name="mode" value="{{ $goal['mode'] }}">
                                <input type="hidden" name="size" value="{{ $goal['size'] }}">
                                <button type="submit" class="goal">
                                    <span class="goal__g" lang="ja" aria-hidden="true">{{ $goal['glyph'] }}</span>
                                    <span class="goal__t">
                                        <strong>{{ $goal['title'] }}</strong>
                                        <small>{{ $goal['summary'] }}</small>
                                    </span>
                                    <span class="goal__go" aria-hidden="true">→</span>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <details class="custom" @if ($customOpen) open @endif>
            <summary>
                <span class="custom__t">{{ __('Personnaliser ma session') }}</span>
                <span class="custom__s muted">{{ __('jeux de caractères, mode, nombre de questions') }}</span>
                <span class="custom__c" aria-hidden="true"></span>
            </summary>
            <form class="home" method="POST" action="{{ route('exercise.start') }}" data-home-form
                  data-locale="{{ app()->getLocale() }}"
                  data-chars-tpl="{{ __(':count caractère|:count caractères') }}"
                  data-sets-tpl="{{ __(':count jeu|:count jeux') }}"
                  data-none="{{ __('Aucun') }}"
                  data-none-line="{{ __('Aucun jeu choisi') }}">
                @csrf
                <div class="config">
                    <fieldset class="step">
                        <legend><span class="step__n" aria-hidden="true">1</span> {{ __('Quoi réviser ?') }}</legend>
                        <p class="hint">{{ __('Plusieurs choix possibles') }}</p>
                        <div class="matrix">
                            @foreach ($groups as $group)
                                <div class="matrix__row" role="group" aria-label="{{ $group['title'] }}">
                                    <h3>{{ $group['title'] }}</h3>
                                    <div class="matrix__cells">
                                        @foreach ($group['sets'] as $set)
                                            <label class="chip">
                                                <input type="checkbox" name="set_keys[]" value="{{ $set['key'] }}"
                                                       data-count="{{ $set['count'] }}" data-label="{{ $set['label'] }}"
                                                       @checked(in_array($set['key'], $selected, true))>
                                                <span>
                                                    <b>{{ $set['variant'] }}</b>
                                                    <i lang="ja" aria-hidden="true">{{ $set['sample'] }}</i>
                                                    <small>{{ trans_choice(':count caractère|:count caractères', $set['count']) }}</small>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="step-pair">
                        <fieldset class="step">
                            <legend><span class="step__n" aria-hidden="true">2</span> {{ __('Comment répondre ?') }}</legend>
                            <div class="tiles">
                                @foreach ($modes as $value => $info)
                                    <label class="tile">
                                        <input type="radio" name="mode" value="{{ $value }}" data-label="{{ $info['title'] }}" @checked($mode === $value)>
                                        <span>
                                            <span class="demo" lang="ja" aria-hidden="true">{{ $info['demo'] }}</span>
                                            <strong>{{ $info['title'] }}</strong>
                                            <small>{{ $info['text'] }}</small>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <fieldset class="step">
                            <legend><span class="step__n" aria-hidden="true">3</span> {{ __('Combien de questions ?') }}</legend>
                            <div class="seg">
                                @foreach (['10', '20', 'libre'] as $value)
                                    <label>
                                        <input type="radio" name="size" value="{{ $value }}"
                                               data-label="{{ \App\Exercise\HomeCatalog::sizeLabel($value) }}" @checked($size === $value)>
                                        <span>{{ $value === 'libre' ? __('Libre') : $value }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <p class="hint">{{ __('En mode libre, tu termines quand tu veux.') }}</p>
                        </fieldset>
                    </div>
                </div>

                <aside class="summary" aria-label="{{ __('Récapitulatif de la session') }}">
                    <h2>{{ __('Ta session') }}</h2>
                    <dl>
                        <div><dt>{{ __('Jeux') }}</dt><dd data-sum="sets" @class(['muted' => $chosen->isEmpty()])>{{ $chosen->isEmpty() ? __('Aucun') : $chosen->pluck('label')->implode(', ') }}</dd></div>
                        <div><dt>{{ __('Caractères') }}</dt><dd data-sum="count" @class(['muted' => $chosen->isEmpty()])>{{ $charCount }}</dd></div>
                        <div><dt>{{ __('Mode') }}</dt><dd data-sum="mode">{{ $modeLabel }}</dd></div>
                        <div><dt>{{ __('Questions') }}</dt><dd data-sum="size">{{ $sizeLabel }}</dd></div>
                    </dl>
                    <p class="summary__line">
                        <strong data-sum="line-main">{{ $chosen->isEmpty() ? __('Aucun jeu choisi') : $charsLabel }}</strong><span data-sum="line-rest">{{ $chosen->isEmpty() ? '' : ' · '.$setsLabel }} · {{ $modeLabel }} · {{ $sizeLabel }}</span>
                    </p>
                    <button type="submit" class="btn btn--primary btn--block" data-sum-submit aria-describedby="aide-jeux">{{ __('Commencer') }}</button>
                    <p class="hint" id="aide-jeux" role="status" data-sum-hint data-text="{{ __('Choisis au moins un jeu de caractères pour commencer.') }}">{{ $chosen->isEmpty() ? __('Choisis au moins un jeu de caractères pour commencer.') : '' }}</p>
                </aside>
            </form>
        </details>
    @endunless
@endsection
