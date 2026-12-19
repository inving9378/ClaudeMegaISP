@extends('core-layout::master')

@section('title')
    Seguridad
@endsection

@section('content')
<div class="py-3 seg seguridad-panel" id="seguridad"
     data-url-base="{{ url('/admin/seguridad') }}"
     data-bloquear="{{ $puedeBloquear ? '1' : '0' }}"
     data-configurar="{{ $puedeConfigurar ? '1' : '0' }}">

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="mb-1"><i class="fas fa-shield-alt me-2"></i>Seguridad</h4>
            <div class="text-muted small">Quién ataca al servidor, a qué servicio y cuántas veces. Se actualiza cada minuto con los logs y el firewall.</div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="btn-group btn-group-sm" role="group" aria-label="Periodo">
                <button type="button" class="btn btn-outline-secondary active" aria-pressed="true" data-periodo="24h" onclick="seguridad.periodo('24h')">24 horas</button>
                <button type="button" class="btn btn-outline-secondary" aria-pressed="false" data-periodo="7d" onclick="seguridad.periodo('7d')">7 días</button>
                <button type="button" class="btn btn-outline-secondary" aria-pressed="false" data-periodo="30d" onclick="seguridad.periodo('30d')">30 días</button>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="seg-actualizar" onclick="seguridad.actualizar()" title="Leer ya lo nuevo de los logs">
                <i class="fas fa-sync-alt me-1" aria-hidden="true"></i>Actualizar
            </button>
            @if ($puedeBloquear)
                <button type="button" class="btn btn-sm btn-danger" onclick="seguridad.formBloquear('')">
                    <i class="fas fa-ban me-1"></i>Bloquear IP
                </button>
            @endif
        </div>
    </div>

    <div id="seg-aviso" class="alert d-none" role="status"></div>

    {{-- Estado del servicio de protección --}}
    <div id="seg-agente" class="seg-agente mb-3"><span class="text-muted small">Cargando…</span></div>

    {{-- Indicadores --}}
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 mb-0"><div class="card-body">
                <div class="seg-kpi-titulo" id="seg-k1-titulo">Intentos de ataque</div>
                <div class="seg-kpi-valor" id="seg-k1">—</div>
                <div class="seg-kpi-pie" id="seg-k1-pie"></div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 mb-0"><div class="card-body">
                <div class="seg-kpi-titulo">IPs atacando ahora</div>
                <div class="seg-kpi-valor" id="seg-k2">—</div>
                <div class="seg-kpi-pie">con intentos en los últimos 5 minutos</div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 mb-0"><div class="card-body">
                <div class="seg-kpi-titulo">IPs bloqueadas ahora</div>
                <div class="seg-kpi-valor" id="seg-k3">—</div>
                <div class="seg-kpi-pie" id="seg-k3-pie"></div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 mb-0"><div class="card-body">
                <div class="seg-kpi-titulo">Lo más atacado</div>
                <div class="seg-kpi-valor seg-kpi-texto" id="seg-k4">—</div>
                <div class="seg-kpi-pie" id="seg-k4-pie"></div>
            </div></div>
        </div>
    </div>

    {{-- Gráfica --}}
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h5 class="h6 mb-0" id="seg-graf-titulo">Intentos de ataque por hora</h5>
                <div class="seg-leyenda" id="seg-leyenda"></div>
            </div>
            <div class="seg-grafica" id="seg-grafica"></div>
        </div>
    </div>

    {{-- Pestañas --}}
    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" type="button" role="tab" id="seg-tab-ips" aria-controls="seg-panel-ips" aria-selected="true" data-tab="ips" onclick="seguridad.tab('ips')"><i class="fas fa-user-secret me-1" aria-hidden="true"></i>Atacantes</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" id="seg-tab-bloqueos" aria-controls="seg-panel-bloqueos" aria-selected="false" data-tab="bloqueos" onclick="seguridad.tab('bloqueos')"><i class="fas fa-ban me-1" aria-hidden="true"></i>Bloqueos</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" id="seg-tab-puertos" aria-controls="seg-panel-puertos" aria-selected="false" data-tab="puertos" onclick="seguridad.tab('puertos')"><i class="fas fa-network-wired me-1" aria-hidden="true"></i>Puertos y tráfico</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" id="seg-tab-reglas" aria-controls="seg-panel-reglas" aria-selected="false" data-tab="reglas" onclick="seguridad.tab('reglas')"><i class="fas fa-sliders-h me-1" aria-hidden="true"></i>Reglas y confiables</button></li>
    </ul>

    {{-- Atacantes --}}
    <div class="seg-panel" data-panel="ips" id="seg-panel-ips" role="tabpanel" aria-labelledby="seg-tab-ips">
        <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
            <input type="search" class="form-control form-control-sm" style="max-width:220px" id="seg-ips-buscar" placeholder="Buscar IP" aria-label="Buscar IP" oninput="seguridad.filtrarIps()">
            <select class="form-select form-select-sm" style="max-width:200px" id="seg-ips-servicio" onchange="seguridad.cargarIps(1)" aria-label="Servicio">
                <option value="">Todos los servicios</option>
                <option value="voip">VoIP (SIP)</option>
                <option value="ssh">SSH</option>
                <option value="web">Web</option>
            </select>
            <select class="form-select form-select-sm" style="max-width:180px" id="seg-ips-estado" onchange="seguridad.cargarIps(1)" aria-label="Estado">
                <option value="">Bloqueadas y no</option>
                <option value="bloqueadas">Solo bloqueadas</option>
                <option value="libres">Sin bloquear</option>
            </select>
            <select class="form-select form-select-sm" style="max-width:200px" id="seg-ips-orden" onchange="seguridad.cargarIps(1)" aria-label="Orden">
                <option value="intentos">Más intentos primero</option>
                <option value="ultima">Más recientes primero</option>
                <option value="trafico">Más tráfico primero</option>
            </select>
            <span class="small text-muted ms-auto" id="seg-ips-cuenta"></span>
        </div>
        <div class="card border-0 shadow-sm"><div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 seg-tabla">
                <thead><tr>
                    <th>IP</th><th>Servicio</th><th class="text-end">Intentos</th><th class="text-end">Tráfico</th>
                    <th>Usuarios que probó</th><th>Última vez</th><th>Estado</th><th class="text-end"><span class="visually-hidden">Acciones</span></th>
                </tr></thead>
                <tbody id="seg-ips"><tr><td colspan="8" class="text-muted small py-4 text-center">Cargando…</td></tr></tbody>
            </table>
        </div></div>
        <div class="d-flex justify-content-end gap-2 mt-2" id="seg-ips-paginas"></div>
    </div>

    {{-- Bloqueos --}}
    <div class="seg-panel d-none" data-panel="bloqueos" id="seg-panel-bloqueos" role="tabpanel" aria-labelledby="seg-tab-bloqueos">
        <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
            <div class="btn-group btn-group-sm" role="group" aria-label="Qué bloqueos">
                <button type="button" class="btn btn-outline-secondary active" aria-pressed="true" data-blo="activos" onclick="seguridad.cargarBloqueos('activos', 1)">Activos</button>
                <button type="button" class="btn btn-outline-secondary" aria-pressed="false" data-blo="historial" onclick="seguridad.cargarBloqueos('historial', 1)">Historial</button>
            </div>
            <input type="search" class="form-control form-control-sm" style="max-width:220px" id="seg-blo-buscar" placeholder="Buscar IP" aria-label="Buscar IP" oninput="seguridad.filtrarBloqueos()">
            <span class="small text-muted ms-auto" id="seg-blo-cuenta"></span>
        </div>
        <div class="card border-0 shadow-sm"><div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 seg-tabla">
                <thead><tr>
                    <th>IP o red</th><th>Tipo</th><th>Por qué</th><th>Desde</th><th>Hasta</th><th>Quién</th><th>En el firewall</th><th class="text-end"><span class="visually-hidden">Acciones</span></th>
                </tr></thead>
                <tbody id="seg-bloqueos"></tbody>
            </table>
        </div></div>
        <div class="d-flex justify-content-end gap-2 mt-2" id="seg-blo-paginas"></div>
    </div>

    {{-- Puertos --}}
    <div class="seg-panel d-none" data-panel="puertos" id="seg-panel-puertos" role="tabpanel" aria-labelledby="seg-tab-puertos">
        <div class="small text-muted mb-2">Puertos donde el servidor escucha conexiones de fuera (los que solo atienden a la propia máquina no salen). El tráfico es lo que llegó a cada puerto en el periodo, por IP.</div>
        <div class="card border-0 shadow-sm"><div class="table-responsive">
            <table class="table table-sm align-middle mb-0 seg-tabla">
                <thead><tr>
                    <th>Puerto</th><th>Servicio</th><th>Escucha en</th><th class="text-end">Paquetes</th><th class="text-end">Datos</th><th class="text-end">IPs</th><th>Quién manda más</th>
                </tr></thead>
                <tbody id="seg-puertos"></tbody>
            </table>
        </div></div>
    </div>

    {{-- Reglas --}}
    <div class="seg-panel d-none" data-panel="reglas" id="seg-panel-reglas" role="tabpanel" aria-labelledby="seg-tab-reglas">
        <div class="row g-3">
            <div class="col-xl-7">
                <div class="card border-0 shadow-sm"><div class="card-body">
                    <h5 class="h6 mb-1">Bloqueo automático</h5>
                    <div class="small text-muted mb-3">Se revisa cada minuto. Nunca bloquea sola una red privada o de clientes, la red del servidor, a los proveedores de las troncales ni a las IPs confiables.</div>
                    <div id="seg-reglas"></div>
                </div></div>
            </div>
            <div class="col-xl-5">
                <div class="card border-0 shadow-sm mb-3"><div class="card-body">
                    <h5 class="h6 mb-1">IPs confiables</h5>
                    <div class="small text-muted mb-2">Nunca se bloquean, ni a mano ni solas (fail2ban incluido). Al agregar una se quitan sus bloqueos.</div>
                    <form class="d-flex gap-2 mb-2" id="seg-conf-form" onsubmit="event.preventDefault(); seguridad.agregarConfiable()">
                        <input type="text" class="form-control form-control-sm seg-mono" id="seg-conf-ip" placeholder="IP o red, ej. 203.0.113.0/24" aria-label="IP o red confiable" maxlength="64" required>
                        <input type="text" class="form-control form-control-sm" id="seg-conf-nota" placeholder="Nota (de quién es)" aria-label="Nota" maxlength="255">
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Agregar</button>
                    </form>
                    <div class="small seg-txt-mal mb-2" id="seg-conf-error" role="alert"></div>
                    <div id="seg-confiables"></div>
                </div></div>
                <div class="card border-0 shadow-sm"><div class="card-body">
                    <h5 class="h6 mb-1">Protegidas siempre</h5>
                    <div class="small text-muted mb-2">Las detecta el sistema: IPs y redes del propio servidor, la red de la oficina y los proveedores de las troncales de VoIP.</div>
                    <div id="seg-protegidas"></div>
                </div></div>
            </div>
        </div>
    </div>

    {{-- Detalle de una IP --}}
    <div class="modal fade" id="seg-modal-ip" tabindex="-1" aria-hidden="true" aria-labelledby="seg-ip-titulo">
        <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title seg-mono" id="seg-ip-titulo"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="seg-ip-cuerpo"></div>
        </div></div>
    </div>

    {{-- Bloquear --}}
    <div class="modal fade" id="seg-modal-bloquear" tabindex="-1" aria-hidden="true" aria-labelledby="seg-blo-titulo">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="seg-blo-titulo">Bloquear IP</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <form onsubmit="event.preventDefault(); seguridad.bloquear()">
            <div class="modal-body">
                <label class="form-label small" for="seg-blo-ip">IP o red</label>
                <input type="text" class="form-control seg-mono mb-1" id="seg-blo-ip" maxlength="64" placeholder="203.0.113.7 o 203.0.113.0/24">
                <div class="form-text mt-0 mb-3">Una red bloquea todas sus IPs (lo más amplio: /16).</div>
                <div class="form-label small" id="seg-blo-tiempo-tit">¿Por cuánto tiempo?</div>
                <div class="d-flex flex-wrap gap-2 mb-2" id="seg-blo-tiempos" role="radiogroup" aria-labelledby="seg-blo-tiempo-tit">
                    <input type="radio" class="btn-check" name="seg-blo-t" id="seg-t-3600" value="3600"><label class="btn btn-sm btn-outline-secondary" for="seg-t-3600">1 hora</label>
                    <input type="radio" class="btn-check" name="seg-blo-t" id="seg-t-86400" value="86400" checked><label class="btn btn-sm btn-outline-secondary" for="seg-t-86400">24 horas</label>
                    <input type="radio" class="btn-check" name="seg-blo-t" id="seg-t-604800" value="604800"><label class="btn btn-sm btn-outline-secondary" for="seg-t-604800">7 días</label>
                    <input type="radio" class="btn-check" name="seg-blo-t" id="seg-t-2592000" value="2592000"><label class="btn btn-sm btn-outline-secondary" for="seg-t-2592000">30 días</label>
                    <input type="radio" class="btn-check" name="seg-blo-t" id="seg-t-siempre" value="siempre"><label class="btn btn-sm btn-outline-danger" for="seg-t-siempre">Para siempre</label>
                </div>
                <label class="form-label small mt-2" for="seg-blo-motivo">Motivo (opcional)</label>
                <input type="text" class="form-control" id="seg-blo-motivo" maxlength="255" placeholder="Ej. barrido de contraseñas a la central">
                <div class="seg-txt-mal small mt-2" id="seg-blo-error" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger" id="seg-blo-ok"><i class="fas fa-ban me-1" aria-hidden="true"></i>Bloquear</button>
            </div>
            </form>
        </div></div>
    </div>

    {{-- Desbloquear --}}
    <div class="modal fade" id="seg-modal-desbloquear" tabindex="-1" aria-hidden="true" aria-labelledby="seg-des-titulo">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="seg-des-titulo">Desbloquear</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <form onsubmit="event.preventDefault(); seguridad.desbloquear()">
            <div class="modal-body">
                <div class="mb-3" id="seg-des-texto"></div>
                <label class="form-label small" for="seg-des-motivo">Motivo (opcional)</label>
                <input type="text" class="form-control mb-2" id="seg-des-motivo" maxlength="255" placeholder="Ej. es un cliente, se equivocó de contraseña">
                <div class="form-check d-none" id="seg-des-conf-box">
                    <input class="form-check-input" type="checkbox" id="seg-des-confiable">
                    <label class="form-check-label small" for="seg-des-confiable">Marcarla como confiable (que nunca se vuelva a bloquear)</label>
                </div>
                <div class="seg-txt-mal small mt-2" id="seg-des-error" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="seg-des-ok"><i class="fas fa-unlock me-1" aria-hidden="true"></i>Desbloquear</button>
            </div>
            </form>
        </div></div>
    </div>
