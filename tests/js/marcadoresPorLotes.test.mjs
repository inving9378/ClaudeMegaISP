// node --test tests/js/marcadoresPorLotes.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { marcadoresPorLotes, TAM_LOTE } from '../../resources/js/components/module/mapared/helper/marcadoresPorLotes.js';

const lista = (n) => Array.from({ length: n }, (_, i) => ({ id: i }));

test('lotes del tamaño pedido, el último con el resto', () => {
    const lotes = marcadoresPorLotes(lista(10), 4);
    assert.deepEqual(lotes.map((l) => l.length), [4, 4, 2]);
});

test('conserva el orden y al final están todos', () => {
    const entrada = lista(1000);
    const plano = marcadoresPorLotes(entrada).flat();
    assert.equal(plano.length, 1000);
    assert.deepEqual(plano, entrada);
});

test('por defecto lotes de 300', () => {
    assert.equal(TAM_LOTE, 300);
    assert.deepEqual(marcadoresPorLotes(lista(650)).map((l) => l.length), [300, 300, 50]);
});

test('vacío, no-arreglo y tamaño inválido', () => {
    assert.deepEqual(marcadoresPorLotes([]), []);
    assert.deepEqual(marcadoresPorLotes(null), []);
    assert.equal(marcadoresPorLotes(lista(5), 0).length, 1);
});

import { separarPorEncuadre } from '../../resources/js/components/module/mapared/helper/marcadoresPorLotes.js';

test('separarPorEncuadre: visibles con margen, resto aparte, no-marcadores siempre visibles', () => {
    const lim = { sur: 0, oeste: 0, norte: 10, este: 10 };
    const p = (c) => (Array.isArray(c) ? c : null);
    const m = (id, lat, lng) => ({ id, type: 'marker', coords: [lat, lng] });
    const nodos = [m(1, 5, 5), m(2, 14, 5), m(3, 30, 5), { id: 4, type: 'polyline', coords: [[1, 1]] }, { id: 5, type: 'marker', coords: null }];
    const { visibles, resto } = separarPorEncuadre(nodos, lim, 0.5, p);
    assert.deepEqual(visibles.map((n) => n.id), [1, 2, 4, 5]);
    assert.deepEqual(resto.map((n) => n.id), [3]);
    assert.deepEqual(separarPorEncuadre(nodos, null).resto, []);
});

test('sin pérdida ni duplicados con 2500 marcadores (ids únicos)', () => {
    const entrada = lista(2500);
    const lotes = marcadoresPorLotes(entrada);
    assert.equal(lotes.length, 9);
    assert.ok(lotes.slice(0, -1).every((l) => l.length === TAM_LOTE));
    const ids = lotes.flat().map((m) => m.id);
    assert.equal(new Set(ids).size, 2500);
    assert.deepEqual(ids, entrada.map((m) => m.id));
});

test('múltiplo exacto del lote no deja un lote vacío al final', () => {
    assert.deepEqual(marcadoresPorLotes(lista(600)).map((l) => l.length), [300, 300]);
    assert.deepEqual(marcadoresPorLotes(lista(300)).map((l) => l.length), [300]);
    assert.deepEqual(marcadoresPorLotes(lista(1)).map((l) => l.length), [1]);
});

test('no muta la entrada y los lotes son copias de arreglo', () => {
    const entrada = lista(7);
    const copia = [...entrada];
    const lotes = marcadoresPorLotes(entrada, 3);
    assert.deepEqual(entrada, copia);
    lotes[0].pop();
    assert.equal(entrada.length, 7);
    assert.equal(marcadoresPorLotes(entrada, 3)[0].length, 3);
});

test('tamaños inválidos caen al lote por defecto', () => {
    for (const t of [0, -5, 2.5, NaN, '10', null]) {
        const lotes = marcadoresPorLotes(lista(650), t === null ? undefined : t);
        assert.deepEqual(lotes.map((l) => l.length), [300, 300, 50], `tam=${String(t)}`);
    }
    assert.deepEqual(marcadoresPorLotes(undefined), []);
    assert.deepEqual(marcadoresPorLotes({ length: 3 }), []);
});

test('separarPorEncuadre: borde exacto cuenta como dentro y el orden se conserva', () => {
    const lim = { sur: 0, oeste: 0, norte: 10, este: 10 };
    const puntoDe = (c) => (Array.isArray(c) ? c : null);
    const m = (id, lat, lng) => ({ id, type: 'marker', coords: [lat, lng] });
    const nodos = [m(1, 10, 10), m(2, 10.01, 10), m(3, 0, 0), m(4, 5, 5)];
    const { visibles, resto } = separarPorEncuadre(nodos, lim, 0, puntoDe);
    assert.deepEqual(visibles.map((n) => n.id), [1, 3, 4]);
    assert.deepEqual(resto.map((n) => n.id), [2]);
});

test('separarPorEncuadre: margen mayor atrapa más, no pierde ni duplica, lista inválida', () => {
    const lim = { sur: 0, oeste: 0, norte: 10, este: 10 };
    const puntoDe = (c) => (Array.isArray(c) ? c : null);
    const m = (id, lat) => ({ id, type: 'marker', coords: [lat, 5] });
    const nodos = [m(1, 12), m(2, 16), m(3, -4)];
    const a = separarPorEncuadre(nodos, lim, 0.5, puntoDe);
    assert.deepEqual(a.visibles.map((n) => n.id), [1, 3]);
    assert.deepEqual(a.resto.map((n) => n.id), [2]);
    assert.equal(a.visibles.length + a.resto.length, nodos.length);
    const b = separarPorEncuadre(nodos, lim, 1, puntoDe);
    assert.deepEqual(b.resto, []);
    assert.deepEqual(separarPorEncuadre(null, lim), { visibles: [], resto: [] });
    assert.deepEqual(separarPorEncuadre(undefined, null), { visibles: [], resto: [] });
});
