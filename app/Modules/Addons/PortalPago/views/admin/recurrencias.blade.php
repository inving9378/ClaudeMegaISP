@extends('core-layout::master')

@section('title', 'Recurrencias de Pago')

@section('styles')
    <link rel="stylesheet" href="{{ asset('plugins/quasar/extras/bootstrap-icons/bootstrap-icons.css') }}">
@endsection

@section('content')
    <div>
        <pagos-recurrencias></pagos-recurrencias>
    </div>
@endsection
