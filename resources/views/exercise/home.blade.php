@extends('layouts.app')

@section('title', 'Accueil')

@section('content')
    <h1>Entraîne-toi aux kana et aux kanji</h1>

    @if ($errors->any())
        <div class="alert alert--error" role="alert">
            <ul>
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('exercise.start') }}" class="stack">
        @csrf

        <fieldset class="card">
            <legend>1. Jeux de caractères</legend>
            <p class="hint">Tu peux en combiner plusieurs.</p>
            @forelse ($groups as $title => $sets)
                <div class="group">
                    <h2>{{ $title }}</h2>
                    @foreach ($sets as $set)
                        <label class="choice">
                            <input type="checkbox" name="set_keys[]" value="{{ $set->key }}" @checked(in_array($set->key, old('set_keys', [])))>
                            <span>{{ $set->label }} <span class="count">({{ $set->active_count }} caractères)</span></span>
                        </label>
                    @endforeach
                </div>
            @empty
                <p>Aucun jeu de caractères n'est importé. Lance <code>php artisan characters:import</code>.</p>
            @endforelse
        </fieldset>

        <fieldset class="card">
            <legend>2. Mode</legend>
            <label class="choice">
                <input type="radio" name="mode" value="saisie" @checked(old('mode', 'saisie') === 'saisie')>
                <span><strong>Saisie</strong> : le caractère s'affiche, tu tapes sa lecture.</span>
            </label>
            <label class="choice">
                <input type="radio" name="mode" value="qcm" @checked(old('mode') === 'qcm')>
                <span><strong>QCM</strong> : le caractère s'affiche, tu choisis sa lecture parmi 4.</span>
            </label>
            <label class="choice">
                <input type="radio" name="mode" value="inverse" @checked(old('mode') === 'inverse')>
                <span><strong>Inverse</strong> : la lecture s'affiche, tu choisis le bon caractère parmi 4.</span>
            </label>
        </fieldset>

        <fieldset class="card">
            <legend>3. Taille de la session</legend>
            <label class="choice">
                <input type="radio" name="size" value="10" @checked(old('size', '10') === '10')>
                <span>10 questions</span>
            </label>
            <label class="choice">
                <input type="radio" name="size" value="20" @checked(old('size') === '20')>
                <span>20 questions</span>
            </label>
            <label class="choice">
                <input type="radio" name="size" value="libre" @checked(old('size') === 'libre')>
                <span>Libre (tu termines quand tu veux)</span>
            </label>
        </fieldset>

        <button type="submit" class="btn btn--primary btn--block">Commencer</button>
    </form>
@endsection
