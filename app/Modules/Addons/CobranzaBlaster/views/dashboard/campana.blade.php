@extends('core-layout::master')

@section('title')
    Campaña · {{ $campana['nombre'] }}
@endsection

@section('content')
    {{-- 6-dic: la página de una campaña («Ver» en la lista de Campañas, se abre en otra pestaña). --}}
    @php
        $migas = [['title' => 'Inicio'], ['title' => 'Campañas/Blaster'], ['title' => 'Campañas'], ['title' => $campana['nombre'], 'active' => 'active']];
    @endphp
    <Breadcrumb :list='@json($migas)'></Breadcrumb>
    <div>
        <cobranza-dashboard
            base-url="{{ url('/cobranza/dashboard') }}"
            grabaciones-url="{{ url('/voip/grabaciones') }}"
            campanas-url="{{ url('/cobranza/campanas') }}"
            voip-url="{{ url('/cobranza/voip') }}"
            :puede-escuchar="{{ $puedeEscuchar ? 'true' : 'false' }}"
            :campana='@json($campana)'
        ></cobranza-dashboard>
    </div>
@endsection
