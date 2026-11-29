@extends('errors.minimal')

@section('title', __('Maintenance en cours'))
@section('page', 'narrow')

@section('content')
    @include('errors._body', ['code' => 503, 'mascot' => 'recherche_vide', 'title' => __('Maintenance en cours'), 'text' => __('Le site revient dans quelques instants. Réessaie bientôt.')])
@endsection
