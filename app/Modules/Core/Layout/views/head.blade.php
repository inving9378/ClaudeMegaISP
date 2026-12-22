<!-- Preload de CSS críticos -->
<link rel="preload" href="{{ URL::asset('plugins/quasar/css/quasar.prod.css') }}" as="style"
    onload="this.onload=null;this.rel='stylesheet'">
<link rel="preload" href="{{ URL::asset('assets/css/bootstrap.min.css') }}" as="style" id="bootstrap-style"
    onload="this.onload=null;this.rel='stylesheet'">
<link rel="preload" href="{{ URL::asset('assets/css/app.min.css') }}" as="style" id="app-style"
    onload="this.onload=null;this.rel='stylesheet'">

<!-- Preload de fuentes (si las usas) -->
<link rel="preload" href="{{ URL::asset('plugins/quasar/extras/material-icons/material-icons.css') }}" as="style"
    onload="this.onload=null;this.rel='stylesheet'">

<!-- CSS no crítico (cargado normalmente) -->
<link rel="stylesheet" href="{{ URL::asset('assets/css/preloader.min.css') }}" type="text/css" />
<link rel="stylesheet" href="{{ URL::asset('assets/css/icons.min.css') }}" id="icons-style" type="text/css" />
<link rel="stylesheet" href="{{ URL::asset('plugins/quasar/extras/bootstrap-icons/bootstrap-icons.css') }}" type="text/css" />
@php
    try {
        $appCssUrl = mix('css/app.css');
    } catch (\Throwable $e) {
        $appCssUrl = URL::asset('css/app.css');
    }
