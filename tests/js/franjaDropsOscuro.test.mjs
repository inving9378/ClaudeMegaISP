// node --test tests/js/franjaDropsOscuro.test.mjs
// FranjaDrops: el tema oscuro cuelga de [data-layout-mode="dark"] y usa las variables del tema.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/mapared/components/configuration/FranjaDrops.vue', import.meta.url), 'utf8');

test('ya no usa .body--dark', () => {
    assert.ok(!vue.includes('.body--dark'));
});

test('.mr-fd oscuro usa las variables del tema', () => {
    const m = vue.match(/\[data-layout-mode="dark"\] \.mr-fd \{[^}]*\}/);
    assert.ok(m, 'falta la regla oscura de .mr-fd');
    assert.match(m[0], /background: var\(--bg-surface\)/);
    assert.match(m[0], /color: var\(--text-primary\)/);
});

test('las variantes del banner siguen con modo oscuro', () => {
    for (const v of ['activo', 'inactivo', 'sin-puerto']) {
        assert.match(vue, new RegExp(`\\[data-layout-mode="dark"\\] \\.mr-fd__ban--${v} \\{`));
    }
});
