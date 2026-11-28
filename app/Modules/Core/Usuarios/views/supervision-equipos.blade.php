@extends('core-layout::master')

@section('title', 'Supervisión — Equipos')

@section('content')
    <supervision-equipos
        :puede-asignar="{{ auth()->user()->can('supervision.asignar') ? 'true' : 'false' }}" />
@endsection
