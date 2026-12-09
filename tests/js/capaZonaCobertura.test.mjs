// node --test tests/js/capaZonaCobertura.test.mjs
// #2529 (Z1): capa «Zona de cobertura» separada de «Cobertura Wi-Fi»; color por estado, borrador punteado.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
    CAPA_ZONA_COBERTURA, ZONA_COBERTURA_ENCENDIDA_POR_DEFECTO, COLOR_ZONA_POR_DEFECTO, colorZona, estiloZona,
    zonasVisibles, popupZona, poligonoDesdeGeometria, poligonoDesdeLatLngs, latLngsDesdePoligono, cuadroAlrededor,
} from '../../resources/js/components/module/mapared/helper/capaZonaCobertura.js';
import { CAPA_COBERTURA_WIFI } from '../../resources/js/components/module/mapared/helper/capaCoberturaWifi.js';

test('casilla propia, distinta de la Wi-Fi', () => {
    assert.equal(CAPA_ZONA_COBERTURA.label, 'Zona de cobertura');
    assert.notEqual(CAPA_ZONA_COBERTURA.key, CAPA_COBERTURA_WIFI.key);
    assert.equal(ZONA_COBERTURA_ENCENDIDA_POR_DEFECTO, false);
    const vue = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');
    assert.match(vue, /\{ \.\.\.CAPA_ZONA_COBERTURA, dialogs: \[\] \}/);
    assert.match(vue, /\{ \.\.\.CAPA_COBERTURA_WIFI, dialogs: \[\] \}/);
});

test('color por estado: con servicio usa el de la zona (azul por defecto)', () => {
    assert.equal(COLOR_ZONA_POR_DEFECTO, '#1E88E5');
    assert.equal(colorZona({ estado: 'con_servicio' }), '#1E88E5');
    assert.equal(colorZona({ estado: 'con_servicio', color: '#00FF00' }), '#00FF00');
    assert.equal(colorZona({ estado: 'en_construccion', color: '#00FF00' }), '#FB8C00');
    assert.equal(colorZona({ estado: 'sin_servicio' }), '#9E9E9E');
    assert.equal(colorZona({ color: 'rojo' }), '#1E88E5');
});

test('borrador punteado, publicada sólida, relleno suave', () => {
    assert.equal(estiloZona({ publicada: false }).dashArray, '6 6');
    assert.equal(estiloZona({ publicada: true }).dashArray, null);
    assert.ok(estiloZona({}).fillOpacity <= 0.2);
});

test('quien no administra solo ve publicadas', () => {
    const f = [{ properties: { id: 1, publicada: true } }, { properties: { id: 2, publicada: false } }];
    assert.deepEqual(zonasVisibles(f, false).map((x) => x.properties.id), [1]);
    assert.equal(zonasVisibles(f, true).length, 2);
    assert.deepEqual(zonasVisibles(null, true), []);
});

test('popup escapa el nombre y marca el borrador', () => {
    const html = popupZona({ nombre: '<b>x</b>', estado: 'sin_servicio', publicada: false });
    assert.match(html, /&lt;b&gt;x&lt;\/b&gt;/);
    assert.match(html, /Sin servicio/);
    assert.match(html, /Borrador/);
});

test('geometría GeoJSON → anillo o partes [lat,lng] sin cierre', () => {
    const poly = { type: 'Polygon', coordinates: [[[-99, 19], [-98, 19], [-98, 20], [-99, 19]]] };
    assert.deepEqual(poligonoDesdeGeometria(poly), [[19, -99], [19, -98], [20, -98]]);
    const multi = { type: 'MultiPolygon', coordinates: [poly.coordinates, [[[-97, 19], [-96, 19], [-96, 20], [-97, 19]]]] };
    const partes = poligonoDesdeGeometria(multi);
    assert.equal(partes.length, 2);
    assert.deepEqual(partes[1][0], [19, -97]);
    assert.equal(poligonoDesdeGeometria(null), null);
});

test('latlngs de Leaflet ↔ formato de la API', () => {
    const p = (lat, lng) => ({ lat, lng });
    assert.deepEqual(poligonoDesdeLatLngs([[p(1, 2), p(3, 4), p(5, 6)]]), [[1, 2], [3, 4], [5, 6]]);
    assert.equal(poligonoDesdeLatLngs([[p(1, 2), p(3, 4), p(5, 6)]], [[p(1, 2)]]).length, 3);
    const multi = [[[p(1, 2), p(3, 4), p(5, 6)]], [[p(7, 8), p(9, 10), p(11, 12)]]];
    assert.equal(poligonoDesdeLatLngs(multi).length, 2);
    const anillo = [[1, 2], [3, 4], [5, 6]];
    assert.deepEqual(latLngsDesdePoligono(anillo), anillo);
    assert.deepEqual(latLngsDesdePoligono([anillo, anillo]), [[anillo], [anillo]]);
});

test('cuadro inicial de una zona nueva', () => {
    const c = cuadroAlrededor(19.7, -99.0, 300);
    assert.equal(c.length, 4);
    assert.ok(c[0][0] > 19.7 && c[2][0] < 19.7);
});
