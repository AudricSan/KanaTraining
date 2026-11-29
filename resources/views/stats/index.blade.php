@extends('layouts.app')

@section('title', 'Statistiques')

@section('content')
    <h1>Statistiques</h1>

    @if ($stats['characters'] === 0)
        <p class="alert">Aucune réponse enregistrée pour l'instant. Lance une session : tes statistiques apparaîtront ici.</p>
        <a class="btn btn--primary btn--block" href="{{ route('home') }}">Commencer</a>
    @else
        <p class="hint" data-autofocus tabindex="-1">
            {{ $stats['characters'] }} caractère(s) travaillé(s), {{ $stats['attempts'] }} réponse(s),
            {{ $stats['percent'] }} % de réussite. Les caractères les plus faibles sortent plus souvent dans tes sessions.
        </p>

        @foreach ($stats['sets'] as $set)
            <section class="group">
                <h2>{{ $set['label'] }}</h2>
                @if ($set['unseen'] > 0)
                    <p class="hint">{{ $set['unseen'] }} caractère(s) pas encore vu(s).</p>
                @endif
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Caractère</th>
                            <th scope="col">Réussites</th>
                            <th scope="col">Taux</th>
                            <th scope="col">Dernière réponse</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($set['rows'] as $row)
                            <tr>
                                <th scope="row"{!! \App\Support\Japanese::attr($row['character']) !!}>{{ $row['character'] }}</th>
                                <td>{{ $row['successes'] }}/{{ $row['attempts'] }}</td>
                                <td>{{ $row['percent'] }} %</td>
                                <td>
                                    @if ($row['last_answered_at'])
                                        {{ $row['last_answered_at']->format('d/m/Y') }} — {{ $row['last_correct'] ? 'juste' : 'faux' }}
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach
    @endif
@endsection
