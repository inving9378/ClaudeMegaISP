@extends('core-layout::master')

@section('content')
    @if(config('inventario.proveedor_ficha_habilitado'))
        {{-- #2539: con la clave encendida, acceso a la ficha nueva (convive con esta vista). --}}
        <div class="px-3 pt-3" style="text-align:right">
            <a href="{{ url('/inventory/proveedores/ficha/' . $supplier->id) }}" style="background:#1E88E5;color:#fff;border-radius:6px;padding:7px 14px;text-decoration:none;font-size:13px">Ver ficha con «Por recoger»</a>
        </div>
    @endif
    <supplier-show :supplier="{{ $supplier }}"></supplier-show>
@endsection