@endphp
<link rel="stylesheet" href="{{ $appCssUrl }}" type="text/css" />
{{-- #2066: color principal del sistema; después de las hojas del tema para que sus variables ganen --}}
<link rel="stylesheet" href="{{ asset('assets/css/tema-color.css') }}?v={{ filemtime(public_path('assets/css/tema-color.css')) }}">

<!-- Favicon -->
<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
<link rel="shortcut icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">

<!-- Fallback para navegadores sin soporte a preload -->
<noscript>
    <link href="{{ URL::asset('plugins/quasar/css/quasar.prod.css') }}" rel="stylesheet">
    <link href="{{ URL::asset('assets/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ URL::asset('assets/css/app.min.css') }}" rel="stylesheet">
</noscript>

<!-- Hojas de estilo dinámicas -->
@isset($packages['css'])
    @foreach ($packages['css'] as $package_css)
        <link href="{{ URL::asset($package_css->url) }}" rel="stylesheet" type="text/css" />
    @endforeach
@endisset


<!-- CSRF Token -->
<meta name="csrf-token" content="{{ csrf_token() }}">
@auth<meta name="user-id" content="{{ auth()->id() }}">@endauth

<!-- Script para manejar el preload -->
<script>
    /* Función para cargar CSS con preload */
    function loadCSS(e, n, o, t) {
        "use strict";
        var d = window.document.createElement("link");
        var i = n || window.document.getElementsByTagName("script")[0];
        d.rel = "stylesheet";
        d.href = e;
        d.media = "only x";
        t && (d.id = t);
        i.parentNode.insertBefore(d, i);
        setTimeout(function() {
            d.media = o || "all";
        });
    }
</script>

<style>
/* Centrar verticalmente los items del clúster derecho: antes solo alcanzaba a los
   .header-item hijos DIRECTOS del row, así que el engrane (torre-compuertas, hijo directo)
   quedaba centrado mientras que la campana/Jarvis/usuario (envueltos en .dropdown/.d-inline-block)
   no recibían el mismo trato y se veían desalineados. Dos reglas: la primera centra el contenido
   de CUALQUIER hijo directo del row (header-item o wrapper); la segunda alcanza a los .header-item
   sin importar cuántos niveles de wrapper tengan encima. */
.navbar-header > .d-flex:last-child > * {
    display: flex;
    align-items: center;
    /* #9990529: .d-inline-block de Bootstrap trae display:inline-block!important, que
       gana sobre el display:flex de arriba y saca a ese wrapper (el del engrane, entre
       otros) de la negociación de flex del row salvo por align-self (heredado de
       align-items). Fijar align-self explícito aquí blinda la altura contra cualquier
       diferencia de caja entre wrappers hermanos (<a> vs <button>, con/sin .dropdown). */
    align-self: center !important;
}
.navbar-header > .d-flex:last-child .header-item {
    display: flex;
    align-items: center;
}
/* El badge de la campana (.noti-icon .badge{right:4px} del tema) pelea con la utilidad
   BS5 start-100 (left:100%): un elemento absoluto con left Y right a la vez se estira en
   vez de quedar como píldora. Selector más específico que anula el right del tema cuando
   el badge ya trae el posicionamiento BS5 (translate-middle), dejando solo left:100%
   (top ya lo gana top-0!important de BS5; padding/line-height de .badge quedan intactos). */
.noti-icon .badge.translate-middle {
    right: auto;
}
/* alinear verticalmente TODO el clúster derecho (el engrane salía más alto) */
.navbar-header > .d-flex:last-child { align-items: center; }
/* contadores del header como superposición VISIBLE DENTRO de la esquina sup-der del
   icono (v3, #9990599): en v2 el botón está pegado al borde superior del header y
   top:2px del botón coincidía con el tope del viewport → el badge se cortaba por
   arriba. Se baja el badge (top:15px) para que quede sobre la esquina sup-der del
   icono (el botón mide 70px con el icono centrado ~35px) y completamente visible. */
.badge.hdr-badge-corner {
    top: 15px !important;
    right: 8px !important;
    left: auto !important;
    bottom: auto !important;
    transform: none !important;
}
/* Fase 1 responsive header global (#9991183): el clúster derecho del header (avatar +
   nombre + chevron del dropdown de usuario, más los SVGs/íconos de Torre/conciliación/
   notificaciones/modo oscuro) usaba tamaños FIJOS en px sin ninguna regla de reducción
   continua — el avatar 36x36 fijo, el nombre sin tope de ancho, los SVGs de feather
   (campana, sol/luna) y los íconos de fuente en 20px/16px fijos. Como .btn trae
   white-space:nowrap y #page-topbar es position:fixed sin overflow declarado, en viewports
   angostos (o con varios widgets activos a la vez) el ancho natural del row de la derecha
   supera el disponible y lo que no cabe queda fuera del viewport — el avatar, al ser lo más
   a la derecha, es lo primero que "se corta". clamp() reduce estos tamaños de forma continua
   en vez de quedar fijos; el nombre gana tope de ancho + ellipsis para nunca desbordar;
   object-fit + flex-shrink:0 evitan que la imagen se deforme o se aplaste en el layout flex. */
.header-profile-user {
    width: clamp(28px, 4vw, 36px);
    height: clamp(28px, 4vw, 36px);
    object-fit: cover;
    object-position: center;
    flex-shrink: 0;
}
#page-header-user-dropdown > span.fw-medium {
    display: inline-block;
    max-width: clamp(60px, 12vw, 160px);
    font-size: clamp(0.72rem, 1.4vw, 0.875rem);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: middle;
}
#page-header-user-dropdown > i.mdi-chevron-down {
    font-size: clamp(0.85rem, 1.4vw, 1.1rem);
}
#page-topbar .icon-lg {
    width: clamp(16px, 2vw, 20px);
    height: clamp(16px, 2vw, 20px);
}
#page-topbar .header-item > i.fa,
#page-topbar .header-item > i.fas,
#page-topbar .header-item > i.far {
    font-size: clamp(14px, 1.6vw, 16px);
}
/* «Cargando…» mientras arranca Vue (21-dic): las pantallas hechas en Vue salen en blanco hasta que el navegador
   procesa app.js. Vue 3 marca el contenedor con data-v-app al montarse; hasta entonces se ve este aviso. Aparece
   con 0.4 s de retraso para que no parpadee cuando la carga es rápida. El mismo aviso (.megaisp-cargando) sale
   mientras baja el archivo del módulo de la pantalla (resources/js/registro/diferido.js). */
#init-vue:not([data-v-app])::after,
.megaisp-cargando::after {
    content: "Cargando…";
    display: block;
    margin: 2.5rem auto;
    padding-top: 2.75rem;
    text-align: center;
    font-size: 0.95rem;
    color: #6c757d;
    background: no-repeat center top / 2rem 2rem
        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 50 50'%3E%3Ccircle cx='25' cy='25' r='20' fill='none' stroke='%231E88E5' stroke-width='5' stroke-linecap='round' stroke-dasharray='90 150'%3E%3CanimateTransform attributeName='transform' type='rotate' from='0 25 25' to='360 25 25' dur='0.9s' repeatCount='indefinite'/%3E%3C/circle%3E%3C/svg%3E");
    opacity: 0;
    animation: megaisp-cargando-aparece 0.2s ease-out 0.4s forwards;
}
@keyframes megaisp-cargando-aparece {
    to { opacity: 1; }
}
.megaisp-no-cargo {
    margin: 2.5rem auto;
    text-align: center;
    color: #6c757d;
}
</style>
