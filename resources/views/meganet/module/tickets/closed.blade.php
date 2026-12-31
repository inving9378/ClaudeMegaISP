@extends('core-layout::master')
@section('title') @lang('translation.Dashboard') @endsection

@section('content')
    <Breadcrumb
        :list=[{title:"Ticket"},{title:"Cerrados",active:"active"}]
    ></Breadcrumb>
    @if(auth()->user()->can('ticket_export_close'))
        <boton-exportar-bandeja bandeja="cerrados"></boton-exportar-bandeja>
    @endif
    <bandeja-tickets add="Agregar Ticket" list="Listado Ticket Cerrados" :filters="{{ $filters }}"></bandeja-tickets>
    @if(session()->has('message'))
        <Message
            message="{{ session()->get('message') }}"
            module="tickets"
        ></Message>
    @endif
@endsection
