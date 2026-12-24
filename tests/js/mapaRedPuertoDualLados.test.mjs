// node --test tests/js/mapaRedPuertoDualLados.test.mjs
// #3143: estado de los lados A/B de un puerto dual.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { TAMANO_MIN_CUADRITO, esPuertoDual, estadoLadosDual } from '../../resources/js/components/module/mapared/helper/puertoDual.js';

const PUERTO = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';
const LIBRE = { ocupado: false, color: null, conexionId: null };
const conexion = (id, lado, extra = {}) => ({
    id, from_type: PUERTO, from_id: 10, to_type: PUERTO, to_id: 20 + id, color: '#22c55e', data: { dual: { par: 'p', lado } }, ...extra,
});

test('ambos lados ocupados, cada uno con el color de su fibra', () => {
    const r = estadoLadosDual({ id: 10 }, [conexion(1, 'A'), conexion(2, 'B', { color: '#3b82f6' })]);
    assert.deepEqual(r.A, { ocupado: true, color: '#22c55e', conexionId: 1 });
    assert.deepEqual(r.B, { ocupado: true, color: '#3b82f6', conexionId: 2 });
});

test('solo A', () => {
    const r = estadoLadosDual({ id: 10 }, [conexion(1, 'A')]);
    assert.equal(r.A.ocupado, true);
    assert.deepEqual(r.B, LIBRE);
});

test('solo B', () => {
    const r = estadoLadosDual({ id: 10 }, [conexion(2, 'B')]);
    assert.deepEqual(r.A, LIBRE);
    assert.equal(r.B.ocupado, true);
});

test('libre, también sin lista de conexiones', () => {
    assert.deepEqual(estadoLadosDual({ id: 10 }, []), { A: LIBRE, B: LIBRE });
    assert.deepEqual(estadoLadosDual({ id: 10 }, undefined), { A: LIBRE, B: LIBRE });
});

test('el puerto está en `to`', () => {
    const r = estadoLadosDual({ id: 10 }, [conexion(1, 'B', { from_id: 30, to_id: 10 })]);
    assert.equal(r.B.conexionId, 1);
    assert.deepEqual(r.A, LIBRE);
});

test('ignora otro puerto, otro tipo de extremo y conexiones sin lado dual', () => {
    const r = estadoLadosDual({ id: 10 }, [
        conexion(1, 'A', { from_id: 11 }),
        conexion(2, 'B', { from_type: 'App\\Otro', to_type: 'App\\Otro' }),
        conexion(3, 'A', { data: null }),
    ]);
    assert.deepEqual(r, { A: LIBRE, B: LIBRE });
});

test('ids como texto y como número', () => {
    assert.equal(estadoLadosDual({ id: '10' }, [conexion(1, 'A')]).A.ocupado, true);
    assert.equal(estadoLadosDual({ id: 10 }, [conexion('1', 'A', { from_id: '10' })]).A.conexionId, 1);
});

test('dual solo con transceiver dual y en equipo que no es organizador', () => {
    assert.equal(esPuertoDual('olt', { transceiver_modo: 'dual' }), true);
    assert.equal(esPuertoDual('olt', { transceiver_modo: 'simple' }), false);
    assert.equal(esPuertoDual('olt', {}), false);
    assert.equal(esPuertoDual('organizer', { transceiver_modo: 'dual' }), false);
    assert.equal(esPuertoDual('odf', { transceiver_modo: 'dual' }), false);
});

test('sin color en la conexión usa el del pulido del extremo ODF', () => {
    const sinColor = { color: null, conector_a: 'SC/APC', conector_b: 'SC/UPC' };
    // puerto en `from` → el ODF es `to` (conector_b); puerto en `to` → conector_a.
    assert.equal(estadoLadosDual({ id: 10 }, [conexion(1, 'A', sinColor)]).A.color, '#1e88e5');
    assert.equal(estadoLadosDual({ id: 10 }, [conexion(1, 'A', { ...sinColor, from_id: 30, to_id: 10 })]).A.color, '#2e9e44');
    assert.equal(estadoLadosDual({ id: 10 }, [conexion(1, 'A', { color: null })]).A.color, '#8a8f98');
});

test('cada cuadrito mide al menos 14 px a escala 1', () => {
    assert.ok(TAMANO_MIN_CUADRITO >= 14);
});
