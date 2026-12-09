// node --test tests/js/mapaRedMarcadaAMano.test.mjs
// #2508: con ruta encendida, lo marcado a mano (no por la ruta) que se dibuja fuera de ella lleva el rótulo «marcada a mano».
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { marcadaAMano } from '../../resources/js/components/module/mapared/helper/permitidoMapa.js';

const estado = { marcados: new Set(['layer-1', 'layer-2', 'layer-3']), porRuta: new Set(['layer-2']), hayRutas: true };

test('troncal marcada a mano con ruta encendida: lleva el rótulo', () => {
    assert.equal(marcadaAMano({ key: 'layer-1', dialog: 'route' }, estado), true);
});

test('marcada por la ruta, sin marcar o sin rutas: sin rótulo', () => {
    assert.equal(marcadaAMano({ key: 'layer-2', dialog: 'route' }, estado), false);
    assert.equal(marcadaAMano({ key: 'layer-9', dialog: 'route' }, estado), false);
    assert.equal(marcadaAMano({ key: 'layer-1', dialog: 'route' }, { ...estado, hayRutas: false }), false);
});

test('solo lo que filtra «Solo de rutas encendidas»: cajas y clientes sí, un site o carpeta no', () => {
    assert.equal(marcadaAMano({ key: 'layer-3', dialog: 'junction_box' }, estado), true);
    assert.equal(marcadaAMano({ key: 'layer-3', dialog: 'service_box' }, estado), true);
    assert.equal(marcadaAMano({ key: 'layer-3', dialog: 'site' }, estado), false);
    assert.equal(marcadaAMano({ key: 'layer-3' }, estado), false);
});
