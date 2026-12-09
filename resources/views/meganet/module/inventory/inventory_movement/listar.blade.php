@extends('core-layout::master')

@section('content')
    <Breadcrumb :list=[{title:"Pagina"},{title:"Inventario"},{title:"Listado",active:"active"}]></Breadcrumb>
    <div id="inv-movimientos">
        <inventory-movement-listar module_id={{ $module_id }}></inventory-movement-listar>

        {{-- #2615 (b): Ver — detalle del movimiento y el documento de donde viene. --}}
        <div class="modal fade" id="im-detalle" tabindex="-1">
            <div class="modal-dialog modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header"><h6 class="modal-title" id="im-detalle-titulo">Movimiento</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                    <div class="modal-body" id="im-detalle-cuerpo"></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-warning" id="im-detalle-corregir" style="display:none"><i class="fas fa-undo"></i> Corregir</button>
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- #2615 (c): Corregir — crea un movimiento contrario; no edita ni borra el original. --}}
        <div class="modal fade" id="im-corregir" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header"><h6 class="modal-title" id="im-corregir-titulo">Corregir movimiento</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                    <div class="modal-body">
                        <p class="small text-muted mb-2">Se crea un movimiento de corrección en sentido contrario, con la misma cantidad. El original no se edita ni se borra y ya no se podrá corregir otra vez.</p>
                        <div id="im-corregir-resumen" class="mb-2"></div>
                        <label for="im-corregir-motivo" class="form-label">Motivo <span class="text-danger">*</span></label>
                        <textarea id="im-corregir-motivo" class="form-control" rows="3" maxlength="255"></textarea>
                        <div id="im-corregir-error" class="text-danger small mt-2"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-warning" id="im-corregir-enviar">Corregir</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @if (session()->has('message'))
        <Message message="{{ session()->get('message') }}" module="InventoryMovement"></Message>
    @endif
@endsection

@push('scripts-spa')
<style>
    /* #2615: etiquetas con las mismas clases y colores que el tablero (#2603); claro y oscuro con la paleta de #2583. */
    #inv-movimientos .it-chip { display: inline-block; border-radius: 12px; padding: 2px 10px; font-size: 12px; font-weight: 500; white-space: nowrap; }
    #inv-movimientos .it-chip.rojo { background: rgba(226, 75, 74, .16); color: #B3261E; }
    #inv-movimientos .it-chip.verde { background: rgba(29, 158, 117, .16); color: #0F6B4F; }
    #inv-movimientos .it-chip.azul { background: rgba(30, 136, 229, .16); color: #1259A8; }
    #inv-movimientos .it-chip.ambar { background: rgba(239, 159, 39, .16); color: #8A5300; }
    #inv-movimientos .it-chip.gris { background: #ECEFF1; color: #6c757d; }
    #inv-movimientos tr:has(.im-atenuar) { opacity: .72; }
    #inv-movimientos .im-parte { line-height: 1.25; min-width: 110px; }
    #inv-movimientos .im-parte small { font-size: 11px; }
    #inv-movimientos .im-doc { color: #1E88E5; }
    #inv-movimientos .im-acc { white-space: nowrap; }
    #inv-movimientos .im-acc button { border: 0; background: transparent; padding: 2px 6px; color: #1E88E5; }
    #inv-movimientos .im-acc button.im-corregir { color: #EF9F27; }
    #inv-movimientos .dataTables_wrapper, #inv-movimientos .table-responsive { overflow-x: auto; }
    /* #2630: !important para ganarle a la regla global de app.css que pinta de blanco todo <span> en oscuro (con ID ya gana en especificidad). */
    [data-layout-mode=dark] #inv-movimientos .it-chip.rojo { color: #EF9A9A !important; }
    [data-layout-mode=dark] #inv-movimientos .it-chip.verde { color: #7FD8B8 !important; }
    [data-layout-mode=dark] #inv-movimientos .it-chip.azul { color: #90CAF9 !important; }
    [data-layout-mode=dark] #inv-movimientos .it-chip.ambar { color: #F7C77F !important; }
    [data-layout-mode=dark] #inv-movimientos .it-chip.gris { background: rgba(144, 164, 174, .18); color: #b0bec5 !important; }
    [data-layout-mode=dark] #inv-movimientos .im-parte small { color: #8c95a3 !important; }
    [data-layout-mode=dark] #inv-movimientos .im-doc, [data-layout-mode=dark] #inv-movimientos .im-acc button { color: #64B5F6; }
    [data-layout-mode=dark] #inv-movimientos .im-acc button.im-corregir { color: #F5B55A; }
    [data-layout-mode=dark] #im-detalle .modal-content, [data-layout-mode=dark] #im-corregir .modal-content { background: #2a2d3e; color: #ced4da; }
    #im-detalle dl { display: grid; grid-template-columns: 130px 1fr; gap: 6px 12px; margin: 0; }
    #im-detalle dt { font-weight: 500; color: #6c757d; }
    #im-detalle dd { margin: 0; word-break: break-word; }
    [data-layout-mode=dark] #im-detalle dt { color: #8c95a3; }
    #im-detalle .it-chip, #im-corregir .it-chip { display: inline-block; border-radius: 12px; padding: 2px 10px; font-size: 12px; font-weight: 500; }
    #im-detalle .it-chip.verde { background: rgba(29, 158, 117, .16); color: #0F6B4F; }
    #im-detalle .it-chip.azul { background: rgba(30, 136, 229, .16); color: #1259A8; }
    #im-detalle .it-chip.ambar { background: rgba(239, 159, 39, .16); color: #8A5300; }
    #im-detalle .it-chip.rojo { background: rgba(226, 75, 74, .16); color: #B3261E; }
    #im-detalle .it-chip.gris { background: #ECEFF1; color: #6c757d; }
    [data-layout-mode=dark] #im-detalle .it-chip.verde { color: #7FD8B8 !important; }
    [data-layout-mode=dark] #im-detalle .it-chip.azul { color: #90CAF9 !important; }
    [data-layout-mode=dark] #im-detalle .it-chip.ambar { color: #F7C77F !important; }
    [data-layout-mode=dark] #im-detalle .it-chip.rojo { color: #EF9A9A !important; }
    [data-layout-mode=dark] #im-detalle .it-chip.gris { background: rgba(144, 164, 174, .18); color: #b0bec5 !important; }
    [data-layout-mode=dark] #im-detalle a { color: #64B5F6; }
</style>
<script>
(function (iniciar) {
    // Corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var raiz = document.getElementById('inv-movimientos');
    if (!raiz) return;
    var base = '/inventory/inventory_movement', actual = null;
    var H = {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content};
    function $(i) { return document.getElementById(i); }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function modal(id) { return window.bootstrap.Modal.getOrCreateInstance($(id)); }
    function parte(x) { return '<small class="text-muted d-block">' + esc(x.tipo) + '</small>' + esc(x.nombre); }
    function doc(d) { return d.url ? '<a href="' + esc(d.url) + '" data-spa-skip target="_blank" rel="noopener">' + esc(d.texto) + '</a>' : esc(d.texto); }
    function fila(k, v) { return v ? '<dt>' + k + '</dt><dd>' + v + '</dd>' : ''; }
    function cargar(id) {
        return fetch(base + '/ver/' + id, {headers: H, credentials: 'same-origin'}).then(function (r) {
            if (!r.ok) throw new Error('No se pudo cargar el movimiento ' + id + '.');
            return r.json();
        });
    }
    function ver(id) {
        $('im-detalle-titulo').textContent = 'Movimiento ' + id;
        $('im-detalle-cuerpo').innerHTML = '<div class="text-muted">Cargando…</div>';
        $('im-detalle-corregir').style.display = 'none';
        modal('im-detalle').show();
        cargar(id).then(function (d) {
            actual = d;
            $('im-detalle-cuerpo').innerHTML = '<dl>'
                + fila('Movimiento', '<span class="it-chip ' + esc(d.color) + '">' + esc(d.movimiento) + '</span>' + (d.corregido_por ? ' <span class="it-chip gris">Corregido</span>' : ''))
                + fila('Artículo', esc(d.articulo)) + fila('Cantidad', esc(d.cantidad))
                + fila('Origen', parte(d.origen)) + fila('Destino', parte(d.destino))
                + fila('Documento', doc(d.documento)) + fila('Descripción', esc(d.descripcion))
                + fila('Estado', esc(d.estado)) + fila('Fecha', esc(d.fecha)) + fila('Actualizado', esc(d.actualizado))
                + fila('Realizado por', esc(d.realizado_por))
                + fila('Corrige', d.corrige ? 'Movimiento ' + esc(d.corrige) + (d.motivo ? ' · ' + esc(d.motivo) : '') : '')
                + fila('Corregido por', d.corregido_por ? 'Movimiento ' + esc(d.corregido_por) : '')
                + '</dl>';
            $('im-detalle-corregir').style.display = d.puede_corregir ? '' : 'none';
        }).catch(function (e) { $('im-detalle-cuerpo').innerHTML = '<div class="text-danger">' + esc(e.message) + '</div>'; });
    }
    function abrirCorregir(d) {
        actual = d;
        $('im-corregir-titulo').textContent = 'Corregir el movimiento ' + d.id;
        $('im-corregir-resumen').innerHTML = esc(d.cantidad) + ' de ' + esc(d.articulo) + ' vuelve de <b>' + esc(d.destino.nombre || d.destino.tipo) + '</b> a <b>' + esc(d.origen.nombre || d.origen.tipo) + '</b>.';
        $('im-corregir-motivo').value = '';
        $('im-corregir-error').textContent = '';
        modal('im-corregir').show();
    }
    raiz.addEventListener('click', function (ev) {
        var b = ev.target.closest('.im-ver, .im-corregir');
        if (!b || !raiz.contains(b) || b.closest('.modal')) return;
        var id = b.getAttribute('data-im-id');
        if (b.classList.contains('im-ver')) return ver(id);
        cargar(id).then(abrirCorregir).catch(function (e) { alert(e.message); });
    });
    $('im-detalle-corregir').onclick = function () { if (actual) { modal('im-detalle').hide(); abrirCorregir(actual); } };
    $('im-corregir-enviar').onclick = function () {
        var motivo = $('im-corregir-motivo').value.trim();
        if (!motivo) { $('im-corregir-error').textContent = 'El motivo es obligatorio.'; return; }
        var btn = this; btn.disabled = true;
        fetch(base + '/corregir/' + actual.id, {method: 'POST', headers: H, credentials: 'same-origin', body: JSON.stringify({motivo: motivo})})
            .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'No se pudo corregir.'); return j; }); })
            .then(function (j) {
                modal('im-corregir').hide();
                var refrescar = raiz.querySelector('.btn-outline-primary');
                if (refrescar) refrescar.click();
                if (window.toastr) window.toastr.success(j.message);
            })
            .catch(function (e) { $('im-corregir-error').textContent = e.message; })
            .finally(function () { btn.disabled = false; });
    };
});
</script>
@endpush
