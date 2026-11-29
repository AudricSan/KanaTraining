@extends('errors.minimal')

@section('title', __('Un problème de notre côté'))
@section('page', 'narrow')

@section('content')
    @include('errors._body', ['code' => 500, 'mascot' => 'http500', 'title' => __('Un problème de notre côté'), 'text' => __('Quelque chose s\'est mal passé. Ta progression est enregistrée ; réessaie dans quelques instants.')])
@endsection
