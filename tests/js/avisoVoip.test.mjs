// node --test tests/js/avisoVoip.test.mjs
// 24-dic: al provisionar una extensión el aviso salía negro con letra casi negra. toastr pinta de negro todo lo que
// se llame «.toast» y el Bootstrap del tema (5.0.2) no tiene «text-bg-success/danger». El aviso ya es propio.
import { test, mock } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { porQueFallo } from '../../resources/js/components/module/voip/porQueFallo.js';

const require = createRequire(import.meta.url);
const { createSSRApp } = require('vue');
const { renderToString } = require('@vue/server-renderer');
const lee = (n) => readFileSync(new URL(`../../resources/js/components/module/voip/${n}.vue`, import.meta.url), 'utf8');
const plantilla = (v) => v.slice(v.indexOf('<template>') + 10, v.lastIndexOf('</template>'));
const componente = (v, ...deps) => new Function('darkMode', 'vigilarEstados', 'porQueFallo', 'AvisoVoip',
    v.slice(v.indexOf('<script>') + 8, v.indexOf('</script>')).replace(/^import .*$/gm, '').replace('export default', 'return'))(...deps);

const aviso = lee('AvisoVoip');
const Aviso = { ...componente(aviso), template: plantilla(aviso) };
const dibuja = (a) => renderToString(createSSRApp(Aviso, { aviso: a }));

// La pantalla real con sus propios métodos, sin navegador; `contesta` es lo que responde el servidor.
function pantalla(nombre, contesta) {
    const comp = componente(lee(nombre), { value: false }, () => () => {}, porQueFallo, Aviso);
    const vm = { baseUrl: '/voip', csrfToken: 'x', $refs: {}, ...comp.methods };
    Object.assign(vm, comp.data.call(vm), { cargar: async () => {} });
    globalThis.fetch = contesta;
    globalThis.bootstrap = { Modal: { getOrCreateInstance: () => ({ hide() {}, show() {} }) } };
    return vm;
}
const responde = (status, cuerpo) => async () => ({ ok: status < 400, status, json: async () => {
    if (cuerpo === undefined) throw new SyntaxError('no es JSON');
    return cuerpo;
} });
const sinRed = async () => { throw new TypeError('Failed to fetch'); };

test('ninguna pantalla de VoIP usa el aviso de Bootstrap que salía negro', () => {
    for (const n of ['AvisoVoip', 'VoipExtensiones', 'VoipGruposTimbrado']) {
        const p = plantilla(lee(n));
        assert.doesNotMatch(p, /text-bg-/, n);
        assert.doesNotMatch(p, /class="toast[\s"]/, n);
        assert.doesNotMatch(lee(n), /bootstrap\.Toast/, n);
    }
});

