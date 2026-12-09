@extends('core-layout::master')

@section('title', 'Tablero de inventario')

@section('content')
{{-- #2517 (E1 de #2516): tablero general, solo lectura. Diseño plano, azul cielo, sin morado. --}}
<div class="container-fluid p-3" id="inv-tablero">
    <div class="it-cabecera">
        <h4>Tablero de inventario</h4>
        <div class="it-acciones">
            <select id="it-filtro" aria-label="Almacén"><option value="">Todos los almacenes</option></select>
            @if($puedeCrearAlmacen)
                {{-- #2536: con inventario.almacen_pasos_habilitado abre el alta en tres pasos (E2); apagada, el alta de siempre. --}}
                <a class="it-btn" href="{{ url(config('inventario.almacen_pasos_habilitado') ? '/inventory/almacenes/nuevo' : '/inventory/inventory_store') }}">Nuevo almacén</a>
            @endif
        </div>
    </div>

    {{-- #2603: cada tarjeta con su color y su icono (Font Awesome 5; Tabler no se sirve en el panel). --}}
    <div class="it-resumen">
        <div class="it-caja c-azul"><div class="it-ico"><i class="fas fa-warehouse"></i></div><div><div class="it-num" id="it-r-almacenes">–</div><div class="it-etq">Almacenes</div></div></div>
        <div class="it-caja c-verde"><div class="it-ico"><i class="fas fa-box"></i></div><div><div class="it-num" id="it-r-articulos">–</div><div class="it-etq">Artículos</div></div></div>
        <div class="it-caja c-rojo tenue" id="it-c-bajo"><div class="it-ico"><i class="fas fa-exclamation-triangle"></i></div><div><div class="it-num" id="it-r-bajo">–</div><div class="it-etq">Bajo mínimo</div></div></div>
        <div class="it-caja c-ambar"><div class="it-ico"><i class="fas fa-truck"></i></div><div><div class="it-num" id="it-r-recoger">–</div><div class="it-etq">Por recoger</div></div></div>
    </div>

    <div class="it-almacenes" id="it-almacenes"><div class="it-vacio">Cargando…</div></div>

    <h5>Últimos movimientos</h5>
    <div id="it-movimientos"><div class="it-vacio">Cargando…</div></div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<style>
    #inv-tablero { --azul: #1E88E5; --rojo: #E53935; --verde: #43A047; --gris: #607D8B; --borde: #E3E8EE; }
    #inv-tablero .it-cabecera { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 16px; }
    #inv-tablero .it-cabecera h4 { margin: 0; font-weight: 600; }
    #inv-tablero .it-acciones { display: flex; gap: 8px; align-items: center; }
    #inv-tablero select { border: 1px solid var(--borde); border-radius: 6px; padding: 6px 10px; background: #fff; }
    #inv-tablero .it-btn { background: var(--azul); color: #fff; border: 0; border-radius: 6px; padding: 7px 14px; text-decoration: none; }
    #inv-tablero .it-btn:hover { filter: brightness(.95); color: #fff; }
    #inv-tablero .it-resumen { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 20px; }
    /* #2603: tarjetas de resumen con color por acción. --c = color de la tarjeta, --c-bg = el mismo al 16 %, --c-txt = tono del número con contraste suficiente sobre la superficie. */
    #inv-tablero .it-caja { background: #fff; border: 0.5px solid var(--c); border-radius: 8px; padding: 14px 16px; display: flex; align-items: center; gap: 12px; transition: opacity .2s; }
    #inv-tablero .it-caja .it-ico { flex: 0 0 36px; width: 36px; height: 36px; border-radius: 8px; background: var(--c-bg); color: var(--c); display: flex; align-items: center; justify-content: center; font-size: 16px; }
    #inv-tablero .it-caja .it-num { font-size: 24px; font-weight: 600; color: var(--c-txt); line-height: 1.1; }
    #inv-tablero .it-caja .it-etq { color: var(--gris); font-size: 13px; }
    #inv-tablero .c-azul { --c: #1E88E5; --c-bg: rgba(30, 136, 229, .16); --c-txt: #1565C0; }
    #inv-tablero .c-verde { --c: #1D9E75; --c-bg: rgba(29, 158, 117, .16); --c-txt: #137A5A; }
    #inv-tablero .c-rojo { --c: #E24B4A; --c-bg: rgba(226, 75, 74, .16); --c-txt: #C62828; }
    #inv-tablero .c-ambar { --c: #EF9F27; --c-bg: rgba(239, 159, 39, .16); --c-txt: #A86500; }
    /* Bajo mínimo en cero: tenue; con valor > 0 se enciende (el script quita .tenue). */
    #inv-tablero .it-caja.tenue { --c: rgba(226, 75, 74, .35); --c-bg: rgba(226, 75, 74, .07); --c-txt: rgba(198, 40, 40, .45); }
    #inv-tablero .it-almacenes { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; margin-bottom: 20px; }
    #inv-tablero .it-almacen { background: #fff; border: 1px solid var(--borde); border-top: 3px solid var(--azul); border-radius: 8px; padding: 12px 14px; cursor: pointer; color: inherit; text-decoration: none; display: block; }
    #inv-tablero .it-almacen:hover { box-shadow: 0 1px 6px rgba(30, 136, 229, .18); }
    #inv-tablero .it-almacen .it-nombre { font-weight: 600; font-size: 15px; margin-bottom: 2px; }
    #inv-tablero .it-almacen .it-resp { color: var(--gris); font-size: 13px; margin-bottom: 8px; }
    #inv-tablero .it-cifras { display: flex; gap: 14px; font-size: 13px; margin-bottom: 8px; }
    #inv-tablero .it-cifras b { display: block; font-size: 16px; }
    #inv-tablero .it-chip { display: inline-block; border-radius: 12px; padding: 2px 10px; font-size: 12px; font-weight: 500; }
    /* #2603: etiquetas con fondo del color al 16 % y texto del color (tono oscurecido en claro para que se lea a 12 px). */
    #inv-tablero .it-chip.rojo { background: rgba(226, 75, 74, .16); color: #B3261E; }
    #inv-tablero .it-chip.verde { background: rgba(29, 158, 117, .16); color: #0F6B4F; }
    #inv-tablero .it-chip.azul { background: rgba(30, 136, 229, .16); color: #1259A8; }
    #inv-tablero .it-chip.ambar { background: rgba(239, 159, 39, .16); color: #8A5300; }
    #inv-tablero .it-chip.gris { background: #ECEFF1; color: var(--gris); }
    #inv-tablero h5 { font-weight: 600; margin: 4px 0 10px; }
    #inv-tablero table { width: 100%; background: #fff; border: 1px solid var(--borde); border-radius: 8px; border-collapse: separate; border-spacing: 0; }
    #inv-tablero th, #inv-tablero td { padding: 8px 12px; border-bottom: 1px solid var(--borde); font-size: 13px; }
    #inv-tablero th { color: var(--gris); font-weight: 500; }
    #inv-tablero tr:last-child td { border-bottom: 0; }
    #inv-tablero .it-sub { color: var(--gris); font-size: 12px; }
    #inv-tablero .it-vacio { color: var(--gris); padding: 12px 0; }
    /* #2583: tema oscuro (misma paleta que la ficha de artículo #2576): fondos y bordes oscuros, texto claro, chips translúcidos. */
    [data-layout-mode=dark] #inv-tablero { --borde: #3a3d50; --gris: #8c95a3; color: #ced4da; }
    [data-layout-mode=dark] #inv-tablero .it-caja, [data-layout-mode=dark] #inv-tablero .it-almacen, [data-layout-mode=dark] #inv-tablero table { background: #2a2d3e; }
    [data-layout-mode=dark] #inv-tablero select { background: #232637; color: #ced4da; }
    [data-layout-mode=dark] #inv-tablero .c-azul { --c-txt: #64B5F6; }
    [data-layout-mode=dark] #inv-tablero .c-verde { --c-txt: #4FC9A0; }
    [data-layout-mode=dark] #inv-tablero .c-rojo { --c-txt: #EF7473; }
    [data-layout-mode=dark] #inv-tablero .c-ambar { --c-txt: #F5B55A; }
    [data-layout-mode=dark] #inv-tablero .it-caja.tenue { --c-txt: rgba(239, 116, 115, .45); }
    [data-layout-mode=dark] #inv-tablero th, [data-layout-mode=dark] #inv-tablero td { color: #ced4da; }
    [data-layout-mode=dark] #inv-tablero th { color: #adb5bd; }
    [data-layout-mode=dark] #inv-tablero .it-chip.rojo { background: rgba(226, 75, 74, .16); color: #EF9A9A; }
    [data-layout-mode=dark] #inv-tablero .it-chip.verde { background: rgba(29, 158, 117, .16); color: #7FD8B8; }
    [data-layout-mode=dark] #inv-tablero .it-chip.azul { background: rgba(30, 136, 229, .16); color: #90CAF9; }
    [data-layout-mode=dark] #inv-tablero .it-chip.ambar { background: rgba(239, 159, 39, .16); color: #F7C77F; }
    [data-layout-mode=dark] #inv-tablero .it-chip.gris { background: rgba(144, 164, 174, .18); color: #b0bec5; }
</style>
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var filtro = document.getElementById('it-filtro');
    var vistaZonas = @json((bool) config('inventario.almacen_pasos_habilitado')); // #2536
    // #2603: Entrada verde, Entrega azul, Devolución ámbar, Merma/baja rojo; Traspaso (u otro) gris neutro.
    var tipos = {entrada: ['Entrada', 'verde'], entrega: ['Entrega', 'azul'], devolucion: ['Devolución', 'ambar'], merma: ['Merma', 'rojo'], baja: ['Baja', 'rojo'], traspaso: ['Traspaso', 'gris']};
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[x]; }); }
    function num(n) { return Number(n || 0).toLocaleString('es-MX'); }
    function fecha(f) { var d = new Date(String(f).replace(' ', 'T')); return isNaN(d) ? esc(f) : d.toLocaleString('es-MX', {day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit'}); }
    function set(id, v) { document.getElementById(id).textContent = num(v); }

    function pintar(d) {
        set('it-r-almacenes', d.resumen.almacenes);
        set('it-r-articulos', d.resumen.articulos);
        set('it-r-bajo', d.resumen.bajo_minimo);
        document.getElementById('it-c-bajo').classList.toggle('tenue', !(Number(d.resumen.bajo_minimo) > 0)); // #2603
        set('it-r-recoger', d.resumen.por_recoger);

        if (filtro.options.length === 1) {
            d.filtro.forEach(function (a) { var o = document.createElement('option'); o.value = a.id; o.textContent = a.nombre; filtro.appendChild(o); });
        }

        document.getElementById('it-almacenes').innerHTML = d.almacenes.length ? d.almacenes.map(function (a) {
            var chip = a.bajo_minimo > 0 ? '<span class="it-chip rojo">' + a.bajo_minimo + ' bajo mínimo</span>' : '<span class="it-chip verde">Todo en orden</span>';
            return '<a class="it-almacen" href="' + (vistaZonas ? '/inventory/almacenes/' + a.id + '/zonas' : '/inventory/inventory_store/my-store/' + a.id) + '">' +
                '<div class="it-nombre">' + esc(a.nombre) + '</div>' +
                '<div class="it-resp">' + (a.responsable ? 'Responsable: ' + esc(a.responsable) : 'Sin responsable') + '</div>' +
                '<div class="it-cifras"><span><b>' + num(a.articulos) + '</b>artículos</span><span><b>' + num(a.unidades) + '</b>unidades</span><span><b>' + num(a.zonas) + '</b>zonas</span></div>' +
                chip + '</a>';
        }).join('') : '<div class="it-vacio">No hay almacenes que puedas ver.</div>';

        document.getElementById('it-movimientos').innerHTML = d.movimientos.length ? '<table><thead><tr><th>Fecha</th><th>Artículo</th><th>Tipo</th><th>Cantidad</th></tr></thead><tbody>' +
            d.movimientos.map(function (m) {
                var t = tipos[m.tipo] || [m.tipo, 'gris'];
                var donde = [m.almacen, m.zona].filter(Boolean).map(esc).join(' · ');
                return '<tr><td>' + fecha(m.fecha) + '</td><td>' + esc(m.articulo) + (donde ? '<div class="it-sub">' + donde + '</div>' : '') + '</td>' +
                    '<td><span class="it-chip ' + t[1] + '">' + t[0] + '</span></td><td>' + num(m.cantidad) + ' ' + esc(m.unidad || '') + '</td></tr>';
            }).join('') + '</tbody></table>' : '<div class="it-vacio">Sin movimientos todavía.</div>';
    }

    function cargar() {
        fetch('/inventory/tablero/datos' + (filtro.value ? '?almacen=' + encodeURIComponent(filtro.value) : ''), {headers: {'Accept': 'application/json'}})
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(pintar)
            .catch(function () { document.getElementById('it-almacenes').innerHTML = '<div class="it-vacio">No se pudo cargar el tablero.</div>'; });
    }
    filtro.addEventListener('change', cargar);
    cargar();
});
</script>
@endpush
