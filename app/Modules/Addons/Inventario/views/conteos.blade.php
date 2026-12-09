@extends('core-layout::master')

@section('title', 'Conteos físicos')

@section('content')
<div class="container-fluid p-3" id="cf">
    <h4>Conteos físicos</h4>
    <p class="text-muted">Cuenta lo que hay de verdad y compáralo con el sistema. El ajuste nunca es automático: lo aprueba el responsable del almacén (distinto de quien contó) y se puede revertir.</p>

    <div class="card p-3 mb-3">
        <h6>Nuevo conteo</h6>
        <div class="d-flex flex-wrap gap-2 align-items-end">
            <label>Tipo <select id="cf-tipo" class="form-control"><option value="almacen">Almacén</option><option value="tecnico">Técnico</option></select></label>
            <label>Quién <select id="cf-ent" class="form-control"></select></label>
            <label><input type="checkbox" id="cf-ciego"> Conteo ciego</label>
            <button class="btn btn-primary" id="cf-crear">Abrir conteo</button>
            <button class="btn btn-outline-secondary" id="cf-sug">Ver sugerencias</button>
        </div>
        <div id="cf-sug-lista" class="mt-2"></div>
    </div>

    <form id="cf-rango" class="d-flex gap-2 mb-2 align-items-end">
        <label>Desde <input type="date" name="desde" class="form-control"></label>
        <label>Hasta <input type="date" name="hasta" class="form-control"></label>
        <button type="submit" class="btn btn-outline-primary">Historial</button>
    </form>
    <div id="cf-hist" class="table-responsive mb-3"></div>
    <div id="cf-det"></div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    var $ = function (i) { return document.getElementById(i); }, ops = {almacenes: [], tecnicos: []}, actual = null;
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[x]; }); }
    function api(url, body) {
        var o = body === undefined ? {headers: {'Accept': 'application/json'}} :
            {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)};
        return fetch(url, o).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || 'Error'); return j; }); });
    }
    function entidades() {
        var l = $('cf-tipo').value === 'almacen' ? ops.almacenes : ops.tecnicos;
        $('cf-ent').innerHTML = l.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + '</option>'; }).join('');
    }
    function historial() {
        var p = new URLSearchParams(new FormData($('cf-rango'))); Array.from(p.keys()).forEach(function (k) { if (!p.get(k)) p.delete(k); });
        api('/inventory/conteos/datos?' + p).then(function (d) {
            $('cf-hist').innerHTML = '<table class="table table-sm table-striped"><thead><tr><th>#</th><th>Fecha</th><th>Tipo</th><th>Dónde</th><th>Estado</th><th>Con diferencia</th><th>Sobrante</th><th>Faltante</th><th></th></tr></thead><tbody>' +
                (d.conteos.length ? d.conteos.map(function (c) { var r = c.resumen || {};
                    return '<tr><td>' + c.id + '</td><td>' + c.fecha + '</td><td>' + c.tipo + (c.ciego ? ' (ciego)' : '') + '</td><td>' + esc(c.entidad) + '</td><td>' + c.status + '</td><td>' + (r.con_diferencia == null ? '—' : r.con_diferencia) + '</td><td>' + (r.sobrante == null ? '—' : r.sobrante) + '</td><td>' + (r.faltante == null ? '—' : r.faltante) + '</td><td><button class="btn btn-sm btn-outline-primary" data-ver="' + c.id + '">Abrir</button></td></tr>'; }).join('') : '<tr><td colspan="9">Sin conteos.</td></tr>') + '</tbody></table>';
        });
    }
    function detalle(id) {
        api('/inventory/conteos/' + id).then(function (c) {
            actual = c; var ab = c.status === 'abierto', ce = c.status === 'cerrado', aj = c.status === 'ajustado', r = c.resumen;
            var f = c.lineas.map(function (l) {
                return '<tr data-l="' + l.id + '"><td>' + esc(l.articulo) + '</td><td>' + (l.sistema == null ? '<i>oculto</i>' : l.sistema) + '</td><td>' +
                    (ab ? '<input type="number" min="0" class="form-control form-control-sm cf-q" value="' + (l.contado == null ? '' : l.contado) + '">' : (l.contado == null ? '' : l.contado)) + '</td><td>' +
                    (l.diferencia == null ? '' : (l.diferencia > 0 ? '+' : '') + l.diferencia) + '</td><td>' +
                    (ab ? '<input class="form-control form-control-sm cf-n" value="' + esc(l.notas) + '">' : esc(l.notas)) + '</td><td>' + (l.ajuste == null ? '' : l.ajuste) + '</td></tr>'; }).join('');
            $('cf-det').innerHTML = '<div class="card p-3"><h5>Conteo #' + c.id + ' — ' + esc(c.entidad) + ' <small class="text-muted">' + c.status + (c.ciego ? ' · ciego' : '') + '</small></h5>' +
                '<p>Contó: ' + esc(c.conto || '') + (c.aprobo ? ' · Aprobó: ' + esc(c.aprobo) : '') + ' · Con diferencia: ' + r.con_diferencia + ' · Sobrante: ' + r.sobrante + ' · Faltante: ' + r.faltante + '</p>' +
                '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Artículo</th><th>Sistema</th><th>Contado</th><th>Diferencia</th><th>Notas</th><th>Ajuste</th></tr></thead><tbody>' + f + '</tbody></table></div><div class="d-flex gap-2">' +
                (ab ? '<button class="btn btn-outline-primary" data-a="guardar">Guardar captura</button><button class="btn btn-primary" data-a="cerrar">Cerrar conteo</button>' : '') +
                ((ab || ce) ? '<button class="btn btn-outline-danger" data-a="cancelar">Cancelar</button>' : '') +
                (ce && c.puede_aprobar ? '<button class="btn btn-success" data-a="aprobar">Aprobar ajuste</button>' : '') +
                (aj && c.puede_aprobar ? '<button class="btn btn-warning" data-a="revertir">Revertir ajuste</button>' : '') +
                '</div><div id="cf-msg" class="text-danger mt-2"></div></div>';
        });
    }
    function captura() {
        var ls = Array.from(document.querySelectorAll('#cf-det tr[data-l]')).map(function (tr) {
            return {line_id: +tr.dataset.l, counted: tr.querySelector('.cf-q').value, notas: tr.querySelector('.cf-n').value}; });
        return api('/inventory/conteos/' + actual.id + '/capturar', {lineas: ls});
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ver],[data-a]'); if (!b || !$('cf')) return;
        if (b.dataset.ver) return detalle(b.dataset.ver);
        var a = b.dataset.a, id = actual.id, fin = function () { detalle(id); historial(); }, fallo = function (x) { $('cf-msg').textContent = x.message; };
        if (a === 'guardar') captura().then(fin).catch(fallo);
        else if (a === 'cerrar') captura().then(function () { return api('/inventory/conteos/' + id + '/cerrar', {}); }).then(fin).catch(fallo);
        else if (confirm('¿Confirmas: ' + a + '?')) api('/inventory/conteos/' + id + '/' + a, {}).then(fin).catch(fallo);
    });
    $('cf-tipo').onchange = entidades;
    $('cf-crear').onclick = function () {
        api('/inventory/conteos/crear', {tipo: $('cf-tipo').value, id: +$('cf-ent').value, ciego: $('cf-ciego').checked}).then(function (r) { historial(); detalle(r.id); }).catch(function (x) { alert(x.message); });
    };
    $('cf-sug').onclick = function () {
        api('/inventory/conteos/sugerencias?tipo=' + $('cf-tipo').value + '&id=' + $('cf-ent').value).then(function (d) {
            $('cf-sug-lista').innerHTML = d.sugerencias.length ? '<ul>' + d.sugerencias.map(function (s) { return '<li>' + esc(s.articulo) + ' — ' + s.frecuencia + (s.ultimo_conteo ? ' (último: ' + s.ultimo_conteo + ')' : ' (nunca contado)') + '</li>'; }).join('') + '</ul>' : '<i>Nada vencido por contar.</i>';
        });
    };
    $('cf-rango').onsubmit = function (e) { e.preventDefault(); historial(); };
    api('/inventory/conteos/opciones').then(function (o) { ops = o; entidades(); historial(); });
});
</script>
@endpush
