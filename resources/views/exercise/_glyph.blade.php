{{-- Caractère dans le cadre à quadrillage de calligraphie. $state : '', 'ok' ou 'ko'. --}}
@php
    $japanese = \App\Support\Japanese::contains($prompt);
    $long = ! $japanese && mb_strlen($prompt) > 8;
@endphp
<div class="glyph{{ $state !== '' ? ' glyph--'.$state : '' }}">
    <p class="glyph__c{{ $japanese ? '' : ' glyph__c--text' }}{{ $long ? ' glyph__c--long' : '' }}"{!! \App\Support\Japanese::attrReading($prompt, $romaji) !!}>{{ $prompt }}</p>
</div>
