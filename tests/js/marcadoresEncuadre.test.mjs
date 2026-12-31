// #3555 — pruebas de #2917 (marcadores solo del encuadre + margen, resto al mover el mapa).
// node --test tests/js/marcadoresEncuadre.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { separarPorEncuadre } from '../../resources/js/components/module/mapared/helper/marcadoresPorLotes.js';
import { puntoDe } from '../../resources/js/components/module/mapared/helper/geometriaNodo.js';

const lim = { sur: 0, oeste: 0, norte: 10, este: 10 };
const m = (id, lat, lng) => ({ id, key: `m${id}`, type: 'marker', coords: [lat, lng] });
const ids = (l) => l.map((n) => n.id);

test('con el puntoDe real: coords {lat,lng}, texto numérico y arreglo', () => {
    const nodos = [
        { id: 1, type: 'marker', coords: { lat: 5, lng: 5 } },
        { id: 2, type: 'marker', coords: ['5', '5'] },
        { id: 3, type: 'marker', coords: [80, 5] },
    ];
    const { visibles, resto } = separarPorEncuadre(nodos, lim, 0.5, puntoDe);
    assert.deepEqual(ids(visibles), [1, 2]);
    assert.deepEqual(ids(resto), [3]);
});

test('marcador sin punto válido (coords vacías, texto, null) nunca se difiere', () => {
    const nodos = [
        { id: 1, type: 'marker', coords: [] },
        { id: 2, type: 'marker', coords: ['x', 'y'] },
        { id: 3, type: 'marker', coords: null },
    ];
    const { visibles, resto } = separarPorEncuadre(nodos, lim, 0.5, puntoDe);
    assert.deepEqual(ids(visibles), [1, 2, 3]);
    assert.deepEqual(resto, []);
});

test('el margen es exacto: justo en el borde del margen entra, un poco más afuera no', () => {
    // margen 0.5 sobre 10 grados = 5 por lado → de -5 a 15
    const { visibles, resto } = separarPorEncuadre([m(1, 15, 5), m(2, 15.01, 5), m(3, -5, 5), m(4, -5.01, 5), m(5, 5, 15), m(6, 5, -5.01)], lim, 0.5, puntoDe);
    assert.deepEqual(ids(visibles), [1, 3, 5]);
    assert.deepEqual(ids(resto), [2, 4, 6]);
});

test('margen 0: solo lo que está dentro del encuadre; borde incluido', () => {
    const { visibles, resto } = separarPorEncuadre([m(1, 10, 10), m(2, 10.1, 5), m(3, 0, 0)], lim, 0, puntoDe);
    assert.deepEqual(ids(visibles), [1, 3]);
    assert.deepEqual(ids(resto), [2]);
});

test('partición completa: nada se pierde ni se duplica, orden relativo conservado', () => {
    const nodos = Array.from({ length: 500 }, (_, i) => m(i, (i * 7) % 40 - 15, (i * 13) % 40 - 15));
    const { visibles, resto } = separarPorEncuadre(nodos, lim, 0.5, puntoDe);
    assert.equal(visibles.length + resto.length, 500);
    assert.equal(new Set([...ids(visibles), ...ids(resto)]).size, 500);
    for (const l of [visibles, resto]) assert.deepEqual(ids(l), [...ids(l)].sort((a, b) => a - b));
    assert.ok(resto.length > 0 && visibles.length > 0);
});

test('sin encuadre (mapa aún no listo) o lista inválida: todo visible / vacío, sin lanzar', () => {
    const nodos = [m(1, 50, 50)];
    assert.deepEqual(ids(separarPorEncuadre(nodos, undefined, 0.5, puntoDe).visibles), [1]);
    assert.deepEqual(separarPorEncuadre(null, lim), { visibles: [], resto: [] });
    assert.deepEqual(separarPorEncuadre(undefined, null), { visibles: [], resto: [] });
});

test('mover el mapa: los pendientes que entran se agregan y los ya agregados no se quitan', () => {
    // Simula drawLayers (diferir) + moveend (pintarPendientes) del componente, con el helper real.
    const nodos = [m(1, 5, 5), m(2, 40, 5), m(3, 80, 5)];
    const pendientes = new Map();
    const pintados = new Set();
    let r = separarPorEncuadre(nodos, lim, 0.5, puntoDe);
    r.resto.forEach((o) => pendientes.set(o.key, o));
    r.visibles.forEach((o) => pintados.add(o.key));
    assert.deepEqual([...pintados], ['m1']);
    assert.equal(pendientes.size, 2);

    const lim2 = { sur: 35, oeste: 0, norte: 45, este: 10 }; // el usuario se desplaza hacia m2
    r = separarPorEncuadre([...pendientes.values()], lim2, 0.5, puntoDe);
    r.visibles.forEach((o) => { pendientes.delete(o.key); pintados.add(o.key); });
    assert.deepEqual([...pintados].sort(), ['m1', 'm2']); // m1 sigue ahí aunque ya no está en pantalla
    assert.deepEqual([...pendientes.keys()], ['m3']);

    const lim3 = { sur: 75, oeste: 0, norte: 85, este: 10 };
    r = separarPorEncuadre([...pendientes.values()], lim3, 0.5, puntoDe);
    r.visibles.forEach((o) => { pendientes.delete(o.key); pintados.add(o.key); });
    assert.equal(pendientes.size, 0);
    assert.equal(pintados.size, 3); // al final están los 3, ninguno se perdió
});

test('no muta la lista de entrada', () => {
    const nodos = [m(1, 5, 5), m(2, 99, 5)];
    const copia = JSON.stringify(nodos);
    separarPorEncuadre(nodos, lim, 0.5, puntoDe);
    assert.equal(JSON.stringify(nodos), copia);
});
