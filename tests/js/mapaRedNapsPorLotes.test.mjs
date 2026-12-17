// node --test tests/js/mapaRedNapsPorLotes.test.mjs
// #3079: ocupación y salud de cajas se piden por lotes (una URL con más de mil ids daba 414 y ninguna caja tomaba color).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getOcupacionLote, getSaludLote, IDS_NAP_POR_PETICION } from '../../resources/js/components/module/mapared/helper/naps-request.js';

const ids = Array.from({ length: 750 }, (_, i) => i + 1);

test('parte los ids en lotes y junta las respuestas por id', async () => {
    const pedidos = [];
    globalThis.axios = { get: async (url, { params }) => { pedidos.push(params.ids.length); return { data: Object.fromEntries(params.ids.map((i) => [i, { url }])) }; } };
    const r = await getOcupacionLote('Tipo', ids);
    assert.equal(Object.keys(r).length, 750);
    assert.deepEqual(pedidos, [IDS_NAP_POR_PETICION, IDS_NAP_POR_PETICION, 750 - 2 * IDS_NAP_POR_PETICION]);
    assert.equal(r[750].url, '/mapa-red/api/naps/ocupacion-lote');
});

test('si un lote falla, se queda lo que llegó; si fallan todos, null como antes', async () => {
    let n = 0;
    globalThis.axios = { get: async (url, { params }) => { if (n++ === 0) throw new Error('falla'); return { data: Object.fromEntries(params.ids.map((i) => [i, 1])) }; } };
    const r = await getSaludLote('Tipo', ids);
    assert.equal(Object.keys(r).length, 750 - IDS_NAP_POR_PETICION);
    globalThis.axios = { get: async () => { throw new Error('falla'); } };
    assert.equal(await getSaludLote('Tipo', ids), null);
});
