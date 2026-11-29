@extends('layouts.app')

@section('title', __('Page introuvable'))
@section('page', 'narrow')

@section('content')
    @include('errors._body', ['code' => 404, 'mascot' => 'http404', 'title' => __('Page introuvable'), 'text' => __('Cette page n\'existe pas ou a été déplacée. Reviens à l\'accueil pour relancer une session.')])
@endsection
