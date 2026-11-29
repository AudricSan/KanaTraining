{{-- Mascotte décorative (D25, D26) : alt vide, dimensions réservées, rien si aucune image n'existe. Jamais sur question ni retour (D19). --}}
@props(['context', 'eager' => false])
@php($image = rescue(fn () => app(\App\Support\Mascot::class)->image($context), null, false))
@if ($image)
    <img {{ $attributes->class('mascot') }} src="{{ asset($image['path']) }}" alt="" width="{{ $image['width'] }}" height="{{ $image['height'] }}" decoding="async"@unless ($eager) loading="lazy"@endunless>
@endif
