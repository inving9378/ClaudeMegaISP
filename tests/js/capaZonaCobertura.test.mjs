// node --test tests/js/capaZonaCobertura.test.mjs
// #2529 (Z1): capa «Zona de cobertura» separada de «Cobertura Wi-Fi»; color por estado, borrador punteado.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
    CAPA_ZONA_COBERTURA, ZONA_COBERTURA_ENCENDIDA_POR_DEFECTO, PANE_ZONAS_COBERTURA, COLOR_ZONA_POR_DEFECTO, colorZona, estiloZona,
    zonasVisibles, zonasDeRutas, puntoEnZona, popupZona, poligonoDesdeGeometria, poligonoDesdeLatLngs, latLngsDesdePoligono, cuadroAlrededor,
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

test('el mapa de trabajo solo pinta publicadas, administre o no (#2684)', () => {
    const f = [{ properties: { id: 1, publicada: true } }, { properties: { id: 2, publicada: false } }];
    assert.deepEqual(zonasVisibles(f).map((x) => x.properties.id), [1]);
    assert.deepEqual(zonasVisibles(null), []);
});

test('con ruta encendida solo las zonas que contienen sus puntos (#2684)', () => {
    const cuadro = (x0, y0) => ({ type: 'Polygon', coordinates: [[[x0, y0], [x0 + 1, y0], [x0 + 1, y0 + 1], [x0, y0 + 1], [x0, y0]]] });
    const f = [
        { properties: { id: 1 }, geometry: cuadro(0, 0) },
        { properties: { id: 2 }, geometry: cuadro(5, 5) },
        { properties: { id: 3 }, geometry: { type: 'MultiPolygon', coordinates: [cuadro(10, 10).coordinates] } },
    ];
    // puntos [lat, lng]
    assert.deepEqual(zonasDeRutas(f, { activo: true, puntos: [[0.5, 0.5]] }).map((x) => x.properties.id), [1]);
    assert.deepEqual(zonasDeRutas(f, { activo: true, puntos: [[10.5, 10.5], [5.5, 5.5]] }).map((x) => x.properties.id), [2, 3]);
    assert.deepEqual(zonasDeRutas(f, { activo: true, puntos: [] }), []);
    assert.equal(zonasDeRutas(f, { activo: false, puntos: [] }).length, 3);
    const conHueco = { type: 'Polygon', coordinates: [[[0, 0], [4, 0], [4, 4], [0, 4], [0, 0]], [[1, 1], [2, 1], [2, 2], [1, 2], [1, 1]]] };
    assert.equal(puntoEnZona(conHueco, [1.5, 1.5]), false);
    assert.equal(puntoEnZona(conHueco, [3, 3]), true);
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

// #3113: las zonas no tapan ni roban el clic a las rutas (pane propio bajo overlayPane y sin eventos).
test('las zonas van debajo de los trazos y sin eventos', () => {
    assert.ok(PANE_ZONAS_COBERTURA.zIndex < 400, 'debajo de overlayPane (rutas en canvas)');
    assert.ok(PANE_ZONAS_COBERTURA.zIndex > 381, 'arriba de «Cobertura vendible»');
    const vue = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');
    assert.match(vue, /pane: PANE_ZONAS_COBERTURA\.nombre[^\n]*\n\s*interactive: false,/);
    assert.match(vue, /paneZonas\.style\.pointerEvents = "none"/);
    const e = estiloZona({ publicada: true }); // relleno y borde de siempre
    assert.equal(e.weight, 2);
    assert.equal(e.fillOpacity, 0.12);
});

test('#2677: con clientes encendidos la zona sale de los clientes, no de las cajas del trayecto', () => {
    const vue = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');
    assert.match(vue, /Object\.keys\(clientesEncendidos\.value \?\? \{\}\)\.length \? Object\.values\(clientesEncendidos\.value\) : Object\.values\(puntosEncendidos\.value/);
});
