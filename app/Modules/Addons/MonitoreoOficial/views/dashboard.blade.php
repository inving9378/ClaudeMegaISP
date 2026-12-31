@extends('core-layout::master')

@section('title')
    Monitoreo Oficial
@endsection

@php
    $estadoBadge = [
        'disponible'   => ['class' => 'bg-success',   'txt' => 'Disponible'],
        'sin_config'   => ['class' => 'bg-warning',   'txt' => 'Sin configurar'],
        'sin_conexion' => ['class' => 'bg-warning',   'txt' => 'Sin conexión'],
        'no_instalado' => ['class' => 'bg-secondary', 'txt' => 'No instalado'],
        'error'        => ['class' => 'bg-danger',    'txt' => 'Error'],
    ];
    $provLabel = [
        'core-mail'            => 'Correo electrónico',
        'core-bell'            => 'Notificaciones internas',
        'addon-whatsapp-agent' => 'WhatsApp',
        'addon-ia'             => 'Análisis con IA / OpenAI',
    ];
@endphp

@section('content')
    <Breadcrumb :list='[{"title":"Inicio"},{"title":"Monitoreo Oficial","active":"active"}]'></Breadcrumb>

    <div class="card">
        <div class="card-body">
            <h4 class="card-title">Monitoreo Oficial y Alertas Inteligentes</h4>
            <p class="text-muted mb-0">
                Seguimiento de expedientes y publicaciones oficiales, detección de cambios y alertas.
                Módulo instalado desde <b>Gestión de Add-ons</b>. Opera con el núcleo del sistema y
                enciende los canales opcionales (WhatsApp, IA) solo si están disponibles en esta instancia.
                <span class="text-muted">(En construcción por fases — Fase 7: pulido de interfaz.)</span>
            </p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h3 mb-0">{{ $resumen['total'] }}</div>
                    <div class="text-muted small">Expedientes totales</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h3 mb-0 text-success">{{ $resumen['activos'] }}</div>
                    <div class="text-muted small">Activos</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center">
                    <div class="h3 mb-0 {{ $resumen['con_cambio_reciente'] > 0 ? 'text-warning' : '' }}">{{ $resumen['con_cambio_reciente'] }}</div>
                    <div class="text-muted small">Con cambio reciente detectado</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h4 class="card-title">Conexiones con servicios de esta instancia</h4>
            <p class="text-muted">Detección automática. Las capacidades ausentes no bloquean el módulo; quedan deshabilitadas.</p>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Servicio</th>
                            <th>Capacidad</th>
                            <th>Estado</th>
                            <th>Última comprobación</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($connections as $c)
                            @php $b = $estadoBadge[$c->status] ?? ['class' => 'bg-secondary', 'txt' => $c->status]; @endphp
                            <tr>
                                <td>{{ $provLabel[$c->provider_module] ?? $c->provider_module }}</td>
                                <td><code>{{ $c->capability }}</code></td>
                                <td><span class="badge {{ $b['class'] }}">{{ $b['txt'] }}</span></td>
                                <td class="text-muted">{{ optional($c->last_checked_at)->diffForHumans() ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted text-center">Sin conexiones registradas todavía.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h4 class="card-title mb-0">Expedientes monitoreados</h4>
                @if(auth()->user()->can('monitoring.manage_cases'))
                    <a href="{{ route('monitoreo-oficial.expedientes.crear') }}" class="btn btn-sm btn-primary">
                        <i class="fa fa-plus"></i> Nuevo expediente
                    </a>
                @endif
            </div>

            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <form method="GET" action="{{ url()->current() }}" class="row g-2 mb-3">
                <div class="col-md-4">
                    <input type="text" name="q" value="{{ $filtros['q'] }}" class="form-control form-control-sm" placeholder="Buscar por nombre o número">
                </div>
                <div class="col-md-3">
                    <select name="authority" class="form-select form-select-sm">
                        <option value="">Todas las autoridades</option>
                        @foreach($autoridades as $a)
                            <option value="{{ $a }}" @selected($filtros['authority'] === $a)>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="monitoring_status" class="form-select form-select-sm">
                        <option value="">Todos los estados</option>
                        @foreach($estados as $e)
                            <option value="{{ $e }}" @selected($filtros['monitoring_status'] === $e)>{{ ucfirst($e) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-primary">Filtrar</button>
                    <a href="{{ url()->current() }}" class="btn btn-sm btn-outline-secondary">Limpiar</a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Autoridad</th>
                            <th>Denominación</th>
                            <th>Expediente</th>
                            <th>Registro</th>
                            <th>Fuente</th>
                            <th>Estado legal</th>
                            <th>Monitoreo</th>
                            <th>Cambios</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($cases as $case)
                            <tr>
                                <td>{{ $case->authority }}</td>
                                <td>{{ $case->name }} @if($case->is_demo)<span class="badge bg-info ms-1">Ejemplo</span>@endif</td>
                                <td>{{ $case->case_number ?? '—' }}</td>
                                <td>{{ $case->registration_number ?? '—' }}</td>
                                <td class="text-muted">{{ $case->source?->name ?? '—' }}</td>
                                <td class="text-muted">{{ $case->current_legal_status ?? '—' }}</td>
                                <td><span class="badge {{ $case->monitoring_status === 'activo' ? 'bg-success' : 'bg-secondary' }}">{{ ucfirst($case->monitoring_status) }}</span></td>
                                <td>
                                    @php $ultimoDoc = $case->documents->first(); @endphp
                                    @if($ultimoDoc?->ai_has_relevant_change)
                                        <span class="badge bg-warning text-dark"><i class="fa fa-exclamation-triangle"></i> Cambio reciente</span>
                                    @elseif($ultimoDoc?->ai_analyzed_at)
                                        <span class="badge bg-success">Sin novedad</span>
                                    @elseif($ultimoDoc)
                                        <span class="badge bg-secondary">Sin analizar</span>
                                    @else
                                        <span class="text-muted small">Sin documentos</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('monitoreo-oficial.expedientes.ver', $case->id) }}" class="btn btn-sm btn-outline-primary">Ver</a>
                                    @if(auth()->user()->can('monitoring.manage_cases'))
                                        <a href="{{ route('monitoreo-oficial.expedientes.editar', $case->id) }}" class="btn btn-sm btn-outline-secondary">Editar</a>
                                        @unless($case->is_demo)
                                            <form method="POST" action="{{ route('monitoreo-oficial.expedientes.eliminar', $case->id) }}" class="d-inline" onsubmit="return confirm('¿Eliminar este expediente?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                                            </form>
                                        @endunless
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-muted text-center">No hay expedientes registrados en esta instancia.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-2">{{ $cases->links() }}</div>
        </div>
    </div>
@endsection
