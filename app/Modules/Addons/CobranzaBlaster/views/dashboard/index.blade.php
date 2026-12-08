@extends('core-layout::master')

@section('title')
    Campañas/Blaster · Dashboard
@endsection

@section('content')
    <Breadcrumb :list='[{"title":"Inicio"},{"title":"Campañas/Blaster"},{"title":"Dashboard","active":"active"}]'></Breadcrumb>
    <div>
        <cobranza-dashboard
            base-url="{{ url('/cobranza/dashboard') }}"
            grabaciones-url="{{ url('/voip/grabaciones') }}"
            campanas-url="{{ url('/cobranza/campanas') }}"
            voip-url="{{ url('/cobranza/voip') }}"
            :puede-escuchar="{{ $puedeEscuchar ? 'true' : 'false' }}"
        ></cobranza-dashboard>
    </div>
@endsection
