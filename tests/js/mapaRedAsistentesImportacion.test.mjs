// node --test tests/js/mapaRedAsistentesImportacion.test.mjs
// #3814: lógica de los asistentes de importación KML/CSV, de Zonas de cobertura admin y de la ficha de puerto PON.
// No monta Vue ni Leaflet: toma el <script> del .vue, cambia las importaciones por dobles y ejecuta la lógica pura.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const DIR = new URL('../../resources/js/components/module/mapared/components/', import.meta.url);
const script = (f) => readFileSync(new URL(f, DIR), 'utf8').match(/<script[^>]*>([\s\S]*?)<\/script>/)[1];

const MENU = [
    { dialog: 'service_box', text: 'Caja de servicio', icon: 'i-sb', route: 'service-box' },
    { dialog: 'pole', text: 'Poste', icon: 'i-pole', route: 'pole' },
];
const TITULOS = { kmz: 'KMZ', site: 'Sitio' };

// Arma un asistente <script setup> con dobles; devuelve su estado y funciones.
function montarAsistente(archivo, extras, props = {}) {
    const codigo = script(archivo).replace(/^import .*$/gm, '');
    const emitidos = [];
    const mensajes = [];
    const watchers = [];
    const ref = (v) => ({ value: v });
    const computed = (fn) => ({ get value() { return fn(); } });
    const watch = (_fuente, cb) => watchers.push(cb);
    const nombres = ['file', 'previewData', 'errorMsg', 'loadingPreview', 'loadingCommit', 'tipoOptions', 'columns', 'onPreview',
        'onTipoChange', 'confianzaColor', 'confianzaLabel', 'onConfirm', 'resetToUpload', 'resetAll', 'close'];
    const usa = nombres.filter((n) => new RegExp(`const ${n}\\b`).test(codigo));
    if (/const rowErrors\b/.test(codigo)) usa.push('rowErrors');
    const fabrica = new Function('ref', 'computed', 'watch', 'defineOptions', 'defineProps', 'defineEmits', 'menuOptions', 'titleLayers',
        'message', ...Object.keys(extras), `${codigo}\nreturn { ${usa.join(', ')} };`);
    const api = fabrica(ref, computed, watch, () => {}, () => ({ modelValue: true, projectId: null, ...props }),
        () => (...a) => emitidos.push(a), MENU, TITULOS, (m, t) => mensajes.push([m, t]), ...Object.values(extras));
    return { api, emitidos, mensajes, watchers };
}

