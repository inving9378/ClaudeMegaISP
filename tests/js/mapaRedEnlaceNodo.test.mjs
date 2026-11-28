// node --test tests/js/mapaRedEnlaceNodo.test.mjs
// #2147: formato del enlace directo a un elemento del Mapa de Red.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { enlaceNodo } from '../../resources/js/components/module/mapared/helper/enlaceNodo.js';

const origen = 'http://mapa.test';
const nodo = (extra) => ({ id: 7, is_layer: true, classification: 'network', ...extra });

test('las cajas de empalme y de servicio van como caja:N', () => {
    for (const dialog of ['service_box', 'junction_box']) {
        assert.equal(enlaceNodo(origen, nodo({ dialog })), 'http://mapa.test/mapa-red?nodo=caja:7');
    }
});

test('los demás elementos conservan su classification', () => {
    assert.equal(enlaceNodo(origen, nodo({ dialog: 'site' })), 'http://mapa.test/mapa-red?nodo=network:7');
    assert.equal(
        enlaceNodo(origen, nodo({ dialog: 'route', classification: 'project' })),
        'http://mapa.test/mapa-red?nodo=project:7',
    );
});

test('sin elemento ubicable no hay enlace', () => {
    assert.equal(enlaceNodo(origen, null), null);
    assert.equal(enlaceNodo(origen, nodo({ dialog: 'service_box', is_layer: false })), null);
    assert.equal(enlaceNodo(origen, nodo({ dialog: 'service_box', id: null })), null);
    assert.equal(enlaceNodo(origen, nodo({ dialog: 'site', classification: null })), null);
});
