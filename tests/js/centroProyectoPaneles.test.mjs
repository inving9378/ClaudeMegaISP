// node --test tests/js/centroProyectoPaneles.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { PANELES, cargarPanel, cargarPaneles, esVacio, horaActualizado } from '../../resources/js/components/module/centroproyecto/helper/cargarPaneles.js';

const ok = (cuerpo) => async () => ({ ok: true, json: async () => cuerpo });

test('un fallo seguido de un éxito: error y luego listo al reintentar', async () => {
    const roto = async () => ({ ok: false, status: 500, json: async () => ({}) });
    assert.deepEqual(await cargarPanel(PANELES[0], roto), { estado: 'error', datos: null });
    const r = await cargarPanel(PANELES[0], ok({ disco: 40 }));
    assert.deepEqual(r, { estado: 'listo', datos: { disco: 40 } });
});

test('red caída, {error:true} y vacío', async () => {
    const caida = async () => { throw new Error('red'); };
    assert.equal((await cargarPanel(PANELES[1], caida)).estado, 'error');
    assert.equal((await cargarPanel(PANELES[1], ok({ error: true }))).estado, 'error');
    assert.equal((await cargarPanel(PANELES[1], ok([]))).estado, 'vacio');
    assert.ok(esVacio({}) && esVacio(null) && !esVacio({ a: 0 }));
});

test('cargarPaneles marca cargando y termina cada panel; claves limita', async () => {
    const eventos = [];
    await cargarPaneles((k, e) => eventos.push([k, e.estado]), { fetchFn: ok({ n: 1 }) });
    assert.equal(eventos.length, PANELES.length * 2);
    assert.deepEqual(eventos.filter(([, e]) => e === 'listo').length, PANELES.length);
    const solo = [];
    await cargarPaneles((k) => solo.push(k), { fetchFn: ok({ n: 1 }), claves: ['kpis'] });
    assert.deepEqual(solo, ['kpis', 'kpis']);
});

test('hora con dos dígitos', () => {
    assert.equal(horaActualizado(new Date(2026, 0, 1, 9, 5)), 'Actualizado a las 09:05');
});