for (const [archivo, tipo, previsualizar, confirmar] of [
    ['ImportKmlWizard.vue', 'KML', 'previsualizarKml', 'confirmarKml'],
    ['ImportCsvWizard.vue', 'CSV', 'previsualizarCsv', 'confirmarCsv'],
]) {
    const montar = (resp = {}, props = {}) => {
        const avisos = [];
        const llamadas = [];
        const extras = {
            [previsualizar]: async (f) => { llamadas.push(['prev', f]); return resp.preview; },
            [confirmar]: async (items, proy) => { llamadas.push(['conf', items, proy]); return resp.confirm; },
            avisarOmitidos: (l) => avisos.push(l),
        };
        return { ...montarAsistente(archivo, extras, props), avisos, llamadas };
    };

    test(`${tipo}: opciones de tipo = marcadores conocidos + genérico kmz`, () => {
        const { api } = montar();
        const ops = api.tipoOptions.value;
        assert.deepEqual(ops.map((o) => o.value), ['service_box', 'junction_box', 'cupboard', 'pole', 'source', 'site', 'kmz']);
        assert.equal(ops[0].label, 'Caja de servicio');
        assert.equal(ops[1].label, 'junction_box'); // sin menú ni título → cae al dialog
        assert.equal(ops[5].label, 'Sitio'); // sin menú pero con título
        assert.equal(ops.at(-1).label, 'KMZ (genérico)');
        assert.equal(ops.at(-1).route, 'kmz');
    });

    test(`${tipo}: sin archivo no previsualiza`, async () => {
        const { api, llamadas } = montar();
        await api.onPreview();
        assert.equal(llamadas.length, 0);
        assert.equal(api.loadingPreview.value, false);
    });

    test(`${tipo}: error de previsualización → mensaje del servidor o el genérico`, async () => {
        let m = montar({ preview: { error: 'Archivo corrupto' } });
        m.api.file.value = { name: 'a' };
        await m.api.onPreview();
        assert.equal(m.api.errorMsg.value, 'Archivo corrupto');
        assert.equal(m.api.previewData.value, null);
        assert.equal(m.api.loadingPreview.value, false);

        m = montar({ preview: null });
        m.api.file.value = { name: 'a' };
        await m.api.onPreview();
        assert.equal(m.api.errorMsg.value, 'No se pudo previsualizar el archivo');
    });

    test(`${tipo}: previsualización buena numera las filas con __key`, async () => {
        const m = montar({ preview: { items: [{ nombre: 'A' }, { nombre: 'B' }] } });
        m.api.file.value = { name: 'a' };
        await m.api.onPreview();
        assert.deepEqual(m.api.previewData.value.items.map((i) => i.__key), [0, 1]);
        assert.equal(m.api.errorMsg.value, null);
    });

    test(`${tipo}: cambio manual de tipo fija confianza manual y respeta tipo inexistente`, () => {
        const { api } = montar();
        const fila = { nombre: 'X', tipo: { dialog: 'pole' } };
        api.onTipoChange(fila, 'service_box');
        assert.deepEqual(fila.tipo, { dialog: 'service_box', text: 'Caja de servicio', icon: 'i-sb', route: 'service-box', confianza: 'manual' });
        api.onTipoChange(fila, 'kmz');
        assert.equal(fila.tipo.route, 'kmz');
        const antes = { ...fila.tipo };
        api.onTipoChange(fila, 'no_existe');
        assert.deepEqual(fila.tipo, antes);
    });

    test(`${tipo}: color y etiqueta de confianza`, () => {
        const { api } = montar();
        assert.deepEqual(['alta', 'baja', 'manual', 'otra'].map(api.confianzaColor), ['positive', 'warning', 'primary', 'grey-6']);
        assert.deepEqual(['alta', 'baja', 'manual', 'geometria', undefined].map(api.confianzaLabel),
            ['Alta', 'Baja', 'Manual', 'Por geometría', '—']);
    });

    test(`${tipo}: confirmar con falla avisa error y no cierra`, async () => {
        const m = montar({ confirm: null });
        m.api.previewData.value = { items: [{ nombre: 'A' }] };
        await m.api.onConfirm();
        assert.deepEqual(m.mensajes, [['Error al confirmar la importación', 'error']]);
        assert.equal(m.emitidos.length, 0);
        assert.equal(m.api.loadingCommit.value, false);
    });

    test(`${tipo}: confirmar bien informa conteos, emite imported y cierra`, async () => {
        const reporte = { creados: 3, omitidos: [{ nombre: 'Z', motivo: 'forma_invalida', detalle: 'sin coordenadas' }, { nombre: 'Y', motivo: 'duplicado' }] };
        const m = montar({ confirm: reporte }, { projectId: 7 });
        m.api.previewData.value = { items: [{ nombre: 'A' }] };
        await m.api.onConfirm();
        assert.equal(m.llamadas[0][2], 7);
        assert.equal(m.mensajes[0][0], 'Importación completada: 3 creado(s), 2 omitido(s)');
        assert.deepEqual(m.emitidos, [['imported', reporte], ['update:modelValue', false]]);
        if (tipo === 'KML') assert.deepEqual(m.avisos, [[{ nombre: 'Z', motivo: 'sin coordenadas' }]]);
    });

    test(`${tipo}: cerrar el diálogo reinicia el asistente`, async () => {
        const m = montar({ preview: { items: [] } });
        m.api.file.value = { name: 'a' };
        await m.api.onPreview();
        m.watchers[0](false);
        assert.equal(m.api.previewData.value, null);
        assert.equal(m.api.file.value, null);
        assert.equal(m.api.errorMsg.value, null);
    });
}

test('CSV: errores por fila se muestran y no avanzan a la vista previa', async () => {
    const errores = [{ fila: 2, mensaje: 'lat inválida' }];
    const m = montarAsistente('ImportCsvWizard.vue', { previsualizarCsv: async () => ({ errores }), confirmarCsv: async () => null });
    m.api.file.value = { name: 'a.csv' };
    await m.api.onPreview();
    assert.deepEqual(m.api.rowErrors.value, errores);
    assert.equal(m.api.previewData.value, null);
    m.api.resetToUpload();
    assert.equal(m.api.rowErrors.value, null);
});

