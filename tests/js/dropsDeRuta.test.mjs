// node --test tests/js/dropsDeRuta.test.mjs
// #3051: drops caja→cliente de una ruta encendida (estimados, con tope por lote). Datos ficticios.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { readFileSync } from 'node:fs';

registerHooks({
    resolve(spec, context, nextResolve) {
        const deMapared = context.parentURL?.includes('/mapared/helper/');
        return nextResolve(deMapared && spec.startsWith('.') && !spec.endsWith('.js') ? `${spec}.js` : spec, context);
    },
    load(url, context, nextLoad) {
        return nextLoad(url, url.includes('/mapared/helper/') ? { ...context, format: 'module' } : context);
    },
});
const { dropsDeRuta } = await import('../../resources/js/components/module/mapared/helper/rutasEncendidasMapa.js');

const datos = {
    cajas: [
        { id: 1, posicion: { lat: 10, lng: 20 }, cliente_ids: [100, 101, 102] },
        { id: 2, posicion: { lat: 11, lng: 21 }, cliente_ids: [200] },
        { id: 3, cliente_ids: [300] },
    ],
    clientes_mapa: [{ id: 100, lat: 10.1, lng: 20.1 }, { id: 200, lat: 11.1, lng: 21.1 }, { id: 300, lat: 1, lng: 1 }],
};

test('une cada caja con sus clientes que tienen ubicación', () => {
    const r = dropsDeRuta(datos);
    assert.equal(r.total, 2);
    assert.equal(r.omitidos, 0);
    assert.deepEqual(r.drops[0].coords, [[10, 20], [10.1, 20.1]]);
    assert.ok(r.drops.every((d) => d.estimado));
});

test('sin datos no revienta', () => {
    assert.deepEqual(dropsDeRuta(null), { drops: [], total: 0, omitidos: 0 });
});

test('el tope corta el dibujo y avisa cuántos faltan', () => {
    const r = dropsDeRuta(datos, 1);
    assert.equal(r.drops.length, 1);
    assert.equal(r.omitidos, 1);
});

test('usa el camino por postes del servidor y deja recta a los demás', () => {
    const coords = [[10, 20], [10.05, 20.05], [10.1, 20.1]];
    const r = dropsDeRuta({ ...datos, drops_ruta: [{ caja: 1, cliente: 100, coords }] });
    assert.deepEqual(r.drops[0].coords, coords);
    assert.deepEqual(r.drops[1].coords, [[11, 21], [11.1, 21.1]]);
    // #4366 — la recta de respaldo va marcada «sin poste»; la de postes no
    assert.equal(r.drops[0].sin_poste, false);
    assert.equal(r.drops[1].sin_poste, true);
});
