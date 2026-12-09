// node --test tests/js/capaCoberturaVendible.test.mjs
// #2691: capa «Cobertura vendible» con radio visual propio (300 m), apagada por defecto.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
    CAPA_COBERTURA_VENDIBLE, COBERTURA_VENDIBLE_ENCENDIDA_POR_DEFECTO,
    RADIO_VENDIBLE_INICIAL_M, RADIO_VENDIBLE_MIN_M, RADIO_VENDIBLE_MAX_M,
    normalizarRadioVendible, centrosVendibles, COLOR_COBERTURA_VENDIBLE,
} from '../../resources/js/components/module/mapared/helper/capaCoberturaVendible.js';
import { CAPA_COBERTURA_WIFI } from '../../resources/js/components/module/mapared/helper/capaCoberturaWifi.js';

test('rótulo y key propios, distintos de la Wi-Fi', () => {
    assert.equal(CAPA_COBERTURA_VENDIBLE.label, 'Cobertura vendible');
    assert.equal(CAPA_COBERTURA_VENDIBLE.key, 'coberturaVendible');
    assert.notEqual(CAPA_COBERTURA_VENDIBLE.key, CAPA_COBERTURA_WIFI.key);
});

test('nace apagada', () => {
    assert.equal(COBERTURA_VENDIBLE_ENCENDIDA_POR_DEFECTO, false);
});

test('radio inicial 300 m, entre 50 y 1000', () => {
    assert.equal(RADIO_VENDIBLE_INICIAL_M, 300);
    assert.equal(RADIO_VENDIBLE_MIN_M, 50);
    assert.equal(RADIO_VENDIBLE_MAX_M, 1000);
});

test('normalizarRadioVendible acota y redondea', () => {
    assert.equal(normalizarRadioVendible('250'), 250);
    assert.equal(normalizarRadioVendible(10), 50);
    assert.equal(normalizarRadioVendible(5000), 1000);
    assert.equal(normalizarRadioVendible(299.6), 300);
    assert.equal(normalizarRadioVendible(''), 300);
    assert.equal(normalizarRadioVendible('abc'), 300);
    assert.equal(normalizarRadioVendible(-3), 300);
});

test('centrosVendibles toma el centro de cada NAP y descarta lo inválido', () => {
    const features = [
        { geometry: { type: 'Point', coordinates: [-99, 19] } },
        { geometry: { type: 'Polygon', coordinates: [[[0, 0], [2, 0], [2, 2], [0, 2], [0, 0]]] } },
        { geometry: null },
    ];
    assert.deepEqual(centrosVendibles(features), [{ lat: 19, lng: -99 }, { lat: 1, lng: 1 }]);
    assert.deepEqual(centrosVendibles(null), []);
});

test('azul, sin morado', () => {
    assert.equal(COLOR_COBERTURA_VENDIBLE, '#1E88E5');
});

test('el mapa registra la capa, su radio propio y no interactivo', () => {
    const vue = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');
    assert.match(vue, /\{ \.\.\.CAPA_COBERTURA_VENDIBLE, dialogs: \[\] \}/);
    assert.match(vue, /coberturaVendible: COBERTURA_VENDIBLE_ENCENDIDA_POR_DEFECTO/);
    assert.match(vue, /Radio vendible \(m\)/);
    assert.match(vue, /interactive: false/);
});