// ---- Zonas de cobertura admin: opciones de objeto, se evalúa con dobles ----
function montarZonas(extras = {}, estado = {}) {
    const codigo = script('ZonasCoberturaAdmin.vue').replace(/^import [\s\S]*?;\s*$/gm, '').replace('export default', 'return');
    const avisos = [];
    const def = new Function('L', 'turfUnion', 'featureCollection', 'ESTADOS_ZONA', 'COLOR_ZONA_POR_DEFECTO', 'estiloZona',
        'poligonoDesdeGeometria', 'poligonoDesdeLatLngs', 'latLngsDesdePoligono', 'cuadroAlrededor', 'getZonasCobertura', 'getZonaCobertura',
        'crearZonaCobertura', 'actualizarZonaCobertura', 'unirZonasCobertura', codigo);
    const d = def({}, (fc) => ({ geometry: { n: fc.f.length } }), (f) => ({ f }), [{ value: 'con_servicio', label: 'Con servicio', x: 1 }], '#1E88E5',
        () => ({}), (g) => (g?.n ? { poly: g.n } : null), (l) => (l?.length >= 3 ? { l } : null), (p) => p, (a, b) => [[a, b]],
        extras.getZ ?? (async () => null), async () => null, async () => ({ id: 9, nombre: 'N' }), extras.actualizarZ ?? (async () => {}), extras.unirZ ?? (async () => {}));
    const vm = { ...d.data(), ...estado, $emit: (...a) => (vm.emitidos ??= []).push(a), cargar: async () => { vm.recargas = (vm.recargas || 0) + 1; } };
    for (const [k, fn] of Object.entries(d.methods)) vm[k] = fn.bind(vm);
    vm.cargar = async () => { vm.recargas = (vm.recargas || 0) + 1; };
    vm.avisar = (t, m) => avisos.push([t, m]);
    vm.cargarReal = d.methods.cargar.bind(vm);
    vm.publicadas = () => d.computed.publicadas.call(vm);
    return { vm, avisos, d };
}

test('Zonas: estados se reducen a value/label y cargar arma zonas desde features', async () => {
    const { vm, d } = montarZonas({ getZ: async () => ({ features: [{ properties: { id: 1, publicada: true } }, { properties: { id: 2, publicada: false } }] }) },
        { seleccion: [1, 5] });
    assert.deepEqual(vm.estados, [{ value: 'con_servicio', label: 'Con servicio' }]);
    await vm.cargarReal();
    assert.equal(vm.zonas.length, 2);
    assert.equal(vm.publicadas(), 1);
    assert.deepEqual(vm.seleccion, [1]); // quita ids que ya no existen
    assert.equal(vm.cargando, false);
    assert.ok(d.methods.unir);
});

test('Zonas: sin respuesta, cargar deja el mensaje de error', async () => {
    const { vm } = montarZonas({ getZ: async () => null });
    await vm.cargarReal();
    assert.equal(vm.error, 'No se pudieron cargar las zonas.');
});

test('Zonas: guardar avisa el mensaje del servidor o el genérico y recarga', async () => {
    const { vm, avisos } = montarZonas({ actualizarZ: async () => { const e = new Error('x'); e.response = { data: { message: 'Nombre repetido' } }; throw e; } });
    await vm.guardar({ id: 1 }, { nombre: 'A' });
    assert.deepEqual(avisos[0], ['negative', 'Nombre repetido']);
    assert.equal(vm.recargas, 1);
    const g = montarZonas({ actualizarZ: async () => { throw new Error('x'); } });
    await g.vm.guardar({ id: 1 }, {});
    assert.equal(g.avisos[0][1], 'No se pudo guardar la zona.');
});

test('Zonas: unir exige al menos 2 zonas seleccionadas', async () => {
    let llamado = false;
    const { vm } = montarZonas({ unirZ: async () => { llamado = true; } },
        { features: [{ properties: { id: 1 } }], zonas: [{ id: 1, nombre: 'A' }], seleccion: [1] });
    await vm.unir();
    assert.equal(llamado, false);
});

test('Zonas: unir pide confirmación, llama al servidor y limpia la selección', async () => {
    let args = null;
    const e = { features: [{ properties: { id: 1 } }, { properties: { id: 2 } }], zonas: [{ id: 1, nombre: 'Norte' }, { id: 2, nombre: 'Sur' }], seleccion: [1, 2] };
    const { vm, avisos } = montarZonas({ unirZ: async (ids, p) => { args = [ids, p]; } }, e);
    let pregunta = '';
    globalThis.window = { confirm: (t) => { pregunta = t; return true; } };
    await vm.unir();
    assert.equal(pregunta, 'Se unirán 2 zonas en «Norte». ¿Continuar?');
    assert.deepEqual(args, [[1, 2], { poly: 2 }]);
    assert.deepEqual(vm.seleccion, []);
    assert.deepEqual(avisos.at(-1), ['positive', 'Zonas unidas.']);
    assert.equal(vm.recargas, 1);
});

