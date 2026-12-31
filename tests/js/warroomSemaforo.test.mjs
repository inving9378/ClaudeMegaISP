// node --test tests/js/warroomSemaforo.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { semaforo } from '../../resources/js/components/module/warroom/utils.js';

test('sin meta no cambia nada', () => {
    assert.equal(semaforo(10, null), null);
    assert.equal(semaforo(10, {}), null);
    assert.equal(semaforo(10, { objetivo: null }), null);
    assert.equal(semaforo(null, { objetivo: 10 }), null);
});
test('subir es mejor', () => {
    assert.equal(semaforo(10, { objetivo: 10 }), 'verde');
    assert.equal(semaforo(8, { objetivo: 10 }), 'ambar');
    assert.equal(semaforo(7, { objetivo: 10 }), 'rojo');
});
test('bajar es mejor', () => {
    const m = { objetivo: 50, menor_mejor: true };
    assert.equal(semaforo(50, m), 'verde');
    assert.equal(semaforo(60, m), 'ambar');
    assert.equal(semaforo(61, m), 'rojo');
});
