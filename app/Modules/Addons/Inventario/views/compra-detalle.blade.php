@extends('core-layout::master')

@section('title', 'Compra')

@section('styles')
{{-- Mapa compartido del sistema (Leaflet servido en /assets/libs + teselas OSM, como #2541; sin llaves propias). --}}
<link rel="stylesheet" href="/assets/libs/leaflet/leaflet.css">
<script src="/assets/libs/leaflet/leaflet.js"></script>
@endsection

@section('content')
{{-- #2612: detalle de la compra — tarjetas, material pedido/recibido, recepciones y abonos. --}}
<div class="container-fluid p-3 inv-cmp" id="inv-compra">
    <div class="ic-cab">
        <div>
            <h4 id="ic-titulo">Compra #{{ $compraId }}</h4>
            <div class="ic-sub" id="ic-subtitulo">Cargando…</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="ic-btn sec" href="/inventory/compras">Volver a Compras</a>
            <button type="button" class="ic-btn sec" id="ic-ver-mapa"><i class="fas fa-map-marker-alt"></i> Ver proveedor en el mapa</button>
        </div>
    </div>
    <div id="ic-cuerpo"><div class="ic-vacio">Cargando…</div></div>
    <div id="ic-modal"></div>
</div>
@endsection

@push('scripts-spa')
@include('addon-inventario::compras-estilos')
<script>
(function (iniciar) {
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var u = window.invCmp, cuerpo = document.getElementById('ic-cuerpo');
    if (!cuerpo) { return; }
    var base = '/inventory/compras/{{ $compraId }}';
    var puedeEditar = @json($puedeEditar), puedeCancelar = @json($puedeCancelar), puedeUbicar = @json($puedeUbicar);
    var modal = document.getElementById('ic-modal');
    var D = null, mapa = null;

    function cargar() {
        u.leer(base + '/datos').then(function (d) { D = d; pintar(); })
            .catch(function (e) { cuerpo.innerHTML = '<div class="ic-vacio">' + u.esc(e.message) + '</div>'; });
    }
    function tarjeta(color, valor, etiqueta) {
        return '<div class="ic-tarjeta" style="--c:' + color + '"><div class="v">' + valor + '</div><div class="e">' + etiqueta + '</div></div>';
    }
    function pintar() {
        var c = D.compra, s = u.saldo(c.saldo_texto);
        document.getElementById('ic-titulo').textContent = 'Compra #' + c.operacion + (c.factura ? ' · Factura ' + c.factura : '');
        document.getElementById('ic-subtitulo').innerHTML = u.fecha(c.fecha) + ' · ' + u.esc(c.proveedor) + ' · ' + u.chip(c.estado.color, c.estado.nombre);

        var html = '<div class="ic-tarjetas">' +
            tarjeta('#1E88E5', u.dinero(c.total), 'Total de la compra') +
            tarjeta('#1D9E75', u.dinero(c.abonado), 'Abonado') +
            tarjeta('#EF9F27', u.num(c.pendiente) + ' pzas', 'Material por recibir') +
            tarjeta(s.color, s.texto, 'Saldo con el proveedor · valor recibido ' + u.dinero(c.valor_recibido) + (c.saldo_texto.tipo === 'favor' && c.pendiente > 0 ? ' · faltan ' + u.num(c.pendiente) + ' pzas' : '')) +
            '</div>';
        if (c.sin_movimiento) { html += '<div class="ic-aviso">Sin recepción registrada ni abonos: la compra se muestra con su total de siempre.</div>'; }

        // Material
        html += '<div class="ic-seccion"><h5>Material</h5>' + (puedeEditar ? '<button type="button" class="ic-btn" id="ic-recibir"><i class="fas fa-dolly"></i> Registrar recepción</button>' : '') + '</div>' +
            '<table><thead><tr><th>Artículo</th><th class="num">Pedido</th><th class="num">Recibido</th><th class="num">Pendiente</th><th class="num">Precio unit.</th><th class="num">Subtotal</th>' + (puedeEditar ? '<th></th>' : '') + '</tr></thead><tbody>' +
            D.material.map(function (m) {
                var pend = m.cerrado ? '<span class="ic-chip gris" title="' + u.esc('Cerrado: ' + (m.cerrado.motivo || '') + ' · ' + (m.cerrado.por || '')) + '">cerrado</span>'
                    : (m.pendiente > 0 ? u.chip('ambar', u.num(m.pendiente)) : '0');
                var rec = u.num(m.recibido) + (m.excedente > 0 ? ' <span class="ic-chip ambar">recibido ' + u.num(m.recibido) + ' de ' + u.num(m.pedido) + ', excedente ' + u.num(m.excedente) + '</span>' : '');
                return '<tr><td>' + u.esc(m.articulo) + (m.unidad ? ' <span class="ic-sub">' + u.esc(m.unidad) + '</span>' : '') + '</td><td class="num">' + u.num(m.pedido) + '</td><td class="num">' + rec +
                    '</td><td class="num">' + pend + '</td><td class="num">' + u.dinero(m.precio) + '</td><td class="num">' + u.dinero(m.subtotal) + '</td>' +
                    (puedeEditar ? '<td>' + (m.pendiente > 0 && !m.cerrado ? '<button type="button" class="ic-btn sec mini" data-cerrar="' + m.id + '" title="Ya no se espera el resto"><i class="fas fa-lock"></i> Cerrar pendiente</button>' : '') + '</td>' : '') + '</tr>';
            }).join('') +
            '<tr class="total"><td>Total</td><td class="num">' + u.num(c.piezas) + ' pzas</td><td class="num">' + u.num(c.recibido) + '</td><td class="num">' + u.num(c.pendiente) + '</td><td></td><td class="num">' + u.dinero(c.total) + '</td>' + (puedeEditar ? '<td></td>' : '') + '</tr>' +
            '</tbody></table>';

        // Recepciones
        html += '<div class="ic-seccion"><h5>Recepciones</h5></div>' + (D.recepciones.length ? '<table><thead><tr><th>Fecha</th><th>Almacén</th><th>Material</th><th>Registró</th><th>Nota</th>' + (puedeCancelar ? '<th></th>' : '') + '</tr></thead><tbody>' +
            D.recepciones.map(function (r) {
                var mat = r.renglones.map(function (x) { return u.esc(x.articulo) + ': ' + u.num(x.cantidad) + ' × ' + u.dinero(x.precio); }).join('<br>');
                return '<tr' + (r.cancelada ? ' class="cancelado"' : '') + '><td>' + u.fecha(r.fecha) + '</td><td>' + u.esc(r.almacen || '—') + '</td><td>' + mat + '</td><td>' + u.esc(r.registrada.por || '—') + ' <span class="ic-sub">' + u.esc(r.registrada.cuando) + '</span></td>' +
                    '<td class="motivo">' + (r.cancelada ? u.chip('gris', 'Cancelada') + ' ' + u.esc(r.cancelada.motivo) + ' <span class="ic-sub">' + u.esc(r.cancelada.por || '') + '</span>' : u.esc(r.nota || '')) + '</td>' +
                    (puedeCancelar ? '<td>' + (r.cancelada ? '' : '<button type="button" class="ic-btn peligro mini" data-cancelar-recepcion="' + r.id + '"><i class="fas fa-ban"></i> Cancelar</button>') + '</td>' : '') + '</tr>';
            }).join('') + '</tbody></table>' : '<div class="ic-vacio">Sin recepción registrada.</div>');

        // Abonos
        html += '<div class="ic-seccion"><h5>Abonos y pagos</h5>' + (puedeEditar ? '<button type="button" class="ic-btn" id="ic-abonar" style="background:#1D9E75"><i class="fas fa-money-bill-wave"></i> Registrar abono</button>' : '') + '</div>' +
            (D.abonos.length ? '<table><thead><tr><th>Fecha</th><th>Forma</th><th>Nota</th><th>Registró</th><th class="num">Monto</th>' + (puedeCancelar ? '<th></th>' : '') + '</tr></thead><tbody>' +
            D.abonos.map(function (a) {
                return '<tr' + (a.cancelado ? ' class="cancelado"' : '') + '><td>' + u.fecha(a.fecha) + '</td><td>' + u.esc(a.forma_nombre) + '</td>' +
                    '<td class="motivo">' + (a.cancelado ? u.chip('gris', 'Cancelado') + ' ' + u.esc(a.cancelado.motivo) + ' <span class="ic-sub">' + u.esc(a.cancelado.por || '') + '</span>' : u.esc(a.nota || '')) + '</td>' +
                    '<td>' + u.esc(a.registrado.por || '—') + ' <span class="ic-sub">' + u.esc(a.registrado.cuando) + '</span></td><td class="num">' + u.dinero(a.monto) + '</td>' +
                    (puedeCancelar ? '<td>' + (a.cancelado ? '' : '<button type="button" class="ic-btn peligro mini" data-cancelar-abono="' + a.id + '"><i class="fas fa-ban"></i> Cancelar</button>') + '</td>' : '') + '</tr>';
            }).join('') + '<tr class="total"><td colspan="4">Abonado</td><td class="num">' + u.dinero(c.abonado) + '</td>' + (puedeCancelar ? '<td></td>' : '') + '</tr></tbody></table>'
            : '<div class="ic-vacio">Sin abonos registrados.</div>');

        cuerpo.innerHTML = html;
    }

    // ── Diálogos ──
    function abrir(html, alGuardar) {
        modal.innerHTML = '<div class="ic-dialogo"><div>' + html + '<div class="ic-error" id="ic-err"></div><div class="pie"><button type="button" class="ic-btn sec" data-cerrar-modal>Cerrar</button>' +
            (alGuardar ? '<button type="button" class="ic-btn" id="ic-guardar">Guardar</button>' : '') + '</div></div></div>';
        modal.querySelector('[data-cerrar-modal]').onclick = cerrar;
        if (alGuardar) {
            var g = document.getElementById('ic-guardar');
            g.onclick = function () {
                g.disabled = true;
                alGuardar().then(function () { cerrar(); cargar(); })
                    .catch(function (e) { document.getElementById('ic-err').textContent = e.message; g.disabled = false; });
            };
        }
    }
    function cerrar() { if (mapa) { mapa.remove(); mapa = null; } modal.innerHTML = ''; }
    function val(id) { var e = document.getElementById(id); return e ? e.value.trim() : ''; }

    function dialogoRecepcion() {
        var alms = D.opciones.almacenes;
        abrir('<h5>Registrar recepción</h5><div class="ic-sub">Captura cuántas piezas llegaron en esta entrega. Puede ser más o menos de lo pedido.</div>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px"><div><label>Fecha</label><input type="date" id="ic-r-fecha" value="' + u.hoy() + '"></div>' +
            '<div><label>Almacén</label><select id="ic-r-alm">' + alms.map(function (a) { return '<option value="' + a.id + '">' + u.esc(a.nombre) + '</option>'; }).join('') + '</select></div>' +
            '<div><label>Zona (opcional)</label><select id="ic-r-zona"></select></div></div>' +
            '<table style="margin-top:10px"><thead><tr><th>Artículo</th><th class="num">Pendiente</th><th class="num">Llegaron</th><th class="num">Precio unit.</th></tr></thead><tbody>' +
            D.material.map(function (m) {
                return '<tr><td>' + u.esc(m.articulo) + '</td><td class="num">' + u.num(m.pendiente) + '</td><td class="num"><input type="number" min="0" step="0.01" data-cant="' + m.id + '" value="0"></td>' +
                    '<td class="num"><input type="number" min="0" step="0.01" data-precio="' + m.id + '" value="' + m.precio + '"></td></tr>';
            }).join('') + '</tbody></table><label>Nota (opcional)</label><input type="text" id="ic-r-nota" maxlength="250">',
            function () {
                var renglones = D.material.map(function (m) {
                    return {renglon_id: m.id, cantidad: modal.querySelector('[data-cant="' + m.id + '"]').value || 0, precio_unitario: modal.querySelector('[data-precio="' + m.id + '"]').value};
                }).filter(function (r) { return Number(r.cantidad) !== 0; });
                if (!renglones.length) { return Promise.reject(new Error('Captura al menos una cantidad recibida.')); }
                return u.enviar(base + '/recepcion', {fecha: val('ic-r-fecha'), almacen_id: val('ic-r-alm'), zona_id: val('ic-r-zona') || null, nota: val('ic-r-nota'), renglones: renglones});
            });
        var selA = document.getElementById('ic-r-alm'), selZ = document.getElementById('ic-r-zona');
        function zonas() {
            var a = alms.find(function (x) { return String(x.id) === selA.value; });
            selZ.innerHTML = '<option value="">Sin zona</option>' + ((a && a.zonas) || []).map(function (z) { return '<option value="' + z.id + '">' + u.esc(z.nombre) + '</option>'; }).join('');
        }
        selA.onchange = zonas; zonas();
        if (!alms.length) { document.getElementById('ic-err').textContent = 'No tienes almacenes disponibles para recibir.'; }
    }
    function dialogoAbono() {
        var formas = D.opciones.formas;
        abrir('<h5>Registrar abono</h5><div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px">' +
            '<div><label>Fecha</label><input type="date" id="ic-a-fecha" value="' + u.hoy() + '"></div>' +
            '<div><label>Forma</label><select id="ic-a-forma">' + Object.keys(formas).map(function (k) { return '<option value="' + k + '">' + u.esc(formas[k]) + '</option>'; }).join('') + '</select></div>' +
            '<div><label>Monto</label><input type="number" min="0.01" step="0.01" id="ic-a-monto"></div></div>' +
            '<label>Nota (opcional)</label><input type="text" id="ic-a-nota" maxlength="250">' +
            '<div class="ic-sub" style="margin-top:8px">Es un registro de control con el proveedor: no mueve caja ni crea gastos.</div>',
            function () { return u.enviar(base + '/abono', {fecha: val('ic-a-fecha'), forma: val('ic-a-forma'), monto: val('ic-a-monto'), nota: val('ic-a-nota')}); });
    }
    function dialogoMotivo(titulo, aviso, url) {
        abrir('<h5>' + u.esc(titulo) + '</h5><div class="ic-sub">' + u.esc(aviso) + '</div><label>Motivo</label><textarea id="ic-motivo" rows="2" maxlength="250"></textarea>',
            function () { return u.enviar(url, {motivo: val('ic-motivo')}); });
    }
    function dialogoMapa() {
        var ub = D && D.compra.proveedor_ubicacion;
        if (!ub) {
            abrir('<h5>Ubicación del proveedor</h5><div class="ic-vacio">Sin ubicación.</div>' +
                (puedeUbicar ? '<a class="ic-btn sec" href="/inventory/proveedores/ficha/' + D.compra.proveedor_id + '"><i class="fas fa-map-marker-alt"></i> Capturarla en la ficha del proveedor</a>'
                    : '<div class="ic-sub">Para capturarla se necesita la ficha del proveedor con el seguimiento de compras encendido.</div>'));
            return;
        }
        abrir('<h5>' + u.esc(D.compra.proveedor) + '</h5><div id="ic-mapa" class="ic-mapa"></div>');
        if (typeof L === 'undefined') { document.getElementById('ic-err').textContent = 'No se pudo cargar el mapa.'; return; }
        mapa = L.map('ic-mapa').setView([ub.lat, ub.lng], 16);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(mapa);
        L.marker([ub.lat, ub.lng]).addTo(mapa);
        setTimeout(function () { if (mapa) { mapa.invalidateSize(); } }, 50);
    }

    document.getElementById('ic-ver-mapa').addEventListener('click', function () { if (D) { dialogoMapa(); } });
    cuerpo.addEventListener('click', function (e) {
        var t = e.target.closest('button');
        if (!t || !D) { return; }
        if (t.id === 'ic-recibir') { dialogoRecepcion(); }
        else if (t.id === 'ic-abonar') { dialogoAbono(); }
        else if (t.dataset.cerrar) { dialogoMotivo('Cerrar pendiente', 'Ya no se espera el resto de este renglón; deja de contar como material por recibir.', base + '/renglon/' + t.dataset.cerrar + '/cerrar-pendiente'); }
        else if (t.dataset.cancelarRecepcion) { dialogoMotivo('Cancelar recepción', 'Se registra una salida inversa y el material se descuenta del almacén. La recepción queda en la bitácora.', base + '/recepcion/' + t.dataset.cancelarRecepcion + '/cancelar'); }
        else if (t.dataset.cancelarAbono) { dialogoMotivo('Cancelar abono', 'El abono no se borra: queda cancelado con su motivo en la bitácora.', base + '/abono/' + t.dataset.cancelarAbono + '/cancelar'); }
    });
    cargar();
});
</script>
@endpush
