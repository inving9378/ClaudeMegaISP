@extends('core-layout::master')

@section('title', 'Reporte semanal de almacén')

@section('content')
<div class="container-fluid p-3" id="rs">
    <h4>Reporte semanal de almacén</h4>
    <p class="text-muted">Vista previa de lo entregado y devuelto por los operadores de cada almacén donde eres responsable. En desarrollo no se envía nada.</p>
    <form id="rs-ajustes" class="d-flex flex-wrap gap-2 mb-3 align-items-end">
        <label><input type="checkbox" name="activo" value="1"> Envío semanal activo</label>
        <label>Día <select name="dia" class="form-control">
            <option value="1">Lunes</option><option value="2">Martes</option><option value="3">Miércoles</option><option value="4">Jueves</option>
            <option value="5">Viernes</option><option value="6">Sábado</option><option value="7">Domingo</option></select></label>
        <label>Hora <input type="time" name="hora" class="form-control"></label>
        <button type="submit" class="btn btn-primary" id="rs-guardar">Guardar</button>
        <span id="rs-msg" class="text-muted"></span>
    </form>
    <form id="rs-rango" class="d-flex gap-2 mb-3 align-items-end">
        <label>Desde <input type="date" name="desde" class="form-control"></label>
        <label>Hasta <input type="date" name="hasta" class="form-control"></label>
        <button type="submit" class="btn btn-outline-primary">Ver</button>
    </form>
    <div id="rs-cuerpo">Cargando…</div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var a = document.getElementById('rs-ajustes'), g = document.getElementById('rs-rango'), c = document.getElementById('rs-cuerpo'), m = document.getElementById('rs-msg');
    var csrf = document.querySelector('meta[name="csrf-token"]');
    function esc(s) { return String(s).replace(/[&<>"']/g, function (x) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[x]; }); }
    function cargar() {
        var p = new URLSearchParams(new FormData(g)); Array.from(p.keys()).forEach(function (k) { if (!p.get(k)) p.delete(k); });
        fetch('/inventory/reporte_semanal/datos?' + p, {headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (d) {
            a.activo.checked = d.ajustes.activo; a.dia.value = d.ajustes.dia; a.hora.value = d.ajustes.hora;
            document.getElementById('rs-guardar').style.display = d.puede_editar ? '' : 'none';
            if (!d.reportes.length) { c.innerHTML = '<p>No eres responsable de ningún almacén.</p>'; return; }
            c.innerHTML = d.reportes.map(function (r) {
                var f = r.filas.length ? r.filas.map(function (x) { return '<tr><td>' + esc(x.operador) + '</td><td>' + x.tipo + '</td><td>' + esc(x.tecnico) + '</td><td>' + esc(x.articulo) + '</td><td>' + x.cantidad + '</td><td>' + x.fecha + '</td></tr>'; }).join('') : '<tr><td colspan="6">Sin movimientos de operadores en el periodo.</td></tr>';
                var t = r.totales.map(function (x) { return '<li>' + esc(x.operador) + ': ' + x.movimientos + ' movimientos, entregado ' + x.entregado + ', devuelto ' + x.devuelto + '</li>'; }).join('');
                return '<h5>' + esc(r.almacen) + ' <small class="text-muted">' + r.desde + ' a ' + r.hasta + '</small></h5><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th>Operador</th><th>Tipo</th><th>Técnico</th><th>Artículo</th><th>Cantidad</th><th>Fecha</th></tr></thead><tbody>' + f + '</tbody></table></div><p><b>Total por operador</b></p><ul>' + t + '</ul>';
            }).join('');
        });
    }
    g.addEventListener('submit', function (e) { e.preventDefault(); cargar(); });
    a.addEventListener('submit', function (e) {
        e.preventDefault();
        fetch('/inventory/reporte_semanal/ajustes', {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf ? csrf.content : ''},
            body: JSON.stringify({activo: a.activo.checked, dia: +a.dia.value, hora: a.hora.value})}).then(function (r) { m.textContent = r.ok ? 'Guardado.' : 'No se pudo guardar.'; });
    });
    cargar();
});
</script>
@endpush
