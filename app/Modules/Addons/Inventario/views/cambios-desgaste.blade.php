@extends('core-layout::master')

@section('title', 'Cambio por desgaste')

@section('content')
{{-- #2542 (E7 de #2516): cambio de herramienta por desgaste. Diseño plano, azul, sin morado; mismo estilo que #2537. --}}
<div class="container-fluid p-3" id="inv-cd">
    <h4>Cambio por desgaste</h4>
    <p class="cd-sub">La herramienta usada se devuelve y queda de baja como dañada, con su folio y motivo en el historial; no se borra. La nueva se entrega con folio y queda pendiente de que el colaborador confirme de recibido.</p>

    {{-- Lo que el usuario en sesión tiene a su cargo (mismos endpoints que usará el panel de Talento). --}}
    <div id="cd-mio" class="cd-caja azul" style="display:none">
        <strong>Solicitar cambio por desgaste</strong>
        <div class="cd-fila" style="margin-top:8px">
            <label>Herramienta a tu cargo <select id="cd-m-art"></select></label>
            <label>Cantidad <input id="cd-m-cant" type="number" min="0" step="any" value="1" style="width:90px"></label>
            <label style="flex:1">Motivo <input id="cd-m-motivo" maxlength="500" placeholder="Qué desgaste tiene"></label>
            <button type="button" id="cd-m-enviar" class="cd-btn">Solicitar cambio</button>
        </div>
        <span id="cd-m-msg" class="cd-msg"></span>
    </div>

    <div id="cd-nuevo" class="cd-caja" style="display:none">
        <strong>Registrar cambio desde el almacén</strong>
        <div class="cd-fila" style="margin-top:8px">
            <label>Almacén que entrega la nueva <select id="cd-almacen"></select></label>
            <label>Colaborador <select id="cd-colaborador"><option value="">Elige</option></select></label>
            <label>Herramienta usada <select id="cd-art"><option value="">Elige un colaborador</option></select></label>
            <label>Cantidad <input id="cd-cant" type="number" min="0" step="any" value="1" style="width:90px"></label>
        </div>
        <div class="cd-fila">
            <label style="flex:1">Motivo <input id="cd-motivo" maxlength="500" placeholder="Qué desgaste tiene"></label>
            <button type="button" id="cd-crear" class="cd-btn">Dar de baja y entregar nueva</button>
        </div>
        <span id="cd-msg" class="cd-msg"></span>
    </div>

    <h5>Historial de cambios</h5>
    <div class="cd-fila">
        <label>Estado <select id="cd-f-estado"><option value="">Todos</option>@foreach($estados as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></label>
        <label>Folio <input id="cd-f-folio" placeholder="Cambio, baja o entrega"></label>
    </div>
    <table><thead><tr><th>Folio</th><th>Fecha</th><th>Colaborador</th><th>Herramienta</th><th>Motivo</th><th>Baja y entrega</th><th>Estado</th><th></th></tr></thead>
        <tbody id="cd-cuerpo"><tr><td colspan="8" class="cd-sub">Cargando…</td></tr></tbody></table>
    <div class="cd-pag"><button type="button" id="cd-ant" class="cd-btn sec">Anterior</button><span id="cd-pag-txt"></span><button type="button" id="cd-sig" class="cd-btn sec">Siguiente</button></div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<style>
    #inv-cd { --azul: #1E88E5; --rojo: #E53935; --verde: #43A047; --ambar: #FB8C00; --gris: #607D8B; --borde: #E3E8EE; }
    #inv-cd h4 { margin: 0 0 4px; font-weight: 600; }
    #inv-cd h5 { font-weight: 600; margin: 18px 0 10px; }
    #inv-cd .cd-sub { color: var(--gris); font-size: 13px; }
    #inv-cd .cd-caja { background: #fff; border: 1px solid var(--borde); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px; }
    #inv-cd .cd-caja.azul { border-top: 3px solid var(--azul); }
    #inv-cd .cd-fila { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 10px; }
    #inv-cd label { display: flex; flex-direction: column; font-size: 12px; color: var(--gris); margin: 0; }
    #inv-cd select, #inv-cd input { border: 1px solid var(--borde); border-radius: 6px; padding: 6px 10px; background: #fff; font-size: 13px; color: #263238; }
    #inv-cd .cd-btn { background: var(--azul); color: #fff; border: 0; border-radius: 6px; padding: 7px 14px; font-size: 13px; cursor: pointer; }
    #inv-cd .cd-btn.sec { background: #fff; color: var(--azul); border: 1px solid var(--azul); }
    #inv-cd .cd-btn.peligro { background: #fff; color: var(--rojo); border: 1px solid var(--rojo); }
    #inv-cd .cd-btn:disabled { opacity: .5; cursor: not-allowed; }
    #inv-cd table { width: 100%; background: #fff; border: 1px solid var(--borde); border-radius: 8px; border-collapse: separate; border-spacing: 0; }
    #inv-cd th, #inv-cd td { padding: 8px 12px; border-bottom: 1px solid var(--borde); font-size: 13px; vertical-align: top; }
    #inv-cd th { color: var(--gris); font-weight: 500; }
    #inv-cd tr:last-child td { border-bottom: 0; }
    #inv-cd .cd-chip { display: inline-block; border-radius: 12px; padding: 2px 10px; font-size: 12px; font-weight: 500; }
    #inv-cd .cd-chip.solicitado { background: #FFF3E0; color: var(--ambar); }
    #inv-cd .cd-chip.completado { background: #E8F5E9; color: var(--verde); }
    #inv-cd .cd-chip.rechazado { background: #FDECEA; color: var(--rojo); }
    #inv-cd .cd-msg { color: var(--rojo); font-size: 13px; }
    #inv-cd .cd-acc { display: flex; flex-wrap: wrap; gap: 6px; }
    #inv-cd .cd-pag { display: flex; gap: 8px; align-items: center; justify-content: flex-end; margin-top: 8px; font-size: 13px; color: var(--gris); }
    /* #2602: tema oscuro (misma paleta que #2576/#2583). */
    [data-layout-mode=dark] #inv-cd { --borde: #3a3d50; --gris: #8c95a3; color: #ced4da; }
    [data-layout-mode=dark] #inv-cd .cd-caja, [data-layout-mode=dark] #inv-cd table { background: #2a2d3e; }
    [data-layout-mode=dark] #inv-cd h4, [data-layout-mode=dark] #inv-cd h5 { color: #e9ecef; }
    [data-layout-mode=dark] #inv-cd select, [data-layout-mode=dark] #inv-cd input { background: #232637; color: #ced4da; }
    [data-layout-mode=dark] #inv-cd th, [data-layout-mode=dark] #inv-cd td { color: #ced4da; }
    [data-layout-mode=dark] #inv-cd th { color: #adb5bd; }
    [data-layout-mode=dark] #inv-cd .cd-btn.sec { background: transparent; color: #90caf9; border-color: #1e88e5; }
    [data-layout-mode=dark] #inv-cd .cd-btn.peligro { background: transparent; color: #ef9a9a; border-color: #e53935; }
    [data-layout-mode=dark] #inv-cd .cd-chip.solicitado { background: rgba(251, 140, 0, .18); color: #ffcc80; }
    [data-layout-mode=dark] #inv-cd .cd-chip.completado { background: rgba(67, 160, 71, .18); color: #a5d6a7; }
    [data-layout-mode=dark] #inv-cd .cd-chip.rechazado { background: rgba(229, 57, 53, .18); color: #ef9a9a; }
    [data-layout-mode=dark] #inv-cd .cd-msg { color: #ef9a9a; }
</style>
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var base = '/inventory/cambios_desgaste', pagina = 1, total = 0, porPagina = 25, puedeOperar = false;
    var H = {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content};
    var ENTREGA = {pendiente: 'pendiente de confirmar', aceptada: 'entregada', rechazada: 'rechazada', vencida: 'vencida', cancelada: 'cancelada'};
    function $(i) { return document.getElementById(i); }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function opts(sel, arr, f, vacio) { $(sel).innerHTML = (vacio ? '<option value="">' + esc(vacio) + '</option>' : '') + arr.map(function (x) { return '<option value="' + x.id + '">' + esc(f(x)) + '</option>'; }).join(''); }
    function get(url) { return fetch(base + url, {headers: H, credentials: 'same-origin'}).then(function (r) { return r.ok ? r.json() : null; }); }
    function post(url, body) { return fetch(base + url, {method: 'POST', headers: H, credentials: 'same-origin', body: JSON.stringify(body || {})}).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'Error'); return j; }); }); }
    var almacenes = [];

    function cargar() {
        var q = new URLSearchParams({pagina: pagina, estado: $('cd-f-estado').value, folio: $('cd-f-folio').value});
        fetch(base + '/datos?' + q, {headers: H, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
            puedeOperar = d.puede_operar; total = d.total; porPagina = d.por_pagina;
            $('cd-nuevo').style.display = puedeOperar ? '' : 'none';
            $('cd-cuerpo').innerHTML = d.filas.length ? d.filas.map(function (c) {
                var acc = '';
                if (c.estado === 'solicitado' && puedeOperar) {
                    acc = '<div class="cd-acc"><button class="cd-btn" data-a="procesar" data-id="' + c.id + '">Dar de baja y entregar nueva</button>' +
                        '<button class="cd-btn peligro" data-a="rechazar" data-id="' + c.id + '">Rechazar</button></div>';
                }
                var folios = c.baja_folio ? 'Baja ' + esc(c.baja_folio) + ' <span class="cd-sub">· dañada</span><br>Entrega ' + esc(c.entrega_folio || '') +
                    ' <span class="cd-sub">· ' + esc(ENTREGA[c.entrega_estado] || c.entrega_estado || '') + '</span><div class="cd-sub">' + esc(c.almacen || '') + '</div>' : '<span class="cd-sub">Sin procesar</span>';
                var est = '<span class="cd-chip ' + esc(c.estado) + '">' + esc(c.estado_txt) + '</span>';
                if (c.resuelto_at) est += '<div class="cd-sub">' + esc(c.resolvio) + ' · ' + esc(c.resuelto_at) + '</div>';
                if (c.motivo_rechazo) est += '<div class="cd-sub">Motivo: ' + esc(c.motivo_rechazo) + '</div>';
                return '<tr><td>' + esc(c.folio) + '</td><td>' + esc(c.fecha) + '<div class="cd-sub">' + (c.origen === 'colaborador' ? 'Lo solicitó ' : 'Lo registró ') + esc(c.solicito) + '</div></td><td>' + esc(c.colaborador) +
                    '</td><td>' + esc(c.articulo) + ' × ' + c.cantidad + '</td><td>' + esc(c.motivo) + '</td><td>' + folios + '</td><td>' + est + '</td><td>' + acc + '</td></tr>';
            }).join('') : '<tr><td colspan="8" class="cd-sub">Sin cambios registrados.</td></tr>';
            var paginas = Math.max(1, Math.ceil(total / porPagina));
            $('cd-pag-txt').textContent = 'Página ' + pagina + ' de ' + paginas + ' · ' + total + ' cambios';
            $('cd-ant').disabled = pagina <= 1; $('cd-sig').disabled = pagina >= paginas;
        });
    }
    function cargarMio() {
        get('/mias').then(function (d) {
            if (!d) return;
            $('cd-mio').style.display = d.a_cargo.length ? '' : 'none';
            opts('cd-m-art', d.a_cargo, function (x) { return x.nombre + ' (tienes ' + x.cantidad + ')'; });
        });
    }
    $('cd-cuerpo').addEventListener('click', function (ev) {
        var b = ev.target.closest('button[data-a]'); if (!b) return;
        var a = b.dataset.a, body = {};
        if (a === 'procesar') {
            var nombres = almacenes.map(function (x, i) { return (i + 1) + ') ' + x.name; }).join('\n');
            var n = prompt('¿De qué almacén sale la nueva?\n' + nombres, '1'); if (!n) return;
            var alm = almacenes[parseInt(n, 10) - 1]; if (!alm) { alert('Almacén no válido.'); return; }
            body.almacen_id = alm.id;
        }
        if (a === 'rechazar') { body.motivo = prompt('¿Por qué no procede el cambio?'); if (!body.motivo) return; }
        post('/' + b.dataset.id + '/' + a, body).then(function () { cargar(); cargarMio(); }).catch(function (e) { alert(e.message); });
    });
    $('cd-m-enviar').onclick = function () {
        var btn = this; btn.disabled = true;
        post('/solicitar', {inventory_item_id: +$('cd-m-art').value, cantidad: parseFloat($('cd-m-cant').value), motivo: $('cd-m-motivo').value})
            .then(function () { $('cd-m-motivo').value = ''; $('cd-m-msg').textContent = ''; alert('Solicitud enviada al almacén.'); pagina = 1; cargar(); })
            .catch(function (e) { $('cd-m-msg').textContent = e.message; }).finally(function () { btn.disabled = false; });
    };
    $('cd-colaborador').onchange = function () {
        if (!this.value) { opts('cd-art', [], null, 'Elige un colaborador'); return; }
        get('/custodia?colaborador=' + this.value).then(function (d) {
            opts('cd-art', d ? d.articulos : [], function (x) { return x.nombre + ' (tiene ' + x.cantidad + ')'; }, d && d.articulos.length ? '' : 'No tiene herramientas a su cargo');
        });
    };
    $('cd-crear').onclick = function () {
        if (!$('cd-art').value) { $('cd-msg').textContent = 'Elige la herramienta usada.'; return; }
        var btn = this; btn.disabled = true;
        post('', {almacen_id: +$('cd-almacen').value, colaborador_id: +$('cd-colaborador').value, inventory_item_id: +$('cd-art').value,
            cantidad: parseFloat($('cd-cant').value), motivo: $('cd-motivo').value})
            .then(function () { $('cd-motivo').value = ''; $('cd-msg').textContent = ''; $('cd-colaborador').onchange(); alert('Cambio registrado: la usada quedó de baja y la nueva está pendiente de confirmar.'); pagina = 1; cargar(); })
            .catch(function (e) { $('cd-msg').textContent = e.message; }).finally(function () { btn.disabled = false; });
    };
    $('cd-f-estado').onchange = function () { pagina = 1; cargar(); };
    var t; $('cd-f-folio').oninput = function () { clearTimeout(t); t = setTimeout(function () { pagina = 1; cargar(); }, 350); };
    $('cd-ant').onclick = function () { if (pagina > 1) { pagina--; cargar(); } };
    $('cd-sig').onclick = function () { pagina++; cargar(); };
    get('/opciones').then(function (o) {
        if (!o) return;
        almacenes = o.almacenes;
        opts('cd-almacen', o.almacenes, function (x) { return x.name; });
        opts('cd-colaborador', o.colaboradores, function (x) { return x.nombre; }, 'Elige');
    });
    cargar(); cargarMio();
});
</script>
@endpush
