// node --test tests/js/contadoresSite.test.mjs
// #2092: los contadores flotantes de la barra del site conservan la pastilla en tema oscuro.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const leer = (ruta) => readFileSync(new URL('../../' + ruta, import.meta.url), 'utf8');

test('los tres contadores de la barra llevan la clase mr-contador', () => {
    const vue = leer('resources/js/components/module/mapared/components/configuration/SiteConfiguration.vue');
    const flotantes = vue.match(/<q-badge[^>]*\bfloating\b[^>]*>/g) || [];
    assert.equal(flotantes.length, 3);
    for (const etiqueta of flotantes) assert.match(etiqueta, /class="mr-contador"/);
});

test('la regla de badges del tema oscuro excluye a los contadores sin subir especificidad', () => {
    const scss = leer('resources/sass/base/dark_mode/dark_mode.scss');
    assert.match(scss, /\.q-badge\[class\*="bg-"\]:where\(:not\(\.mr-contador\)\),/);
    assert.doesNotMatch(scss, /\.q-badge\[class\*="bg-"\],/);
});