test('la letra blanca se lee sobre los tres fondos', () => {
    const luz = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
        .reduce((a, c, i) => a + c * [0.2126, 0.7152, 0.0722][i], 0);
    const fondos = [...aviso.matchAll(/background: (#[0-9a-f]{6})/g)].map((m) => m[1]);
    assert.equal(fondos.length, 3);
    for (const f of fondos) assert.ok(1.05 / (luz(f) + 0.05) >= 4.5, f);
});

test('dice qué pasó, con su color y su icono', async () => {
    const bien = await dibuja({ texto: 'Extensión 8801 provisionada en Asterisk', tipo: 'success', detalle: '' });
    assert.match(bien, /is-success/); assert.match(bien, /role="status"/); assert.match(bien, /fa-check-circle/);
    assert.doesNotMatch(bien, /<small/);
    const mal = await dibuja({ texto: 'No se pudo', tipo: 'error', detalle: 'El motivo' });
    assert.match(mal, /is-error/); assert.match(mal, /role="alert"/); assert.match(mal, /<small[^>]*>El motivo<\/small>/);
    assert.doesNotMatch(await dibuja(null), /voip-aviso/);
});

test('el de bien se quita solo; el de error espera a que lo cierren', () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const cerrados = [];
    const vm = (tipo) => ({ aviso: { tipo }, $emit: (e) => cerrados.push(`${tipo} ${e}`), ...Aviso.methods });
    const bien = vm('success'), mal = vm('error'), encima = vm('success');
    bien.contar(); mal.contar(); encima.contar();
    encima.esperar();   // con el cursor encima no se va
    mock.timers.tick(60000);
    assert.deepEqual(cerrados, ['success cerrar']);
    encima.contar(); mock.timers.tick(5000);
    assert.equal(cerrados.length, 2);
    mock.timers.reset();
});

test('provisionar: bien, con falla de Asterisk, sin red y con una respuesta que no se puede leer', async () => {
    const e = { id: 1, numero: '8801', activo: true };
    const prueba = async (contesta) => { const vm = pantalla('VoipExtensiones', contesta); await vm.provisionar(e); assert.equal(vm.provisionando, null); return vm.aviso; };
    assert.deepEqual(await prueba(responde(200, { ok: true })), { texto: 'Extensión 8801 provisionada en Asterisk', tipo: 'success', detalle: '' });
    const falla = await prueba(responde(500, { ok: false, error: 'Asterisk no contesta' }));
    assert.deepEqual(falla, { texto: 'No se pudo provisionar la extensión 8801', tipo: 'error', detalle: 'Asterisk no contesta' });
    assert.match((await prueba(sinRed)).detalle, /No hay conexión/);
    assert.match((await prueba(responde(500))).detalle, /código 500/);
    assert.match((await prueba(responde(419, { message: 'CSRF token mismatch.' }))).detalle, /sesión venció/);
    assert.match((await prueba(responde(403, { error: 'Forbidden' }))).detalle, /No tienes permiso/);
});

test('activar: si falla vuelve a como estaba y lo dice; si Asterisk no lo tomó, sale un solo aviso con las dos cosas', async () => {
    for (const contesta of [sinRed, responde(500)]) {
        const e = { id: 1, numero: '8801', activo: true };
        const vm = pantalla('VoipExtensiones', contesta); vm.extensiones = [e];
        await vm.toggleActiva(e);
        assert.equal(e.activo, true); assert.deepEqual(vm.cambiando, []);
        assert.equal(vm.aviso.texto, 'No se pudo desactivar la extensión 8801'); assert.equal(vm.aviso.tipo, 'error');
    }
    const e = { id: 1, numero: '8801', activo: false };
    const vm = pantalla('VoipExtensiones', responde(200, { ok: true, activo: true, warning: 'Sin respuesta' })); vm.extensiones = [e];
    await vm.toggleActiva(e);
    assert.equal(e.activo, true);
    assert.deepEqual(vm.aviso, { texto: 'Extensión 8801 activada, pero Asterisk no tomó el cambio', tipo: 'warning', detalle: 'Sin respuesta' });
});

test('guardar y eliminar avisan aunque no haya respuesta, y no se quedan esperando', async () => {
    for (const [nombre, prepara] of [['VoipExtensiones', (vm) => { vm.extAEliminar = { id: 1, numero: '8801' }; }], ['VoipGruposTimbrado', (vm) => { vm.grupoAEliminar = { id: 1 }; }]]) {
        for (const contesta of [sinRed, responde(500)]) {
            const vm = pantalla(nombre, contesta); prepara(vm);
            await vm.guardar(); assert.equal(vm.aviso?.tipo, 'error', nombre); assert.equal(vm.guardando, false);
            vm.aviso = null;
            await vm.ejecutarEliminar(); assert.equal(vm.aviso?.tipo, 'error', nombre); assert.equal(vm.eliminando, false);
        }
    }
    // El 422 al borrar un grupo sigue diciendo qué troncal lo usa.
    const vm = pantalla('VoipGruposTimbrado', responde(422, { error: 'Lo usa la troncal «Prueba».' })); vm.grupoAEliminar = { id: 1 };
    await vm.ejecutarEliminar();
    assert.equal(vm.aviso.detalle, 'Lo usa la troncal «Prueba».');
});
