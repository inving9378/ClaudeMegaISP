@extends('core-layout::master')

@section('title', 'Entregas de material')

@section('content')
<div class="container-fluid p-3" id="entregas">
    <h4>Entregas y custodia de material</h4>
    <p class="text-muted">Cada entrega tiene folio y queda «pendiente» hasta que quien recibe la acepta o reporta una diferencia.</p>
    <div id="en-nueva" class="border rounded p-2 mb-3" style="display:none">
        <strong>Nueva entrega / devolución</strong>
        <div class="d-flex flex-wrap gap-2 align-items-end">
            <label>Tipo <select id="en-tipo" class="form-control"><option value="ENT">Entrega al técnico</option><option value="DEV">Devolución al almacén</option></select></label>
            <label>Almacén <select id="en-almacen" class="form-control"></select></label>
            <label>Técnico <input id="en-tecnico-buscar" type="search" class="form-control form-control-sm mb-1" placeholder="Buscar personal…" autocomplete="off"><select id="en-tecnico" class="form-control"></select></label>
            <label>Artículo <select id="en-articulo" class="form-control"></select><span id="en-art-disp" class="en-disp d-inline-block mt-1"></span></label>
            <label>Cantidad <input id="en-cant" type="number" min="0" step="any" class="form-control" style="width:90px"></label>
            <button type="button" id="en-add" class="btn btn-outline-secondary">Agregar renglón</button>
            <button type="button" id="en-add-cancelar" class="btn btn-link" style="display:none">Cancelar cambio</button>
        </div>
        <div id="en-aviso" class="en-aviso mt-1" role="status" aria-live="polite"></div>
        <ul id="en-lineas" class="mt-2 list-unstyled"></ul>
        <input id="en-nota" class="form-control mb-2" placeholder="Nota (opcional)">
        <button type="button" id="en-crear" class="btn btn-primary">Crear con folio</button> <div id="en-msg" class="text-danger mt-1"></div>
    </div>
    <div class="d-flex align-items-center gap-2"><h5 class="mb-0">Entregas</h5>
        <select id="en-filtro" class="form-control form-control-sm" style="display:none;width:auto"><option value="">Activas</option><option value="cancelada">Canceladas</option></select></div>
    <div class="table-responsive"><table class="table table-sm table-striped">
        <thead><tr><th>Folio</th><th>Fecha</th><th>Almacén</th><th>Técnico</th><th>Renglones</th><th>Estado</th><th></th></tr></thead>
        <tbody id="en-cuerpo"><tr><td colspan="7">Cargando…</td></tr></tbody></table></div>
    <h5>Custodia (lo que trae cada técnico)</h5>
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Técnico</th><th>Artículo</th><th>Saldo</th></tr></thead>
        <tbody id="en-custodia"></tbody></table></div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<style>
    /* #2616: disponibilidad verde / ámbar / rojo (fondo al 12 %); mismos tonos en claro y oscuro. */
    #entregas .en-ok { color: #1D9E75; background: rgba(29, 158, 117, .12); }
    #entregas .en-min { color: #EF9F27; background: rgba(239, 159, 39, .12); }
    #entregas .en-no { color: #E24B4A; background: rgba(226, 75, 74, .12); }
    /* #2630: en oscuro app.css pinta de blanco todo <span> con !important; el «Disponible N» conserva su color. */
    [data-layout-mode=dark] #entregas #en-art-disp.en-ok { color: #1D9E75 !important; }
    [data-layout-mode=dark] #entregas #en-art-disp.en-min { color: #EF9F27 !important; }
    [data-layout-mode=dark] #entregas #en-art-disp.en-no { color: #E24B4A !important; }
    #entregas .en-disp:empty, #entregas .en-aviso:empty { display: none !important; }
    #entregas .en-disp, #entregas .en-aviso { border-radius: 4px; padding: 2px 8px; font-size: .85rem; }
    #entregas .en-aviso { display: inline-block; }
    #entregas #en-cant.en-b-ok { border-color: #1D9E75; box-shadow: 0 0 0 1px #1D9E75; }
    #entregas #en-cant.en-b-min { border-color: #EF9F27; box-shadow: 0 0 0 1px #EF9F27; }
    #entregas #en-cant.en-b-no { border-color: #E24B4A; box-shadow: 0 0 0 1px #E24B4A; }
    #entregas #en-lineas li { display: flex; align-items: center; gap: .5rem; padding: 2px 6px; border-radius: 4px; margin-bottom: 2px; }
    #entregas .en-ico { background: none; border: 0; padding: 0 4px; cursor: pointer; color: inherit; }
    #entregas .en-ico.en-lapiz { color: #1E88E5; }
