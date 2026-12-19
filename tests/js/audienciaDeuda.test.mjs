// node --test tests/js/audienciaDeuda.test.mjs
// La deuda de «A quién se le llama» de Campañas (18-dic): todos, los que deben o los que no deben,
// y que una campaña nueva abra sin filtros (resources/js/components/module/cobranza/audiencia.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    ESTADOS_CLIENTE, ESTADOS_NUEVA, ESTADOS_POR_OMISION, DEUDAS, deudaDe, textoDeuda, filtrosDe, resumenAudiencia,
} from '../../resources/js/components/module/cobranza/audiencia.js';

test('una campaña nueva abre con todos los estados; una vieja sin estados sigue como antes', () => {
    assert.deepEqual(ESTADOS_NUEVA, Object.keys(ESTADOS_CLIENTE));
    assert.deepEqual(filtrosDe({ audiencia: null }).estados, ESTADOS_POR_OMISION);
});

test('tres opciones de deuda, y «los que deben» gana a «no deben»', () => {
    assert.deepEqual(Object.keys(DEUDAS), ['todos', 'deben', 'no_deben']);
    assert.equal(deudaDe(false, false), 'todos');
    assert.equal(deudaDe(true, false), 'deben');
    assert.equal(deudaDe(false, true), 'no_deben');
    assert.equal(deudaDe(true, true), 'deben');
});

test('filtrosDe lee no_deben de la campaña guardada', () => {
    assert.equal(filtrosDe({ audiencia: { estados: ['Activo'], no_deben: true } }).no_deben, true);
    assert.equal(filtrosDe({ audiencia: { estados: ['Activo'] } }).no_deben, false);
    assert.equal(filtrosDe(null).no_deben, false);
});

test('el resumen dice la deuda elegida', () => {
    assert.equal(textoDeuda(false, false, 1), '');
    assert.equal(textoDeuda(true, false, 1), 'solo los que deben (1 día o más)');
    assert.equal(textoDeuda(false, true, 30), 'solo los que no deben (ninguna factura vencida hace 30 días o más)');
    assert.equal(textoDeuda(false, true, 0), 'solo los que no deben');

    const todos = { estados: ['Activo', 'Bloqueado', 'Inactivo'] };
    assert.equal(resumenAudiencia(todos, false, 1), 'Activos, Bloqueados y Inactivos · todos los distritos');
    assert.equal(resumenAudiencia({ ...todos, no_deben: true }, false, 1),
        'Activos, Bloqueados y Inactivos · todos los distritos · solo los que no deben (ninguna factura vencida hace 1 día o más)');
    assert.equal(resumenAudiencia({ ...todos, no_deben: true }, true, 1),
        'Activos, Bloqueados y Inactivos · todos los distritos · solo los que deben (1 día o más)');
});
