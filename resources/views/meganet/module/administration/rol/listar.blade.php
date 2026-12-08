@extends('core-layout::master')
@section('title') @lang('translation.Dashboard') @endsection

{{-- Comment --}}
@section('content')
    <Breadcrumb
        :list=[{title:"Pagina"},{title:"Administracion"},{title:"Roles",active:"active"}]
    ></Breadcrumb>
    {{-- 7-dic-2026: «Sincronizar permisos» solo para super-administrator (el servidor rechaza a los demás). --}}
    <listar-rol :puede-sincronizar="{{ auth()->user()?->hasRole('super-administrator') ? 'true' : 'false' }}"></listar-rol>
    @if(session()->has('message'))
        <Message
            message="{{ session()->get('message') }}"
            module="Socio"
        ></Message>
    @endif
@endsection
