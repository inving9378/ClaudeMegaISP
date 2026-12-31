// node --test tests/js/clientesSinRestos.test.mjs
// #3735: la ficha de Clientes no deja console.log ni TODO viejos (console.error sí se queda).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const raiz = new URL('../../resources/js/components/module/client/', import.meta.url).pathname;
const archivos = (d) => readdirSync(d, { withFileTypes: true }).flatMap((e) =>
    e.isDirectory() ? archivos(join(d, e.name)) : /\.(vue|js)$/.test(e.name) ? [join(d, e.name)] : []);

test('ningún .vue/.js de module/client/ tiene console.log( ni TODO', () => {
    const malos = archivos(raiz).filter((f) => /console\.log\(|\bTODO\b/.test(readFileSync(f, 'utf8')));
    assert.deepEqual(malos, []);
});
