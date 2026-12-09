// node --test tests/js/banderasInvertir.test.mjs
// #2415 (verifica #2406): Invertir y su Deshacer no dejan la pantalla en blanco.
// Ejecuta el código real de invertir/girar de AccionesFusion.vue con un saveDevice simulado.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/mapared/components/configuration/AccionesFusion.vue', import.meta.url), 'utf8');
const bloque = (ini, fin) => {
    const a = vue.indexOf(ini), b = vue.indexOf(fin, a);
    assert.ok(a > 0 && b > a, `no se halló ${ini}`);
    return vue.slice(a, b);
};
const girarSrc = bloque('const girar = async', 'const splitterPorQuitar');

function armar(saveDevice) {
    const avisos = [], updates = [];
    const emit = (ev, d) => ev === 'update' && updates.push(d);
    const avisar = (texto, ids, accion) => avisos.push({ texto, accion });
    const f = new Function('saveDevice', 'emit', 'avisar', `${girarSrc}; return { invertir };`);
    return { ...f(saveDevice, emit, avisar), avisos, updates };
}

test('Invertir manda la orientación contraria y emite el layerConfig completo', async () => {
    const llamadas = [];
    const h = armar(async (p) => (llamadas.push(p), { id: 1, layer: { data: {} } }));
    await h.invertir({ id: 7, orientation: 'left' });
    assert.deepEqual(llamadas, [{ id: 7, orientation: 'right' }]);
    assert.equal(h.updates.length, 1);
    assert.equal(h.avisos.at(-1).texto, 'Splitter invertido.');
});

test('Deshacer devuelve la orientación original y avisa', async () => {
    const llamadas = [];
    const h = armar(async (p) => (llamadas.push(p), { id: 1 }));
    await h.invertir({ id: 7, orientation: 'right' });
    await h.avisos.at(-1).accion();
    assert.deepEqual(llamadas.map((l) => l.orientation), ['left', 'right']);
    assert.equal(h.avisos.at(-1).texto, 'Splitter como estaba.');
});

test('si el guardado falla (null) se avisa en línea, no se emite update y no revienta', async () => {
    const h = armar(async () => null);
    await h.invertir({ id: 7, orientation: 'left' });
    assert.equal(h.updates.length, 0);
    assert.equal(h.avisos.at(-1).texto, 'No se pudo invertir el splitter.');
});

test('si Deshacer falla se avisa y no se emite update', async () => {
    let n = 0;
    const h = armar(async () => (n++ === 0 ? { id: 1 } : null));
    await h.invertir({ id: 7, orientation: 'left' });
    await h.avisos.at(-1).accion();
    assert.equal(h.updates.length, 1);
    assert.equal(h.avisos.at(-1).texto, 'Ya no se pudo deshacer.');
});

test('guardarEmpalme (#2406) tolera datos nulos y fallos sin dejar la vista en blanco', () => {
    assert.match(vue, /porEditar\.value\?\.uniones \?\? \[\]/);
    assert.match(vue, /catch \(e\) \{\s*fallas\+\+;/);
});
