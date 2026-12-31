// node --test tests/js/materialSiteOscuro.test.mjs
// Modo oscuro de Configurar site > Material: panel con fondo oscuro y categorías legibles.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/mapared/components/configuration/MaterialSite.vue', import.meta.url), 'utf8');

test('el panel Material tiene regla oscura con fondo y texto del tema', () => {
    const r = vue.match(/\[data-layout-mode="dark"\] \.mr-material:not\(#_\)\s*\{([^}]*)\}/);
    assert.ok(r, 'falta la regla oscura de .mr-material');
    assert.match(r[1], /var\(--bg-surface\)/);
    assert.match(r[1], /var\(--text-primary\)/);
});

test('los renglones de categoría ya no usan bg-grey-2 y tienen variante oscura', () => {
    assert.doesNotMatch(vue, /bg-grey-2/);
    assert.match(vue, /<tr class="mr-material__cat">/);
    assert.match(vue, /\.mr-material__cat\s*\{\s*background:\s*#eeeeee/);
    assert.match(vue, /\[data-layout-mode="dark"\] \.mr-material__cat:not\(#_\)\s*\{[^}]*#2a2a2a/);
});
