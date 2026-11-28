// node --test tests/js/buscadorArbolCaja.test.mjs
// #2096: el Bootstrap global (.row > *) dejaba el cuadro de búsqueda del árbol en 10 px.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/mapared/components/BuscadorMapaRed.vue', import.meta.url), 'utf8');

test('los internos del campo de Quasar no heredan el ancho de Bootstrap', () => {
    assert.match(vue, /:deep\(\.q-field \.row > \*\)\s*\{\s*width: auto;/);
    assert.match(vue, /:deep\(\.q-field \.row > \.q-field__control-container\)\s*\{\s*flex: 10000 1 0%;/);
    assert.match(vue, /:deep\(\.q-field \.row > \.q-field__native\)\s*\{\s*width: 100%;/);
});

test('la lupa del cuadro se puede pulsar y enfoca la búsqueda', () => {
    assert.match(vue, /name="search"[\s\S]{0,250}@click\.stop="onLupa"/);
    assert.match(vue, /const onLupa = \(\) => \{\s*campo\.value\?\.focus\(\);/);
});
