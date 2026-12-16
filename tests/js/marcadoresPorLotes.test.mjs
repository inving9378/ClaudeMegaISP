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
