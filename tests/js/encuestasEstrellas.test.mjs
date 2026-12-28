// Encuestas de atención (25-dic): en oscuro el tema pinta de blanco todo <span>; las estrellas no pueden ser <span>
// o un 4 se ve igual que un 5. Correr: node --test tests/js/encuestasEstrellas.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/talento/TalentoEncuestasAtencion.vue', import.meta.url), 'utf8');

test('cada estrella lleva su color también en oscuro', () => {
    assert.match(vue, /<b v-for="i in 5"[^>]*llena[^>]*>★<\/b>/);
    assert.doesNotMatch(vue, /<span[^>]*>★<\/span>/);
    assert.match(vue, /\.tc-dark \.estrellas \.vacia/);
});
