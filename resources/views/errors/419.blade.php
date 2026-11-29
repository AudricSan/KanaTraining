@extends('layouts.app')

@section('title', __('Page expirée'))
@section('page', 'narrow')

@section('content')
    @include('errors._body', ['code' => 419, 'mascot' => 'pointeuse_horloge', 'title' => __('Page expirée'), 'text' => __('Ton formulaire a expiré. Recharge la page puis réessaie.')])
@endsection