</style>
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var base = '/inventory/entregas', lineas = [], yo = null, H = {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content};
    function $(i) { return document.getElementById(i); }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function opts(sel, arr, f) { $(sel).innerHTML = arr.map(function (x) { return '<option value="' + x.id + '">' + esc(f(x)) + '</option>'; }).join(''); }
    function post(url, body) { return fetch(base + url, {method: 'POST', headers: H, credentials: 'same-origin', body: JSON.stringify(body || {})}).then(function (r) { return r.json().then(function (j) { if (!r.ok) { var er = new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'Error'); er.todos = j.errors ? [].concat.apply([], Object.values(j.errors)) : null; throw er; } return j; }); }); }
    function cargar() {
        var f = $('en-filtro').value;
        fetch(base + '/datos' + (f ? '?estado=' + encodeURIComponent(f) : ''), {headers: H, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
            yo = d.yo; $('en-nueva').style.display = d.puede_crear ? '' : 'none';
            $('en-filtro').style.display = d.puede_ver_canceladas ? '' : 'none';
            $('en-cuerpo').innerHTML = d.entregas.length ? d.entregas.map(function (e) {
                // #2607: solo la entrega aceptada tiene comprobante.
                var acc = e.tiene_comprobante ? '<a href="' + base + '/' + e.id + '/comprobante">Comprobante PDF</a>' : '';
                if (e.estado === 'pendiente') {
                    acc += ' <button class="btn btn-sm btn-success" data-a="aceptar" data-id="' + e.id + '">Aceptar</button> <button class="btn btn-sm btn-warning" data-a="diferencia" data-id="' + e.id + '">Reportar diferencia</button>';
                    if (d.puede_crear) acc += ' <button class="btn btn-sm btn-outline-danger" data-a="cancelar" data-id="' + e.id + '">Cancelar</button>';
                }
                var estado = e.estado === 'pendiente' ? 'pendiente de aceptar' : e.estado;
                return '<tr><td>' + esc(e.folio) + '</td><td>' + esc(e.fecha) + '</td><td>' + esc(e.almacen) + '</td><td>' + esc(e.tecnico) + '</td><td>' + e.lineas.map(function (l) { return esc(l.articulo) + ' × ' + l.cantidad; }).join('<br>') + '</td><td>' + esc(estado) + (e.nota_diferencia ? '<br><small>' + esc(e.nota_diferencia) + '</small>' : '') + '</td><td>' + acc + '</td></tr>';
            }).join('') : '<tr><td colspan="7">Sin entregas.</td></tr>';
            $('en-custodia').innerHTML = d.custodia.map(function (c) { return '<tr><td>' + esc(c.tecnico) + '</td><td>' + esc(c.articulo) + '</td><td>' + c.saldo + '</td></tr>'; }).join('') || '<tr><td colspan="3">Sin material en custodia.</td></tr>';
        });
    }
    $('en-filtro').addEventListener('change', cargar);
    $('en-cuerpo').addEventListener('click', function (ev) {
        var b = ev.target.closest('button[data-a]'); if (!b) return;
        var a = b.dataset.a, body = {};
        if (a === 'diferencia') { body.nota = prompt('¿Qué diferencia hay?'); if (!body.nota) return; }
        post('/' + b.dataset.id + '/' + a, body).then(cargar).catch(function (e) { alert(e.message); });
    });
    fetch(base + '/opciones', {headers: H, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (o) {
        opts('en-almacen', o.almacenes, function (x) { return x.name; }); opts('en-tecnico', o.tecnicos, function (x) { return x.nombre; }); tecnicos = o.tecnicos; articulos = o.articulos; recargarDisp();
    });
    // #2606: la lista de personal puede ser larga; se filtra por nombre sin ir al servidor.
    var tecnicos = [];
    $('en-tecnico-buscar').addEventListener('input', function () {
        var t = this.value.trim().toLowerCase();
        opts('en-tecnico', tecnicos.filter(function (x) { return !t || x.nombre.toLowerCase().indexOf(t) !== -1; }), function (x) { return x.nombre; });
    });
    // #2616: renglones editables (quitar / cambiar / juntar) y aviso de disponibilidad con la fórmula del servidor.
    var articulos = [], disp = {}, editando = null, OK = 'ok', MIN = 'min', NO = 'no';
    var ICO = {ok: 'fas fa-check-circle', min: 'fas fa-exclamation-triangle', no: 'fas fa-times-circle'};
    function n(x) { return +(+x).toFixed(2); }
    function nombre(id) { var a = articulos.find(function (x) { return x.id === id; }); return a ? a.name : ''; }
    function dispDe(id) { return disp[id] ? +disp[id].disponible : 0; }
    function minimo(id) { return disp[id] ? +disp[id].minimo : 0; }
    // Lo ya agregado de ese artículo (sin contar el renglón que se está cambiando).
    function usado(id) { return lineas.reduce(function (s, l) { return s + (l.inventory_item_id === id && l !== editando ? l.cantidad : 0); }, 0); }
    function libre(id) { return n(dispDe(id) - usado(id)); }
    function nivelDisp(d, id) { return d <= 0 ? NO : (minimo(id) > 0 && d <= minimo(id) ? MIN : OK); }
    function textoDisp(d, id) { var k = nivelDisp(d, id); return k === NO ? 'Sin existencia' : 'Disponible ' + n(d) + (k === MIN ? ' · cerca del mínimo' : ''); }
    function pintarArticulos() {
        var sel = $('en-articulo'), v = sel.value;
        sel.innerHTML = articulos.map(function (x) {
            var d = libre(x.id);
            return '<option value="' + x.id + '" class="en-' + nivelDisp(d, x.id) + '">' + esc(x.name + ' — ' + textoDisp(d, x.id)) + '</option>';
        }).join('');
        if (v) sel.value = v;
        aviso();
    }
    function recargarDisp() {
        var q = '?tipo=' + $('en-tipo').value + '&almacen_id=' + ($('en-almacen').value || 0) + '&tecnico_id=' + ($('en-tecnico').value || '');
        return fetch(base + '/disponibles' + q, {headers: H, credentials: 'same-origin'}).then(function (r) { return r.json(); })
            .then(function (j) { disp = j.disponibles || {}; pintarArticulos(); pintarLineas(); }).catch(function () {});
    }
    function aviso() {
        var id = +$('en-articulo').value, c = parseFloat($('en-cant').value), d = libre(id), el = $('en-aviso'), inp = $('en-cant'), btn = $('en-add');
        var k = nivelDisp(d, id);
        $('en-art-disp').className = 'en-disp d-inline-block mt-1 en-' + k; $('en-art-disp').textContent = id ? textoDisp(d, id) : '';
        inp.classList.remove('en-b-ok', 'en-b-min', 'en-b-no'); btn.disabled = false; btn.title = '';
        if (!id || !(c > 0)) { el.innerHTML = ''; el.className = 'en-aviso mt-1'; return; }
        var queda = n(d - c), msg;
        if (c > d) { k = NO; msg = 'No alcanza. Disponible ' + n(Math.max(0, d)) + ', faltan ' + n(c - Math.max(0, d)) + '.'; btn.disabled = true; btn.title = msg; }
        else if (minimo(id) > 0 && queda < minimo(id)) { k = MIN; msg = 'Alcanza, pero quedaría ' + queda + ', abajo del mínimo de ' + n(minimo(id)) + '.'; }
        else { k = OK; msg = 'Alcanza. Disponible ' + n(d) + ', quedarían ' + queda + '.'; }
        inp.classList.add('en-b-' + k); el.className = 'en-aviso mt-1 en-' + k;
        el.innerHTML = '<i class="' + ICO[k] + '"></i> ' + esc(msg);
    }
    function faltaDe(l) { var total = lineas.reduce(function (s, x) { return s + (x.inventory_item_id === l.inventory_item_id ? x.cantidad : 0); }, 0); return total > dispDe(l.inventory_item_id); }
    function pintarLineas() {
        $('en-lineas').innerHTML = lineas.map(function (l, i) {
            var t = nombre(l.inventory_item_id) || l.txt, mal = faltaDe(l);
            return '<li class="' + (mal ? 'en-no' : '') + '">' + (mal ? '<i class="' + ICO.no + '"></i> ' : '') + '<span>' + esc(t) + ' × ' + n(l.cantidad) + (mal ? ' — no alcanza, disponible ' + n(dispDe(l.inventory_item_id)) : '') + '</span>'
                + '<button type="button" class="en-ico en-lapiz" data-ed="' + i + '" aria-label="Cambiar cantidad de ' + esc(t) + '" title="Cambiar cantidad"><i class="fas fa-pencil-alt"></i></button>'
                + '<button type="button" class="en-ico" data-qt="' + i + '" aria-label="Quitar ' + esc(t) + '" title="Quitar renglón"><i class="fas fa-times"></i></button></li>';
        }).join('');
    }
    function salirEdicion() { editando = null; $('en-add').textContent = 'Agregar renglón'; $('en-add-cancelar').style.display = 'none'; $('en-articulo').disabled = false; $('en-cant').value = ''; }
    function refrescar() { pintarArticulos(); pintarLineas(); }
    $('en-lineas').addEventListener('click', function (ev) {
        var b = ev.target.closest('button'); if (!b) return;
        if (b.dataset.qt != null) { var q = lineas[+b.dataset.qt]; lineas.splice(+b.dataset.qt, 1); if (q === editando) salirEdicion(); refrescar(); return; }
        editando = lineas[+b.dataset.ed];
        $('en-articulo').value = editando.inventory_item_id; $('en-articulo').disabled = true; $('en-cant').value = editando.cantidad;
        $('en-add').textContent = 'Guardar cambio'; $('en-add-cancelar').style.display = ''; refrescar(); $('en-cant').focus();
    });
    $('en-add-cancelar').onclick = function () { salirEdicion(); refrescar(); };
    $('en-articulo').addEventListener('change', aviso);
    $('en-cant').addEventListener('input', aviso);
    ['en-tipo', 'en-almacen', 'en-tecnico'].forEach(function (i) { $(i).addEventListener('change', recargarDisp); });
    $('en-tecnico-buscar').addEventListener('input', function () { if ($('en-tipo').value === 'DEV') recargarDisp(); });
    $('en-add').onclick = function () {
        var c = parseFloat($('en-cant').value), id = +$('en-articulo').value; if (!(c > 0) || !id || c > libre(id)) return;
        if (editando) { editando.cantidad = c; salirEdicion(); }
        else {
            // Mismo artículo → un solo renglón con el total (ocho y uno quedan «× 9»).
            var ya = lineas.find(function (l) { return l.inventory_item_id === id; });
            if (ya) ya.cantidad = n(ya.cantidad + c); else lineas.push({inventory_item_id: id, cantidad: c, txt: nombre(id)});
            $('en-cant').value = '';
        }
        refrescar();
    };
    $('en-crear').onclick = function () {
        $('en-msg').textContent = '';
        // Antes de enviar se vuelve a leer el disponible: si otra entrega ganó, se marca el renglón y se avisa cuál.
        recargarDisp().then(function () {
            var malos = lineas.filter(faltaDe);
            if (malos.length) {
                $('en-msg').innerHTML = malos.map(function (l) { return esc(nombre(l.inventory_item_id) + ' no alcanza. Pides ' + n(l.cantidad) + ', disponible ' + n(dispDe(l.inventory_item_id)) + '.'); }).join('<br>');
                return;
            }
            post('', {tipo: $('en-tipo').value, almacen_id: +$('en-almacen').value, tecnico_id: +$('en-tecnico').value, nota: $('en-nota').value,
                lineas: lineas.map(function (l) { return {inventory_item_id: l.inventory_item_id, cantidad: l.cantidad}; })})
                .then(function () { lineas = []; salirEdicion(); $('en-msg').textContent = ''; cargar(); recargarDisp(); })
                // El servidor manda: si rechaza, se listan TODOS sus mensajes y los renglones se conservan.
                .catch(function (e) { $('en-msg').innerHTML = (e.todos || [e.message]).map(esc).join('<br>'); recargarDisp(); });
        });
    };
    cargar();
});
</script>
@endpush
