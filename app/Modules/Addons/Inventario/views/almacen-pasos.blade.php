@extends('core-layout::master')

@section('title', $almacenId ? 'Editar almacén' : 'Nuevo almacén')

@section('content')
{{-- #2536 (E2 de #2516): alta y edición de un almacén en tres pasos. Diseño plano, azul, sin morado (mismo estilo que el tablero #2517). --}}
<div class="container-fluid p-3" id="inv-pasos">
    <h4>{{ $almacenId ? 'Editar almacén' : 'Nuevo almacén' }}</h4>

    <div class="ip-pasos">
        <div class="ip-paso activo" data-paso="1"><b>1. Identificación</b>Nombre, código y dirección</div>
        <div class="ip-paso" data-paso="2"><b>2. Responsable y acceso</b>Quién lo maneja</div>
        <div class="ip-paso" data-paso="3"><b>3. Zonas</b>Cómo se acomoda</div>
    </div>

    <div class="ip-error" id="ip-error" hidden></div>

    <div class="ip-caja" data-seccion="1">
        <div class="ip-rejilla">
            <label class="ip-campo">Nombre<input id="ip-name" maxlength="255" placeholder="Ej. Almacén central"></label>
            <label class="ip-campo">Código corto<input id="ip-codigo" maxlength="20" placeholder="Ej. ALM-01"></label>
            <label class="ip-campo">Tipo
                <select id="ip-tipo"><option value="">Sin tipo</option>
                    @foreach($tipos as $clave => $texto)<option value="{{ $clave }}">{{ $texto }}</option>@endforeach
                </select>
            </label>
            <label class="ip-campo">Teléfono<input id="ip-telefono" maxlength="30"></label>
            <label class="ip-campo ancho">Dirección<input id="ip-direccion" maxlength="255"></label>
            <label class="ip-campo ancho">Descripción<textarea id="ip-description" maxlength="1000"></textarea></label>
        </div>
    </div>

    <div class="ip-caja" data-seccion="2" hidden>
        <div class="ip-linea" style="display:block">
            <div class="ip-campo ip-buscar">Responsable
                <input id="ip-resp-buscar" placeholder="Escribe para buscar a una persona" autocomplete="off">
                <div class="ip-sugerencias" id="ip-resp-sug" hidden></div>
            </div>
        </div>
        <table>
            <thead><tr><th>Persona</th><th style="width:180px">Nivel</th><th style="width:60px"></th></tr></thead>
            <tbody id="ip-miembros"></tbody>
        </table>
        <div class="ip-linea" style="margin-top:12px">
            <div class="ip-buscar" style="flex:1">
                <input id="ip-pers-buscar" placeholder="Buscar persona para agregar" autocomplete="off" style="width:100%">
                <div class="ip-sugerencias" id="ip-pers-sug" hidden></div>
            </div>
            <button type="button" class="ip-btn sec" id="ip-agregar">Agregar persona</button>
        </div>
        <div class="ip-nota">Visor solo consulta; operador entrega y recibe; responsable además edita y ajusta. El responsable queda fijo en su fila.</div>
    </div>

    <div class="ip-caja" data-seccion="3" hidden>
        <div class="ip-chips" id="ip-zonas"></div>
        <div class="ip-linea">
            <input id="ip-zona-nombre" maxlength="100" placeholder="Nombre de la zona">
            <button type="button" class="ip-btn sec" id="ip-zona-nueva">Zona nueva</button>
        </div>
        <div class="ip-linea">
            Crear zonas 1 a <input id="ip-zona-n" type="number" min="1" max="50" value="3" style="width:70px">
            <button type="button" class="ip-btn sec" id="ip-zona-serie">Crear zonas 1 a N</button>
        </div>
        <div class="ip-nota">Las zonas que ya existen quedan fijas: pueden tener artículos guardados.</div>
    </div>

    <div class="ip-pie">
        <div>
            <a class="ip-btn sec" href="{{ url('/inventory/tablero') }}" style="text-decoration:none">Cancelar</a>
        </div>
        <div style="display:flex;gap:8px">
            <button type="button" class="ip-btn sec" id="ip-atras" hidden>Atrás</button>
            <button type="button" class="ip-btn" id="ip-siguiente">Siguiente</button>
            <button type="button" class="ip-btn" id="ip-guardar" hidden>{{ $almacenId ? 'Guardar cambios' : 'Crear almacén' }}</button>
        </div>
    </div>
</div>
@endsection

{{-- #2575: estilos y script FUERA de #init-vue (Vue descartaba el <style> y los manejadores al montar); spa-nav los re-ejecuta en cada navegación. --}}
@push('scripts-spa')
<style>
    #inv-pasos { --azul: #1E88E5; --rojo: #E53935; --gris: #607D8B; --borde: #E3E8EE; max-width: 880px; }
    #inv-pasos h4 { margin: 0 0 16px; font-weight: 600; }
    #inv-pasos .ip-pasos { display: flex; gap: 8px; margin-bottom: 18px; }
    #inv-pasos .ip-paso { flex: 1; border: 1px solid var(--borde); border-radius: 8px; padding: 8px 12px; background: #fff; color: var(--gris); font-size: 13px; cursor: pointer; }
    #inv-pasos .ip-paso b { display: block; font-size: 14px; color: #263238; }
    #inv-pasos .ip-paso.activo { border-color: var(--azul); box-shadow: inset 0 -3px 0 var(--azul); }
    #inv-pasos .ip-paso.activo b { color: var(--azul); }
    #inv-pasos .ip-caja { background: #fff; border: 1px solid var(--borde); border-radius: 8px; padding: 16px 18px; margin-bottom: 14px; }
    #inv-pasos .ip-rejilla { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 16px; }
    #inv-pasos .ip-campo { display: flex; flex-direction: column; gap: 4px; font-size: 13px; color: var(--gris); }
    #inv-pasos .ip-campo.ancho { grid-column: 1 / -1; }
    #inv-pasos input, #inv-pasos select, #inv-pasos textarea { border: 1px solid var(--borde); border-radius: 6px; padding: 7px 10px; background: #fff; color: #263238; font-size: 14px; }
    #inv-pasos textarea { min-height: 70px; }
    #inv-pasos .ip-btn { background: var(--azul); color: #fff; border: 0; border-radius: 6px; padding: 7px 16px; cursor: pointer; }
    #inv-pasos .ip-btn.sec { background: #fff; color: var(--azul); border: 1px solid var(--azul); }
    #inv-pasos .ip-btn:disabled { opacity: .5; cursor: default; }
    #inv-pasos .ip-pie { display: flex; justify-content: space-between; gap: 8px; }
    #inv-pasos table { width: 100%; border-collapse: collapse; }
    #inv-pasos th, #inv-pasos td { padding: 7px 8px; border-bottom: 1px solid var(--borde); font-size: 13px; text-align: left; }
    #inv-pasos th { color: var(--gris); font-weight: 500; }
    #inv-pasos .ip-quitar { background: none; border: 0; color: var(--rojo); cursor: pointer; }
    #inv-pasos .ip-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    #inv-pasos .ip-chip { display: inline-flex; align-items: center; gap: 6px; border-radius: 14px; padding: 4px 12px; font-size: 13px; background: #E3F2FD; color: var(--azul); }
    #inv-pasos .ip-chip.fija { background: #ECEFF1; color: #455A64; }
    #inv-pasos .ip-chip button { background: none; border: 0; color: inherit; cursor: pointer; padding: 0; line-height: 1; }
    #inv-pasos .ip-linea { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 8px; font-size: 13px; color: var(--gris); }
    #inv-pasos .ip-nota { color: var(--gris); font-size: 12px; margin-top: 6px; }
    #inv-pasos .ip-error { color: var(--rojo); font-size: 13px; margin-bottom: 10px; }
    #inv-pasos .ip-buscar { position: relative; }
    #inv-pasos .ip-sugerencias { position: absolute; z-index: 5; background: #fff; border: 1px solid var(--borde); border-radius: 6px; width: 100%; max-height: 220px; overflow: auto; }
    #inv-pasos .ip-sugerencias div { padding: 6px 10px; cursor: pointer; font-size: 13px; }
    #inv-pasos .ip-sugerencias div:hover { background: #E3F2FD; }
    @media (max-width: 640px) { #inv-pasos .ip-rejilla { grid-template-columns: 1fr; } }
    /* #2583: tema oscuro (misma paleta que la ficha de artículo #2576). */
    [data-layout-mode=dark] #inv-pasos { --borde: #3a3d50; --gris: #8c95a3; color: #ced4da; }
    [data-layout-mode=dark] #inv-pasos .ip-paso, [data-layout-mode=dark] #inv-pasos .ip-caja, [data-layout-mode=dark] #inv-pasos .ip-sugerencias { background: #2a2d3e; }
    [data-layout-mode=dark] #inv-pasos .ip-paso b { color: #e9ecef; }
    [data-layout-mode=dark] #inv-pasos .ip-paso.activo b { color: #90caf9; }
    [data-layout-mode=dark] #inv-pasos input, [data-layout-mode=dark] #inv-pasos select, [data-layout-mode=dark] #inv-pasos textarea { background: #232637; color: #ced4da; }
    [data-layout-mode=dark] #inv-pasos .ip-btn.sec { background: transparent; color: #90caf9; border-color: #1e88e5; }
    [data-layout-mode=dark] #inv-pasos th, [data-layout-mode=dark] #inv-pasos td { color: #ced4da; }
    [data-layout-mode=dark] #inv-pasos th { color: #adb5bd; }
    [data-layout-mode=dark] #inv-pasos .ip-chip { background: rgba(30, 136, 229, .18); color: #90caf9; }
    [data-layout-mode=dark] #inv-pasos .ip-chip.fija { background: rgba(144, 164, 174, .18); color: #b0bec5; }
    [data-layout-mode=dark] #inv-pasos .ip-sugerencias div:hover { background: #1f3550; }
</style>
<script>
(function (iniciar) {
    // #2575: corre DESPUÉS de que Vue monte #init-vue (si no, Vue repinta el contenido y se pierden los manejadores).
    if (window.__vueMontado) iniciar(); else document.addEventListener('megaisp:vue-montado', iniciar, {once: true});
})(function () {
    var almacenId = @json($almacenId);
    var niveles = @json($niveles);
    var etiquetas = {visor: 'Visor', operador: 'Operador', responsable: 'Responsable'};
    var estado = {paso: 1, responsable: null, miembros: [], zonasFijas: [], zonas: [], candidata: null};
    var $ = function (id) { return document.getElementById(id); };
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (x) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[x]; }); }
    function error(t) { var e = $('ip-error'); e.textContent = t || ''; e.hidden = !t; }

    function irA(p) {
        if (p > 1 && !$('ip-name').value.trim()) { error('Escribe el nombre del almacén.'); p = 1; }
        else if (p > 2 && !estado.responsable) { error('Elige al responsable del almacén.'); p = 2; }
        else { error(''); }
        estado.paso = p;
        document.querySelectorAll('#inv-pasos [data-seccion]').forEach(function (s) { s.hidden = +s.dataset.seccion !== p; });
        document.querySelectorAll('#inv-pasos .ip-paso').forEach(function (s) { s.classList.toggle('activo', +s.dataset.paso === p); });
        $('ip-atras').hidden = p === 1;
        $('ip-siguiente').hidden = p === 3;
        $('ip-guardar').hidden = p !== 3;
    }

    function pintarMiembros() {
        var filas = [];
        if (estado.responsable) {
            filas.push('<tr><td>' + esc(estado.responsable.nombre) + '</td><td>Responsable</td><td></td></tr>');
        }
        estado.miembros.forEach(function (m, i) {
            filas.push('<tr><td>' + esc(m.nombre) + '</td><td><select data-i="' + i + '">' + niveles.map(function (n) {
                return '<option value="' + n + '"' + (n === m.level ? ' selected' : '') + '>' + etiquetas[n] + '</option>';
            }).join('') + '</select></td><td><button type="button" class="ip-quitar" data-quitar="' + i + '" title="Quitar">Quitar</button></td></tr>');
        });
        $('ip-miembros').innerHTML = filas.join('') || '<tr><td colspan="3" class="ip-nota">Elige primero al responsable.</td></tr>';
    }

    function pintarZonas() {
        $('ip-zonas').innerHTML = estado.zonasFijas.map(function (z) { return '<span class="ip-chip fija">' + esc(z) + '</span>'; }).join('') +
            estado.zonas.map(function (z, i) { return '<span class="ip-chip">' + esc(z) + ' <button type="button" data-zona="' + i + '" title="Quitar">×</button></span>'; }).join('') ||
            '<span class="ip-nota">Sin zonas todavía.</span>';
    }

    function agregarZona(nombre) {
        nombre = String(nombre || '').trim();
        if (!nombre) { return; }
        var todas = estado.zonasFijas.concat(estado.zonas).map(function (z) { return z.toLowerCase(); });
        if (todas.indexOf(nombre.toLowerCase()) === -1) { estado.zonas.push(nombre); }
    }

    function buscador(inputId, sugId, alElegir) {
        var t = null;
        $(inputId).addEventListener('input', function () {
            clearTimeout(t);
            var q = this.value.trim();
            t = setTimeout(function () {
                fetch('/inventory/almacenes/personas?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}})
                    .then(function (r) { return r.json(); })
                    .then(function (lista) {
                        var s = $(sugId);
                        s.innerHTML = lista.map(function (p) { return '<div data-id="' + p.id + '">' + esc(p.nombre) + '</div>'; }).join('') || '<div>Sin resultados</div>';
                        s.hidden = false;
                        s.querySelectorAll('[data-id]').forEach(function (d) {
                            d.addEventListener('click', function () { s.hidden = true; alElegir({id: +d.dataset.id, nombre: d.textContent}); });
                        });
                    });
            }, 250);
        });
    }

    buscador('ip-resp-buscar', 'ip-resp-sug', function (p) {
        estado.miembros = estado.miembros.filter(function (m) { return m.user_id !== p.id; });
        estado.responsable = p;
        $('ip-resp-buscar').value = p.nombre;
        pintarMiembros();
    });
    buscador('ip-pers-buscar', 'ip-pers-sug', function (p) { estado.candidata = p; $('ip-pers-buscar').value = p.nombre; });

    $('ip-agregar').addEventListener('click', function () {
        var p = estado.candidata;
        if (!p) { error('Busca y elige a la persona que vas a agregar.'); return; }
        if ((estado.responsable && estado.responsable.id === p.id) || estado.miembros.some(function (m) { return m.user_id === p.id; })) {
            error('Esa persona ya está en la lista.'); return;
        }
        error('');
        estado.miembros.push({user_id: p.id, nombre: p.nombre, level: 'visor'});
        estado.candidata = null; $('ip-pers-buscar').value = '';
        pintarMiembros();
    });
    $('ip-miembros').addEventListener('change', function (e) { if (e.target.dataset.i) { estado.miembros[+e.target.dataset.i].level = e.target.value; } });
    $('ip-miembros').addEventListener('click', function (e) { if (e.target.dataset.quitar) { estado.miembros.splice(+e.target.dataset.quitar, 1); pintarMiembros(); } });

    $('ip-zona-nueva').addEventListener('click', function () {
        var n = $('ip-zona-nombre').value.trim() || ('Zona ' + (estado.zonasFijas.length + estado.zonas.length + 1));
        agregarZona(n); $('ip-zona-nombre').value = ''; pintarZonas();
    });
    $('ip-zona-serie').addEventListener('click', function () {
        var n = Math.min(50, Math.max(1, parseInt($('ip-zona-n').value, 10) || 0));
        for (var i = 1; i <= n; i++) { agregarZona('Zona ' + i); }
        pintarZonas();
    });
    $('ip-zonas').addEventListener('click', function (e) { if (e.target.dataset.zona) { estado.zonas.splice(+e.target.dataset.zona, 1); pintarZonas(); } });

    document.querySelectorAll('#inv-pasos .ip-paso').forEach(function (s) { s.addEventListener('click', function () { irA(+s.dataset.paso); }); });
    $('ip-siguiente').addEventListener('click', function () { irA(estado.paso + 1); });
    $('ip-atras').addEventListener('click', function () { irA(estado.paso - 1); });

    $('ip-guardar').addEventListener('click', function () {
        var btn = this;
        var datos = {
            name: $('ip-name').value.trim(), codigo: $('ip-codigo').value.trim(), tipo: $('ip-tipo').value,
            telefono: $('ip-telefono').value.trim(), direccion: $('ip-direccion').value.trim(), description: $('ip-description').value.trim(),
            user_id: estado.responsable ? estado.responsable.id : null,
            miembros: estado.miembros.map(function (m) { return {user_id: m.user_id, level: m.level}; }),
            zonas: estado.zonas
        };
        btn.disabled = true; error('');
        fetch(almacenId ? '/inventory/almacenes/' + almacenId + '/editar' : '/inventory/almacenes/nuevo', {
            method: 'POST',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify(datos)
        }).then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
            .then(function (res) {
                if (!res.ok) {
                    var errs = res.j.errors ? Object.values(res.j.errors).map(function (e) { return e[0]; }).join(' ') : (res.j.message || 'No se pudo guardar.');
                    throw new Error(errs);
                }
                window.location.href = '/inventory/almacenes/' + res.j.id + '/zonas';
            })
            .catch(function (e) { error(e.message || 'No se pudo guardar.'); btn.disabled = false; });
    });

    if (almacenId) {
        fetch('/inventory/almacenes/' + almacenId + '/datos', {headers: {'Accept': 'application/json'}})
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (d) {
                ['name', 'codigo', 'tipo', 'telefono', 'direccion', 'description'].forEach(function (k) { $('ip-' + k).value = d[k] || ''; });
                estado.responsable = d.responsable;
                $('ip-resp-buscar').value = d.responsable ? d.responsable.nombre : '';
                estado.miembros = d.miembros;
                estado.zonasFijas = d.zonas.map(function (z) { return z.nombre; });
                pintarMiembros(); pintarZonas();
            })
            .catch(function () { error('No se pudieron cargar los datos del almacén.'); });
    } else {
        // Alta: arranca con Zona 1, 2 y 3 sugeridas (se pueden quitar).
        ['Zona 1', 'Zona 2', 'Zona 3'].forEach(agregarZona);
        pintarMiembros(); pintarZonas();
    }
});
</script>
@endpush
