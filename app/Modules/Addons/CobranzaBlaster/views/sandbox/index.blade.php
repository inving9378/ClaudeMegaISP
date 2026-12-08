@extends('core-layout::master')

@section('title')
    Campañas/Blaster · Sandbox
@endsection

@section('content')
    <Breadcrumb :list='[{"title":"Inicio"},{"title":"Campañas/Blaster"},{"title":"Sandbox","active":"active"}]'></Breadcrumb>
    <div>
        <cobranza-sandbox
            csrf-token="{{ csrf_token() }}"
            base-url="{{ url('/cobranza/sandbox') }}"
            campanas-url="{{ url('/cobranza/campanas') }}"
            grabaciones-url="{{ url('/voip/grabaciones') }}"
            :puede-escuchar="{{ $puedeEscuchar ? 'true' : 'false' }}"
        ></cobranza-sandbox>
    </div>
@endsection
