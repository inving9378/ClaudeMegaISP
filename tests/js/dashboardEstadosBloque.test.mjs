import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = readFileSync(new URL('../../resources/js/components/module/dashboard/helper/request.js', import.meta.url), 'utf8');
const { estadoBloque, requestStatsClientCardInDashBoard } = await import(`data:text/javascript,${encodeURIComponent(fuente)}`);

test('un request que responde devuelve datos sin error', async () => {
    globalThis.axios = { post: async () => ({ data: { a: { total: 1 } } }) };
    assert.deepEqual(await requestStatsClientCardInDashBoard(), { datos: { a: { total: 1 } }, error: false });
});

test('un request que falla no lanza y marca error', async () => {
    globalThis.axios = { post: async () => { throw new Error('500'); } };
    assert.deepEqual(await requestStatsClientCardInDashBoard(), { datos: null, error: true });
});

test('estados del bloque: cargando, error, vacío y listo', () => {
    assert.equal(estadoBloque(true, false, null), 'cargando');
    assert.equal(estadoBloque(false, true, null), 'error');
    assert.equal(estadoBloque(false, false, null), 'vacio');
    assert.equal(estadoBloque(false, false, {}), 'vacio');
    assert.equal(estadoBloque(false, false, []), 'vacio');
    assert.equal(estadoBloque(false, false, { x: { total: 2 } }), 'listo');
});
