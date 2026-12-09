@extends('core-layout::master')

@section('title', 'Entregar a un colaborador')

@section('content')
{{-- #2537 (pantalla 5 de #2516): entrega a colaborador con confirmación de recibido. Diseño plano, azul, sin morado. --}}
<div class="container-fluid p-3" id="inv-ec">
    <h4>Entregar a un colaborador</h4>
    <p class="ec-sub">La entrega nace pendiente de confirmar: la existencia sigue en el almacén pero queda apartada. Pasa al colaborador cuando confirma de recibido; si la rechaza o pasan {{ (int) config('inventario.entregas_colaborador.horas_vencimiento', 24) }} horas sin respuesta, se libera.</p>

    {{-- Lo que el usuario en sesión tiene por confirmar (mismo endpoint que usará el portal de Talento). --}}
    <div id="ec-mias" class="ec-caja azul" style="display:none">
        <strong>Tienes entregas por confirmar</strong>
        <div id="ec-mias-cuerpo"></div>
    </div>

    <div id="ec-nueva" class="ec-caja" style="display:none">
        <strong>Nueva entrega</strong>
        <div class="ec-fila" style="margin-top:8px">
            <label>Almacén <select id="ec-almacen"></select></label>
            <label>Colaborador <select id="ec-colaborador"></select></label>
        </div>
        <div class="ec-fila">
            <label>Artículo <select id="ec-articulo"></select></label>
            <label>Cantidad <input id="ec-cant" type="number" min="0" step="any" style="width:90px"></label>
            <label>Forma <select id="ec-forma">@foreach($formas as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></label>
            <label>Estado <select id="ec-estado"><option value="">Sin indicar</option>@foreach($estadosArticulo as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></label>
            <label id="ec-regreso-l" style="display:none">Regreso <input id="ec-regreso" type="datetime-local"></label>
            <button type="button" id="ec-add" class="ec-btn sec">Agregar renglón</button>
        </div>
        <table style="margin-bottom:10px"><thead><tr><th>Artículo</th><th>Cantidad</th><th>Forma</th><th>Estado</th><th>Regreso</th><th></th></tr></thead>
            <tbody id="ec-lineas"><tr><td colspan="6" class="ec-sub">Sin renglones.</td></tr></tbody></table>
        <div class="ec-fila">
            <label style="flex:1">Nota <input id="ec-nota" placeholder="Opcional" maxlength="500"></label>
            <button type="button" id="ec-crear" class="ec-btn">Entregar con folio</button>
        </div>
        <span id="ec-msg" class="ec-msg"></span>
    </div>

    <h5>Entregas a colaboradores</h5>
    <div class="ec-fila">
        <label>Estado <select id="ec-f-estado"><option value="">Todos</option><option value="pendiente">Pendiente de confirmar</option><option value="aceptada">Entregado</option><option value="rechazada">Rechazada</option><option value="vencida">Vencida</option><option value="cancelada">Cancelada</option></select></label>
        <label>Folio <input id="ec-f-folio" placeholder="Buscar folio"></label>
    </div>
    <table><thead><tr><th>Folio</th><th>Fecha</th><th>Almacén</th><th>Colaborador</th><th>Renglones</th><th>Estado</th><th></th></tr></thead>
        <tbody id="ec-cuerpo"><tr><td colspan="7" class="ec-sub">Cargando…</td></tr></tbody></table>
    <div class="ec-pag"><button type="button" id="ec-ant" class="ec-btn sec">Anterior</button><span id="ec-pag-txt"></span><button type="button" id="ec-sig" class="ec-btn sec">Siguiente</button></div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<style>
    #inv-ec { --azul: #1E88E5; --rojo: #E53935; --verde: #43A047; --ambar: #FB8C00; --gris: #607D8B; --borde: #E3E8EE; }
    #inv-ec h4 { margin: 0 0 4px; font-weight: 600; }
    #inv-ec h5 { font-weight: 600; margin: 18px 0 10px; }
    #inv-ec .ec-sub { color: var(--gris); font-size: 13px; }
    #inv-ec .ec-caja { background: #fff; border: 1px solid var(--borde); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px; }
    #inv-ec .ec-caja.azul { border-top: 3px solid var(--azul); }
    #inv-ec .ec-fila { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 10px; }
    #inv-ec label { display: flex; flex-direction: column; font-size: 12px; color: var(--gris); margin: 0; }
    #inv-ec select, #inv-ec input { border: 1px solid var(--borde); border-radius: 6px; padding: 6px 10px; background: #fff; font-size: 13px; color: #263238; }
    #inv-ec .ec-btn { background: var(--azul); color: #fff; border: 0; border-radius: 6px; padding: 7px 14px; font-size: 13px; cursor: pointer; }
    #inv-ec .ec-btn.sec { background: #fff; color: var(--azul); border: 1px solid var(--azul); }
    #inv-ec .ec-btn.peligro { background: #fff; color: var(--rojo); border: 1px solid var(--rojo); }
    #inv-ec .ec-btn:disabled { opacity: .5; cursor: not-allowed; }
    #inv-ec table { width: 100%; background: #fff; border: 1px solid var(--borde); border-radius: 8px; border-collapse: separate; border-spacing: 0; }
    #inv-ec th, #inv-ec td { padding: 8px 12px; border-bottom: 1px solid var(--borde); font-size: 13px; vertical-align: top; }
    #inv-ec th { color: var(--gris); font-weight: 500; }
    #inv-ec tr:last-child td { border-bottom: 0; }
    #inv-ec .ec-chip { display: inline-block; border-radius: 12px; padding: 2px 10px; font-size: 12px; font-weight: 500; }
    #inv-ec .ec-chip.pendiente { background: #FFF3E0; color: var(--ambar); }
    #inv-ec .ec-chip.aceptada { background: #E8F5E9; color: var(--verde); }
    #inv-ec .ec-chip.rechazada, #inv-ec .ec-chip.vencida { background: #FDECEA; color: var(--rojo); }
    #inv-ec .ec-chip.cancelada { background: #ECEFF1; color: var(--gris); }
    #inv-ec .ec-chip.excepcion { background: #E3F2FD; color: var(--azul); }
    #inv-ec .ec-codigo { font-size: 22px; font-weight: 600; letter-spacing: 4px; color: var(--azul); }
    #inv-ec .ec-msg { color: var(--rojo); font-size: 13px; }
    #inv-ec .ec-acc { display: flex; flex-wrap: wrap; gap: 6px; }
    #inv-ec .ec-pag { display: flex; gap: 8px; align-items: center; justify-content: flex-end; margin-top: 8px; font-size: 13px; color: var(--gris); }
    /* #2602: tema oscuro (misma paleta que #2576/#2583). */
    [data-layout-mode=dark] #inv-ec { --borde: #3a3d50; --gris: #8c95a3; color: #ced4da; }
    [data-layout-mode=dark] #inv-ec .ec-caja, [data-layout-mode=dark] #inv-ec table { background: #2a2d3e; }
    [data-layout-mode=dark] #inv-ec h4, [data-layout-mode=dark] #inv-ec h5 { color: #e9ecef; }
    [data-layout-mode=dark] #inv-ec select, [data-layout-mode=dark] #inv-ec input { background: #232637; color: #ced4da; }
    [data-layout-mode=dark] #inv-ec th, [data-layout-mode=dark] #inv-ec td { color: #ced4da; }
    [data-layout-mode=dark] #inv-ec th { color: #adb5bd; }
    [data-layout-mode=dark] #inv-ec .ec-btn.sec { background: transparent; color: #90caf9; border-color: #1e88e5; }
    [data-layout-mode=dark] #inv-ec .ec-btn.peligro { background: transparent; color: #ef9a9a; border-color: #e53935; }
    [data-layout-mode=dark] #inv-ec .ec-chip.pendiente { background: rgba(251, 140, 0, .18); color: #ffcc80; }
    [data-layout-mode=dark] #inv-ec .ec-chip.aceptada { background: rgba(67, 160, 71, .18); color: #a5d6a7; }
    [data-layout-mode=dark] #inv-ec .ec-chip.rechazada, [data-layout-mode=dark] #inv-ec .ec-chip.vencida { background: rgba(229, 57, 53, .18); color: #ef9a9a; }
    [data-layout-mode=dark] #inv-ec .ec-chip.cancelada { background: rgba(144, 164, 174, .18); color: #b0bec5; }
    [data-layout-mode=dark] #inv-ec .ec-chip.excepcion { background: rgba(30, 136, 229, .18); color: #90caf9; }
    [data-layout-mode=dark] #inv-ec .ec-codigo { color: #90caf9; }
    [data-layout-mode=dark] #inv-ec .ec-msg { color: #ef9a9a; }
</style>
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var base = '/inventory/entregas_colaborador', lineas = [], pagina = 1, total = 0, porPagina = 25, puedeCrear = false;
    var H = {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content};
    var ESTADOS = {pendiente: 'Pendiente de confirmar', aceptada: 'Entregado', rechazada: 'Rechazada', vencida: 'Vencida', cancelada: 'Cancelada'};
    var VIAS = {portal: 'confirmó el colaborador', codigo: 'confirmada con código en almacén', excepcion: 'excepción autorizada'};
    function $(i) { return document.getElementById(i); }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function opts(sel, arr, f) { $(sel).innerHTML = arr.map(function (x) { return '<option value="' + x.id + '">' + esc(f(x)) + '</option>'; }).join(''); }
    function post(url, body) { return fetch(base + url, {method: 'POST', headers: H, credentials: 'same-origin', body: JSON.stringify(body || {})}).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'Error'); return j; }); }); }
    function renglones(ls) { return ls.map(function (l) { return esc(l.articulo) + ' × ' + l.cantidad + ' <span class="ec-sub">· ' + esc(l.forma_txt) + (l.estado_articulo ? ' · ' + esc(l.estado_articulo) : '') + (l.regreso_at ? ' · regresa ' + esc(l.regreso_at) : '') + '</span>'; }).join('<br>'); }

    function cargar() {
        var q = new URLSearchParams({pagina: pagina, estado: $('ec-f-estado').value, folio: $('ec-f-folio').value});
        fetch(base + '/datos?' + q, {headers: H, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
            puedeCrear = d.puede_crear; total = d.total; porPagina = d.por_pagina;
            $('ec-nueva').style.display = puedeCrear ? '' : 'none';
            $('ec-mias').style.display = d.mias.length ? '' : 'none';
            $('ec-mias-cuerpo').innerHTML = d.mias.map(function (e) {
                return '<div style="margin-top:10px"><b>' + esc(e.folio) + '</b> · ' + esc(e.almacen) + ' · vence ' + esc(e.vence_at) + '<br>' + renglones(e.lineas) +
                    '<div class="ec-sub" style="margin-top:6px">Código para confirmar en el almacén: <span class="ec-codigo">' + esc(e.codigo) + '</span></div>' +
                    '<div class="ec-acc" style="margin-top:6px"><button class="ec-btn" data-a="aceptar" data-id="' + e.id + '">Acepto de recibido</button><button class="ec-btn peligro" data-a="rechazar" data-id="' + e.id + '">Rechazar</button></div></div>';
            }).join('');
            $('ec-cuerpo').innerHTML = d.filas.length ? d.filas.map(function (e) {
                var acc = '';
                if (e.estado === 'pendiente' && puedeCrear) {
                    acc = '<div class="ec-acc"><button class="ec-btn" data-a="codigo" data-id="' + e.id + '">Confirmar con código</button>' +
                        '<button class="ec-btn sec" data-a="excepcion" data-id="' + e.id + '">Excepción</button>' +
                        '<button class="ec-btn peligro" data-a="cancelar" data-id="' + e.id + '">Cancelar</button></div>';
                }
                var est = '<span class="ec-chip ' + esc(e.estado) + '">' + esc(ESTADOS[e.estado] || e.estado) + '</span>';
                if (e.excepcion) est += ' <span class="ec-chip excepcion">Excepción</span>';
                if (e.estado === 'pendiente') est += '<div class="ec-sub">Apartado · vence ' + esc(e.vence_at) + '</div>';
                if (e.via) est += '<div class="ec-sub">' + esc(VIAS[e.via] || e.via) + (e.resolvio ? ' · ' + esc(e.resolvio) : '') + ' · ' + esc(e.resuelta_at) + '</div>';
                if (e.excepcion_motivo) est += '<div class="ec-sub">Motivo: ' + esc(e.excepcion_motivo) + '</div>';
                if (e.motivo_rechazo) est += '<div class="ec-sub">Motivo: ' + esc(e.motivo_rechazo) + '</div>';
                return '<tr><td>' + esc(e.folio) + '</td><td>' + esc(e.fecha) + '<div class="ec-sub">Entregó ' + esc(e.entrego) + '</div></td><td>' + esc(e.almacen) + '</td><td>' + esc(e.colaborador) + '</td><td>' + renglones(e.lineas) + '</td><td>' + est + '</td><td>' + acc + '</td></tr>';
            }).join('') : '<tr><td colspan="7" class="ec-sub">Sin entregas.</td></tr>';
            var paginas = Math.max(1, Math.ceil(total / porPagina));
            $('ec-pag-txt').textContent = 'Página ' + pagina + ' de ' + paginas + ' · ' + total + ' entregas';
            $('ec-ant').disabled = pagina <= 1; $('ec-sig').disabled = pagina >= paginas;
        });
    }
    function accion(ev) {
        var b = ev.target.closest('button[data-a]'); if (!b) return;
        var a = b.dataset.a, body = {};
        if (a === 'codigo') { body.codigo = prompt('Código que te muestra el colaborador'); if (!body.codigo) return; }
        if (a === 'excepcion') { body.motivo = prompt('¿Por qué se autoriza sin confirmación del colaborador?'); if (!body.motivo) return; }
        if (a === 'rechazar') { body.motivo = prompt('¿Por qué rechazas la entrega?'); if (!body.motivo) return; }
        if (a === 'cancelar' && !confirm('¿Cancelar la entrega? Se libera lo apartado.')) return;
        post('/' + b.dataset.id + '/' + a, body).then(cargar).catch(function (e) { alert(e.message); });
    }
    $('ec-cuerpo').addEventListener('click', accion);
    $('ec-mias-cuerpo').addEventListener('click', accion);
    $('ec-f-estado').onchange = function () { pagina = 1; cargar(); };
    var t; $('ec-f-folio').oninput = function () { clearTimeout(t); t = setTimeout(function () { pagina = 1; cargar(); }, 350); };
    $('ec-ant').onclick = function () { if (pagina > 1) { pagina--; cargar(); } };
    $('ec-sig').onclick = function () { pagina++; cargar(); };
    $('ec-forma').onchange = function () { $('ec-regreso-l').style.display = this.value === 'prestamo' ? '' : 'none'; };

    function pintarLineas() {
        $('ec-lineas').innerHTML = lineas.length ? lineas.map(function (l, i) {
            return '<tr><td>' + esc(l.txt) + '</td><td>' + l.cantidad + '</td><td>' + esc(l.formaTxt) + '</td><td>' + esc(l.estadoTxt) + '</td><td>' + esc(l.regreso_at || '') + '</td><td><button type="button" class="ec-btn peligro" data-q="' + i + '">Quitar</button></td></tr>';
        }).join('') : '<tr><td colspan="6" class="ec-sub">Sin renglones.</td></tr>';
    }
    $('ec-lineas').addEventListener('click', function (ev) { var b = ev.target.closest('button[data-q]'); if (b) { lineas.splice(+b.dataset.q, 1); pintarLineas(); } });
    $('ec-add').onclick = function () {
        var c = parseFloat($('ec-cant').value), forma = $('ec-forma').value;
        if (!(c > 0)) { $('ec-msg').textContent = 'Escribe una cantidad mayor a cero.'; return; }
        if (forma === 'prestamo' && !$('ec-regreso').value) { $('ec-msg').textContent = 'El préstamo necesita fecha y hora de regreso.'; return; }
        lineas.push({inventory_item_id: +$('ec-articulo').value, cantidad: c, forma: forma, estado_articulo: $('ec-estado').value,
            regreso_at: forma === 'prestamo' ? $('ec-regreso').value.replace('T', ' ') : null,
            txt: $('ec-articulo').selectedOptions[0].text, formaTxt: $('ec-forma').selectedOptions[0].text,
            estadoTxt: $('ec-estado').value ? $('ec-estado').selectedOptions[0].text : ''});
        $('ec-cant').value = ''; $('ec-msg').textContent = ''; pintarLineas();
    };
    $('ec-crear').onclick = function () {
        if (!lineas.length) { $('ec-msg').textContent = 'Agrega al menos un renglón.'; return; }
        this.disabled = true; var btn = this;
        post('', {almacen_id: +$('ec-almacen').value, colaborador_id: +$('ec-colaborador').value, nota: $('ec-nota').value,
            lineas: lineas.map(function (l) { return {inventory_item_id: l.inventory_item_id, cantidad: l.cantidad, forma: l.forma, estado_articulo: l.estado_articulo || null, regreso_at: l.regreso_at}; })})
            .then(function (r) { lineas = []; pintarLineas(); $('ec-nota').value = ''; $('ec-msg').textContent = ''; alert('Entrega ' + r.folio + ' creada: queda pendiente de confirmar.'); pagina = 1; cargar(); })
            .catch(function (e) { $('ec-msg').textContent = e.message; }).finally(function () { btn.disabled = false; });
    };
    fetch(base + '/opciones', {headers: H, credentials: 'same-origin'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (o) {
        if (!o) return;
        opts('ec-almacen', o.almacenes, function (x) { return x.name; });
        opts('ec-colaborador', o.colaboradores, function (x) { return x.nombre; });
        opts('ec-articulo', o.articulos, function (x) { return x.name; });
    });
    cargar();
});
</script>
@endpush
