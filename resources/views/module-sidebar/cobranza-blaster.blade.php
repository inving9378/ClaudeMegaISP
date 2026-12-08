@if(auth()->user()->canAny(['cobranza.view', 'cobranza.configure']))
    <li>
        <a href="javascript: void(0);" class="has-arrow">
            <i data-feather="phone-call"></i>
            <span data-key="t-cobranza">{{ $item->sidebar_label ?? 'Campañas/Blaster' }}</span>
        </a>
        <ul class="sub-menu" aria-expanded="false">
            @if(auth()->user()->can('cobranza.view'))
                <li>
                    <a href="{{ url('/cobranza/dashboard') }}">
                        <span><small><i class="fa fa-fw fa-chart-bar"></i></small> Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="{{ url('/cobranza/campanas') }}">
                        <span><small><i class="fa fa-fw fa-broadcast-tower"></i></small> Campañas</span>
                    </a>
                </li>
            @endif
            @if(auth()->user()->can('cobranza.manage'))
                <li>
                    <a href="{{ url('/cobranza/sandbox') }}">
                        <span><small><i class="fa fa-fw fa-flask"></i></small> Sandbox</span>
                    </a>
                </li>
            @endif
            @if(auth()->user()->can('cobranza.configure'))
                <li>
                    <a href="{{ url('/cobranza/voip') }}">
                        <span><small><i class="fa fa-fw fa-phone-square"></i></small> Config. VoIP</span>
                    </a>
                </li>
            @endif

            {{-- Hijos dinámicos desde module_sidebar_config (Fase 2.3/3.5) --}}
            @foreach($item->dynamic_children ?? collect() as $child)
                @php($childPermission = $child->permission ?? $item->permission ?? null)
                @if(!$childPermission || auth()->user()->can($childPermission))
                <li><a href="{{ $child->sidebar_url ? url($child->sidebar_url) : url('/' . $child->module_key) }}"><span>@if($child->sidebar_icon)<small><i class="{{ $child->sidebar_icon }}"></i></small> @endif{{ $child->sidebar_label ?? $child->module_key }}</span></a></li>
                @endif
            @endforeach
        </ul>
    </li>
@endcanany
