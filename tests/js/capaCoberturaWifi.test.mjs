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
    ZOOM_MIN_COBERTURA_WIFI, puntosWifiVisibles, paradasDegradado, radioEnPixeles,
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

test('el mapa pide los clientes con ONU, dibuja en un solo canvas y ofrece el campo en Capas', () => {
    const vue = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');
    assert.match(vue, /Radio de señal \(m\)/);
    assert.match(vue, /crearCapaCoberturaWifi\(L\)/);
    assert.match(vue, /getCoberturaWifi\(\)/);
    assert.match(vue, /watch\(\[clientesFiltrados, radioSenalM\], pintarCobertura\)/);
    assert.match(vue, /cobertura: ZOOM_MIN_COBERTURA_WIFI/);
    assert.doesNotMatch(vue, /#00c853/);
});

// #2682: círculo por cliente con ONU, con degradado.
test('desde el zoom de Clientes', () => {
    assert.equal(ZOOM_MIN_COBERTURA_WIFI, 17);
});

test('solo lo visible, del filtro de rutas y con tope', () => {
    const puntos = [
        { key: 'client-1', lat: 19.5, lng: -99.1, en_linea: true },
        { key: 'client-2', lat: 19.6, lng: -99.1, en_linea: true },
        { key: 'client-3', lat: 19.5001, lng: -99.1001, en_linea: false },
        { key: 'client-4', lat: NaN, lng: -99.1 },
    ];
    const recuadro = { sur: 19.49, norte: 19.51, oeste: -99.11, este: -99.09 };
    assert.deepEqual(puntosWifiVisibles(puntos, { recuadro }).map((p) => p.key), ['client-1', 'client-3']);
    assert.deepEqual(puntosWifiVisibles(puntos, { recuadro, filtro: new Set(['client-3']) }).map((p) => p.key), ['client-3']);
    assert.equal(puntosWifiVisibles(puntos, { recuadro, tope: 1 }).length, 1);
    assert.deepEqual(puntosWifiVisibles(null), []);
});

test('degradado azul que se desvanece; la ONU fuera de línea, tenue', () => {
    const on = paradasDegradado(true);
    const off = paradasDegradado(false);
    assert.equal(on.at(-1)[1], 'rgba(30, 136, 229, 0)');
    const alfa = (c) => Number(c.match(/, ([\d.]+)\)$/)[1]);
    assert.ok(alfa(off[0][1]) < alfa(on[0][1]));
});

test('metros a píxeles con la proyección del mapa', () => {
    const mapa = { latLngToContainerPoint: ([lat, lng]) => ({ x: lng * 1e5, y: -lat * 1e5 }) };
    assert.ok(Math.abs(radioEnPixeles(mapa, 19.5, -99.1, 111.32) - 100) < 1e-6);
});
