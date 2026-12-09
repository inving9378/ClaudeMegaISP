{{--
    #2517 (E1 de #2516) — menú de Inventario ordenado, solo con inventario.tablero_habilitado encendida.
    Orden: Tablero, Almacenes, Artículos, Movimientos, Entregas y custodia, Proveedores, Por reabastecer, Valuación.
    Mismos permisos que el menú de siempre; las pantallas con clave propia (entregas, conteos, por reabastecer)
    solo aparecen si su clave está encendida. «Artículos > Listar» sigue abriendo la pantalla actual.
--}}
@php($u = auth()->user())
@php($verMov = $u->can('inventory_movement_view_inventory_movement'))
@if($u->canAny(['inventory_view_inventory', 'inventory_item_view_inventory_item',
         'inventory_item_type_view_inventory_item_type', 'inventory_movement_view_inventory_movement',
         'inventory_store_view_inventory_store', 'inventory_item_custom_model_view_inventory_item_custom_model',
         'inventory_supplier_view_supplier', 'inventory_supplier_add_supplier',
         'inventory_valuation_view_inventory_valuation']))
<li>
    <a href="javascript: void(0);" class="has-arrow">
        <i data-feather="archive"></i>
        <span data-key="t-inventario">{{ $item->sidebar_label ?? 'Inventario' }}</span>
    </a>
    <ul class="sub-menu" aria-expanded="false">
        @if($u->can('inventory_view_inventory'))
            <li>
                <a href="{{ url('/inventory/tablero') }}">
                    <i data-feather="grid"></i>
                    <span data-key="t-inv-tablero">Tablero</span>
                </a>
            </li>
        @endif
        @if($u->can('inventory_store_view_inventory_store'))
            <li>
                <a href="{{ url('/inventory/inventory_store') }}">
                    <i data-feather="layers"></i>
                    <span data-key="t-almacenes">Almacenes</span>
                </a>
            </li>
        @endif
        @if($u->canAny(['inventory_item_view_inventory_item', 'inventory_item_custom_model_view_inventory_item_custom_model']))
        <li>
            <a href="javascript: void(0);" class="has-arrow">
                <i data-feather="package"></i>
                <span data-key="t-articulos">Artículos</span>
            </a>
            <ul class="sub-menu" aria-expanded="false">
                @if($u->can('inventory_item_view_inventory_item'))
                    <li><a href="{{ url('/inventory/inventory_item_stock') }}"><span data-key="t-articulos-listar"><small><i class="fa fa-fw fa-list"></i></small> Listar</span></a></li>
                    <li><a href="{{ url('/inventory/inventory_item_type') }}"><span data-key="t-tipos-art-listar"><small><i class="fa fa-fw fa-tags"></i></small> Tipos de artículo</span></a></li>
                @endif
                @if($u->can('inventory_item_custom_model_view_inventory_item_custom_model'))
                    <li><a href="{{ url('/inventory/inventory_item_custom_model') }}"><span data-key="t-articulos-custom"><small><i class="fa fa-fw fa-list"></i></small> Artículos custom</span></a></li>
                @endif
            </ul>
        </li>
        @endif
        @if($verMov)
        <li>
            <a href="javascript: void(0);" class="has-arrow">
                <i data-feather="shuffle"></i>
                <span data-key="t-movimientos">Movimientos</span>
            </a>
            <ul class="sub-menu" aria-expanded="false">
                <li><a href="{{ url('/inventory/inventory_movement') }}"><span data-key="t-movimientos-listar"><small><i class="fa fa-fw fa-list"></i></small> Listar</span></a></li>
                <li><a href="{{ url('/inventory/merma_tecnico') }}"><span><small><i class="fa fa-fw fa-chart-bar"></i></small> Merma por técnico</span></a></li>
                @if(config('inventario.conteos.activo'))
                    <li><a href="{{ url('/inventory/conteos') }}"><span><small><i class="fa fa-fw fa-clipboard-check"></i></small> Conteos físicos</span></a></li>
                @endif
                <li><a href="{{ url('/inventory/reporte_semanal') }}"><span><small><i class="fa fa-fw fa-calendar-alt"></i></small> Reporte semanal</span></a></li>
                <li><a href="{{ url('/inventory/consumo_plantilla') }}"><span><small><i class="fa fa-fw fa-clipboard-list"></i></small> Plantillas de consumo</span></a></li>
            </ul>
        </li>
        @endif
        @if($verMov && config('inventario.entregas_habilitado'))
            <li>
                <a href="{{ url('/inventory/entregas') }}">
                    <i data-feather="user-check"></i>
                    <span data-key="t-inv-entregas">Entregas y custodia</span>
                </a>
            </li>
        @endif
        @if($u->canAny(['inventory_supplier_view_supplier', 'inventory_supplier_add_supplier']))
        <li>
            <a href="javascript: void(0);" class="has-arrow">
                <i data-feather="truck"></i>
                <span data-key="t-proveedores">Proveedores</span>
            </a>
            <ul class="sub-menu" aria-expanded="false">
                @if($u->can('inventory_supplier_view_supplier'))
                    <li><a href="{{ url('/inventory/supplier') }}"><span data-key="t-proveedores-listar"><small><i class="fa fa-fw fa-list"></i></small> Listar</span></a></li>
                @endif
                @if($u->can('inventory_supplier_add_supplier'))
                    <li><a href="{{ url('/inventory/supplier/create') }}"><span><small><i class="fa fa-fw fa-plus"></i></small> Crear</span></a></li>
                @endif
                @if($u->can('inventory_supplier_invoice_view_supplier_invoice'))
                    <li><a href="{{ url('/inventory/supplier-invoice') }}"><span><small><i class="fa fa-fw fa-file-alt"></i></small> Compras (facturas)</span></a></li>
                    @if($u->can('inventory_supplier_invoice_add_supplier_invoice'))
                        <li><a href="{{ url('/inventory/supplier-invoice/create') }}"><span><small><i class="fa fa-fw fa-plus"></i></small> Nueva compra</span></a></li>
                    @endif
                @endif
            </ul>
        </li>
        @endif
        @if($verMov && config('inventario.alertas_minimo.activo'))
            <li>
                <a href="{{ url('/inventory/por_reabastecer') }}">
                    <i data-feather="alert-triangle"></i>
                    <span data-key="t-inv-reabastecer">Por reabastecer</span>
                </a>
            </li>
        @endif
        @if($u->can('inventory_valuation_view_inventory_valuation'))
            <li>
                <a href="{{ url('/inventory/inventory-valuation') }}">
                    <i data-feather="bar-chart-2"></i>
                    <span data-key="t-valuacion">Valuación</span>
                </a>
            </li>
        @endif

        {{-- Hijos dinámicos desde module_sidebar_config (Fase 2.3/3.5), igual que el menú de siempre --}}
        @foreach($item->dynamic_children ?? collect() as $child)
            @php($childPermission = $child->permission ?? $item->permission ?? null)
            @if(!$childPermission || $u->can($childPermission))
            <li>
                <a href="{{ $child->sidebar_url ? url($child->sidebar_url) : url('/' . $child->module_key) }}">
                    <span>@if($child->sidebar_icon)<small><i class="{{ $child->sidebar_icon }}"></i></small> @endif{{ $child->sidebar_label ?? $child->module_key }}</span>
                </a>
            </li>
            @endif
        @endforeach
    </ul>
</li>
@endif
