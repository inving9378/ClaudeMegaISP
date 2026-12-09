@extends('core-layout::master')

@section('title', 'Por reabastecer')

@section('content')
<div class="container-fluid p-3" id="pr">
    <h4>Por reabastecer</h4>
    <p class="text-muted">Artículos bajo su mínimo por almacén y la cantidad sugerida para llegar al máximo (considera el consumo promedio). Solo sugiere: no hace pedidos ni compras.</p>
    <div class="d-flex flex-wrap gap-2 mb-3 align-items-end">
        <label><input type="checkbox" id="pr-bajos" checked> Solo bajo mínimo</label>
        <a class="btn btn-outline-primary" href="/inventory/por_reabastecer/exportar">Exportar CSV</a>
    </div>
    <form id="pr-nivel" class="d-flex flex-wrap gap-2 mb-3 align-items-end" style="display:none">
        <label>Almacén <select name="inventory_store_id" class="form-control"></select></label>
        <label>Artículo <select name="inventory_item_id" class="form-control"></select></label>
        <label>Mínimo <input type="number" step="any" min="0" name="minimo" class="form-control" required></label>
        <label>Máximo <input type="number" step="any" min="0" name="maximo" class="form-control" required></label>
        <button class="btn btn-primary">Guardar nivel</button>
        <span id="pr-msg" class="text-muted"></span>
    </form>
    <div id="pr-cuerpo">Cargando…</div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var c = document.getElementById('pr-cuerpo'), f = document.getElementById('pr-nivel'), b = document.getElementById('pr-bajos'), m = document.getElementById('pr-msg');
    var csrf = document.querySelector('meta[name="csrf-token"]');
    var etq = {normal: ['Normal', 'success'], bajo: ['Bajo mínimo', 'warning'], agotado: ['Agotado', 'danger']};
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[x]; }); }
    function cargar() {
        fetch('/inventory/por_reabastecer/datos?solo_bajos=' + (b.checked ? 1 : 0), {headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (d) {
            if (d.puede_editar) {
                f.style.display = '';
                if (!f.inventory_store_id.options.length) {
                    f.inventory_store_id.innerHTML = d.almacenes.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + '</option>'; }).join('');
                    f.inventory_item_id.innerHTML = d.articulos.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + '</option>'; }).join('');
                }
            }
            c.innerHTML = d.filas.length ? '<div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th>Estado</th><th>Artículo</th><th>Almacén</th><th>Existencia</th><th>Mínimo</th><th>Máximo</th><th>Consumo/sem</th><th>Sugerido</th></tr></thead><tbody>' +
                d.filas.map(function (x) { var e = etq[x.estado]; return '<tr><td><span class="badge bg-' + e[1] + '">' + e[0] + '</span></td><td>' + esc(x.articulo) + '</td><td>' + esc(x.almacen) + '</td><td>' + x.existencia + ' ' + esc(x.unidad) + '</td><td>' + x.minimo + '</td><td>' + x.maximo + '</td><td>' + x.consumo_semanal + '</td><td><b>' + x.sugerido + '</b></td></tr>'; }).join('') + '</tbody></table></div>' : '<p>Nada por reabastecer.</p>';
        });
    }
    b.addEventListener('change', cargar);
    f.addEventListener('submit', function (e) {
        e.preventDefault();
        fetch('/inventory/por_reabastecer/nivel', {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf ? csrf.content : ''},
            body: JSON.stringify(Object.fromEntries(new FormData(f)))}).then(function (r) { m.textContent = r.ok ? 'Guardado.' : 'No se pudo guardar.'; cargar(); });
    });
    cargar();
});
</script>
@endpush
