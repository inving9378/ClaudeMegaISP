// node --test tests/js/mapaRedConexionDualOpciones.test.mjs
// #2908: opciones del diálogo «Conectar al ODF» (solo libres, solo ODF, A ≠ B, texto de conectado).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { opcionesOdfDual, opcionesParaB, textoConectadoDual } from '../../resources/js/components/module/mapared/helper/conexionDual.js';

const M = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';
const equipos = [
    { id: 1, type: 'switch', name: 'SW', ports: [{ id: 10, name: '2' }] },
    { id: 2, type: 'organizer', name: 'ODF 1', ports: [{ id: 21, name: '1' }, { id: 22, name: '2' }, { id: 23, name: '3' }, { id: 24, name: '4' }] },
    { id: 3, type: 'organizer', name: 'ODF 2', ports: [{ id: 31, name: '1' }] },
];

test('solo puertos libres de ODF (no del switch ni ocupados)', () => {
    const con = [{ from_type: M, from_id: 21, to_type: M, to_id: 99 }];
    const o = opcionesOdfDual(equipos, con);
    assert.deepEqual(o.map((x) => x.id), [22, 23, 24, 31]);
    assert.equal(o[0].label, 'ODF 1 · puerto 2');
});

test('también mira equipos anidados', () => {
    const o = opcionesOdfDual([{ id: 9, type: 'rack', devices: equipos }], []);
    assert.equal(o.length, 5);
});

test('B: distinto de A y del mismo ODF', () => {
    const o = opcionesOdfDual(equipos, []);
    assert.deepEqual(opcionesParaB(o, 22).map((x) => x.id), [21, 23, 24]);
});

test('texto de conectado con A y B', () => {
    const con = [
        { from_type: M, from_id: 10, to_type: M, to_id: 23 },
        { from_type: M, from_id: 10, to_type: M, to_id: 24 },
    ];
    assert.equal(textoConectadoDual(10, equipos, con), 'Conectado a ODF 1: A=3, B=4');
    assert.equal(textoConectadoDual(10, equipos, []), null);
});
