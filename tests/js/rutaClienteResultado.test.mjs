// node --test tests/js/rutaClienteResultado.test.mjs
// #2653: al encender una ruta, la capa contesta si quedó dibujada o por qué no, y hasta dónde llegó.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';

registerHooks({
    resolve(spec, context, nextResolve) {
        const deMapared = context.parentURL?.includes('/mapared/helper/');
        return nextResolve(deMapared && spec.startsWith('.') && !spec.endsWith('.js') ? `${spec}.js` : spec, context);
    },
    load(url, context, nextLoad) {
        return nextLoad(url, url.includes('/mapared/helper/') ? { ...context, format: 'module' } : context);
    },
});
const { resultadoDeRuta } = await import('../../resources/js/components/module/mapared/helper/rutasEncendidasMapa.js');

test('ruta dibujada: dice que se centró y la última caja', () => {
    const r = resultadoDeRuta({ bounds: {}, datos: { cajas: [{ etiqueta: 'Caja A' }, { etiqueta: 'Caja B', ultima: true }], total_clientes: 1 } });
    assert.equal(r.estado, 'dibujada');
    assert.equal(r.centrada, true);
    assert.equal(r.ultimoSalto, 'Caja B');
    assert.deepEqual(r.cortes, []);
});

test('ya encendida: lo dice', () => {
    assert.equal(resultadoDeRuta({ bounds: null, datos: {} }, { ya: true }).ya, true);
});

test('sin camino: devuelve el motivo', () => {
    const r = resultadoDeRuta({ error: true, motivo: 'No hay camino dibujado para esta ruta.' });
    assert.equal(r.estado, 'sin_camino');
    assert.match(r.motivo, /No hay camino/);
});

test('ruta incompleta: trae el corte', () => {
    const r = resultadoDeRuta({ bounds: {}, datos: { cajas: [], avisos: [{ motivo: 'Unión sin corte', ramas: 1, detalle: [{ caja: 'Caja X', hilo_id: 4 }] }] } });
    assert.equal(r.cortes[0], 'Caja X (hilo #4): Unión sin corte');
});

test('apagada o cargando no se confunden con dibujada', () => {
    assert.equal(resultadoDeRuta(null).estado, 'apagada');
    assert.equal(resultadoDeRuta({ cargando: true }).estado, 'cargando');
});
