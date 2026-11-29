{{-- Progression : titre de l'écran (h1, présent à tous les écrans de l'exercice), barre en session à taille fixe, « Terminer » en session libre. --}}
<div class="run__top">
    <h1>
        @if ($size !== null)
            {!! __('Question :current sur :total', ['current' => '<strong>'.($current).'</strong>', 'total' => $size]) !!}
        @else
            {!! __('Question :current', ['current' => '<strong>'.($current).'</strong>']) !!}
        @endif
        @if ($etape > 0)
            <span class="badge">{{ __('Relance sur les erreurs') }}</span>
        @endif
    </h1>
    @if ($size === null)
        <form class="run__end" method="POST" action="{{ route('exercise.finish') }}">
            @csrf
            <input type="hidden" name="etape" value="{{ $etape }}">
            <button type="submit" class="btn btn--sm">{{ __('Terminer la session') }}</button>
        </form>
    @else
        <progress class="meter" max="{{ $size }}" value="{{ $current - 1 }}" aria-label="{{ __('Progression') }}"></progress>
    @endif
</div>
