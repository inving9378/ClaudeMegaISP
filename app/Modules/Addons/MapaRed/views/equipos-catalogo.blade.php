@extends('core-layout::master')

@section('title', 'Mapa de Red — Catálogo de equipos')

@section('content')
    @if(auth()->user()->can('mapa_red_equipos_catalogo_manage'))
        <mapa-red-equipos-catalogo />
    @else
        <div class="alert alert-warning m-3">No tienes permiso para administrar el catálogo de equipos del Mapa de Red.</div>
    @endif
@endsection
