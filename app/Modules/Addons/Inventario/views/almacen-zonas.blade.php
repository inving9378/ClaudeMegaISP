@extends('core-layout::master')

@section('title', 'Vista por zonas')

@section('content')
{{-- #2536 (E2 de #2516): cada zona del almacén con sus artículos y cantidades, paginada en el servidor. --}}
<div class="container-fluid p-3" id="inv-zonas">
    <div class="iz-cabecera">
        <div>
            <h4>{{ $almacen->name }}</h4>
            <div class="iz-sub">Vista por zonas</div>
        </div>
        <div style="display:flex;gap:8px">
            <a class="iz-btn sec" href="{{ url('/inventory/inventory_store/my-store/' . $almacen->id) }}">Ver almacén</a>
            @if($puedeEditar)
                <a class="iz-btn" href="{{ url('/inventory/almacenes/' . $almacen->id . '/editar') }}">Editar almacén</a>
            @endif
        </div>
    </div>

    <div class="iz-rejilla" id="iz-zonas"><div class="iz-vacio">Cargando…</div></div>

    <div class="iz-paginas">
        <button type="button" class="iz-btn sec" id="iz-ant">Anterior</button>
        <span id="iz-pag"></span>
        <button type="button" class="iz-btn sec" id="iz-sig">Siguiente</button>
    </div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<style>
    #inv-zonas { --azul: #1E88E5; --gris: #607D8B; --borde: #E3E8EE; }
    #inv-zonas .iz-cabecera { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 16px; }
    #inv-zonas .iz-cabecera h4 { margin: 0; font-weight: 600; }
    #inv-zonas .iz-sub { color: var(--gris); font-size: 13px; }
    #inv-zonas .iz-btn { background: var(--azul); color: #fff; border: 0; border-radius: 6px; padding: 7px 14px; text-decoration: none; cursor: pointer; }
    #inv-zonas .iz-btn.sec { background: #fff; color: var(--azul); border: 1px solid var(--azul); }
    #inv-zonas .iz-btn:disabled { opacity: .5; cursor: default; }
    #inv-zonas .iz-rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; margin-bottom: 16px; }
    #inv-zonas .iz-zona { background: #fff; border: 1px solid var(--borde); border-top: 3px solid var(--azul); border-radius: 8px; padding: 12px 14px; }
    #inv-zonas .iz-zona h5 { font-size: 15px; font-weight: 600; margin: 0 0 4px; }
    #inv-zonas .iz-cifras { color: var(--gris); font-size: 13px; margin-bottom: 8px; }
    #inv-zonas table { width: 100%; border-collapse: collapse; }
    #inv-zonas td { padding: 5px 0; border-bottom: 1px solid var(--borde); font-size: 13px; }
    #inv-zonas tr:last-child td { border-bottom: 0; }
    #inv-zonas td.num { text-align: right; white-space: nowrap; }
    #inv-zonas .iz-vacio { color: var(--gris); padding: 8px 0; font-size: 13px; }
    #inv-zonas .iz-paginas { display: flex; gap: 8px; align-items: center; color: var(--gris); font-size: 13px; }
    /* #2602: tema oscuro (misma paleta que #2576/#2583). */
    [data-layout-mode=dark] #inv-zonas { --borde: #3a3d50; --gris: #8c95a3; color: #ced4da; }
    [data-layout-mode=dark] #inv-zonas .iz-zona { background: #2a2d3e; }
    [data-layout-mode=dark] #inv-zonas .iz-zona h5, [data-layout-mode=dark] #inv-zonas .iz-cabecera h4 { color: #e9ecef; }
    [data-layout-mode=dark] #inv-zonas td { color: #ced4da; }
    [data-layout-mode=dark] #inv-zonas .iz-btn.sec { background: transparent; color: #90caf9; border-color: #1e88e5; }
</style>
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var id = @json((int) $almacen->id);
    var pagina = 1;
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[x]; }); }
    function num(n) { return Number(n || 0).toLocaleString('es-MX'); }

    function pintar(d) {
        document.getElementById('iz-zonas').innerHTML = d.zonas.length ? d.zonas.map(function (z) {
            var filas = z.items.map(function (a) {
                return '<tr><td>' + esc(a.nombre) + '</td><td class="num">' + num(a.cantidad) + ' ' + esc(a.unidad || '') + '</td></tr>';
            }).join('');
            return '<div class="iz-zona"><h5>' + esc(z.nombre) + '</h5>' +
                '<div class="iz-cifras">' + num(z.articulos) + ' artículos · ' + num(z.unidades) + ' unidades</div>' +
                (filas ? '<table>' + filas + '</table>' : '<div class="iz-vacio">Zona vacía.</div>') + '</div>';
        }).join('') : '<div class="iz-vacio">Este almacén no tiene zonas todavía.</div>';
        document.getElementById('iz-pag').textContent = 'Página ' + d.pagina + ' de ' + Math.max(1, d.paginas) + ' · ' + num(d.total) + ' zonas';
        document.getElementById('iz-ant').disabled = d.pagina <= 1;
        document.getElementById('iz-sig').disabled = d.pagina >= d.paginas;
    }

    function cargar() {
        fetch('/inventory/almacenes/' + id + '/zonas/datos?page=' + pagina, {headers: {'Accept': 'application/json'}})
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(pintar)
            .catch(function () { document.getElementById('iz-zonas').innerHTML = '<div class="iz-vacio">No se pudo cargar la vista por zonas.</div>'; });
    }
    document.getElementById('iz-ant').addEventListener('click', function () { pagina--; cargar(); });
    document.getElementById('iz-sig').addEventListener('click', function () { pagina++; cargar(); });
    cargar();
});
</script>
@endpush
