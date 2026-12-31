@extends('core-layout::master')
@section('title') @lang('translation.Dashboard') @endsection

@section('content')
    <Breadcrumb
        :list=[{title:"Ticket"},{title:"Abiertos",active:"active"}]
    ></Breadcrumb>
    @if(auth()->user()->can('ticket_export_open'))
        <boton-exportar-bandeja bandeja="abiertos"></boton-exportar-bandeja>
    @endif
    <bandeja-tickets add="Agregar Ticket" list="Listado Ticket Abiertos" :filters="{{ $filters }}"></bandeja-tickets>
    @if(session()->has('message'))
        <Message
            message="{{ session()->get('message') }}"
            module="tickets"
        ></Message>
    @endif
@endsection
