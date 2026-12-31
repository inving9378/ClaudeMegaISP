// node --test tests/js/mapaRedConectarOdfCableado.test.mjs
// #2908 (pruebas de #3558): el botón «Conectar al ODF» está cableado de punta a punta en el panel del puerto.
// Son comprobaciones sobre el código fuente: la lógica pura ya la cubren mapaRedConexionDual*.test.mjs.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { armarPayloadDual, opcionesOdfDual, opcionesParaB } from '../../resources/js/components/module/mapared/helper/conexionDual.js';

const base = 'resources/js/components/module/mapared/';
const leer = (r) => readFileSync(base + r, 'utf8');
const panel = leer('components/devices/DisenadorPuertos.vue');

test('el botón solo sale con transceiver dual y capa conocida', () => {
    assert.match(panel, /<q-btn[^>]*v-if="actual\.modo === 'dual' && layerId"[^>]*>/s);
    assert.match(panel, /textoConectado \|\| 'Conectar al ODF'/);
    assert.match(panel, /:disable="guardando \|\| !!textoConectado"/);
});

test('el diálogo pide Puerto A y Puerto B, y Conectar exige ambos', () => {
    assert.match(panel, /label="Puerto A"/);
    assert.match(panel, /label="Puerto B"/);
    assert.match(panel, /:disable="!odfA \|\| !odfB \|\| guardando"/);
});

test('conectar usa armarPayloadDual y el endpoint dual, y refresca las conexiones', () => {
    assert.match(panel, /armarPayloadDual\(props\.layerId, actual\.value, odfA\.value, odfB\.value\)/);
    assert.match(panel, /saveConnectionDual\(r\.payload/);
    assert.match(panel, /setDefaultConnections\(res\)/);
    assert.match(leer('helper/connections-request.js'), /axios\s*\.post\("\/mapa-red\/api\/connections\/dual"/);
});

test('los formularios de Switch y Router pasan layer-id al panel', () => {
    for (const f of ['FormSwitchComponent', 'FormRouterComponent']) {
        assert.match(leer(`components/devices/${f}.vue`), /<DisenadorPuertos[^>]*:layer-id="object\.layer_id \?\? layer_id"/, f);
    }
});

test('flujo completo con datos de prueba: opciones → B del mismo ODF → payload', () => {
    const equipos = [{ id: 2, type: 'organizer', name: 'ODF 1', ports: [{ id: 23, name: '3', element_id: 2 }, { id: 24, name: '4', element_id: 2 }] }];
    const a = opcionesOdfDual(equipos, [])[0];
    const b = opcionesParaB(opcionesOdfDual(equipos, []), a.id)[0];
    const r = armarPayloadDual(7, { id: 10 }, a.id, b.id);
    assert.deepEqual(r, { ok: true, payload: { layer_id: 7, puerto_id: 10, odf_a_id: 23, odf_b_id: 24 } });
});
