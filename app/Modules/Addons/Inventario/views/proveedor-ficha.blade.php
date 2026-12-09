@extends('core-layout::master')

@section('title', 'Proveedor')

@section('styles')
@if($seguimiento)
{{-- #2541: mapa compartido del sistema (Leaflet servido en /assets/libs + teselas OSM, igual que el resto de módulos; sin llaves propias). --}}
<link rel="stylesheet" href="/assets/libs/leaflet/leaflet.css">
<script src="/assets/libs/leaflet/leaflet.js"></script>
@endif
@endsection

@section('content')
{{-- #2539 (E5 de #2516, pantalla 7): ficha de proveedor con pestañas. Solo lectura; el ingreso va en su pantalla. Diseño plano, azul, sin morado. --}}
<div class="container-fluid p-3" id="inv-prov">
    <div class="ip-cabecera">
        <div>
            <h4>{{ $proveedor['nombre'] }}</h4>
            <div class="ip-sub">Proveedor{{ $proveedor['rfc'] ? ' · RFC ' . $proveedor['rfc'] : '' }}</div>
        </div>
        <div style="display:flex;gap:8px">
            <a class="ip-btn sec" href="{{ url('/inventory/supplier/show/' . $proveedor['id']) }}">Vista anterior</a>
            @if($puedeIngresar)
                <a class="ip-btn" href="{{ url('/inventory/proveedores/ingreso?proveedor=' . $proveedor['id']) }}">Registrar ingreso</a>
            @endif
        </div>
    </div>

    <div class="ip-tabs" role="tablist">
        <button class="ip-tab activa" data-tab="datos">Datos</button>
        <button class="ip-tab" data-tab="por_recoger">Por recoger <span class="ip-cont" id="ip-contador">{{ $proveedor['por_recoger'] }}</span></button>
        <button class="ip-tab" data-tab="historial">Historial de compras</button>
        <button class="ip-tab" data-tab="catalogo">Catálogo y precios</button>
        <button class="ip-tab" data-tab="contactos">Contactos</button>
    </div>

    <div id="ip-panel">
        <dl class="ip-datos" id="ip-datos">
            <dt>Nombre</dt><dd>{{ $proveedor['nombre'] }}</dd>
            <dt>RFC</dt><dd>{{ $proveedor['rfc'] ?: '—' }}</dd>
            <dt>Dirección</dt><dd>{{ $proveedor['direccion'] ?: '—' }}</dd>
            <dt>Teléfono</dt><dd>{{ $proveedor['telefono'] ?: '—' }}</dd>
            <dt>Correo</dt><dd>{{ $proveedor['correo'] ?: '—' }}</dd>
            <dt>Estado</dt><dd>{{ $proveedor['estado'] === 'active' ? 'Activo' : 'Inactivo' }}</dd>
            @if($seguimiento)
                <dt>Ubicación</dt>
                <dd>
                    <span id="ip-ubic-texto">{{ $proveedor['latitud'] !== null ? number_format($proveedor['latitud'], 6) . ', ' . number_format($proveedor['longitud'], 6) : 'Sin ubicación' }}</span>
                    @if($puedeUbicar)
                        <span class="ip-sub"> · haz clic en el mapa para elegir el punto</span>
                        <button class="ip-btn ip-mini" id="ip-ubic-guardar" disabled>Guardar ubicación</button>
                        <button class="ip-btn sec ip-mini" id="ip-ubic-quitar"{{ $proveedor['latitud'] === null ? ' disabled' : '' }}>Quitar</button>
                    @endif
                    <div class="ip-mapa" id="ip-mapa"></div>
                </dd>
            @endif
        </dl>
    </div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<style>
    #inv-prov { --azul: #1E88E5; --rojo: #E53935; --verde: #43A047; --gris: #607D8B; --borde: #E3E8EE; }
    #inv-prov .ip-cabecera { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 14px; }
    #inv-prov .ip-cabecera h4 { margin: 0; font-weight: 600; }
    #inv-prov .ip-sub { color: var(--gris); font-size: 13px; }
    #inv-prov .ip-btn { background: var(--azul); color: #fff; border: 0; border-radius: 6px; padding: 7px 14px; text-decoration: none; cursor: pointer; font-size: 13px; }
    #inv-prov .ip-btn:hover { filter: brightness(.95); color: #fff; }
    #inv-prov .ip-btn.sec { background: #fff; color: var(--azul); border: 1px solid var(--azul); }
    #inv-prov .ip-btn[disabled] { opacity: .45; cursor: not-allowed; }
    #inv-prov .ip-tabs { display: flex; flex-wrap: wrap; gap: 4px; border-bottom: 1px solid var(--borde); margin-bottom: 16px; }
    #inv-prov .ip-tab { background: none; border: 0; border-bottom: 2px solid transparent; padding: 8px 14px; color: var(--gris); cursor: pointer; font-size: 14px; }
    #inv-prov .ip-tab.activa { color: var(--azul); border-bottom-color: var(--azul); font-weight: 500; }
    #inv-prov .ip-cont { display: inline-block; background: #E3F2FD; color: var(--azul); border-radius: 10px; padding: 0 8px; font-size: 12px; margin-left: 4px; }
    #inv-prov .ip-resumen { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-bottom: 16px; }
    #inv-prov .ip-caja { background: #fff; border: 1px solid var(--borde); border-radius: 8px; padding: 14px 16px; }
    #inv-prov .ip-num { font-size: 24px; font-weight: 600; color: #263238; line-height: 1.1; }
    #inv-prov .ip-etq { color: var(--gris); font-size: 13px; }
    #inv-prov .ip-compra { background: #fff; border: 1px solid var(--borde); border-top: 3px solid var(--azul); border-radius: 8px; padding: 12px 14px; margin-bottom: 12px; }
    #inv-prov .ip-compra-cab { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
    #inv-prov table { width: 100%; background: #fff; border: 1px solid var(--borde); border-radius: 8px; border-collapse: separate; border-spacing: 0; }
    #inv-prov th, #inv-prov td { padding: 8px 12px; border-bottom: 1px solid var(--borde); font-size: 13px; }
    #inv-prov th { color: var(--gris); font-weight: 500; text-align: left; }
    #inv-prov tr:last-child td { border-bottom: 0; }
    #inv-prov .num { text-align: right; }
    #inv-prov .ip-chip { display: inline-block; border-radius: 12px; padding: 2px 10px; font-size: 12px; font-weight: 500; }
    #inv-prov .ip-chip.rojo { background: #FDECEA; color: var(--rojo); }
    #inv-prov .ip-chip.verde { background: #E8F5E9; color: var(--verde); }
    #inv-prov .ip-chip.azul { background: #E3F2FD; color: var(--azul); }
    #inv-prov .ip-chip.gris { background: #ECEFF1; color: var(--gris); }
    #inv-prov .ip-vacio { color: var(--gris); padding: 12px 0; }
    #inv-prov .ip-datos { display: grid; grid-template-columns: max-content 1fr; gap: 8px 18px; background: #fff; border: 1px solid var(--borde); border-radius: 8px; padding: 14px 16px; font-size: 14px; }
    #inv-prov .ip-datos dt { color: var(--gris); font-weight: 400; }
    #inv-prov .ip-datos dd { margin: 0; }
    #inv-prov .ip-mapa { height: 280px; border: 1px solid var(--borde); border-radius: 8px; margin-top: 6px; }
    #inv-prov .ip-mini { padding: 3px 9px; font-size: 12px; }
    #inv-prov .ip-dialogo { position: fixed; inset: 0; background: rgba(38,50,56,.35); display: flex; align-items: center; justify-content: center; z-index: 2000; }
    #inv-prov .ip-dialogo > div { background: #fff; border-radius: 8px; padding: 16px 18px; min-width: 280px; max-width: 92vw; }
    #inv-prov .ip-dialogo label { display: block; font-size: 13px; color: var(--gris); margin: 8px 0 3px; }
    #inv-prov .ip-dialogo input { width: 100%; border: 1px solid var(--borde); border-radius: 6px; padding: 6px 8px; }
    #inv-prov .ip-pag { display: flex; gap: 8px; align-items: center; justify-content: flex-end; margin-top: 10px; font-size: 13px; color: var(--gris); }
    @media print {
        body * { visibility: hidden; }
        #ip-imprimible, #ip-imprimible * { visibility: visible; }
        #ip-imprimible { position: absolute; left: 0; top: 0; width: 100%; }
        #ip-imprimible .ip-btn, #ip-imprimible .ip-no-imprimir { display: none !important; }
    }
    /* #2602: tema oscuro (misma paleta que #2576/#2583). */
    [data-layout-mode=dark] #inv-prov { --borde: #3a3d50; --gris: #8c95a3; color: #ced4da; }
    [data-layout-mode=dark] #inv-prov .ip-caja, [data-layout-mode=dark] #inv-prov .ip-compra, [data-layout-mode=dark] #inv-prov table, [data-layout-mode=dark] #inv-prov .ip-datos, [data-layout-mode=dark] #inv-prov .ip-dialogo > div { background: #2a2d3e; }
    [data-layout-mode=dark] #inv-prov .ip-cabecera h4, [data-layout-mode=dark] #inv-prov .ip-num { color: #e9ecef; }
    [data-layout-mode=dark] #inv-prov th, [data-layout-mode=dark] #inv-prov td, [data-layout-mode=dark] #inv-prov .ip-datos dd { color: #ced4da; }
    [data-layout-mode=dark] #inv-prov th { color: #adb5bd; }
    [data-layout-mode=dark] #inv-prov .ip-btn.sec { background: transparent; color: #90caf9; border-color: #1e88e5; }
    [data-layout-mode=dark] #inv-prov .ip-tab.activa { color: #90caf9; border-bottom-color: #90caf9; }
    [data-layout-mode=dark] #inv-prov .ip-cont, [data-layout-mode=dark] #inv-prov .ip-chip.azul { background: rgba(30, 136, 229, .18); color: #90caf9; }
    [data-layout-mode=dark] #inv-prov .ip-chip.rojo { background: rgba(229, 57, 53, .18); color: #ef9a9a; }
    [data-layout-mode=dark] #inv-prov .ip-chip.verde { background: rgba(67, 160, 71, .18); color: #a5d6a7; }
    [data-layout-mode=dark] #inv-prov .ip-chip.gris { background: rgba(144, 164, 174, .18); color: #b0bec5; }
    [data-layout-mode=dark] #inv-prov .ip-dialogo input { background: #232637; color: #ced4da; }
</style>
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var base = '/inventory/proveedores/ficha/{{ $proveedor['id'] }}';
    var puedeIngresar = @json($puedeIngresar);
    var seguimiento = @json($seguimiento);
    var puedeUbicar = @json($puedeUbicar);
    var ubic = seguimiento ? {lat: @json($proveedor['latitud'] ?? null), lng: @json($proveedor['longitud'] ?? null)} : null;
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }
    function enviar(url, datos) {
        return fetch(url, {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify(datos)})
            .then(function (r) { return r.json().then(function (j) { if (!r.ok) { var e = j.errors ? Object.values(j.errors)[0][0] : (j.message || 'No se pudo guardar.'); throw new Error(e); } return j; }); });
    }
    function hoy() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    var panel = document.getElementById('ip-panel');
    var datosHtml = panel.innerHTML;
    var actual = 'datos';
    var estados = {pending: 'azul', dispatched: 'gris', received: 'verde', cancelled: 'rojo', denied: 'rojo'};
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[x]; }); }
    function num(n) { return Number(n || 0).toLocaleString('es-MX', {maximumFractionDigits: 2}); }
    function dinero(n) { return n == null ? '—' : Number(n).toLocaleString('es-MX', {style: 'currency', currency: 'MXN'}); }
    function fecha(f) { if (!f) { return '—'; } var d = new Date(String(f).substring(0, 10) + 'T12:00:00'); return isNaN(d) ? esc(f) : d.toLocaleDateString('es-MX', {day: '2-digit', month: 'short', year: 'numeric'}); }
    function chip(e, n) { return '<span class="ip-chip ' + (estados[e] || 'gris') + '">' + esc(n) + '</span>'; }
    function pag(d) {
        if (d.paginas <= 1) { return ''; }
        return '<div class="ip-pag ip-no-imprimir">Página ' + d.pagina + ' de ' + d.paginas +
            ' <button class="ip-btn sec" data-pag="' + (d.pagina - 1) + '"' + (d.pagina <= 1 ? ' disabled' : '') + '>Anterior</button>' +
            ' <button class="ip-btn sec" data-pag="' + (d.pagina + 1) + '"' + (d.pagina >= d.paginas ? ' disabled' : '') + '>Siguiente</button></div>';
    }

    var pintores = {
        por_recoger: function (d) {
            document.getElementById('ip-contador').textContent = d.resumen.compras;
            var r = d.resumen, a = r.mas_antigua;
            var html = '<div id="ip-imprimible"><div class="ip-resumen">' +
                '<div class="ip-caja"><div class="ip-num">' + num(r.compras) + '</div><div class="ip-etq">Compras por recoger</div></div>' +
                '<div class="ip-caja"><div class="ip-num" style="font-size:18px">' + (a ? fecha(a.fecha) : '—') + '</div><div class="ip-etq">La más antigua' + (a && a.folio ? ' · ' + esc(a.folio) : '') + '</div></div>' +
                (r.pagado_sin_recoger ? '<div class="ip-caja"><div class="ip-num">' + num(r.pagado_sin_recoger.renglones) + '</div><div class="ip-etq">Pagado sin recoger · ' + num(r.pagado_sin_recoger.compras) + ' compra(s)</div></div>' : '') +
                '</div><div style="text-align:right;margin-bottom:10px"><button class="ip-btn sec" id="ip-imprimir"' + (d.compras.length ? '' : ' disabled') + '>Imprimir lista</button></div>';
            html += d.compras.length ? d.compras.map(function (c) {
                return '<div class="ip-compra"><div class="ip-compra-cab"><div><b>Compra ' + esc(c.folio || ('#' + c.id)) + '</b> <span class="ip-sub">' + fecha(c.fecha) + '</span></div>' + chip(c.estado, c.estado_nombre) + '</div>' +
                    '<table><thead><tr><th>Artículo</th><th class="num">Comprado</th><th class="num">Recogido</th><th class="num">Falta</th>' + (seguimiento ? '<th>Pagado</th>' : '') + '<th class="ip-no-imprimir"></th></tr></thead><tbody>' +
                    c.renglones.map(function (x) {
                        var boton = '';
                        if (puedeIngresar) {
                            boton = x.por_ingresar > 0
                                ? '<a class="ip-btn" href="/inventory/proveedores/ingreso?renglon=' + x.id + '">Recoger</a>'
                                : '<span class="ip-sub" title="Ya se distribuyó: se acepta en el almacén">Por aceptar en almacén</span>';
                        }
                        var recogido = num(x.recogido), pagado = '';
                        if (seguimiento) {
                            if (x.recogido_marcado != null) { recogido += '<div class="ip-sub">marcado ' + num(x.recogido_marcado) + ' el ' + fecha(x.recogido_fecha) + '</div>'; }
                            pagado = '<td>' + (x.pagado ? '<span class="ip-chip verde">Pagado</span><div class="ip-sub">' + fecha(x.pagado_fecha) + '</div>' : '<span class="ip-chip gris">Sin pagar</span>') +
                                (puedeIngresar ? '<div class="ip-no-imprimir" style="margin-top:4px"><button class="ip-btn sec ip-mini" data-pagado="' + x.id + '" data-valor="' + (x.pagado ? 0 : 1) + '">' + (x.pagado ? 'Quitar pagado' : 'Marcar pagado') + '</button></div>' : '') + '</td>';
                            if (puedeIngresar) { boton += ' <button class="ip-btn sec ip-mini" data-recogido="' + x.id + '" data-max="' + x.comprado + '" data-actual="' + (x.recogido_marcado != null ? x.recogido_marcado : '') + '">Marcar recogido</button>'; }
                        }
                        return '<tr><td>' + esc(x.articulo) + (x.en_camino > 0 ? '<div class="ip-sub">' + num(x.en_camino) + ' por aceptar en almacén</div>' : '') + '</td>' +
                            '<td class="num">' + num(x.comprado) + ' ' + esc(x.unidad || '') + '</td><td class="num">' + recogido + '</td>' +
                            '<td class="num"><span class="ip-chip rojo">' + num(x.falta) + '</span></td>' + pagado + '<td class="ip-no-imprimir num">' + boton + '</td></tr>';
                    }).join('') + '</tbody></table></div>';
            }).join('') : '<div class="ip-vacio">No hay nada por recoger con este proveedor.</div>';
            return html + '</div>' + pag(d);
        },
        historial: function (d) {
            return d.filas.length ? '<table><thead><tr><th>Fecha</th><th>Compra</th><th>Estado</th><th class="num">Renglones</th><th class="num">Total</th></tr></thead><tbody>' +
                d.filas.map(function (f) {
                    return '<tr><td>' + fecha(f.fecha) + '</td><td><a href="/inventory/supplier-invoice/show/' + f.id + '">' + esc(f.folio || ('#' + f.id)) + '</a></td><td>' + chip(f.estado, f.estado_nombre) + '</td>' +
                        '<td class="num">' + f.renglones + '</td><td class="num">' + dinero(f.total) + '</td></tr>';
                }).join('') + '</tbody></table>' + pag(d) : '<div class="ip-vacio">Este proveedor aún no tiene compras.</div>';
        },
        catalogo: function (d) {
            return d.filas.length ? '<table><thead><tr><th>Artículo</th><th class="num">Precio</th><th class="num">Precio mayoreo</th><th class="num">Desde</th><th>Estado</th></tr></thead><tbody>' +
                d.filas.map(function (f) {
                    return '<tr><td>' + esc(f.articulo) + (f.unidad ? ' <span class="ip-sub">(' + esc(f.unidad) + ')</span>' : '') + '</td><td class="num">' + dinero(f.precio) + '</td>' +
                        '<td class="num">' + dinero(f.precio_mayoreo) + '</td><td class="num">' + (f.minimo_mayoreo ? num(f.minimo_mayoreo) : '—') + '</td>' +
                        '<td>' + (f.activo ? '<span class="ip-chip verde">Activo</span>' : '<span class="ip-chip gris">Inactivo</span>') + '</td></tr>';
                }).join('') + '</tbody></table>' + pag(d) : '<div class="ip-vacio">Sin artículos en el catálogo de este proveedor.</div>';
        },
        contactos: function (d) {
            return d.filas.length ? '<table><thead><tr><th>Nombre</th><th>Puesto</th><th>Teléfono</th><th>Correo</th><th>Estado</th></tr></thead><tbody>' +
                d.filas.map(function (f) {
                    return '<tr><td>' + esc(f.nombre) + '</td><td>' + esc(f.puesto || '—') + '</td><td>' + esc(f.telefono || '—') + '</td><td>' + esc(f.correo || '—') + '</td>' +
                        '<td>' + (f.activo ? '<span class="ip-chip verde">Activo</span>' : '<span class="ip-chip gris">Inactivo</span>') + '</td></tr>';
                }).join('') + '</tbody></table>' : '<div class="ip-vacio">Sin contactos registrados.</div>';
        }
    };

    function cargar(tab, pagina) {
        actual = tab;
        document.querySelectorAll('#inv-prov .ip-tab').forEach(function (b) { b.classList.toggle('activa', b.dataset.tab === tab); });
        if (tab === 'datos') { panel.innerHTML = datosHtml; pintarMapa(); return; }
        panel.innerHTML = '<div class="ip-vacio">Cargando…</div>';
        fetch(base + '/' + tab + '?page=' + (pagina || 1), {headers: {'Accept': 'application/json'}})
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (d) { if (actual === tab) { panel.innerHTML = pintores[tab](d); } })
            .catch(function () { panel.innerHTML = '<div class="ip-vacio">No se pudo cargar esta sección.</div>'; });
    }

    document.querySelectorAll('#inv-prov .ip-tab').forEach(function (b) { b.addEventListener('click', function () { paginaActual = 1; cargar(b.dataset.tab, 1); }); });
    // #2541: diálogo simple para marcar lo recogido (cantidad + fecha).
    function dialogoRecogido(id, max, actualCant) {
        var d = document.createElement('div');
        d.className = 'ip-dialogo';
        d.innerHTML = '<div><b>Marcar recogido</b><div class="ip-sub">Solo anota lo que se recogió; para meterlo al almacén usa «Registrar ingreso». Deja 0 para quitar la marca.</div>' +
            '<label>Cantidad recogida (de ' + num(max) + ')</label><input type="number" min="0" step="any" max="' + max + '" id="ip-dlg-cant" value="' + esc(actualCant) + '">' +
            '<label>Fecha</label><input type="date" id="ip-dlg-fecha" value="' + hoy() + '">' +
            '<div class="ip-sub" id="ip-dlg-error" style="color:var(--rojo);min-height:18px;margin-top:6px"></div>' +
            '<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:8px"><button class="ip-btn sec" data-dlg="cancelar">Cancelar</button><button class="ip-btn" data-dlg="guardar">Guardar</button></div></div>';
        document.getElementById('inv-prov').appendChild(d);
        d.addEventListener('click', function (e) {
            var b = e.target.closest('[data-dlg]');
            if (e.target === d || (b && b.dataset.dlg === 'cancelar')) { d.remove(); return; }
            if (b && b.dataset.dlg === 'guardar') {
                var c = d.querySelector('#ip-dlg-cant').value;
                enviar('/inventory/proveedores/renglon/' + id + '/recogido', {cantidad: c === '' ? null : Number(c), fecha: d.querySelector('#ip-dlg-fecha').value || null})
                    .then(function () { d.remove(); cargar('por_recoger', paginaActual); })
                    .catch(function (err) { d.querySelector('#ip-dlg-error').textContent = err.message; });
            }
        });
    }

    var paginaActual = 1;
    panel.addEventListener('click', function (e) {
        var p = e.target.closest('[data-pag]');
        if (p && !p.disabled) { paginaActual = Number(p.dataset.pag); cargar(actual, paginaActual); }
        if (e.target.id === 'ip-imprimir') { window.print(); }
        var bp = e.target.closest('[data-pagado]');
        if (bp) {
            bp.disabled = true;
            enviar('/inventory/proveedores/renglon/' + bp.dataset.pagado + '/pagado', {pagado: bp.dataset.valor === '1', fecha: hoy()})
                .then(function () { cargar('por_recoger', paginaActual); })
                .catch(function (err) { bp.disabled = false; alert(err.message); });
        }
        var br = e.target.closest('[data-recogido]');
        if (br) { dialogoRecogido(br.dataset.recogido, Number(br.dataset.max), br.dataset.actual); }
        if (e.target.id === 'ip-ubic-guardar' && elegido) { guardarUbicacion(elegido.lat, elegido.lng); }
        if (e.target.id === 'ip-ubic-quitar') { guardarUbicacion(null, null); }
    });

    // #2541: ubicación del proveedor en el mapa compartido; el punto se elige a mano (sin GPS).
    var mapa = null, marca = null, elegido = null;
    function textoUbic() {
        var t = document.getElementById('ip-ubic-texto');
        if (t) { t.textContent = ubic.lat != null ? Number(ubic.lat).toFixed(6) + ', ' + Number(ubic.lng).toFixed(6) : 'Sin ubicación'; }
        var q = document.getElementById('ip-ubic-quitar');
        if (q) { q.disabled = ubic.lat == null; }
    }
    function pintarMapa() {
        var div = document.getElementById('ip-mapa');
        if (!seguimiento || !div || typeof L === 'undefined') { return; }
        if (mapa) { mapa.remove(); mapa = null; marca = null; }
        elegido = null;
        textoUbic();
        var tiene = ubic.lat != null;
        mapa = L.map(div).setView(tiene ? [ubic.lat, ubic.lng] : [23.6, -102.5], tiene ? 16 : 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(mapa);
        if (tiene) { marca = L.marker([ubic.lat, ubic.lng]).addTo(mapa); }
        if (puedeUbicar) {
            mapa.on('click', function (e) {
                elegido = {lat: e.latlng.lat, lng: e.latlng.lng};
                if (marca) { marca.setLatLng(e.latlng); } else { marca = L.marker(e.latlng).addTo(mapa); }
                var g = document.getElementById('ip-ubic-guardar');
                if (g) { g.disabled = false; }
                document.getElementById('ip-ubic-texto').textContent = elegido.lat.toFixed(6) + ', ' + elegido.lng.toFixed(6) + ' (sin guardar)';
            });
        }
    }
    function guardarUbicacion(lat, lng) {
        enviar(base + '/ubicacion', {latitud: lat, longitud: lng})
            .then(function (j) {
                ubic = {lat: j.latitud, lng: j.longitud};
                elegido = null;
                var g = document.getElementById('ip-ubic-guardar');
                if (g) { g.disabled = true; }
                textoUbic();
                if (ubic.lat == null && marca) { marca.remove(); marca = null; }
            })
            .catch(function (err) { alert(err.message); });
    }
    if (@json($tabInicial) === 'por_recoger') { cargar('por_recoger', 1); } else { pintarMapa(); }
});
</script>
@endpush
