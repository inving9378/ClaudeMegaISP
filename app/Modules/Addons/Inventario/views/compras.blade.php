@extends('core-layout::master')

@section('title', 'Compras')

@section('content')
{{-- #2612: lista de Compras con renglones, piezas, estado calculado y filtros; pestaña «Saldos por proveedor». --}}
<div class="container-fluid p-3 inv-cmp" id="inv-compras">
    <div class="ic-cab">
        <div>
            <h4>Compras</h4>
            <div class="ic-sub">Material pedido y recibido, abonos y saldo con cada proveedor</div>
        </div>
        @if($puedeCrear)
            <a class="ic-btn" href="/inventory/supplier-invoice/create"><i class="fas fa-plus"></i> Nueva compra</a>
        @endif
    </div>
    <div class="ic-tabs">
        <button type="button" class="ic-tab activa" data-vista="compras">Compras</button>
        <button type="button" class="ic-tab" data-vista="proveedores">Saldos por proveedor</button>
    </div>
    <div id="ic-filtros" class="ic-filtros">
        <input type="search" id="ic-q" placeholder="Buscar por operación, factura o proveedor">
        <label><input type="checkbox" id="ic-con-saldo"> Con saldo</label>
        <label><input type="checkbox" id="ic-con-pendiente"> Con material pendiente</label>
    </div>
    <div id="ic-panel"><div class="ic-vacio">Cargando…</div></div>
</div>
@endsection

@push('scripts-spa')
@include('addon-inventario::compras-estilos')
<script>
(function (iniciar) {
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var u = window.invCmp, panel = document.getElementById('ic-panel');
    if (!panel) { return; }
    var vista = 'compras', pagina = 1, espera = null;

    function filtros() {
        var p = new URLSearchParams({page: pagina});
        var q = document.getElementById('ic-q').value.trim();
        if (q) { p.set('q', q); }
        if (document.getElementById('ic-con-saldo').checked) { p.set('con_saldo', 1); }
        if (document.getElementById('ic-con-pendiente').checked) { p.set('con_pendiente', 1); }
        return p.toString();
    }
    function cargar() {
        panel.innerHTML = '<div class="ic-vacio">Cargando…</div>';
        var url = vista === 'proveedores' ? '/inventory/compras/datos?vista=proveedores' : '/inventory/compras/datos?' + filtros();
        u.leer(url).then(vista === 'proveedores' ? pintarProveedores : pintarCompras)
            .catch(function (e) { panel.innerHTML = '<div class="ic-vacio">' + u.esc(e.message) + '</div>'; });
    }
    function pintarCompras(d) {
        if (!d.filas.length) { panel.innerHTML = '<div class="ic-vacio">No hay compras con esos filtros.</div>'; return; }
        var html = '<table><thead><tr><th>Operación</th><th>Factura</th><th>Fecha</th><th>Proveedor</th><th class="num">Renglones</th><th class="num">Piezas</th><th class="num">Total</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>' +
            d.filas.map(function (c) {
                return '<tr><td>#' + c.operacion + '</td><td>' + u.esc(c.factura || '—') + '</td><td>' + u.fecha(c.fecha) + '</td><td>' + u.esc(c.proveedor) + '</td>' +
                    '<td class="num">' + u.num(c.renglones) + '</td><td class="num">' + u.num(c.piezas) + '</td><td class="num">' + u.dinero(c.total) + '</td>' +
                    '<td>' + u.chip(c.estado.color, c.estado.nombre) + (c.sin_movimiento && c.estado.color === 'gris' ? ' <span class="ic-sub">sin recepción registrada</span>' : '') + '</td>' +
                    '<td><a class="ic-ver" href="/inventory/compras/' + c.id + '" title="Ver compra" aria-label="Ver compra #' + c.id + '"><i class="fas fa-eye"></i></a></td></tr>';
            }).join('') + '</tbody></table>';
        if (d.paginas > 1) {
            html += '<div class="ic-pag">Página ' + d.pagina + ' de ' + d.paginas + ' · ' + d.total + ' compras' +
                ' <button class="ic-btn sec mini" data-pag="' + (d.pagina - 1) + '"' + (d.pagina <= 1 ? ' disabled' : '') + '>Anterior</button>' +
                ' <button class="ic-btn sec mini" data-pag="' + (d.pagina + 1) + '"' + (d.pagina >= d.paginas ? ' disabled' : '') + '>Siguiente</button></div>';
        }
        panel.innerHTML = html;
    }
    function pintarProveedores(d) {
        if (!d.filas.length) { panel.innerHTML = '<div class="ic-vacio">Ningún proveedor tiene compras abiertas (con saldo o material pendiente).</div>'; return; }
        panel.innerHTML = '<div class="ic-aviso">Suma de las compras abiertas de cada proveedor: las que tienen saldo o material por recibir.</div>' +
            '<table><thead><tr><th>Proveedor</th><th class="num">Compras abiertas</th><th class="num">Total</th><th class="num">Abonado</th><th class="num">Valor recibido</th><th class="num">Piezas por recibir</th><th>Saldo</th></tr></thead><tbody>' +
            d.filas.map(function (p) {
                var s = Number(p.saldo), t = s > 0 ? u.chip('rojo', 'Le debes ' + u.dinero(s)) : (s < 0 ? u.chip('verde', 'A tu favor ' + u.dinero(-s)) : u.chip('gris', 'Sin saldo'));
                return '<tr><td>' + u.esc(p.proveedor) + '</td><td class="num">' + p.compras + '</td><td class="num">' + u.dinero(p.total) + '</td><td class="num">' + u.dinero(p.abonado) +
                    '</td><td class="num">' + u.dinero(p.valor_recibido) + '</td><td class="num">' + (p.pendiente > 0 ? u.chip('ambar', u.num(p.pendiente)) : '0') + '</td><td>' + t + '</td></tr>';
            }).join('') + '</tbody></table>';
    }
    document.querySelectorAll('#inv-compras .ic-tab').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('#inv-compras .ic-tab').forEach(function (x) { x.classList.toggle('activa', x === b); });
            vista = b.dataset.vista; pagina = 1;
            document.getElementById('ic-filtros').style.display = vista === 'compras' ? '' : 'none';
            cargar();
        });
    });
    panel.addEventListener('click', function (e) { var b = e.target.closest('[data-pag]'); if (b && !b.disabled) { pagina = Number(b.dataset.pag); cargar(); } });
    document.getElementById('ic-q').addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(function () { pagina = 1; cargar(); }, 350); });
    ['ic-con-saldo', 'ic-con-pendiente'].forEach(function (id) { document.getElementById(id).addEventListener('change', function () { pagina = 1; cargar(); }); });
    cargar();
});
</script>
@endpush
