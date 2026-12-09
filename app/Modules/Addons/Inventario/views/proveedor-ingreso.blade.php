@extends('core-layout::master')

@section('title', 'Registrar ingreso')

@section('content')
{{-- #2539 (E5 de #2516, pantalla 4): ingreso de proveedor con almacén, fecha, nota y renglones con zona.
     Crea entradas por el flujo de movimientos que ya existe. No registra pagos ni toca montos. --}}
<div class="container-fluid p-3" id="inv-ing">
    <h4>Registrar ingreso</h4>
    <div class="ii-msg" id="ii-msg"></div>

    <div class="ii-caja">
        <div class="ii-grid">
            <div><label for="ii-almacen">Almacén</label><select id="ii-almacen"><option value="">Elige un almacén</option></select></div>
            <div><label for="ii-proveedor">Proveedor</label><select id="ii-proveedor"><option value="">Elige un proveedor</option></select></div>
            <div><label for="ii-fecha">Fecha</label><input type="date" id="ii-fecha" value="{{ now()->toDateString() }}"></div>
        </div>
        {{-- #2619: «Factura o nota» con folio y archivo, igual que la ficha de artículo (#2605). --}}
        <div class="ii-adjunto" id="ii-adjunto">
            <label for="ii-nota">Factura o nota <span class="ii-opcional">(opcional)</span></label>
            <div class="ii-adjunto-fila">
                <input type="text" id="ii-nota" maxlength="150" placeholder="Folio o número de factura"
                    value="{{ $precarga && $precarga['folio'] ? 'Compra ' . $precarga['folio'] : '' }}">
                <button class="ii-btn sec ii-adjunto-btn" id="ii-adjuntar" type="button"><i class="fas fa-paperclip" aria-hidden="true"></i> <span>Adjuntar archivo</span></button>
                <input type="file" id="ii-archivo" hidden>
            </div>
            <span class="ii-sub">PDF, JPG o PNG, hasta 10 MB. También puedes arrastrar el archivo aquí.</span>
            <div class="ii-adjunto-archivo" id="ii-archivo-fila" hidden>
                <i aria-hidden="true"></i>
                <a href="#" target="_blank" rel="noopener" data-spa-skip class="ii-adjunto-nombre" id="ii-archivo-abrir" title="Abrir"></a>
                <span class="ii-adjunto-kb" id="ii-archivo-kb"></span>
                <button type="button" class="ii-adjunto-cambiar" id="ii-archivo-cambiar">Cambiar</button>
                <button type="button" class="ii-adjunto-x" id="ii-archivo-quitar" aria-label="Quitar archivo" title="Quitar archivo">✕</button>
            </div>
            <span class="ii-adjunto-error" id="ii-archivo-error" hidden></span>
        </div>
    </div>

    <div class="ii-caja">
        <table>
            <thead><tr><th style="width:45%">Artículo</th><th>Zona</th><th style="width:130px">Cantidad</th><th style="width:70px"></th></tr></thead>
            <tbody id="ii-renglones"></tbody>
        </table>
        <div style="margin-top:10px"><button class="ii-btn sec" id="ii-agregar" type="button">Agregar artículo</button></div>
    </div>

    <div class="ii-pie">
        <a class="ii-btn sec" id="ii-volver" href="{{ $proveedorId ? url('/inventory/proveedores/ficha/' . $proveedorId . '?tab=por_recoger') : url('/inventory/supplier') }}">Cancelar</a>
        <button class="ii-btn" id="ii-guardar" type="button">Registrar ingreso</button>
    </div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<style>
    #inv-ing { --azul: #1E88E5; --rojo: #E53935; --verde: #43A047; --gris: #607D8B; --borde: #E3E8EE; max-width: 1000px; }
    #inv-ing h4 { margin: 0 0 14px; font-weight: 600; }
    #inv-ing .ii-caja { background: #fff; border: 1px solid var(--borde); border-radius: 8px; padding: 14px 16px; margin-bottom: 14px; }
    #inv-ing .ii-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; }
    #inv-ing label { display: block; color: var(--gris); font-size: 13px; margin-bottom: 4px; }
    #inv-ing input, #inv-ing select { width: 100%; border: 1px solid var(--borde); border-radius: 6px; padding: 6px 10px; background: #fff; font-size: 14px; }
    #inv-ing .ii-btn { background: var(--azul); color: #fff; border: 0; border-radius: 6px; padding: 7px 14px; cursor: pointer; font-size: 13px; text-decoration: none; }
    #inv-ing .ii-btn.sec { background: #fff; color: var(--azul); border: 1px solid var(--azul); }
    #inv-ing .ii-btn[disabled] { opacity: .45; cursor: not-allowed; }
    #inv-ing .ii-quitar { background: none; border: 0; color: var(--rojo); cursor: pointer; font-size: 13px; }
    #inv-ing table { width: 100%; border-collapse: collapse; }
    #inv-ing th, #inv-ing td { padding: 6px 8px; border-bottom: 1px solid var(--borde); font-size: 13px; vertical-align: top; }
    #inv-ing th { color: var(--gris); font-weight: 500; text-align: left; }
    #inv-ing .ii-sub { color: var(--gris); font-size: 12px; }
    #inv-ing .ii-msg { border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 13px; display: none; }
    #inv-ing .ii-msg.error { background: #FDECEA; color: var(--rojo); display: block; }
    #inv-ing .ii-msg.ok { background: #E8F5E9; color: var(--verde); display: block; }
    #inv-ing .ii-pie { display: flex; gap: 8px; justify-content: flex-end; }
    #inv-ing .ii-art { position: relative; }
    #inv-ing .ii-sug { position: absolute; z-index: 20; left: 0; right: 0; background: #fff; border: 1px solid var(--borde); border-radius: 6px; max-height: 220px; overflow: auto; }
    #inv-ing .ii-sug div { padding: 6px 10px; cursor: pointer; font-size: 13px; }
    #inv-ing .ii-sug div:hover { background: #E3F2FD; }
    /* #2602: tema oscuro (misma paleta que #2576/#2583). */
    [data-layout-mode=dark] #inv-ing { --borde: #3a3d50; --gris: #8c95a3; color: #ced4da; }
    [data-layout-mode=dark] #inv-ing .ii-caja, [data-layout-mode=dark] #inv-ing .ii-sug { background: #2a2d3e; }
    [data-layout-mode=dark] #inv-ing h4 { color: #e9ecef; }
    [data-layout-mode=dark] #inv-ing input, [data-layout-mode=dark] #inv-ing select { background: #232637; color: #ced4da; }
    [data-layout-mode=dark] #inv-ing th, [data-layout-mode=dark] #inv-ing td { color: #ced4da; }
    [data-layout-mode=dark] #inv-ing th { color: #adb5bd; }
    [data-layout-mode=dark] #inv-ing .ii-btn.sec { background: transparent; color: #90caf9; border-color: #1e88e5; }
    [data-layout-mode=dark] #inv-ing .ii-quitar { color: #ef9a9a; }
    [data-layout-mode=dark] #inv-ing .ii-msg.error { background: rgba(229, 57, 53, .18); color: #ef9a9a; }
    [data-layout-mode=dark] #inv-ing .ii-msg.ok { background: rgba(67, 160, 71, .18); color: #a5d6a7; }
    [data-layout-mode=dark] #inv-ing .ii-sug div:hover { background: #1f3550; }
    /* #2619 — «Factura o nota» con archivo (mismos colores que la ficha de artículo, #2605). */
    #inv-ing .ii-adjunto { display: flex; flex-direction: column; gap: 4px; margin-top: 12px; border-radius: 6px; }
    #inv-ing .ii-adjunto.ii-arrastrando { outline: 2px dashed var(--azul); outline-offset: 4px; }
    #inv-ing .ii-opcional { color: #9aa5b1; }
    #inv-ing .ii-adjunto-fila { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    #inv-ing .ii-adjunto-fila input { flex: 1 1 220px; width: auto; }
    #inv-ing .ii-adjunto-btn { white-space: nowrap; }
    #inv-ing .ii-adjunto-archivo { display: flex; align-items: center; gap: 8px; background: rgba(30, 136, 229, .12); border-radius: 6px; padding: 5px 8px; font-size: 13px; min-width: 0; }
    #inv-ing .ii-adjunto-archivo[hidden] { display: none; }
    #inv-ing .ii-adjunto-archivo > i { color: var(--azul); font-size: 16px; }
    #inv-ing .ii-adjunto-nombre { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--azul); }
    #inv-ing .ii-adjunto-kb { color: #7b8794; white-space: nowrap; }
    #inv-ing .ii-adjunto-cambiar { background: none; border: 0; color: var(--azul); cursor: pointer; font-size: 13px; padding: 0 4px; }
    #inv-ing .ii-adjunto-x { background: none; border: 0; color: var(--rojo); cursor: pointer; font-size: 14px; padding: 0 4px; }
    #inv-ing .ii-adjunto-error { color: var(--rojo); font-size: 12px; }
    [data-layout-mode=dark] #inv-ing .ii-opcional, [data-layout-mode=dark] #inv-ing .ii-adjunto-kb { color: #8c95a3; }
    /* #2630: en oscuro app.css pinta de blanco todo <span> con !important; ayuda, «(opcional)» y error del archivo conservan su color. */
    [data-layout-mode=dark] #inv-ing .ii-sub, [data-layout-mode=dark] #inv-ing .ii-opcional { color: #8c95a3 !important; }
    [data-layout-mode=dark] #inv-ing #ii-archivo-error { color: #ef9a9a !important; }
    [data-layout-mode=dark] #inv-ing .ii-adjunto-archivo { background: rgba(30, 136, 229, .18); }
    [data-layout-mode=dark] #inv-ing .ii-adjunto-nombre, [data-layout-mode=dark] #inv-ing .ii-adjunto-archivo > i, [data-layout-mode=dark] #inv-ing .ii-adjunto-cambiar { color: #64b5f6; }
    [data-layout-mode=dark] #inv-ing .ii-adjunto-x, [data-layout-mode=dark] #inv-ing .ii-adjunto-error { color: #ef9a9a; }
</style>
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var precarga = @json($precarga);
    var proveedorInicial = @json($proveedorId);
    var almacenes = [];
    var cuerpo = document.getElementById('ii-renglones');
    var selAlmacen = document.getElementById('ii-almacen');
    var selProveedor = document.getElementById('ii-proveedor');
    var msg = document.getElementById('ii-msg');
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[x]; }); }
    function aviso(t, tipo) { msg.className = 'ii-msg ' + tipo; msg.textContent = t; }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }

    // #2619: «Factura o nota» con archivo. Las reglas (tipo, 10 MB, texto de error, icono) son las de #2605 (helper/adjuntoIngreso.js,
    // expuesto por app.js); el servidor vuelve a revisar el tipo REAL.
    var A = window.InvAdjuntoIngreso;
    var archivo = null, urlArchivo = null;
    var cajaAdj = document.getElementById('ii-adjunto');
    var inputArchivo = document.getElementById('ii-archivo');
    var filaArchivo = document.getElementById('ii-archivo-fila');
    var errArchivo = document.getElementById('ii-archivo-error');
    inputArchivo.accept = A ? A.ADJUNTO_ACCEPT : '.pdf,.jpg,.jpeg,.png';
    function errorArchivo(t) { errArchivo.textContent = t || ''; errArchivo.hidden = !t; }
    function pintarArchivo() {
        if (urlArchivo) { URL.revokeObjectURL(urlArchivo); urlArchivo = null; }
        filaArchivo.hidden = !archivo;
        document.querySelector('#ii-adjuntar span').textContent = archivo ? 'Cambiar archivo' : 'Adjuntar archivo';
        if (!archivo) { return; }
        urlArchivo = URL.createObjectURL(archivo);
        filaArchivo.querySelector('i').className = A ? A.iconoAdjunto(archivo.type, archivo.name) : 'far fa-file';
        var abrir = document.getElementById('ii-archivo-abrir');
        abrir.textContent = archivo.name; abrir.title = 'Abrir ' + archivo.name; abrir.href = urlArchivo;
        document.getElementById('ii-archivo-kb').textContent = A ? A.tamanoKb(archivo.size) : '';
    }
    function ponerArchivo(f) {
        cajaAdj.classList.remove('ii-arrastrando');
        if (!f) { return; }
        var e = A ? A.errorAdjunto(f) : '';
        errorArchivo(e);
        if (!e) { archivo = f; pintarArchivo(); }
    }
    function elegirArchivo() { inputArchivo.click(); }
    document.getElementById('ii-adjuntar').addEventListener('click', elegirArchivo);
    document.getElementById('ii-archivo-cambiar').addEventListener('click', elegirArchivo);
    document.getElementById('ii-archivo-quitar').addEventListener('click', function () { archivo = null; errorArchivo(''); pintarArchivo(); });
    inputArchivo.addEventListener('change', function () { ponerArchivo(inputArchivo.files[0]); inputArchivo.value = ''; });
    cajaAdj.addEventListener('dragover', function (e) { e.preventDefault(); cajaAdj.classList.add('ii-arrastrando'); });
    cajaAdj.addEventListener('dragleave', function (e) { e.preventDefault(); cajaAdj.classList.remove('ii-arrastrando'); });
    cajaAdj.addEventListener('drop', function (e) { e.preventDefault(); ponerArchivo(e.dataTransfer && e.dataTransfer.files ? e.dataTransfer.files[0] : null); });

    function zonasHtml() {
        var a = almacenes.find(function (x) { return String(x.id) === selAlmacen.value; });
        return '<option value="">Sin zona</option>' + (a ? a.zonas.map(function (z) { return '<option value="' + z.id + '">' + esc(z.nombre) + '</option>'; }).join('') : '');
    }

    function agregar(r) {
        r = r || {};
        var tr = document.createElement('tr');
        tr.dataset.articulo = r.articulo_id || '';
        tr.dataset.renglon = r.compra_renglon_id || '';
        tr.innerHTML = '<td><div class="ii-art"><input type="text" class="ii-buscar" placeholder="Buscar artículo" value="' + esc(r.articulo || '') + '"' + (r.compra_renglon_id ? ' readonly' : '') + '><div class="ii-sug" hidden></div></div>' +
            (r.compra_renglon_id ? '<div class="ii-sub">De la compra: falta ' + r.max + '</div>' : '') + '</td>' +
            '<td><select class="ii-zona">' + zonasHtml() + '</select></td>' +
            '<td><input type="number" class="ii-cant" min="0.01" step="any" value="' + (r.cantidad || '') + '"' + (r.max ? ' max="' + r.max + '"' : '') + '></td>' +
            '<td><button type="button" class="ii-quitar">Quitar</button></td>';
        cuerpo.appendChild(tr);
    }

    var tBusca;
    cuerpo.addEventListener('input', function (e) {
        if (!e.target.classList.contains('ii-buscar')) { return; }
        var tr = e.target.closest('tr'), sug = tr.querySelector('.ii-sug');
        tr.dataset.articulo = '';
        clearTimeout(tBusca);
        tBusca = setTimeout(function () {
            fetch('/inventory/proveedores/ingreso/articulos?q=' + encodeURIComponent(e.target.value), {headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (lista) {
                    sug.innerHTML = lista.length ? lista.map(function (i) { return '<div data-id="' + i.id + '" data-nombre="' + esc(i.nombre) + '">' + esc(i.nombre) + (i.unidad ? ' <span class="ii-sub">(' + esc(i.unidad) + ')</span>' : '') + '</div>'; }).join('') : '<div>Sin resultados</div>';
                    sug.hidden = false;
                });
        }, 250);
    });
    cuerpo.addEventListener('click', function (e) {
        var op = e.target.closest('.ii-sug div[data-id]');
        if (op) {
            var tr = op.closest('tr');
            tr.dataset.articulo = op.dataset.id;
            tr.querySelector('.ii-buscar').value = op.dataset.nombre;
            op.parentNode.hidden = true;
        }
        if (e.target.classList.contains('ii-quitar')) { e.target.closest('tr').remove(); }
    });
    selAlmacen.addEventListener('change', function () {
        cuerpo.querySelectorAll('.ii-zona').forEach(function (s) { s.innerHTML = zonasHtml(); });
    });
    document.getElementById('ii-agregar').addEventListener('click', function () { agregar(); });

    document.getElementById('ii-guardar').addEventListener('click', function () {
        var boton = this;
        var renglones = Array.prototype.map.call(cuerpo.querySelectorAll('tr'), function (tr) {
            return {
                articulo_id: tr.dataset.articulo ? Number(tr.dataset.articulo) : null,
                zona_id: tr.querySelector('.ii-zona').value ? Number(tr.querySelector('.ii-zona').value) : null,
                cantidad: Number(tr.querySelector('.ii-cant').value || 0),
                compra_renglon_id: tr.dataset.renglon ? Number(tr.dataset.renglon) : null
            };
        });
        if (!selAlmacen.value || !selProveedor.value) { aviso('Elige el almacén y el proveedor.', 'error'); return; }
        if (!renglones.length || renglones.some(function (r) { return !r.articulo_id || !(r.cantidad > 0); })) { aviso('Cada renglón necesita un artículo de la lista y una cantidad mayor a cero.', 'error'); return; }
        boton.disabled = true;
        errorArchivo('');
        var datos = {almacen_id: Number(selAlmacen.value), proveedor_id: Number(selProveedor.value),
            fecha: document.getElementById('ii-fecha').value, nota: document.getElementById('ii-nota').value, renglones: renglones};
        var headers = {'Accept': 'application/json', 'X-CSRF-TOKEN': csrf()};
        var cuerpoPost;
        if (archivo) {
            // #2619: con archivo va como multipart; los renglones viajan como JSON (igual que #2605).
            cuerpoPost = new FormData();
            Object.keys(datos).forEach(function (k) { cuerpoPost.append(k, k === 'renglones' ? JSON.stringify(datos[k]) : datos[k]); });
            cuerpoPost.append('archivo', archivo);
        } else {
            headers['Content-Type'] = 'application/json';
            cuerpoPost = JSON.stringify(datos);
        }
        fetch('/inventory/proveedores/ingreso', {method: 'POST', headers: headers, body: cuerpoPost})
            .then(function (r) {
                if (r.status === 413) { return {ok: false, d: {errors: {archivo: ['El archivo pasa de 10 MB.']}}}; }
                return r.json().then(function (d) { return {ok: r.ok, d: d}; });
            })
            .then(function (x) {
                if (!x.ok && x.d.errors && x.d.errors.archivo) {
                    errorArchivo(x.d.errors.archivo[0]); boton.disabled = false; return;
                }
                if (!x.ok) {
                    var errores = x.d.errors ? Object.values(x.d.errors).map(function (v) { return v[0]; }).join(' ') : (x.d.message || 'No se pudo registrar.');
                    aviso(errores, 'error'); boton.disabled = false; return;
                }
                aviso(x.d.message, 'ok');
                cuerpo.innerHTML = '';
                setTimeout(function () { window.location.href = document.getElementById('ii-volver').getAttribute('href'); }, 1200);
            })
            .catch(function () { aviso('No se pudo registrar el ingreso.', 'error'); boton.disabled = false; });
    });

    fetch('/inventory/proveedores/ingreso/opciones', {headers: {'Accept': 'application/json'}})
        .then(function (r) { return r.json(); })
        .then(function (d) {
            almacenes = d.almacenes;
            almacenes.forEach(function (a) { var o = document.createElement('option'); o.value = a.id; o.textContent = a.nombre; selAlmacen.appendChild(o); });
            d.proveedores.forEach(function (p) { var o = document.createElement('option'); o.value = p.id; o.textContent = p.nombre; selProveedor.appendChild(o); });
            if (proveedorInicial) { selProveedor.value = String(proveedorInicial); }
            if (precarga && precarga.renglon) {
                selProveedor.disabled = true;
                agregar({articulo_id: precarga.renglon.articulo_id, articulo: precarga.renglon.articulo, cantidad: precarga.renglon.por_ingresar,
                    max: precarga.renglon.por_ingresar, compra_renglon_id: precarga.renglon.id});
            } else {
                agregar();
            }
        })
        .catch(function () { aviso('No se pudieron cargar los almacenes.', 'error'); });
});
</script>
@endpush
