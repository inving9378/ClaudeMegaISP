// node --test tests/js/rutaLuzMargen.test.mjs
// #1654: coloreo de la ruta de luz por margen de potencia esperada (helper/rutaLuz.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { colorMargen, estiloMargen, potenciaPorId, tramosDeNodos, tramosDeRespuesta, COLOR_MARGEN, MARGEN_VERDE_DB, MARGEN_AMBAR_DB } from '../../resources/js/components/module/mapared/helper/rutaLuz.js';

test('umbrales: >=6 verde, 3-6 ámbar, <3 rojo, sin dato gris', () => {
    assert.equal(colorMargen(MARGEN_VERDE_DB), COLOR_MARGEN.verde);
    assert.equal(colorMargen(5.9), COLOR_MARGEN.ambar);
    assert.equal(colorMargen(MARGEN_AMBAR_DB), COLOR_MARGEN.ambar);
    assert.equal(colorMargen(2.9), COLOR_MARGEN.rojo);
    assert.equal(colorMargen(null), COLOR_MARGEN.gris);
});

test('estilo exacto y estilo con cota', () => {
    const ok = estiloMargen({ exacta: true, bajada: { potencia_dbm: -20, margen_db: 7 } });
    assert.equal(ok.color, COLOR_MARGEN.verde);
    assert.equal(ok.dashArray, null);
    assert.match(ok.tooltip, /no medida/);
    const cota = estiloMargen({ exacta: false, bajada: { potencia_max_dbm: -18.5, margen_db: null } });
    assert.equal(cota.color, COLOR_MARGEN.gris);
    assert.ok(cota.dashArray);
    assert.match(cota.tooltip, /falta la distancia/);
    assert.equal(estiloMargen(undefined).color, COLOR_MARGEN.gris);
});

test('tramos conservan id y potenciaPorId lee puerto y caja', () => {
    const t = tramosDeNodos([{ id: 'a', padre: null, tipo: 'tramo', recorte: { coords: [[0, 0], [1, 1]] } }]);
    assert.equal(t[0].id, 'a');
    assert.equal(potenciaPorId({ potencia: { nodos: [{ id: 'a' }] } }).get('a').id, 'a');
    assert.equal(potenciaPorId({ puertos_pon: [{ potencia: [{ id: 'b' }] }] }).get('0:b').id, '0:b');
});

test('caja con dos PON: los ids no se cruzan entre árboles', () => {
    const tramo = (id, padre) => ({ id, padre, tipo: 'tramo', recorte: { coords: [[0, 0], [1, 1]] } });
    const r = {
        puertos_pon: [
            { camino: [tramo('n1', null)], potencia: [{ id: 'n1', exacta: true, bajada: { margen_db: 10 } }] },
            { camino: [tramo('n1', null)], potencia: [{ id: 'n1', exacta: true, bajada: { margen_db: 1 } }] },
        ],
    };
    const t = tramosDeRespuesta(r);
    const p = potenciaPorId(r);
    assert.deepEqual(t.map((x) => x.id), ['0:n1', '1:n1']);
    assert.equal(estiloMargen(p.get(t[0].id)).color, COLOR_MARGEN.verde);
    assert.equal(estiloMargen(p.get(t[1].id)).color, COLOR_MARGEN.rojo);
});
