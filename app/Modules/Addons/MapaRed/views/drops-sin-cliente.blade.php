@extends('core-layout::master')

@section('title', 'Mapa de Red — Drops sin cliente')

@section('content')
    @if(auth()->user()->can('mapa_red_view'))
        <drops-sin-cliente />
    @else
        <div class="alert alert-warning m-3">No tienes permiso para ver el Mapa de Red.</div>
    @endif
@endsection
