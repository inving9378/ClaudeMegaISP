@php
    $config = $configLayout(auth()->user()->id);
    $logo = $logoMeganet();
    $logoName = $logo['name'];
    if ($logoName) {
        $logoPath = $logo['url_logo'];
        // $logoPath = str_replace('public', '/storage', $logoPath);
    }

@endphp

<header id="page-topbar">
    <div class="navbar-header">
        <div class="d-flex">
            <!-- LOGO -->
            <div class="navbar-brand-box">
                <a href="{{ url('/') }}" class="logo logo-dark">
                    <span class="logo-sm">
                        <img src="{{ $logoName ? asset($logoPath) : asset('/images/logo_meganet_oficial.png') }}"
                            alt="Logo" height="24">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ $logoName ? asset($logoPath) : asset('/images/logo_meganet_oficial.png') }}"
                            alt="Logo" height="40">
                    </span>
                </a>

                <a href="{{ url('/') }}" class="logo logo-light">
                    <span class="logo-sm">
                        <img src="{{ $logoName ? asset($logoPath) : asset('/images/logo_meganet_oficial.png') }}"
                            alt="Logo" height="24">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ $logoName ? asset($logoPath) : asset('/images/logo_meganet_oficial.png') }}"
                            alt="Logo" height="40">
                    </span>
                </a>
            </div>

            <button type="button" class="btn btn-sm px-3 font-size-16 header-item" id="vertical-menu-btn">
                <i class="fa fa-fw fa-bars"></i>
            </button>

            {{-- Badge de instancia de producción (solo en consumidoras: ver TopbarComposer).
                 Estilo 100% con tokens de dark-light-tokens.css → claro + oscuro, nada hardcoded. --}}
            @if ($showProductionBadge ?? false)
                <style>
                    .megaisp-prod-pill {
                        display: inline-flex;
                        align-items: center;
                        gap: .4rem;
                        padding: .22rem .7rem;
                        border-radius: 999px;
                        background: var(--bg-surface);
                        border: 1px solid var(--border-default);
                        font-size: .72rem;
                        font-weight: 600;
                        letter-spacing: .02em;
                        line-height: 1.4;
                        white-space: nowrap;
                        color: var(--success);
                    }
                    .megaisp-prod-pill__ver {
                        color: var(--text-secondary);
                        font-weight: 500;
                    }
                </style>
                <span class="header-item d-flex align-items-center" style="cursor: default;">
                    <span class="megaisp-prod-pill"
                          title="Instancia de producción · versión instalada {{ $installedVersion }}">
                        PRODUCCIÓN
                        <span class="megaisp-prod-pill__ver">· {{ $installedVersion }}</span>
                    </span>
                </span>
            @endif

            {{-- Badge CLAUDE TEST (#53): solo en instancias NO productivas (dev/test).
                 Se oculta automáticamente donde se muestra el badge de PRODUCCIÓN. --}}
            @unless ($showProductionBadge ?? false)
                <span class="header-item d-flex align-items-center" style="cursor: default;">
                    <span class="megaisp-claude-test-pill" title="Instancia de pruebas · Claude">
                        CLAUDE TEST
                    </span>
                </span>
                <style>
                    .megaisp-claude-test-pill {
                        display: inline-flex;
                        align-items: center;
                        padding: .22rem .7rem;
                        border-radius: 999px;
                        background: #FF7A00;
                        color: #fff;
                        font-size: 11.5px;
                        font-weight: 600;
                        letter-spacing: .03em;
                        line-height: 1.4;
                        white-space: nowrap;
                    }
                </style>
            @endunless
        </div>

        <div class="d-flex">
            <Mode-Visual-Body user="{{ auth()->user()->id }}" configlayout="{{ json_encode($config) }}">
            </Mode-Visual-Body>

            <!-- MANUAL_TEST_OK -->
            @if(auth()->user()->can('manual_view'))
                <button type="button"
                    class="btn header-item"
                    title="Manual de Usuario"
                    onclick="window.location.href='{{ url('/manual') }}'">
                    <i class="fas fa-book-open"></i>
                </button>
            @endif

            <button class="btn header-item" type="button" data-bs-toggle="offcanvas" data-bs-target="#offcanvasRight"
                aria-controls="offcanvasRight">
                <i class="far fa-folder-open"></i>
            </button>

            {{-- ENTREGABLE B — Tablero de compuertas de la Torre. Visible desde todas las
                pestañas porque la cabecera se renderiza en todas. Se controla por ROL, no por
                permiso: es una consola de estado del circuito, no un ajuste del sistema.
                Se usa auth()->user()->hasRole(...) y no @@role/@@can, que en este layout no
                evalúan (mismo motivo por el que aquí se escribe @@if(auth()->user()->can(...))). --}}
            {{-- Engrane ocultado a solicitud de Irving 2026-09-17 — ver Hoja de Ruta #9991216.
                 Solo deja de MONTARSE el componente <torre-compuertas> (resources/js/shared/TorreCompuertas.vue:
                 semáforo de compuertas del circuito con badge de rojos, enlace a /releases?tab=configuracion,
                 polling cada 30 s). Ruta, controlador, permiso y el .vue quedan intactos: la pantalla sigue
                 accesible por la pestaña Configuración de la Torre y por la burbuja de Jarvis.
                 Reversa: descomentar el bloque de abajo + view:clear && config:clear && route:clear && view:cache.
                 Revisión a 7 días: eliminar definitivo o consolidar el semáforo en JarvisBurbuja.vue. --}}
            {{--
            @if(auth()->user()->hasRole('super-administrator') || auth()->user()->hasRole('DESARROLLADOR'))
                <torre-compuertas></torre-compuertas>
            @endif
            --}}

            {{-- Fase 6 — Campana de conciliación de pagos pendiente (solo con permiso). --}}
            @if(auth()->user() && auth()->user()->can('conciliacion.manage'))
                <conciliacion-bell
                    endpoint="{{ route('finanzas.conciliacion-cola.pendientes') }}"
                    queue-url="{{ url('/finanzas/conciliacion-cola') }}"
                    :poll-seconds="{{ (int) config('payments.conciliacion_poll_seconds', 45) }}"
                ></conciliacion-bell>
            @endif

            {{-- #9990615 — la campana se auto-refresca por polling (ver NotificationBell.vue);
                 la carga inicial sigue viniendo server-side, sin esperar al primer poll.
                 2026-10-27: se dibuja siempre. Solo salía donde el controlador pasaba $notifications
                 y en Talento (donde vive el técnico) no salía; ahí pide los avisos al cargar. --}}
            <notification-bell initial="{{ json_encode($notifications ?? []) }}"
                initial-total="{{ $notificationsTotal ?? 0 }}"></notification-bell>

            <div class="dropdown d-inline-block">
                <button type="button" class="btn header-item bg-soft-light border-start border-end"
                    id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true"
                    aria-expanded="false">
                    <img class="rounded-circle header-profile-user" src="{{ auth()->user()->url_photography }}"
                        alt="Header Avatar">
                    <span
                        class="d-none d-xl-inline-block ms-1 fw-medium">{{ \Illuminate\Support\Facades\Auth::user()->name }}</span>
                    <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    {{-- Mi día — atajo a la propia ficha de Talento, donde quedó lo que tenía el Portal
                         (2026-10-23). Solo para quien tiene ficha; @can no funciona en Blade. --}}
                    @php
                        $miFichaTalento = auth()->user()->can('portal.colaborador')
                            ? \App\Modules\Addons\Talento\Support\Actor::for(auth()->user())->talento()
                            : null;
                    @endphp
                    @if($miFichaTalento)
                        <a class="dropdown-item" href="{{ url('/talento/colaborador/' . $miFichaTalento->id . '?tab=mi_dia') }}">
                            <i class="mdi mdi-account-hard-hat font-size-16 align-middle me-1"></i> Mi día
                        </a>
                        <div class="dropdown-divider"></div>
                    @endif
                    <!-- item-->
                    <a class="dropdown-item" href="{{ url('/perfil/' . auth()->user()->id) }}"><i
                            class="mdi mdi-face-profile font-size-16 align-middle me-1"></i> Perfil</a>
                    <a class="dropdown-item" href="{{ route('profile.password.show') }}"><i
                            class="mdi mdi-lock-reset font-size-16 align-middle me-1"></i> Cambiar contraseña</a>
                    <a class="dropdown-item" href="{{ route('logout') }}"
                        data-spa-skip
                        onclick="event.preventDefault(); window.__clearSidebarState && window.__clearSidebarState(); window.__logoutWithFreshCsrf ? window.__logoutWithFreshCsrf('logout-form') : document.getElementById('logout-form').submit();">
                        <i class="mdi mdi-logout font-size-16 align-middle me-1"></i> Desconectar
                    </a>

                    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                        @csrf
                    </form>
                </div>
            </div>
        </div>
    </div>
</header>

<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasRight" aria-labelledby="offcanvasRightLabel" style="width: 350px;">
    <div class="offcanvas-header bg-light border-bottom">
        <h5 id="offcanvasRightLabel" class="mb-0">

            {{-- Verificar permisos para mostrar hipervínculo o texto plano --}}
            @if(auth()->user()->can('documentation_add_documentation') ||
                auth()->user()->can('documentation_edit_documentation') ||
                auth()->user()->can('documentation_delete_documentation'))
                <a href="{{ url('/administracion/documentation/documentation_menu') }}"
                    class="text-decoration-none"
                    {{-- Ajuste para cambio de color al hacer mouseover --}}
                    style="color: inherit; transition: color 0.2s ease;"
                    onmouseover="this.style.color='#0d6efd'"
                    onmouseout="this.style.color='inherit'"
                    title="Ir a Administración de Documentación">
                    <i class="far fa-folder-open me-2"></i>
                    Documentación
                </a>
            @else
                <i class="far fa-folder-open me-2 text-primary"></i>
                Documentación
            @endif

        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"
            aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body p-0 bg-white">
        <documentation-tree-menu></documentation-tree-menu>
    </div>
</div>
