@extends('core-layout::master')

@section('title', 'Merma por técnico')

@section('content')
<div class="container-fluid p-3" id="merma-tecnico">
    <h4>Merma por técnico</h4>
    <p class="text-muted">Solo lectura. Recibido, consumido, devuelto, lo que tiene hoy y los faltantes anotados; para fibra en metros, comparado con lo sugerido.</p>
    <form id="mt-filtros" class="d-flex flex-wrap gap-2 mb-3 align-items-end">
        <label>Desde <input type="date" name="desde" class="form-control"></label>
        <label>Hasta <input type="date" name="hasta" class="form-control"></label>
        <label>Técnico <input type="text" id="mt-tecnico-txt" list="mt-tecnicos" class="form-control" placeholder="Todos (escribe para buscar)" autocomplete="off"></label>
        <input type="hidden" name="tecnico" id="mt-tecnico">
        <label>Artículo <input type="text" id="mt-articulo-txt" list="mt-articulos" class="form-control" placeholder="Todos (escribe para buscar)" autocomplete="off"></label>
        <input type="hidden" name="articulo" id="mt-articulo">
        <datalist id="mt-tecnicos"></datalist><datalist id="mt-articulos"></datalist>
        <button type="submit" class="btn btn-primary">Ver</button>
        <a id="mt-excel" class="btn btn-outline-success" href="#">Exportar a Excel</a>
    </form>
    <div class="table-responsive">
        <table class="table table-sm table-striped">
            <thead><tr><th>Técnico</th><th>Artículo</th><th>Unidad</th><th>Recibido</th><th>Consumido</th><th>Devuelto</th><th>Tiene hoy</th><th>Faltante</th><th>Sugerido (m)</th><th>% desvío</th></tr></thead>
            <tbody id="mt-cuerpo"><tr><td colspan="10">Cargando…</td></tr></tbody>
        </table>
    </div>
    <div id="mt-valor" class="mt-4" style="display:none">
        <h5>Valor del inventario y merma en pesos</h5>
        <p class="text-muted">Existencia × costo vigente. Lo que no tiene costo aparece como «sin costo» y no se valúa.</p>
        <div class="row">
            <div class="col-md-4"><h6>Por almacén</h6><table class="table table-sm"><tbody id="mv-alm"></tbody></table></div>
            <div class="col-md-4"><h6>Por técnico</h6><table class="table table-sm"><tbody id="mv-tec"></tbody></table></div>
            <div class="col-md-4"><h6>Merma en pesos (faltante + exceso)</h6><table class="table table-sm"><tbody id="mv-merma"></tbody></table></div>
        </div>
    </div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var f = document.getElementById('mt-filtros'), cuerpo = document.getElementById('mt-cuerpo'), base = '/inventory/merma_tecnico';
    function qs() { var p = new URLSearchParams(new FormData(f)); Array.from(p.keys()).forEach(function (k) { if (!p.get(k)) p.delete(k); }); return p.toString(); }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function cargar() {
        cargarValor();
        document.getElementById('mt-excel').href = base + '/exportar?' + qs();
        fetch(base + '/datos?' + qs(), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
            var filas = d.filas || [];
            cuerpo.innerHTML = filas.length ? filas.map(function (x) {
                return '<tr>' + [x.tecnico, x.articulo, x.unidad, x.recibido, x.consumido, x.devuelto, x.tiene_hoy, x.faltante, x.sugerida, x.desvio_pct == null ? '' : x.desvio_pct + ' %'].map(function (v) { return '<td>' + esc(v) + '</td>'; }).join('') + '</tr>';
            }).join('') : '<tr><td colspan="10">Sin movimientos en ese periodo.</td></tr>';
        });
    }
    function money(v) { return '$' + Number(v).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function sc(n) { return n ? ' <small class="text-muted">(' + n + ' sin costo)</small>' : ''; }
    function cargarValor() {
        fetch(base + '/valor?' + qs(), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
            if (!d) return;
            document.getElementById('mt-valor').style.display = '';
            function lista(id, filas, f) { document.getElementById(id).innerHTML = filas.length ? filas.map(f).join('') : '<tr><td>Sin datos.</td></tr>'; }
            lista('mv-alm', d.almacenes || [], function (x) { return '<tr><td>' + esc(x.nombre) + '</td><td class="text-end">' + money(x.valor) + sc(x.sin_costo) + '</td></tr>'; });
            lista('mv-tec', d.tecnicos || [], function (x) { return '<tr><td>' + esc(x.nombre) + '</td><td class="text-end">' + money(x.valor) + sc(x.sin_costo) + '</td></tr>'; });
            lista('mv-merma', d.merma || [], function (x) { return '<tr><td>' + esc(x.tecnico) + '</td><td class="text-end">' + money(x.merma_valor) + sc(x.sin_costo) + '</td></tr>'; });
        });
    }
    function selector(txt, oculto, lista, opts) {
        var t = document.getElementById(txt), o = document.getElementById(oculto), dl = document.getElementById(lista);
        dl.innerHTML = opts.map(function (x) { return '<option value="' + esc(x.nombre).replace(/"/g, '&quot;') + '"></option>'; }).join('');
        function sync() { var m = opts.filter(function (x) { return x.nombre === t.value; })[0]; o.value = m ? m.id : ''; if (!t.value) o.value = ''; }
        t.addEventListener('input', sync); t.addEventListener('change', function () { sync(); cargar(); });
    }
    fetch(base + '/opciones', {headers: {'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (d) {
        selector('mt-tecnico-txt', 'mt-tecnico', 'mt-tecnicos', d.tecnicos || []);
        selector('mt-articulo-txt', 'mt-articulo', 'mt-articulos', d.articulos || []);
    });
    f.addEventListener('submit', function (e) { e.preventDefault(); cargar(); });
    cargar();
});
</script>
@endpush
