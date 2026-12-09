@extends('core-layout::master')

@section('title', 'Plantillas de consumo')

@section('content')
<div class="container-fluid p-3" id="cp">
    <h4>Plantillas de consumo por tipo de orden</h4>
    <p class="text-muted">Material que se prellena al cerrar una orden de Talento de este tipo. Los artículos en metros toman los metros del drop del cliente cuando está medido; si no, usan la cantidad de aquí.</p>
    <div class="d-flex flex-wrap gap-2 mb-3 align-items-end">
        <label>Tipo de orden <select id="cp-tipo" class="form-control"></select></label>
    </div>
    <div class="table-responsive">
        <table class="table table-sm">
            <thead><tr><th>Artículo</th><th style="width:140px">Cantidad</th><th style="width:140px">Unidad</th><th style="width:60px"></th></tr></thead>
            <tbody id="cp-filas"><tr><td colspan="4">Cargando…</td></tr></tbody>
        </table>
    </div>
    <div id="cp-acciones" style="display:none"><div class="d-flex flex-wrap gap-2 align-items-center">
        <button type="button" class="btn btn-outline-secondary" id="cp-agregar">Agregar artículo</button>
        <button type="button" class="btn btn-primary" id="cp-guardar">Guardar</button>
        <span id="cp-msg" class="text-muted"></span>
    </div></div>
</div>
@endsection

{{-- Mismo patrón que por-reabastecer (#2575): script fuera de #init-vue y después de que Vue monta. --}}
@push('scripts-spa')
<script>
(function (iniciar) {
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var sel = document.getElementById('cp-tipo'), tb = document.getElementById('cp-filas'), acc = document.getElementById('cp-acciones'), m = document.getElementById('cp-msg');
    var csrf = document.querySelector('meta[name="csrf-token"]');
    var art = [], editar = false, filas = [];
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[x]; }); }
    function dis() { return editar ? '' : ' disabled'; }
    function pintar() {
        if (!filas.length) { tb.innerHTML = '<tr><td colspan="4" class="text-muted">Este tipo no tiene plantilla.</td></tr>'; return; }
        tb.innerHTML = filas.map(function (f, i) {
            var ops = art.map(function (a) { return '<option value="' + a.id + '"' + (a.id === f.inventory_item_id ? ' selected' : '') + '>' + esc(a.name) + '</option>'; }).join('');
            return '<tr data-i="' + i + '"><td><select class="form-control form-control-sm" data-c="inventory_item_id"' + dis() + '><option value="">Elegir…</option>' + ops + '</select></td>' +
                '<td><input type="number" step="any" min="0" class="form-control form-control-sm" data-c="cantidad" value="' + esc(f.cantidad) + '"' + dis() + '></td>' +
                '<td><select class="form-control form-control-sm" data-c="unidad"' + dis() + '><option value="pieza"' + (f.unidad !== 'metro' ? ' selected' : '') + '>Pieza</option><option value="metro"' + (f.unidad === 'metro' ? ' selected' : '') + '>Metro</option></select></td>' +
                '<td>' + (editar ? '<button type="button" class="btn btn-sm btn-outline-danger" data-quitar="' + i + '">✕</button>' : '') + '</td></tr>';
        }).join('');
    }
    function cargar() {
        m.textContent = '';
        if (!sel.value) { filas = []; pintar(); return; }
        fetch('/inventory/consumo_plantilla/' + sel.value, {headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (d) { filas = d.filas || []; pintar(); });
    }
    tb.addEventListener('change', function (e) {
        var c = e.target.getAttribute('data-c'), tr = e.target.closest('tr');
        if (!c || !tr) return;
        var f = filas[+tr.getAttribute('data-i')];
        f[c] = c === 'inventory_item_id' ? (+e.target.value || null) : e.target.value;
        if (c === 'inventory_item_id') { var a = art.find(function (x) { return x.id === f.inventory_item_id; }); if (a) { f.unidad = a.unidad === 'metro' ? 'metro' : 'pieza'; pintar(); } }
    });
    tb.addEventListener('click', function (e) {
        var q = e.target.getAttribute('data-quitar');
        if (q !== null) { filas.splice(+q, 1); pintar(); }
    });
    document.getElementById('cp-agregar').addEventListener('click', function () { filas.push({inventory_item_id: null, cantidad: 1, unidad: 'pieza'}); pintar(); });
    document.getElementById('cp-guardar').addEventListener('click', function () {
        var lim = filas.filter(function (f) { return f.inventory_item_id; }).map(function (f) { return {inventory_item_id: f.inventory_item_id, cantidad: +f.cantidad || 0, unidad: f.unidad}; });
        m.textContent = 'Guardando…';
        fetch('/inventory/consumo_plantilla/guardar/' + sel.value, {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf ? csrf.content : ''}, body: JSON.stringify({filas: lim})})
            .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
            .then(function (x) {
                if (x.ok) { filas = x.d.filas; pintar(); m.textContent = 'Guardado.'; }
                else { m.textContent = x.d.message || 'No se pudo guardar.'; }
            });
    });
    sel.addEventListener('change', cargar);
    fetch('/inventory/consumo_plantilla/opciones', {headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (d) {
        art = d.articulos; editar = d.puede_editar;
        acc.style.display = editar ? '' : 'none';
        sel.innerHTML = d.tipos.map(function (t) { return '<option value="' + t.id + '">' + esc(t.name) + '</option>'; }).join('');
        cargar();
    });
});
</script>
@endpush
