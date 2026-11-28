@extends('core-layout::master')

@section('title', 'Mapa de Red — Caja')

@section('content')
    {{-- #1660: el permiso de mediciones ya lo exige el controlador; la página pide todo por el código del QR. --}}
    <ficha-caja-movil :caja-id="{{ $cajaId }}" codigo="{{ $codigo }}" />
@endsection
