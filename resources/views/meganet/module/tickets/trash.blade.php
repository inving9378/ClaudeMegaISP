@extends('core-layout::master')
@section('title') @lang('translation.Dashboard') @endsection

@section('content')
    <Breadcrumb
        :list=[{title:"Ticket"},{title:"Reciclaje",active:"active"}]
    ></Breadcrumb>
    @if(auth()->user()->can('ticket_export_recycling'))
        <boton-exportar-bandeja bandeja="reciclados"></boton-exportar-bandeja>
    @endif
    <Datatable
        module="tickets"
        model="Ticket"
        add="Agregar Ticket"
        list="Listado Ticket Reciclados"
        :filters="[{estado: 'Reciclado'}]"
    ></Datatable>
    @if(session()->has('message'))
        <Message
            message="{{ session()->get('message') }}"
            module="tickets"
        ></Message>
    @endif
@endsection
