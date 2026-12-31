@extends('core-layout::master')

@section('content')
    <Breadcrumb :list=[{title:"Pagina"},{title:"Inventario"},{title:"Articulos",active:"active"}]></Breadcrumb>
    <inventory-item-stock-listar :module_id={{ $module_id }} :catalogo="{{ config('inventario.catalogo_tarjetas') ? 'true' : 'false' }}" :ficha="{{ config('inventario.ficha_articulo_completa') ? 'true' : 'false' }}" :puede-crear="{{ \App\Models\InventoryStore::puedeDarDeAltaArticulos(auth()->user()) ? 'true' : 'false' }}" url_base={{ asset('storage/') }}></inventory-item-stock-listar>
    @if (session()->has('message'))
        <Message message="{{ session()->get('message') }}" module="InventoryItemStock"></Message>
    @endif
@endsection
