@extends('layouts.app')

@section('title', __('Trop de requêtes'))
@section('page', 'narrow')

@section('content')
    @include('errors._body', ['code' => 429, 'mascot' => 'court', 'title' => __('Trop de requêtes'), 'text' => __('Tu vas un peu vite. Attends quelques instants avant de réessayer.')])
@endsection
