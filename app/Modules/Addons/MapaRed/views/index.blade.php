@extends('core-layout::master')

@section('title', 'Mapa de Red')

@section('content')
    @if(auth()->user()->can('mapa_red_view'))
        <meta name="mapared-boton-empalmes" content="{{ config('mapared.boton_empalmes_antiguo') ? '1' : '0' }}">
        <meta name="mapared-rutas-dos-colores" content="{{ config('mapared.rutas_dos_colores') ? '1' : '0' }}">
        <meta name="mapared-estados-cliente" content="{{ json_encode(\App\Support\EstadoCliente::catalogo(), JSON_UNESCAPED_UNICODE) }}">
        <div id="mapared-banderas" hidden
            data-cinta="{{ config('mapared.cinta_habilitada') ? '1' : '0' }}"
            data-ocultar-administrar-clientes="{{ config('mapared.ocultar_administrar_clientes') ? '1' : '0' }}"
            data-bandeja-llegada="{{ config('mapared.bandeja_llegada_habilitada') ? '1' : '0' }}"></div>
        <leaflet-map-red
            usuario-id="{{ auth()->id() }}"
            version-sistema="{{ \App\Models\Release::latest('release_date')->latest('id')->value('version') }}"
            :arbol-esqueleto="{{ config('mapared.arbol.esqueleto') ? 'true' : 'false' }}"
            :orden-capas-enabled="{{ config('mapared.orden_capas') ? 'true' : 'false' }}"
            :flujo-animado-enabled="{{ config('mapared.flujo_animado_enabled') ? 'true' : 'false' }}"
            :franja-drops-enabled="{{ config('mapared.franja_drops_enabled') ? 'true' : 'false' }}"
            flujo-animado-pilot-route-id="{{ config('mapared.flujo_animado_pilot_route_id') }}"
            :flujo-animado-pilots="{{ json_encode(config('mapared.flujo_animado_pilots', [])) }}"
        />
        @if (session()->has('message'))
            <Message message="{{ session()->get('message') }}"></Message>
        @endif
    @endif
@endsection
@push('scripts')
    <script src="https://html2canvas.hertzen.com/dist/html2canvas.min.js"></script>
    <script src="https://unpkg.com/dom-to-image@2.6.0/dist/dom-to-image.min.js"></script>
@endpush
