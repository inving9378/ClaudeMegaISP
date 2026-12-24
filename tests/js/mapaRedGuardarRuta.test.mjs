// node --test tests/js/mapaRedGuardarRuta.test.mjs
// #3090: diálogo «Guardar ruta» — cuándo sale, sugerencia de zona/tramo y punteado de lo planeado.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    pideGuardar, tituloGuardar, dashDeElemento, puntoDelTrazo, sugerirZona, sugerirTramo, conDatosDeAlta, DASH_PLANEADO,
} from '../../resources/js/components/module/mapared/helper/guardarRuta.js';

// Cuadro genérico alrededor de (19, -99); GeoJSON va [lng, lat].
const zonas = [{ properties: { nombre: 'Zona A' }, geometry: { type: 'Polygon', coordinates: [[[-100, 18], [-98, 18], [-98, 20], [-100, 20], [-100, 18]]] } }];
const vecinos = [
    { coords: [{ lat: 19.0001, lng: -99 }, { lat: 19.01, lng: -99 }], data: { tramo: 'T-1', zona: 'Z-vecina' } },
    { coords: { lat: 19.0005, lng: -99 }, data: { tramo: 'T-2' } },
    { coords: [21.0, -99], data: { zona: 'Z-lejos' } },
];

test('solo los trazos de su geometría piden guardar', () => {
    assert.equal(pideGuardar('route', 'polyline'), true);
    assert.equal(pideGuardar('pole', 'marker'), true);
    assert.equal(pideGuardar('client', 'marker'), false);
    assert.equal(pideGuardar('region', 'polygon'), false);
    assert.equal(tituloGuardar('route'), 'Guardar ruta');
});

test('planeado punteado, construido sólido', () => {
    assert.equal(dashDeElemento({ classification: 'project' }), DASH_PLANEADO);
    assert.equal(dashDeElemento({ classification: 'network' }), null);
    assert.equal(dashDeElemento({}), null);
});

test('punto del trazo: marcador, línea y línea anidada', () => {
    const p = { lat: 19, lng: -99 };
    assert.deepEqual(puntoDelTrazo(p), p);
    assert.deepEqual(puntoDelTrazo([p, { lat: 20, lng: -99 }]), p);
    assert.deepEqual(puntoDelTrazo([[p]]), p);
    assert.deepEqual(puntoDelTrazo([19, -99]), p);
    assert.equal(puntoDelTrazo([]), null);
});

test('zona: primero la de cobertura; fuera de ella, la del vecino cercano', () => {
    const punto = { lat: 19, lng: -99 };
    assert.equal(sugerirZona(punto, zonas, vecinos), 'Zona A');
    assert.equal(sugerirZona(punto, [], vecinos), 'Z-vecina');
    assert.equal(sugerirZona({ lat: 25, lng: -99 }, zonas, vecinos), '');
});

test('tramo: el del elemento más cercano dentro de 100 m', () => {
    assert.equal(sugerirTramo({ lat: 19, lng: -99 }, vecinos), 'T-1');
    assert.equal(sugerirTramo({ lat: 19.0006, lng: -99 }, vecinos), 'T-2');
    assert.equal(sugerirTramo({ lat: 25, lng: -99 }, vecinos), '');
});

test('zona y tramo solo se agregan al alta del mismo tipo', () => {
    const extras = { dialog: 'route', zona: ' Zona A ', tramo: '' };
    assert.deepEqual(conDatosDeAlta({ dialog: 'route', data: { name: 'R' } }, extras).data, { name: 'R', zona: 'Zona A' });
    const editado = { id: 1, dialog: 'route', data: {} };
    assert.equal(conDatosDeAlta(editado, extras), editado);
    const otro = { dialog: 'pole', data: {} };
    assert.equal(conDatosDeAlta(otro, extras), otro);
});
