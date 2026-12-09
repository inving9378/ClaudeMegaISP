{{-- #2517: con inventario.tablero_habilitado encendida, menú ordenado (inventario-ordenado); apagada, el de siempre. --}}
@if(config('inventario.tablero_habilitado'))
@include('module-sidebar.inventario-ordenado')
@else
@if(auth()->user()->canAny(['inventory_view_inventory', 'inventory_item_view_inventory_item',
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
        @if(auth()->user()->canAny(['inventory_store_view_inventory_store']))
        <li>
            <a href="javascript: void(0);" class="has-arrow">
                <i data-feather="layers"></i>
                <span data-key="t-almacenes">Almacenes</span>
            </a>
            <ul class="sub-menu" aria-expanded="false">
                @if(auth()->user()->can('inventory_store_view_inventory_store'))
                    <li>
                        <a href="{{ url('/inventory/inventory_store') }}">
                            <span data-key="t-almacenes-listar"><small><i class="fa fa-fw fa-list"></i></small> Listar</span>
                        </a>
                    </li>
                @endif
            </ul>
        </li>
        @endif
        @if(auth()->user()->canAny(['inventory_item_view_inventory_item']))
        <li>
            <a href="javascript: void(0);" class="has-arrow">
                <i data-feather="layers"></i>
                <span data-key="t-tipos-art">Tipo de Artículos</span>
            </a>
            <ul class="sub-menu" aria-expanded="false">
                @if(auth()->user()->can('inventory_item_view_inventory_item'))
                    <li>
                        <a href="{{ url('/inventory/inventory_item_type') }}">
                            <span data-key="t-tipos-art-listar"><small><i class="fa fa-fw fa-list"></i></small> Listar</span>
                        </a>
                    </li>
                @endif
            </ul>
        </li>
        @endif
        @if(auth()->user()->canAny(['inventory_item_view_inventory_item', 'inventory_item_custom_model_view_inventory_item_custom_model']))
        <li>
            <a href="javascript: void(0);" class="has-arrow">
                <i data-feather="package"></i>
                <span data-key="t-articulos">Artículos</span>
            </a>
            <ul class="sub-menu" aria-expanded="false">
                @if(auth()->user()->can('inventory_item_view_inventory_item'))
                    <li>
                        <a href="{{ url('/inventory/inventory_item_stock') }}">
                            <span data-key="t-articulos-listar"><small><i class="fa fa-fw fa-list"></i></small> Listar</span>
                        </a>
                    </li>
                @endif
                @if(auth()->user()->can('inventory_item_custom_model_view_inventory_item_custom_model'))
                    <li>
                        <a href="{{ url('/inventory/inventory_item_custom_model') }}">
                            <span data-key="t-articulos-custom"><small><i class="fa fa-fw fa-list"></i></small> Artículos Custom</span>
                        </a>
                    </li>
                @endif
            </ul>
        </li>
        @endif
        @if(auth()->user()->canAny(['inventory_movement_view_inventory_movement']))
        <li>
            <a href="javascript: void(0);" class="has-arrow">
                <i data-feather="shuffle"></i>
                <span data-key="t-movimientos">Movimientos</span>
            </a>
            <ul class="sub-menu" aria-expanded="false">
                @if(auth()->user()->can('inventory_movement_view_inventory_movement'))
                    <li>
                        <a href="{{ url('/inventory/inventory_movement') }}">
                            <span data-key="t-movimientos-listar"><small><i class="fa fa-fw fa-list"></i></small> Listar</span>
                        </a>
                    </li>
                    @if(config('inventario.conteos.activo'))
                    <li><a href="{{ url('/inventory/conteos') }}"><span><small><i class="fa fa-fw fa-clipboard-check"></i></small> Conteos físicos</span></a></li>
                    @endif
                    <li><a href="{{ url('/inventory/consumo_plantilla') }}"><span><small><i class="fa fa-fw fa-clipboard-list"></i></small> Plantillas de consumo</span></a></li>
                @endif
            </ul>
        </li>
        @endif
        @if(auth()->user()->canAny(['inventory_supplier_view_supplier', 'inventory_supplier_add_supplier']))
        <li>
            <a href="javascript: void(0);" class="has-arrow">
                <i data-feather="truck"></i>
                <span data-key="t-proveedores">Proveedores</span>
            </a>
            <ul class="sub-menu" aria-expanded="false">
                @if(auth()->user()->can('inventory_supplier_add_supplier'))
                    <li>
                        <a href="{{ url('/inventory/supplier/create') }}">
                            <span><small><i class="fa fa-fw fa-plus"></i></small> Crear</span>
                        </a>
                    </li>
                @endif
                @if(auth()->user()->can('inventory_supplier_view_supplier'))
                    <li>
                        <a href="{{ url('/inventory/supplier') }}">
                            <span data-key="t-proveedores-listar"><small><i class="fa fa-fw fa-list"></i></small> Listar</span>
                        </a>
                    </li>
                @endif
                @if(auth()->user()->can('inventory_supplier_invoice_view_supplier_invoice'))
                    <li>
                        <a href="javascript: void(0);" class="has-arrow">
                            <i data-feather="file-text"></i>
                            <span data-key="t-fact-prov">Facturas</span>
                        </a>
                        <ul class="sub-menu" aria-expanded="false">
                            @if(auth()->user()->can('inventory_supplier_invoice_add_supplier_invoice'))
                                <li>
                                    <a href="{{ url('/inventory/supplier-invoice/create') }}">
                                        <span><small><i class="fa fa-fw fa-plus"></i></small> Crear</span>
                                    </a>
                                </li>
                            @endif
                            <li>
                                <a href="{{ url('/inventory/supplier-invoice') }}">
                                    <span><small><i class="fa fa-fw fa-list"></i></small> Listar</span>
                                </a>
                            </li>
                        </ul>
                    </li>
                @endif
            </ul>
        </li>
        @endif
        @if(auth()->user()->can('inventory_movement_view_inventory_movement') && config('inventario.entregas_habilitado'))
            <li>
                <a href="{{ url('/inventory/entregas') }}">
                    <i data-feather="user-check"></i>
                    <span data-key="t-inv-entregas">Entregas y custodia</span>
                </a>
            </li>
        @endif
        @if(auth()->user()->can('inventory_movement_view_inventory_movement') && config('inventario.alertas_minimo.activo'))
            <li>
                <a href="{{ url('/inventory/por_reabastecer') }}">
                    <i data-feather="alert-triangle"></i>
                    <span data-key="t-inv-reabastecer">Por reabastecer</span>
                </a>
            </li>
        @endif
        @if(auth()->user()->can('inventory_valuation_view_inventory_valuation'))
            <li>
                <a href="{{ url('/inventory/inventory-valuation') }}">
                    <i data-feather="bar-chart-2"></i>
                    <span data-key="t-valuacion">Valuación Inventario</span>
                </a>
            </li>
        @endif

        {{-- Hijos dinámicos desde module_sidebar_config (Fase 2.3/3.5) --}}
        @foreach($item->dynamic_children ?? collect() as $child)
            @php($childPermission = $child->permission ?? $item->permission ?? null)
            @if(!$childPermission || auth()->user()->can($childPermission))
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
@endif
