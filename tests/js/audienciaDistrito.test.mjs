// Campañas/Blaster (18-dic): el lugar va en cascada, distrito → zona → caja. La zona se repite en
// cada distrito (Z1 está en D1, D2 y D21), así que suelta siempre va con su distrito.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    filtrosDe, resumenAudiencia, nombreDistrito, nombreZona, nombreCaja,
} from '../../resources/js/components/module/cobranza/audiencia.js';

const activos = { estados: ['Activo'] };

test('nombreDistrito y nombreZona', () => {
    assert.equal(nombreDistrito('D1'), 'Distrito 1');
    assert.equal(nombreDistrito('D21'), 'Distrito 21');
    assert.equal(nombreDistrito('D1Z1'), '');
    assert.equal(nombreDistrito(null), '');
    // Suelta, la zona dice su distrito; donde el distrito ya está al lado, no.
    assert.equal(nombreZona('D2Z1'), 'Zona 1 · D2');
    assert.equal(nombreZona('D2Z1', false), 'Zona 1');
    assert.equal(nombreZona('D1W10', false), 'WiFi 10');
    assert.equal(nombreCaja('D1Z1C3'), 'Caja 3');
});

test('filtrosDe saca el distrito de la zona en campañas de antes del 18-dic', () => {
    assert.equal(filtrosDe({ audiencia: { estados: ['Activo'], zona: 'D2Z1' } }).distrito, 'D2');
    assert.equal(filtrosDe({ audiencia: { estados: ['Activo'], distrito: 'D21' } }).distrito, 'D21');
    assert.equal(filtrosDe({ audiencia: { estados: ['Activo'] } }).distrito, null);
    assert.equal(filtrosDe(null).distrito, null);
});

test('resumenAudiencia dice distrito, zona y caja sin repetir el distrito', () => {
    assert.equal(resumenAudiencia(activos, false, 1), 'Activos · todos los distritos');
    assert.equal(resumenAudiencia({ ...activos, distrito: 'D2' }, false, 1), 'Activos · Distrito 2');
    assert.equal(resumenAudiencia({ ...activos, distrito: 'D2', zona: 'D2Z1' }, false, 1), 'Activos · Distrito 2 · Zona 1');
    assert.equal(resumenAudiencia({ ...activos, distrito: 'D1', zona: 'D1Z1', caja: 'D1Z1C3' }, true, 1),
        'Activos · Distrito 1 · Zona 1 · Caja 3 · solo los que deben (1 día o más)');
    // Guardada antes del 18-dic: solo la zona.
    assert.equal(resumenAudiencia({ ...activos, zona: 'D1W10' }, false, 1), 'Activos · Distrito 1 · WiFi 10');
});
