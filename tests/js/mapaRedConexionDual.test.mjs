// node --test tests/js/mapaRedConexionDual.test.mjs
// #2854: payload de POST /mapa-red/api/connections/dual (SFP dual → puertos A y B del ODF).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { armarPayloadDual } from '../../resources/js/components/module/mapared/helper/conexionDual.js';

test('caso feliz: arma el payload con ids numéricos', () => {
    const r = armarPayloadDual('5', { id: 10 }, { id: 21, element_id: 3 }, { id: 22, element_id: 3 });
    assert.deepEqual(r, { ok: true, payload: { layer_id: 5, puerto_id: 10, odf_a_id: 21, odf_b_id: 22 } });
});

test('acepta ids sueltos en vez de objetos', () => {
    const r = armarPayloadDual(1, 10, 21, 22);
    assert.equal(r.ok, true);
    assert.deepEqual(r.payload, { layer_id: 1, puerto_id: 10, odf_a_id: 21, odf_b_id: 22 });
});

test('falta el puerto A del ODF', () => {
    const r = armarPayloadDual(1, 10, null, 22);
    assert.equal(r.ok, false);
    assert.match(r.error, /ODF/);
});

test('falta el puerto B del ODF', () => {
    const r = armarPayloadDual(1, 10, 21, undefined);
    assert.equal(r.ok, false);
    assert.match(r.error, /ODF/);
});

test('A y B iguales se rechazan', () => {
    const r = armarPayloadDual(1, 10, { id: 21 }, { id: 21 });
    assert.equal(r.ok, false);
    assert.match(r.error, /distintos/);
});

test('A y B de ODF distinto se rechazan', () => {
    const r = armarPayloadDual(1, 10, { id: 21, element_id: 3 }, { id: 22, element_id: 4 });
    assert.equal(r.ok, false);
    assert.match(r.error, /mismo ODF/);
});

test('sin element_id no se puede comparar ODF y el payload pasa', () => {
    assert.equal(armarPayloadDual(1, 10, { id: 21 }, { id: 22, element_id: 4 }).ok, true);
});

test('falta la capa o el puerto del equipo', () => {
    assert.equal(armarPayloadDual(0, 10, 21, 22).ok, false);
    assert.equal(armarPayloadDual(1, null, 21, 22).ok, false);
});
