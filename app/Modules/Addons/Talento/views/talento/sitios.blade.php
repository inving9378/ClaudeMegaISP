@extends('core-layout::master')
@section('title', 'Talento — Sitios de Trabajo')
@section('content')
<div class="page-title-box"><h4 class="mb-0">Talento &mdash; Ubicaciones de Checada</h4></div>
<div><talento-sitios :puede-administrar="{{ auth()->user()->can('talento.work_sites.manage') ? 'true' : 'false' }}" :puede-redes="{{ \App\Modules\Addons\Talento\Support\Actor::for(auth()->user())->esSuperAdminTalento() ? 'true' : 'false' }}"></talento-sitios></div>
@endsection
