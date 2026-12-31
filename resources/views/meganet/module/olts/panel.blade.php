@extends('core-layout::master')
@section('title')
    OLTs
@endsection

@section('content')
    <Breadcrumb :list=[{title:"Pagina"},{title:"OLTs"}]></Breadcrumb>
    <olts-panel :onus-nuevas="{{ config('olts.pantalla_onus_nueva') ? 'true' : 'false' }}"
        :dashboard-nuevo="{{ config('olts.dashboard_nuevo') ? 'true' : 'false' }}"
        :diagnosticos-nuevos="{{ config('olts.diagnosticos_nuevos') ? 'true' : 'false' }}"
        :desconfiguradas-nuevas="{{ config('olts.desconfiguradas_nuevas') ? 'true' : 'false' }}"
        :configuracion-nueva="{{ config('olts.configuracion_nueva') ? 'true' : 'false' }}" />
    @if (session()->has('message'))
        <Message message="{{ session()->get('message') }}"></Message>
    @endif
@endsection
