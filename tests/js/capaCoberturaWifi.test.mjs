// node --test tests/js/capaCoberturaWifi.test.mjs
// #2523: la capa «cobertura» se llama «Cobertura Wi-Fi» y nace apagada; la key interna no cambia.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
    CAPA_COBERTURA_WIFI, COBERTURA_WIFI_ENCENDIDA_POR_DEFECTO,
} from '../../resources/js/components/module/mapared/helper/capaCoberturaWifi.js';

test('rótulo «Cobertura Wi-Fi» con la key interna de siempre', () => {
    assert.equal(CAPA_COBERTURA_WIFI.label, 'Cobertura Wi-Fi');
    assert.equal(CAPA_COBERTURA_WIFI.key, 'cobertura');
});

test('nace apagada', () => {
    assert.equal(COBERTURA_WIFI_ENCENDIDA_POR_DEFECTO, false);
});

test('el mapa usa la capa del helper y deja libre «Zona de cobertura»', () => {
    const vue = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');
    assert.match(vue, /\{ \.\.\.CAPA_COBERTURA_WIFI, dialogs: \[\] \}/);
    assert.match(vue, /cobertura: COBERTURA_WIFI_ENCENDIDA_POR_DEFECTO/);
    assert.doesNotMatch(vue, /label: "Cobertura"/);
    assert.doesNotMatch(vue, /Zona de cobertura/);
});

// #2525: radio de dibujo propio («Radio de señal (m)», 30 m) separado de la consulta vendible.
import {
    RADIO_SENAL_INICIAL_M, normalizarRadioSenal, centroDeCobertura, COLOR_COBERTURA_WIFI,
} from '../../resources/js/components/module/mapared/helper/capaCoberturaWifi.js';

test('radio de señal inicial 30 m y normalizado', () => {
    assert.equal(RADIO_SENAL_INICIAL_M, 30);
    assert.equal(normalizarRadioSenal('45'), 45);
    assert.equal(normalizarRadioSenal('abc'), 30);
    assert.equal(normalizarRadioSenal(0), 30);
    assert.equal(normalizarRadioSenal(2), 5);
    assert.equal(normalizarRadioSenal(999999), 5000);
    assert.equal(COLOR_COBERTURA_WIFI, '#1E88E5');
});

test('centro de un polígono cerrado del servidor = centro de la NAP', () => {
    const lat = 19.5, lng = -99.1, r = 0.002;
    const anillo = [];
    for (let i = 0; i < 32; i++) {
        const t = (2 * Math.PI * i) / 32;
        anillo.push([lng + r * Math.cos(t), lat + r * Math.sin(t)]);
    }
    anillo.push(anillo[0]);
    const c = centroDeCobertura({ geometry: { type: 'Polygon', coordinates: [anillo] } });
    assert.ok(Math.abs(c.lat - lat) < 1e-9 && Math.abs(c.lng - lng) < 1e-9);
    assert.deepEqual(centroDeCobertura({ geometry: { type: 'Point', coordinates: [lng, lat] } }), { lat, lng });
    assert.equal(centroDeCobertura({}), null);
});

test('el mapa dibuja círculos con el radio visual y ofrece el campo en Capas', () => {
    const vue = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');
    assert.match(vue, /Radio de señal \(m\)/);
    assert.match(vue, /radius: radioSenalM\.value/);
    assert.doesNotMatch(vue, /#00c853/);
});
