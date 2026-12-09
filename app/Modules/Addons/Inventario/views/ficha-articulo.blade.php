@extends('core-layout::master')

@section('title', $articuloId ? 'Ficha de artículo' : 'Nuevo artículo')

@section('content')
    {{-- #2518: ficha de artículo en pantalla completa (clave inventario.ficha_articulo_completa). --}}
    <ficha-articulo :articulo_id="{{ (int) $articuloId }}"></ficha-articulo>
@endsection