test('Zonas: si el usuario cancela la confirmación no se une nada', async () => {
    let llamado = false;
    const e = { features: [{ properties: { id: 1 } }, { properties: { id: 2 } }], zonas: [{ id: 1, nombre: 'N' }], seleccion: [1, 2] };
    const { vm } = montarZonas({ unirZ: async () => { llamado = true; } }, e);
    globalThis.window = { confirm: () => false };
    await vm.unir();
    assert.equal(llamado, false);
    assert.deepEqual(vm.seleccion, [1, 2]);
});

test('Zonas: contorno con menos de 3 puntos no se guarda', async () => {
    const { vm, avisos } = montarZonas({}, { editando: { id: 1, nombre: 'A' } });
    vm._poly = { getLatLngs: () => [[0, 0]] };
    await vm.guardarContorno();
    assert.deepEqual(avisos[0], ['negative', 'El contorno necesita al menos 3 puntos.']);
    assert.equal(vm.guardandoContorno, false);
});

test('Zonas: contorno válido se guarda, cierra la edición y reabre el panel', async () => {
    let enviado = null;
    const { vm, avisos } = montarZonas({ actualizarZ: async (id, c) => { enviado = [id, c]; } }, { editando: { id: 4, nombre: 'A' } });
    let quitada = false;
    vm._poly = { getLatLngs: () => [[0, 0], [1, 1], [2, 2]], editing: { disable() {} }, remove() { quitada = true; } };
    await vm.guardarContorno();
    assert.deepEqual(enviado, [4, { polygon: { l: [[0, 0], [1, 1], [2, 2]] } }]);
    assert.equal(vm.editando, null);
    assert.equal(quitada, true);
    assert.deepEqual(avisos[0], ['positive', 'Contorno guardado.']);
    assert.deepEqual(vm.emitidos.at(-1), ['update:modelValue', true]);
    assert.equal(vm.guardandoContorno, false);
});

// ---- Ficha de puerto PON ----
function montarFicha(datos) {
    const codigo = script('FichaPuertoPon.vue').replace('export default', 'return');
    const d = new Function(codigo)();
    const vm = { datos };
    return { d, cajas: () => d.computed.cajasOrdenadas.call(vm), resumen: () => d.computed.textoResumen.call(vm), vm };
}

test('Ficha PON: cajas ordenadas por semáforo (rojo, amarillo, verde, otros) y luego por clientes', () => {
    const f = montarFicha({ cajas: [
        { id: 'v', semaforo: 'verde', num_clientes: 9 }, { id: 'g', semaforo: 'gris', num_clientes: 50 },
        { id: 'a1', semaforo: 'amarillo', num_clientes: 1 }, { id: 'a2', semaforo: 'amarillo', num_clientes: 5 },
        { id: 'r', semaforo: 'rojo' },
    ] });
    assert.deepEqual(f.cajas().map((c) => c.id), ['r', 'a2', 'a1', 'v', 'g']);
    assert.deepEqual(montarFicha(null).cajas(), []);
});

test('Ficha PON: texto de resumen con y sin OLT, y aviso de señal baja', () => {
    assert.equal(montarFicha(null).resumen(), '');
    assert.equal(montarFicha({ puerto: { nombre: 'PON 1' }, olt: 'OLT-A', resumen: { num_cajas: 3, num_clientes: 40, clientes_alarma: 2 } }).resumen(),
        'PON 1 de OLT-A: 3 cajas, 40 clientes, 2 con señal baja');
    assert.equal(montarFicha({ resumen: {} }).resumen(), 'Puerto: 0 cajas, 0 clientes');
});

test('Ficha PON: cargar guarda datos, o deja mensaje de error y limpia datos', async () => {
    const { d } = montarFicha(null);
    const vm = { puertoId: 5, datos: null, cargando: false, error: '' };
    let url = '';
    globalThis.window = { axios: { get: async (u) => { url = u; return { data: { puerto: { nombre: 'P' } } }; } } };
    await d.methods.cargar.call(vm);
    assert.equal(url, '/mapa-red/api/puertos-pon/5');
    assert.equal(vm.datos.puerto.nombre, 'P');
    assert.equal(vm.cargando, false);
    globalThis.window = { axios: { get: async () => { throw new Error('500'); } } };
    await d.methods.cargar.call(vm);
    assert.equal(vm.datos, null);
    assert.equal(vm.error, 'No se pudo cargar el puerto.');
    vm.puertoId = 0; vm.error = '';
    await d.methods.cargar.call(vm);
    assert.equal(vm.error, '');
});

test('Ficha PON: constantes de semáforo cubren las mismas claves', () => {
    const codigo = script('FichaPuertoPon.vue');
    for (const k of ['rojo', 'amarillo', 'verde']) assert.match(codigo, new RegExp(`${k}:`));
});