</div>
@endsection

@push('scripts-spa')
<style>
    .seg { --seg-voip: #257de0; --seg-ssh: #f47230; --seg-web: #00b894; --seg-otro: #f2a600; --seg-rejilla: rgba(100, 116, 139, .18); --seg-texto-suave: #6b7280;
           --seg-bien: #1a7f37; --seg-aviso: #8a5a00; --seg-mal: #c62828; }
    [data-layout-mode=dark] .seg { --seg-voip: #338ced; --seg-ssh: #e76624; --seg-web: #00a888; --seg-otro: #d28e05; --seg-rejilla: rgba(206, 212, 218, .14); --seg-texto-suave: #aab2bd;
           --seg-bien: #34d399; --seg-aviso: #fbbf24; --seg-mal: #f87171; }
    /* El gris tenue del tema (#74788d) no llega a 4.5:1 sobre blanco; y nada de texto de menos de 12 px. */
    .seg .text-muted { color: var(--seg-texto-suave) !important; }
    .seg .small, .seg small { font-size: .8rem; }
    .seg .seg-txt-bien { color: var(--seg-bien); } .seg .seg-txt-aviso { color: var(--seg-aviso); } .seg .seg-txt-mal { color: var(--seg-mal); }
    /* Estados con los colores de estado del sistema (claro y oscuro, en css/app.css). */
    .seg .seg-tag { display: inline-block; font-size: .75rem; font-weight: 600; line-height: 1.35; padding: .05rem .45rem; border-radius: 4px; white-space: nowrap; vertical-align: .05em;
                    background: var(--t-fondo); border: 1px solid var(--t-borde); color: var(--t-texto); }
    .seg .seg-tag.mal    { --t-fondo: var(--estado-bloqueado-bg, #fae3e3); --t-borde: var(--estado-bloqueado-border, #e07070); --t-texto: var(--estado-bloqueado-text, #571414); }
    .seg .seg-tag.aviso  { --t-fondo: var(--estado-inactivo-bg, #fbf1d8); --t-borde: var(--estado-inactivo-border, #dfb35c); --t-texto: var(--estado-inactivo-text, #573d0c); }
    .seg .seg-tag.info   { --t-fondo: var(--estado-nuevo-bg, #e1e7fd); --t-borde: var(--estado-nuevo-border, #7e92e8); --t-texto: var(--estado-nuevo-text, #1a2454); }
    .seg .seg-tag.neutro { --t-fondo: var(--estado-cancelado-bg, #eceef0); --t-borde: var(--estado-cancelado-border, #a9b3bd); --t-texto: var(--estado-cancelado-text, #2e353b); }
    .seg .seg-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
    .seg .seg-kpi-titulo { font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; color: var(--seg-texto-suave); }
    .seg .seg-kpi-valor { font-size: 1.9rem; font-weight: 600; line-height: 1.15; margin: .25rem 0; font-variant-numeric: tabular-nums; }
    .seg .seg-kpi-texto { font-size: 1.35rem; }
    .seg .seg-kpi-pie { font-size: .8rem; color: var(--seg-texto-suave); }
    .seg .seg-agente { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem 1rem; font-size: .85rem; }
    .seg .seg-punto { display: inline-block; width: .6rem; height: .6rem; border-radius: 50%; margin-right: .4rem; vertical-align: middle; }
    .seg .seg-punto.ok { background: #16a34a; } .seg .seg-punto.mal { background: #dc2626; } .seg .seg-punto.medio { background: #d97706; }
    .seg .seg-leyenda { display: flex; flex-wrap: wrap; gap: .25rem 1rem; font-size: .8rem; }
    .seg .seg-leyenda span { display: inline-flex; align-items: center; gap: .35rem; }
    .seg .seg-muestra { width: .7rem; height: .7rem; border-radius: 2px; display: inline-block; }
    .seg .seg-grafica { position: relative; min-height: 220px; }
    .seg .seg-grafica svg { display: block; width: 100%; overflow: visible; }
    .seg .seg-grafica text { fill: var(--seg-texto-suave); font-size: 11px; }
    .seg .seg-grafica .rejilla { stroke: var(--seg-rejilla); stroke-width: 1; }
    .seg .seg-grafica .golpe { fill: transparent; cursor: default; }
    .seg .seg-grafica .golpe:hover { fill: var(--seg-rejilla); }
    .seg .s-voip { fill: var(--seg-voip); background: var(--seg-voip); } .seg .s-ssh { fill: var(--seg-ssh); background: var(--seg-ssh); }
    .seg .s-web { fill: var(--seg-web); background: var(--seg-web); } .seg .s-otro { fill: var(--seg-otro); background: var(--seg-otro); }
    .seg .seg-tip { position: absolute; pointer-events: none; z-index: 5; background: #111827; color: #f9fafb; border-radius: 6px; padding: .45rem .6rem; font-size: .78rem; line-height: 1.35; white-space: nowrap; box-shadow: 0 4px 12px rgba(0,0,0,.2); }
    .seg .seg-tip b { font-variant-numeric: tabular-nums; }
    .seg .seg-tabla td, .seg .seg-tabla th { white-space: nowrap; }
    .seg .seg-tabla td.envolver { white-space: normal; min-width: 12rem; }
    .seg .seg-tabla .num { text-align: right; font-variant-numeric: tabular-nums; }
    .seg .seg-chip { display: inline-flex; align-items: center; gap: .3rem; font-size: .75rem; padding: .1rem .45rem; border-radius: 999px; background: rgba(100,116,139,.12); margin: 0 .2rem .15rem 0; }
    .seg .seg-chip .seg-muestra { width: .5rem; height: .5rem; border-radius: 50%; }
    .seg .seg-ip-btn { background: none; border: 0; padding: 0; color: inherit; font-weight: 600; text-decoration: underline dotted; text-underline-offset: 3px; }
    .seg .seg-ip-btn:hover, .seg .seg-ip-btn:focus-visible { color: var(--bs-primary, #2563eb); }
    .seg .seg-log { background: #111; color: #ddd; font-size: 12px; line-height: 1.4; max-height: 240px; overflow: auto; white-space: pre-wrap; word-break: break-all; border-radius: 6px; padding: .5rem .65rem; }
    .seg .seg-lista { list-style: none; padding: 0; margin: 0; font-size: .85rem; }
    .seg .seg-lista li { display: flex; justify-content: space-between; gap: 1rem; padding: .15rem 0; border-bottom: 1px solid var(--seg-rejilla); }
    .seg .seg-lista li span:last-child { font-variant-numeric: tabular-nums; color: var(--seg-texto-suave); }
    .seg .seg-regla { border: 1px solid var(--seg-rejilla); border-radius: 8px; padding: .75rem .9rem; margin-bottom: .75rem; }
    .seg .seg-regla .form-control, .seg .seg-regla .form-select { max-width: 7.5rem; }
    .seg .seg-panel .table { --bs-table-bg: transparent; }
    .seg .seg-regla .seg-sin-guardar { font-size: .75rem; color: var(--seg-aviso); }
    .seg .btn-link.seg-txt-mal { color: var(--seg-mal) !important; }
    .seg #seg-conf-ip { flex: 3 1 0; } .seg #seg-conf-nota { flex: 2 1 0; }
    @media (max-width: 575.98px) {
        .seg .seg-kpi-valor { font-size: 1.45rem; }
        .seg .seg-kpi-texto { font-size: 1.1rem; }
        .seg .nav-tabs { flex-wrap: nowrap; overflow-x: auto; overflow-y: hidden; }
        .seg .nav-tabs .nav-link { white-space: nowrap; }
    }
</style>
<script>
window.seguridad = (function () {
    const SERVICIOS = { voip: 'VoIP (SIP)', 'voip-audio': 'VoIP (audio)', ssh: 'SSH', web: 'Web', mysql: 'MySQL', turn: 'TURN', dns: 'DNS', correo: 'Correo', mdns: 'mDNS', otro: 'Otros' };
    const ORDEN = ['voip', 'ssh', 'web'];
    const DURACIONES = [[3600, '1 hora'], [86400, '24 horas'], [604800, '7 días'], [2592000, '30 días']];
    let periodoActual = '24h', tabActual = 'ips';
    let estadoBlo = 'activos', paginaIps = 1, paginaBlo = 1;
    let puedeBloquear = false, puedeConfigurar = false;
    let resumen = null, reglasDatos = null, ipAbierta = null, ipVisible = false, desbloquearIp = null, desbloquearId = null;
    let esperaIps = null, esperaBlo = null;
    // Cada carga lleva su turno: si llega tarde la respuesta de una petición vieja (otro filtro,
    // otro periodo), no pisa a la más nueva.
    const turnos = {};
    const turno = (k) => (turnos[k] = (turnos[k] || 0) + 1);
    const vigente = (k, t) => turnos[k] === t;

    const $ = (id) => document.getElementById(id);
    const raiz = () => $('seguridad');
    const base = () => raiz().dataset.urlBase;
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // Texto como argumento de un onclick="…": literal de JS (JSON) y luego escapado para el atributo.
    const js = (s) => esc(JSON.stringify(String(s ?? '')));
    const modal = (id) => bootstrap.Modal.getOrCreateInstance($(id));
    // Bootstrap no apila diálogos: si está abierto el detalle de la IP, primero se cierra.
    function abrir(id) {
        const detalle = $('seg-modal-ip');
        if (detalle && detalle.classList.contains('show')) {
            detalle.addEventListener('hidden.bs.modal', () => modal(id).show(), { once: true });
            modal('seg-modal-ip').hide();
        } else {
            modal(id).show();
        }
    }
    const num = (n) => Number(n || 0).toLocaleString('es-MX');
    const nombreServicio = (s) => SERVICIOS[s] || s;
    const claseServicio = (s) => (ORDEN.includes(s) ? 's-' + s : 's-otro');

    function bytes(n) {
        n = Number(n || 0);
        const u = ['B', 'KB', 'MB', 'GB', 'TB'];
        let i = 0;
        while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
        return (i === 0 ? n : n.toFixed(n < 10 ? 1 : 0)) + ' ' + u[i];
    }
    function fecha(iso) {
        if (!iso) return '';
        const d = new Date(String(iso).replace(' ', 'T'));
        return isNaN(d) ? esc(iso) : d.toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
    }
    function hace(iso) {
        if (!iso) return '';
        const d = new Date(String(iso).replace(' ', 'T'));
        const s = Math.round((Date.now() - d.getTime()) / 1000);
        if (isNaN(s)) return '';
        if (s < 90) return 'hace un momento';
        if (s < 3600) return 'hace ' + Math.round(s / 60) + ' min';
        if (s < 86400) return 'hace ' + Math.round(s / 3600) + ' h';
        return 'hace ' + Math.round(s / 86400) + ' d';
    }
    function falta(iso) {
        if (!iso) return 'para siempre';
        const s = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
        if (s <= 0) return 'venció';
        if (s < 3600) return 'quedan ' + Math.max(1, Math.round(s / 60)) + ' min';
        if (s < 172800) return 'quedan ' + Math.round(s / 3600) + ' h';
        return 'quedan ' + Math.round(s / 86400) + ' días';
    }
    function duracion(seg) {
        if (!seg) return 'para siempre';
        if (seg % 86400 === 0) return (seg / 86400) + (seg === 86400 ? ' día' : ' días');
        if (seg % 3600 === 0) return (seg / 3600) + (seg === 3600 ? ' hora' : ' horas');
        return Math.round(seg / 60) + ' min';
    }

    // deCarga: qué lectura falló ('resumen', 'ips'…). Ese error se quita solo cuando ESA misma lectura
    // vuelve a salir bien; que cargue otra no lo borra (los indicadores seguirían viejos sin decirlo).
    function aviso(msg, tipo, deCarga) {
        const el = $('seg-aviso');
        if (!el) return;
        el.className = 'alert alert-' + (tipo || 'info') + (msg ? '' : ' d-none');
        el.textContent = msg || '';
        aviso.deCarga = msg && deCarga ? deCarga : null;
        clearTimeout(aviso.t);
        if (msg && tipo !== 'danger') aviso.t = setTimeout(() => aviso(''), 8000);
    }
    const errorDeCarga = (e, k) => aviso(e.message, 'danger', k);
    const cargaOk = (k) => { if (aviso.deCarga === k) aviso(''); };

    async function pedir(url, opciones) {
        const r = await fetch(url, Object.assign({
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        }, opciones || {}));
        const datos = await r.json().catch(() => ({}));
        if (!r.ok) {
            const primero = datos.errors ? Object.values(datos.errors)[0] : null;
            throw new Error((primero && primero[0]) || datos.message || ('Error ' + r.status));
        }
        return datos;
    }

    // ------------------------------------------------------------------ resumen

    async function cargarResumen() {
        const t = turno('resumen');
        let d;
        try { d = await pedir(`${base()}/resumen?periodo=${periodoActual}`); } catch (e) { if (vigente('resumen', t)) errorDeCarga(e, 'resumen'); return; }
        if (!vigente('resumen', t) || !raiz()) return;
        resumen = d;
        cargaOk('resumen');
        pintarAgente(resumen.agente, resumen.recolector);
        const per = { '24h': 'últimas 24 horas', '7d': 'últimos 7 días', '30d': 'últimos 30 días' }[periodoActual];
        $('seg-k1-titulo').textContent = 'Intentos de ataque';
        $('seg-k1').textContent = num(resumen.intentos);
        $('seg-k1-pie').textContent = `${per} · de ${num(resumen.ips)} ${resumen.ips === 1 ? 'IP' : 'IPs'}`;
        $('seg-k2').textContent = num(resumen.ahora);
        const b = resumen.bloqueos;
        $('seg-k3').textContent = num(b.temporales + b.permanentes + b.fail2ban);
        $('seg-k3-pie').textContent = `${num(b.permanentes)} para siempre · ${num(b.temporales)} temporales` + (b.fail2ban ? ` · ${num(b.fail2ban)} de fail2ban` : '');
        const top = resumen.por_servicio[0];
        $('seg-k4').textContent = top ? top.nombre : 'Nada';
        $('seg-k4-pie').textContent = top ? `${num(top.intentos)} intentos de ${num(top.ips)} ${top.ips === 1 ? 'IP' : 'IPs'}` : 'sin intentos en el periodo';
        $('seg-graf-titulo').textContent = periodoActual === '24h' ? 'Intentos de ataque por hora' : 'Intentos de ataque por día';
        pintarGrafica($('seg-grafica'), $('seg-leyenda'), resumen.serie);
    }

    function pintarAgente(a, rec) {
        const el = $('seg-agente');
        const clase = { activo: 'ok', sin_instalar: 'medio', sin_respuesta: 'mal', error: 'mal' }[a.estado] || 'medio';
        let html = `<span><span class="seg-punto ${clase}"></span><b>${esc(a.texto)}</b></span>`;
        if (a.estado === 'activo') {
            html += `<span class="text-muted">${num(a.permanentes)} permanentes y ${num(a.temporales)} temporales en el firewall</span>`;
        }
        if (a.fail2ban && a.fail2ban.activo) {
            const j = a.fail2ban.jaulas.map((x) => `${esc(x.nombre)} (${num(x.bloqueadas_ahora)})`).join(', ');
            html += `<span class="text-muted">fail2ban: ${j || 'sin jaulas'}</span>`;
        }
        if (rec && rec.hace !== null) {
            const err = (rec.fuentes || []).filter((f) => f.error && f.error !== 'no existe');
            html += `<span class="text-muted">última lectura ${rec.hace < 90 ? 'hace un momento' : 'hace ' + Math.round(rec.hace / 60) + ' min'}</span>`;
            if (err.length) html += `<span class="seg-txt-aviso">No se pudo leer: ${err.map((f) => esc(f.nombre + ' (' + f.error + ')')).join(', ')}</span>`;
        } else {
            html += '<span class="text-muted">todavía no se han leído los logs</span>';
        }
        if (a.estado === 'sin_instalar') {
            html += '<div class="w-100 small text-muted">Para que los bloqueos se apliquen: Administración → Módulos → Seguridad → «Instalar dependencias».</div>';
        }
        if ((a.rechazadas || []).length) {
            html += `<div class="w-100 small seg-txt-aviso">El servicio no aplicó ${a.rechazadas.length}: ${a.rechazadas.slice(0, 3).map((r) => esc(r.ip + ' — ' + r.motivo)).join('; ')}</div>`;
        }
        el.innerHTML = html;
    }

    // ------------------------------------------------------------------ gráfica (barras apiladas, SVG)

    function pintarGrafica(cont, leyenda, serie) {
        const totales = {};
        serie.forEach((c) => Object.entries(c.valores).forEach(([s, n]) => { const k = ORDEN.includes(s) ? s : 'otro'; totales[k] = (totales[k] || 0) + n; }));
        const claves = ORDEN.concat(['otro']).filter((k) => totales[k]);
        leyenda.innerHTML = claves.map((k) => `<span><i class="seg-muestra ${claseServicio(k)}"></i>${esc(k === 'otro' ? 'Otros' : nombreServicio(k))} <b>${num(totales[k])}</b></span>`).join('');
        if (!claves.length) {
            cont.innerHTML = '<div class="text-muted small text-center py-5">Sin intentos de ataque en este periodo.</div>';
            return;
        }
        const W = Math.max(320, cont.clientWidth || 800), H = 220, iz = 48, de = 8, ar = 8, ab = 24;
        const pw = W - iz - de, ph = H - ar - ab;
        const sumas = serie.map((c) => Object.values(c.valores).reduce((a, b) => a + b, 0));
        const tope = escala(Math.max(1, ...sumas)) * 4;
        const y = (v) => ar + ph - (v / tope) * ph;
        const ancho = pw / serie.length;
        const barra = Math.max(2, Math.min(28, ancho * 0.62));
        const resumenTexto = claves.map((k) => `${k === 'otro' ? 'Otros' : nombreServicio(k)}: ${num(totales[k])}`).join('; ');
        let svg = `<svg viewBox="0 0 ${W} ${H}" height="${H}" role="img" aria-label="${esc(`Intentos de ataque por ${periodoActual === '24h' ? 'hora' : 'día'}. ${resumenTexto}`)}">`;
        for (let i = 0; i <= 4; i++) {
            const v = tope * i / 4, yy = y(v);
            svg += `<line class="rejilla" x1="${iz}" x2="${W - de}" y1="${yy}" y2="${yy}"></line><text x="${iz - 6}" y="${yy + 4}" text-anchor="end">${esc(compacto(v))}</text>`;
        }
        const cada = Math.ceil(serie.length / Math.max(1, Math.floor(pw / 56)));
        serie.forEach((c, i) => {
            const x = iz + i * ancho + (ancho - barra) / 2;
            let acum = 0;
            const partes = claves.map((k) => [k, k === 'otro' ? Object.entries(c.valores).filter(([s]) => !ORDEN.includes(s)).reduce((a, [, n]) => a + n, 0) : (c.valores[k] || 0)]).filter(([, n]) => n > 0);
            partes.forEach(([k, n], j) => {
                const y0 = y(acum), y1 = y(acum + n);
                acum += n;
                const alto = Math.max(1, y0 - y1 - (j > 0 ? 2 : 0));
                const arriba = j === partes.length - 1;
                svg += arriba ? `<path class="${claseServicio(k)}" d="${redondeada(x, y0 - (j > 0 ? 2 : 0) - alto, barra, alto, Math.min(4, barra / 2, alto))}"></path>`
                    : `<rect class="${claseServicio(k)}" x="${x}" y="${y0 - (j > 0 ? 2 : 0) - alto}" width="${barra}" height="${alto}"></rect>`;
            });
            if (i % cada === 0) svg += `<text x="${iz + i * ancho + ancho / 2}" y="${H - 6}" text-anchor="middle">${esc(c.etiqueta)}</text>`;
            svg += `<rect class="golpe" data-i="${i}" x="${iz + i * ancho}" y="${ar}" width="${ancho}" height="${ph}"></rect>`;
        });
        svg += '</svg><div class="seg-tip d-none"></div>';
        cont.innerHTML = svg;
        const tip = cont.querySelector('.seg-tip');
        cont.querySelectorAll('.golpe').forEach((r) => {
            r.addEventListener('mouseenter', () => {
                const c = serie[+r.dataset.i];
                const filas = claves.map((k) => {
                    const n = k === 'otro' ? Object.entries(c.valores).filter(([s]) => !ORDEN.includes(s)).reduce((a, [, v]) => a + v, 0) : (c.valores[k] || 0);
                    return n ? `<div><i class="seg-muestra ${claseServicio(k)}"></i> ${esc(k === 'otro' ? 'Otros' : nombreServicio(k))}: <b>${num(n)}</b></div>` : '';
                }).join('');
                tip.innerHTML = `<div class="mb-1">${esc(etiquetaCubeta(c.etiqueta))}</div>${filas || '<div>Sin intentos</div>'}`;
                tip.classList.remove('d-none');
                const bx = r.getBoundingClientRect(), cx = cont.getBoundingClientRect();
                const izq = bx.left - cx.left + bx.width / 2 - tip.offsetWidth / 2;
                tip.style.left = Math.max(0, Math.min(cx.width - tip.offsetWidth, izq)) + 'px';
                tip.style.top = '0px';
            });
            r.addEventListener('mouseleave', () => tip.classList.add('d-none'));
        });
    }
    // Paso de la rejilla: 4 divisiones redondas (1, 2, 2.5, 3, 4, 5, 6, 8 × 10ⁿ) y nunca
    // fracciones, porque son conteos. Con 1 o 2 intentos antes salían rótulos «0, 1, 1, 2, 2».
    function escala(max) {
        const crudo = max / 4;
        const mag = Math.pow(10, Math.floor(Math.log10(crudo)));
        return [1, 2, 2.5, 3, 4, 5, 6, 8, 10].map((m) => m * mag).find((p) => p >= crudo && Number.isInteger(p)) || Math.ceil(crudo);
    }
    function etiquetaCubeta(et) {
        if (periodoActual !== '24h' || !/^\d{2}:00$/.test(et)) return et;
        const h = +et.slice(0, 2);
        return `De ${et} a ${String((h + 1) % 24).padStart(2, '0')}:00`;
    }
    function redondeada(x, y, w, h, r) {
        return `M${x},${y + h} V${y + r} Q${x},${y} ${x + r},${y} H${x + w - r} Q${x + w},${y} ${x + w},${y + r} V${y + h} Z`;
    }
    function compacto(v) {
        if (v >= 1e6) return (v / 1e6).toFixed(v % 1e6 ? 1 : 0) + ' M';
        if (v >= 1e3) return (v / 1e3).toFixed(v % 1e3 ? 1 : 0) + ' mil';
        return String(Math.round(v));
    }

    // ------------------------------------------------------------------ atacantes

    async function cargarIps(pagina) {
        if (pagina) paginaIps = pagina;
        const t = turno('ips');
        const p = new URLSearchParams({ periodo: periodoActual, pagina: paginaIps, orden: $('seg-ips-orden').value });
        if ($('seg-ips-servicio').value) p.set('servicio', $('seg-ips-servicio').value);
        if ($('seg-ips-estado').value) p.set('estado', $('seg-ips-estado').value);
        if ($('seg-ips-buscar').value.trim()) p.set('buscar', $('seg-ips-buscar').value.trim());
        let d;
        try { d = await pedir(`${base()}/ips?${p}`); } catch (e) { if (vigente('ips', t)) errorDeCarga(e, 'ips'); return; }
        if (!vigente('ips', t) || !raiz()) return;
        cargaOk('ips');
        $('seg-ips-cuenta').textContent = `${num(d.total)} ${d.total === 1 ? 'IP' : 'IPs'}`;
        $('seg-ips').innerHTML = d.filas.length ? d.filas.map(filaIp).join('')
            : '<tr><td colspan="8" class="text-muted small py-4 text-center">Nadie ha atacado en este periodo (o no coincide con el filtro).</td></tr>';
        paginas($('seg-ips-paginas'), d, (n) => cargarIps(n));
    }

    function chipsServicios(lista) {
        return (lista || []).map((s) => `<span class="seg-chip"><i class="seg-muestra ${claseServicio(s)}"></i>${esc(nombreServicio(s))}</span>`).join('');
    }

    function estadoBloqueo(b, ip) {
        if (!b) return '<span class="text-muted small">Sin bloquear</span>';
        const red = b.ip !== ip ? ` <span class="small text-muted">(red ${esc(b.ip)})</span>` : '';
        if (b.tipo === 'permanente') return `<span class="seg-tag mal">Para siempre</span>${red}`;
        if (b.origen === 'fail2ban') return `<span class="seg-tag aviso" title="Lo bloqueó fail2ban">fail2ban · ${esc(falta(b.hasta))}</span>${red}`;
        return `<span class="seg-tag aviso">${esc(falta(b.hasta))}</span>${red}`;
    }

    function filaIp(f) {
        const marcas = (f.privada ? ' <span class="seg-tag neutro" title="Red privada o de clientes: no se bloquea sola">privada</span>' : '')
            + (f.protegida ? ` <span class="seg-tag info" title="${esc(f.protegida)}">protegida</span>` : '')
            + (f.bloqueos_7d >= 2 ? ` <span class="seg-tag neutro" title="Bloqueada ${f.bloqueos_7d} veces en 7 días">reincide</span>` : '')
            + (f.entradas_ssh ? ` <span class="seg-tag mal" title="Entró por SSH ${f.entradas_ssh} veces">entró por SSH</span>` : '');
        const trafico = f.paquetes ? `${num(f.paquetes)} paq. · ${bytes(f.bytes)}` : (f.peticiones ? `${num(f.peticiones)} peticiones` : '<span class="text-muted">—</span>');
        return `<tr>
            <td><button type="button" class="seg-ip-btn seg-mono" onclick="seguridad.verIp(${js(f.ip)})">${esc(f.ip)}</button>${marcas}</td>
            <td>${chipsServicios(f.servicios)}</td>
            <td class="num">${num(f.intentos)}</td>
            <td class="num small">${trafico}</td>
            <td class="small seg-mono">${f.usuarios.map(esc).join(', ') || '<span class="text-muted">—</span>'}</td>
            <td class="small" title="${esc(fecha(f.ultima_vez))}">${hace(f.ultima_vez)}</td>
            <td>${estadoBloqueo(f.bloqueo, f.ip)}</td>
            <td class="text-end">${acciones(f.ip, f.bloqueo, f.protegida)}</td>
        </tr>`;
    }

    function acciones(ip, bloqueo, protegida) {
        if (!puedeBloquear) return '';
        if (bloqueo && bloqueo.ip === ip) {
            return `<button type="button" class="btn btn-sm btn-outline-primary" onclick="seguridad.formDesbloquear(${js(ip)}, null)"><i class="fas fa-unlock me-1" aria-hidden="true"></i>Desbloquear</button>`;
        }
        if (protegida) return '';
        // Un diálogo y no un menú desplegable: dentro de la tabla con scroll, Bootstrap 5.0 lo recorta.
        return `<button type="button" class="btn btn-sm btn-outline-danger" onclick="seguridad.formBloquear(${js(ip)})"><i class="fas fa-ban me-1" aria-hidden="true"></i>Bloquear</button>`;
    }

    function paginas(el, d, ir) {
        const total = Math.ceil(d.total / d.por_pagina);
        if (total <= 1) { el.innerHTML = ''; return; }
        el.innerHTML = `<span class="small text-muted align-self-center">Página ${d.pagina} de ${total}</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" ${d.pagina <= 1 ? 'disabled' : ''}>Anterior</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" ${d.pagina >= total ? 'disabled' : ''}>Siguiente</button>`;
        const [ant, sig] = el.querySelectorAll('button');
        ant.onclick = () => ir(d.pagina - 1);
        sig.onclick = () => ir(d.pagina + 1);
    }

    // ------------------------------------------------------------------ detalle de una IP

    async function verIp(ip) {
        ipAbierta = ip;
        $('seg-ip-titulo').textContent = ip;
        $('seg-ip-cuerpo').innerHTML = '<div class="text-muted small py-4 text-center">Cargando…</div>';
        modal('seg-modal-ip').show();
        const t = turno('ip');
        let d;
        try { d = await pedir(`${base()}/ip?ip=${encodeURIComponent(ip)}&periodo=${periodoActual}`); } catch (e) {
            if (vigente('ip', t)) $('seg-ip-cuerpo').innerHTML = `<div class="seg-txt-mal">${esc(e.message)}</div>`;
            return;
        }
        if (!vigente('ip', t) || ipAbierta !== ip) return;
        const lista = (titulo, items, mono) => items.length ? `<div class="col-md-6 col-xl-4"><h6 class="small text-muted text-uppercase mb-1">${titulo}</h6><ul class="seg-lista">${items.slice(0, 12).map((x) => `<li><span class="${mono ? 'seg-mono' : ''}">${esc(x.valor)}</span><span>${num(x.n)}</span></li>`).join('')}</ul></div>` : '';
        const per = { '24h': 'en 24 horas', '7d': 'en 7 días', '30d': 'en 30 días' }[periodoActual];
        const nota = d.protegida ? `<div class="alert alert-info py-2 small">No se puede bloquear: ${esc(d.protegida)}.</div>`
            : (d.privada ? '<div class="alert alert-light border py-2 small">Es una red privada o de clientes: el sistema no la bloquea solo, pero tú sí puedes.</div>' : '');
        const entradas = d.entradas.length ? `<div class="alert alert-danger small"><b>Entró al servidor por SSH:</b> ${d.entradas.map((e) => `${esc(e.usuario)} (${esc(e.tipo)}) el ${fecha(new Date(e.t * 1000).toISOString())}`).join('; ')}. Si no fue alguien del equipo, cambia esa contraseña ya.</div>` : '';
        const puertos = d.puertos.length ? `<h6 class="mt-3">Tráfico por puerto ${per}</h6><div class="table-responsive"><table class="table table-sm seg-tabla mb-0"><thead><tr><th>Puerto</th><th>Servicio</th><th class="text-end">Paquetes</th><th class="text-end">Datos</th></tr></thead><tbody>
            ${d.puertos.map((p) => `<tr><td class="seg-mono">${esc(p.proto)}/${p.puerto}</td><td>${esc(p.nombre)}</td><td class="num">${num(p.paquetes)}</td><td class="num">${bytes(p.bytes)}</td></tr>`).join('')}</tbody></table></div>` : '';
        const bloqueos = d.bloqueos.length ? `<h6 class="mt-3">Historial de bloqueos</h6><div class="table-responsive"><table class="table table-sm seg-tabla mb-0"><thead><tr><th>Bloqueo</th><th>Por qué</th><th>Desde</th><th>Hasta</th><th>Quién</th></tr></thead><tbody>
            ${d.bloqueos.map((b) => `<tr><td>${tipoBloqueo(b)}${b.ip !== d.ip ? ` <span class="small text-muted">(red ${esc(b.ip)})</span>` : ''}</td><td class="envolver small">${esc(b.motivo || '')}${b.quitado_en ? `<div class="text-muted">Quitado: ${esc(b.quitado_motivo || '')}</div>` : ''}</td>
            <td class="small">${fecha(b.desde)}</td><td class="small">${b.quitado_en ? 'quitado ' + fecha(b.quitado_en) : (b.hasta ? fecha(b.hasta) : 'para siempre')}</td><td class="small">${esc(quien(b))}</td></tr>`).join('')}</tbody></table></div>` : '';
        const muestras = d.muestras.length ? `<h6 class="mt-3">Últimas líneas del log</h6><div class="seg-log">${d.muestras.map((m) => esc(m.linea)).join('\n')}</div>` : '';
        $('seg-ip-cuerpo').innerHTML = `
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>${estadoBloqueo(d.bloqueo, d.ip)} ${d.bloqueo && d.bloqueo.motivo ? `<span class="small text-muted ms-1">${esc(d.bloqueo.motivo)}</span>` : ''}</div>
                <div class="d-flex gap-2">${acciones(d.ip, d.bloqueo, d.protegida)}
                    <a class="btn btn-sm btn-outline-secondary" href="https://search.arin.net/rdap/?query=${encodeURIComponent(d.ip)}" target="_blank" rel="noopener" data-spa-skip title="De quién es esta IP (registro público)"><i class="fas fa-search me-1"></i>¿De quién es?</a></div>
            </div>
            ${nota}${entradas}
            <div class="row g-3 mb-2">
                <div class="col-6 col-md-3"><div class="seg-kpi-titulo">Intentos ${per}</div><div class="seg-kpi-valor">${num(d.intentos)}</div></div>
                <div class="col-6 col-md-3"><div class="seg-kpi-titulo">Intentos en total</div><div class="seg-kpi-valor">${num(d.intentos_total)}</div></div>
                <div class="col-6 col-md-3"><div class="seg-kpi-titulo">Primera vez</div><div class="small mt-2">${fecha(d.primera_vez) || '—'}</div></div>
                <div class="col-6 col-md-3"><div class="seg-kpi-titulo">Última vez</div><div class="small mt-2">${fecha(d.ultima_vez) || '—'} <span class="text-muted">${hace(d.ultima_vez)}</span></div></div>
            </div>
            <div class="d-flex justify-content-end"><div class="seg-leyenda" id="seg-ip-leyenda"></div></div>
            <div class="seg-grafica" id="seg-ip-grafica" style="min-height:200px"></div>
            <div class="row g-3 mt-1">
                ${lista('Usuarios o extensiones que probó', d.usuarios, true)}
                ${lista('Qué pasó', d.motivos)}
                ${lista('Tipo de petición', d.tipos)}
                ${lista('Rutas web que buscó', d.rutas, true)}
                ${lista('Respuesta del servidor web', d.estados)}
            </div>
            ${puertos}${bloqueos}${muestras}`;
        // La gráfica necesita el ancho real. Bootstrap no muestra el diálogo hasta que termina de
        // oscurecer el fondo (~150 ms): si los datos llegan antes, medía 0 y salía angosta.
        const pintar = () => pintarGrafica($('seg-ip-grafica'), $('seg-ip-leyenda'), d.serie);
        if (ipVisible) requestAnimationFrame(pintar);
        else $('seg-modal-ip').addEventListener('shown.bs.modal', pintar, { once: true });
    }

    function tipoBloqueo(b) {
        const origen = { manual: 'a mano', automatico: 'automático', reincidente: 'reincidente', fail2ban: 'fail2ban' }[b.origen] || b.origen;
        const tipo = b.tipo === 'permanente' ? '<span class="seg-tag mal">Para siempre</span>' : '<span class="seg-tag aviso">Temporal</span>';
        return `${tipo} <span class="small text-muted">${esc(origen)}</span>`;
    }
    function quien(b) {
        if (b.quitado_por) return `${b.creado_por || 'el sistema'} → quitó ${b.quitado_por}`;
        return b.creado_por || (b.origen === 'fail2ban' ? 'fail2ban' : 'el sistema');
    }

    // ------------------------------------------------------------------ bloquear / desbloquear

    function formBloquear(ip) {
        $('seg-blo-ip').value = ip || '';
        $('seg-blo-motivo').value = '';
        $('seg-blo-error').textContent = '';
        $('seg-t-86400').checked = true;
        abrir('seg-modal-bloquear');
        $('seg-modal-bloquear').addEventListener('shown.bs.modal', () => $(ip ? 'seg-blo-motivo' : 'seg-blo-ip').focus(), { once: true });
    }

    async function bloquear() {
        const t = document.querySelector('input[name="seg-blo-t"]:checked')?.value || '86400';
        const ok = $('seg-blo-ok');
        if (ok.disabled) return;   // Enter dos veces seguidas: un solo envío
        ok.disabled = true;
        try {
            const r = await enviarBloqueo($('seg-blo-ip').value.trim(), t === 'siempre' ? null : +t, $('seg-blo-motivo').value.trim());
            modal('seg-modal-bloquear').hide();
            tras(r, `${r.bloqueo.ip} bloqueada ${r.bloqueo.tipo === 'permanente' ? 'para siempre' : 'por ' + duracion(t === 'siempre' ? 0 : +t)}`);
        } catch (e) { $('seg-blo-error').textContent = e.message; } finally { ok.disabled = false; }
    }

    function enviarBloqueo(ip, seg, motivo) {
        return pedir(`${base()}/bloqueos`, { method: 'POST', body: JSON.stringify({ ip, tipo: seg === null ? 'permanente' : 'temporal', duracion: seg, motivo: motivo || null }) });
    }

    function tras(r, texto) {
        aviso(r.aplicara ? `${texto}. El servicio de protección lo aplica en unos segundos.`
            : `${texto}. Quedó guardado, pero el servicio de protección no está instalado o no responde: no se aplica hasta que funcione.`, r.aplicara ? 'success' : 'warning');
        recargar();
    }

    function formDesbloquear(ip, id) {
        desbloquearIp = ip; desbloquearId = id;
        $('seg-des-texto').innerHTML = id ? `¿Quitar este bloqueo de <b class="seg-mono">${esc(ip)}</b>?` : `¿Quitar todos los bloqueos de <b class="seg-mono">${esc(ip)}</b>? Si sigue atacando, las reglas automáticas la pueden volver a bloquear.`;
        $('seg-des-motivo').value = '';
        $('seg-des-error').textContent = '';
        $('seg-des-confiable').checked = false;
        $('seg-des-conf-box').classList.toggle('d-none', !puedeConfigurar);
        abrir('seg-modal-desbloquear');
    }

    async function desbloquear() {
        const ok = $('seg-des-ok');
        if (ok.disabled) return;
        ok.disabled = true;
        const motivo = $('seg-des-motivo').value.trim() || null;
        const confiable = $('seg-des-confiable').checked;
        try {
            let r;
            if (desbloquearId && !confiable) {
                r = await pedir(`${base()}/bloqueos/${desbloquearId}`, { method: 'DELETE', body: JSON.stringify({ motivo }) });
            } else {
                r = await pedir(`${base()}/desbloquear`, { method: 'POST', body: JSON.stringify({ ip: desbloquearIp, motivo, confiable }) });
            }
            modal('seg-modal-desbloquear').hide();
            tras(r, `${desbloquearIp} desbloqueada${confiable ? ' y marcada como confiable' : ''}`);
        } catch (e) { $('seg-des-error').textContent = e.message; } finally { ok.disabled = false; }
    }

    // ------------------------------------------------------------------ bloqueos

    async function cargarBloqueos(estado, pagina) {
        if (estado) estadoBlo = estado;
        if (pagina) paginaBlo = pagina;
        raiz().querySelectorAll('[data-blo]').forEach((b) => { b.classList.toggle('active', b.dataset.blo === estadoBlo); b.setAttribute('aria-pressed', b.dataset.blo === estadoBlo ? 'true' : 'false'); });
        const t = turno('blo');
        const p = new URLSearchParams({ estado: estadoBlo, pagina: paginaBlo });
        if ($('seg-blo-buscar').value.trim()) p.set('buscar', $('seg-blo-buscar').value.trim());
        let d;
        try { d = await pedir(`${base()}/bloqueos?${p}`); } catch (e) { if (vigente('blo', t)) errorDeCarga(e, 'blo'); return; }
        if (!vigente('blo', t) || !raiz()) return;
        cargaOk('blo');
        $('seg-blo-cuenta').textContent = `${num(d.total)} ${estadoBlo === 'activos' ? 'activos' : 'en total'}`;
        $('seg-bloqueos').innerHTML = d.filas.length ? d.filas.map((b) => {
            const firewall = b.rechazado ? `<span class="seg-txt-mal small" title="${esc(b.rechazado)}"><i class="fas fa-times-circle me-1" aria-hidden="true"></i>no se aplicó</span>`
                : !b.activo ? '<span class="text-muted small">—</span>'
                : b.origen === 'fail2ban' ? '<span class="small text-muted">lo pone fail2ban</span>'
                : b.aplicado ? '<span class="seg-txt-bien small"><i class="fas fa-check-circle me-1" aria-hidden="true"></i>aplicado</span>'
                : '<span class="seg-txt-aviso small"><i class="fas fa-clock me-1" aria-hidden="true"></i>pendiente</span>';
            const quitar = puedeBloquear && b.activo ? `<button type="button" class="btn btn-sm btn-outline-primary" onclick="seguridad.formDesbloquear(${js(b.ip)}, ${Number(b.id)})">Quitar</button>` : '';
            return `<tr>
                <td>${b.ip.includes('/') ? `<span class="seg-mono fw-semibold">${esc(b.ip)}</span>` : `<button type="button" class="seg-ip-btn seg-mono" onclick="seguridad.verIp(${js(b.ip)})">${esc(b.ip)}</button>`}</td>
                <td>${tipoBloqueo(b)}</td>
                <td class="envolver small">${esc(b.motivo || '')}${b.servicio_nombre ? ` <span class="text-muted">· ${esc(b.servicio_nombre)}</span>` : ''}${b.quitado_en ? `<div class="text-muted">Quitado: ${esc(b.quitado_motivo || '')}</div>` : ''}</td>
                <td class="small">${fecha(b.desde)}</td>
                <td class="small">${b.quitado_en ? 'quitado ' + fecha(b.quitado_en) : (b.hasta ? `${fecha(b.hasta)} <span class="text-muted">${b.activo ? falta(b.hasta) : ''}</span>` : 'para siempre')}</td>
                <td class="small">${esc(quien(b))}</td>
                <td>${firewall}</td>
                <td class="text-end">${quitar}</td></tr>`;
        }).join('') : `<tr><td colspan="8" class="text-muted small py-4 text-center">${estadoBlo === 'activos' ? 'No hay IPs bloqueadas ahora.' : 'Todavía no hay bloqueos.'}</td></tr>`;
        paginas($('seg-blo-paginas'), d, (n) => cargarBloqueos(null, n));
    }

    // ------------------------------------------------------------------ puertos

    async function cargarPuertos() {
        const t = turno('puertos');
        let d;
        try { d = await pedir(`${base()}/puertos?periodo=${periodoActual}`); } catch (e) { if (vigente('puertos', t)) errorDeCarga(e, 'puertos'); return; }
        if (!vigente('puertos', t) || !raiz()) return;
        cargaOk('puertos');
        $('seg-puertos').innerHTML = d.puertos.length ? d.puertos.map((p) => `<tr>
            <td class="seg-mono fw-semibold">${p.puerto}<span class="text-muted fw-normal">/${esc(p.proto)}</span></td>
            <td><span class="seg-chip"><i class="seg-muestra ${claseServicio(p.servicio)}"></i>${esc(p.nombre)}</span>${p.proceso ? ` <span class="small text-muted seg-mono">${esc(p.proceso)}</span>` : ''}</td>
            <td class="small">${p.escucha ? (p.publico ? '<span class="seg-tag aviso" title="Escucha en todas las interfaces o en una IP pública">expuesto a internet</span> ' : '<span class="seg-tag neutro">solo red local</span> ') + `<span class="seg-mono text-muted">${esc(p.direcciones.join(', '))}</span>` : '<span class="text-muted">ya no escucha</span>'}</td>
            <td class="num">${num(p.paquetes)}</td><td class="num">${bytes(p.bytes)}</td><td class="num">${num(p.ips)}</td>
            <td class="envolver">${p.top.map((t) => `<button type="button" class="seg-chip seg-mono border-0" onclick="seguridad.verIp(${js(t.ip)})" title="${num(t.paquetes)} paquetes · ${bytes(t.bytes)}">${esc(t.ip)}</button>`).join('') || '<span class="text-muted small">—</span>'}</td>
        </tr>`).join('') : `<tr><td colspan="7" class="text-muted small py-4 text-center">${d.leido ? 'Sin puertos expuestos.' : 'El servicio de protección no está instalado: sin él no se ven los puertos ni el tráfico.'}</td></tr>`;
    }

    // ------------------------------------------------------------------ reglas y confiables

    async function cargarReglas() {
        try { reglasDatos = await pedir(`${base()}/reglas`); } catch (e) { errorDeCarga(e, 'reglas'); return; }
        cargaOk('reglas');
        pintarReglas();
        pintarConfiables();
    }

    function pintarReglas() {
        const cont = $('seg-reglas');
        cont.innerHTML = reglasDatos.reglas.map(htmlRegla).join('');
        // Cambiar un valor no guarda solo: el botón lo dice.
        cont.oninput = cont.onchange = (e) => {
            const bloque = e.target.closest('[data-regla]');
            const b = bloque && bloque.querySelector('.seg-guardar');
            if (!b || b.classList.contains('btn-primary')) return;
            b.classList.replace('btn-outline-primary', 'btn-primary');
            b.insertAdjacentHTML('beforebegin', '<span class="seg-sin-guardar ms-auto">Sin guardar</span>');
            b.classList.remove('ms-auto');
        };
    }

    function htmlRegla(r) {
        const dis = puedeConfigurar ? '' : 'disabled';
        const reinc = r.clave === 'reincidentes';
        const opcionesVentana = reinc ? [[86400, '1 día'], [259200, '3 días'], [604800, '7 días'], [1209600, '14 días'], [2592000, '30 días']]
            : [[60, '1 minuto'], [300, '5 minutos'], [600, '10 minutos'], [3600, '1 hora']];
        if (!opcionesVentana.some(([s]) => s === r.ventana_seg)) opcionesVentana.push([r.ventana_seg, duracion(r.ventana_seg)]);
        const durs = DURACIONES.slice();
        if (!reinc && !durs.some(([s]) => s === r.duracion_seg)) durs.push([r.duracion_seg, duracion(r.duracion_seg)]);
        return `<div class="seg-regla" data-regla="${r.clave}">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-semibold">${reinc ? '<i class="fas fa-redo me-1"></i>' : `<i class="seg-muestra ${claseServicio(r.clave)} me-1"></i>`}${esc(r.nombre)}</div>
                <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" id="seg-r-${r.clave}-activa" ${r.activa ? 'checked' : ''} ${dis}>
                    <label class="form-check-label small" for="seg-r-${r.clave}-activa">Activa</label></div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                ${reinc ? 'Bloquear para siempre a la IP bloqueada' : 'Bloquear'}
                ${reinc ? '' : `<select class="form-select form-select-sm" id="seg-r-${r.clave}-duracion" ${dis} aria-label="Duración">${durs.map(([s, t]) => `<option value="${s}" ${s === r.duracion_seg ? 'selected' : ''}>${t}</option>`).join('')}</select> a la IP con`}
                <input type="number" class="form-control form-control-sm" id="seg-r-${r.clave}-umbral" value="${r.umbral}" min="${reinc ? 2 : 3}" max="100000" ${dis} aria-label="Cuántos">
                ${reinc ? 'veces en' : 'intentos fallidos en'}
                <select class="form-select form-select-sm" id="seg-r-${r.clave}-ventana" ${dis} aria-label="Ventana">${opcionesVentana.map(([s, t]) => `<option value="${s}" ${s === r.ventana_seg ? 'selected' : ''}>${t}</option>`).join('')}</select>
                ${puedeConfigurar ? `<button type="button" class="btn btn-sm btn-outline-primary ms-auto seg-guardar" onclick="seguridad.guardarRegla(${js(r.clave)})">Guardar</button>` : ''}
            </div>
        </div>`;
    }

    function pintarConfiables() {
        const d = reglasDatos;
        $('seg-conf-form').classList.toggle('d-none', !puedeConfigurar);
        $('seg-confiables').innerHTML = d.confiables.length ? `<ul class="seg-lista">${d.confiables.map((c) => `<li><span><span class="seg-mono">${esc(c.ip)}</span> <span class="text-muted">${esc(c.nota || '')}</span></span>
            <span>${puedeConfigurar ? `<button type="button" class="btn btn-sm btn-link p-0 seg-txt-mal" onclick="seguridad.quitarConfiable(${Number(c.id)}, ${js(c.ip)})">Quitar</button>` : ''}</span></li>`).join('')}</ul>`
            : '<div class="small text-muted">Ninguna todavía.</div>';
        $('seg-protegidas').innerHTML = d.protegidas.length ? `<ul class="seg-lista">${d.protegidas.map((p) => `<li><span class="seg-mono">${esc(p.red)}</span><span class="small">${esc(p.tipo === 'servidor' ? 'del servidor' : 'VoIP / oficina')}</span></li>`).join('')}</ul>`
            : '<div class="small text-muted">El servicio de protección todavía no dice cuáles son las redes del servidor.</div>';
    }

    async function guardarRegla(clave) {
        const v = (c) => $(`seg-r-${clave}-${c}`);
        try {
            reglasDatos = await pedir(`${base()}/reglas/${clave}`, { method: 'PUT', body: JSON.stringify({
                activa: v('activa').checked, umbral: +v('umbral').value, ventana_seg: +v('ventana').value,
                duracion_seg: v('duracion') ? +v('duracion').value : null,
            }) });
            const r = reglasDatos.reglas.find((x) => x.clave === clave);
            const viejo = raiz().querySelector(`[data-regla="${clave}"]`);
            if (r && viejo) viejo.outerHTML = htmlRegla(r);
            aviso('Regla guardada. Se aplica desde la siguiente revisión (cada minuto).', 'success');
        } catch (e) { aviso(e.message, 'danger'); }
    }

    async function agregarConfiable() {
        $('seg-conf-error').textContent = '';
        try {
            reglasDatos = await pedir(`${base()}/confiables`, { method: 'POST', body: JSON.stringify({ ip: $('seg-conf-ip').value.trim(), nota: $('seg-conf-nota').value.trim() || null }) });
            $('seg-conf-ip').value = ''; $('seg-conf-nota').value = '';
            pintarConfiables();
            aviso('Agregada a las IPs confiables.', 'success');
        } catch (e) { $('seg-conf-error').textContent = e.message; }
    }

    async function quitarConfiable(id, ip) {
        if (!confirm(`¿Quitar ${ip} de las IPs confiables?\nSi ataca, se podrá volver a bloquear.`)) return;
        try { reglasDatos = await pedir(`${base()}/confiables/${id}`, { method: 'DELETE' }); pintarConfiables(); } catch (e) { aviso(e.message, 'danger'); }
    }

    // ------------------------------------------------------------------ navegación

    function tab(t) {
        tabActual = t;
        raiz().querySelectorAll('[data-tab]').forEach((b) => { b.classList.toggle('active', b.dataset.tab === t); b.setAttribute('aria-selected', b.dataset.tab === t ? 'true' : 'false'); });
        raiz().querySelectorAll('[data-panel]').forEach((p) => p.classList.toggle('d-none', p.dataset.panel !== t));
        cargarTab();
    }
    function cargarTab() {
        return ({ ips: () => cargarIps(), bloqueos: () => cargarBloqueos(), puertos: cargarPuertos, reglas: cargarReglas }[tabActual])();
    }
    function periodo(p) {
        periodoActual = p;
        raiz().querySelectorAll('[data-periodo]').forEach((b) => { b.classList.toggle('active', b.dataset.periodo === p); b.setAttribute('aria-pressed', b.dataset.periodo === p ? 'true' : 'false'); });
        paginaIps = 1;
        recargar();
    }
    function recargar() {
        cargarResumen();
        cargarTab();
        if (ipAbierta && $('seg-modal-ip').classList.contains('show')) verIp(ipAbierta);
    }
    async function actualizar() {
        const b = $('seg-actualizar');
        const icono = b.querySelector('i');
        b.disabled = true;
        icono.classList.add('fa-spin');
        try {
            const r = await pedir(`${base()}/recolectar`, { method: 'POST' });
            if (!r.ok && r.mensaje) aviso(r.mensaje, 'info');
        } catch (e) { aviso(e.message, 'danger'); }
        b.disabled = false;
        icono.classList.remove('fa-spin');
        recargar();
    }
    function filtrarIps() { clearTimeout(esperaIps); esperaIps = setTimeout(() => cargarIps(1), 350); }
    function filtrarBloqueos() { clearTimeout(esperaBlo); esperaBlo = setTimeout(() => cargarBloqueos(null, 1), 350); }

    function iniciar() {
        const r = raiz();
        if (!r) return;
        puedeBloquear = r.dataset.bloquear === '1';
        puedeConfigurar = r.dataset.configurar === '1';
        $('seg-modal-ip').addEventListener('shown.bs.modal', () => { ipVisible = true; });
        $('seg-modal-ip').addEventListener('hidden.bs.modal', () => { ipAbierta = null; ipVisible = false; });
        recargar();
        // El reloj y el redibujo viven en window, no en este cierre: con la navegación SPA cada visita
        // vuelve a crear window.seguridad, y si se salía y volvía antes de un minuto el reloj viejo
        // seguía vivo y repintaba con el periodo de la visita anterior.
        clearInterval(window.__seguridadReloj);
        window.__seguridadReloj = setInterval(() => {
            if (!raiz()) { clearInterval(window.__seguridadReloj); return; }
            if (document.hidden || document.querySelector('.modal.show')) return;
            cargarResumen();
            if (tabActual === 'ips' || tabActual === 'bloqueos') cargarTab();
        }, 60000);
        if (window.__seguridadRedibujar) window.removeEventListener('resize', window.__seguridadRedibujar);
        let ancho = r.clientWidth;
        window.__seguridadRedibujar = () => {
            if (!raiz()) { window.removeEventListener('resize', window.__seguridadRedibujar); return; }
            if (Math.abs(raiz().clientWidth - ancho) > 40 && resumen) { ancho = raiz().clientWidth; pintarGrafica($('seg-grafica'), $('seg-leyenda'), resumen.serie); }
        };
        window.addEventListener('resize', window.__seguridadRedibujar);
    }

    return { iniciar, periodo, actualizar, tab, cargarIps, filtrarIps, cargarBloqueos, filtrarBloqueos, verIp,
             formBloquear, bloquear, formDesbloquear, desbloquear, guardarRegla, agregarConfiable, quitarConfiable };
})();
// En la carga completa, Vue monta #init-vue hasta que llegan los permisos y redibuja lo que
// haya dentro: se pinta cuando ya está montado (__vue_app__). Con la navegación SPA ya lo está.
(function arrancar(intentos) {
    const vue = document.getElementById('init-vue');
    if ((vue && vue.__vue_app__) || intentos >= 100) { window.seguridad.iniciar(); return; }
    setTimeout(() => arrancar(intentos + 1), 100);
})(0);
</script>
@endpush
