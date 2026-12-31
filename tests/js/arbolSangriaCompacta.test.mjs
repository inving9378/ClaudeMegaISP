// node --test tests/js/arbolSangriaCompacta.test.mjs
// #4294: la sangría por nivel del árbol compacto es 16 px (normal 47).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/mapared/components/ProjectsComponent.vue', import.meta.url), 'utf8');

test('pasoNivel compacto 16 y normal 47', () => {
    assert.match(vue, /const pasoNivel = computed\(\(\) => \(arbolCompacto\.value \? 16 : 47\)\);/);
});
