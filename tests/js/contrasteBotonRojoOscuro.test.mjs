// node --test tests/js/contrasteBotonRojoOscuro.test.mjs
// Modo oscuro: el botón rojo relleno lleva texto blanco puro (4.65:1 sobre #d63a36) y no el #f6f6f6 del tema (4.3:1).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const scss = readFileSync(new URL('../../resources/sass/base/_contraste_aa.scss', import.meta.url), 'utf8');

test('body[data-layout-mode="dark"] .btn-danger fija color #fff', () => {
    const regla = scss.match(/body\[data-layout-mode="dark"\] \.btn-danger[^{]*\{([^}]*)\}/);
    assert.ok(regla, 'no está la regla con body delante');
    assert.match(regla[1], /color:\s*#fff\s*;/);
});

test('cubre también .disabled y :disabled', () => {
    assert.match(scss, /body\[data-layout-mode="dark"\] \.btn-danger\.disabled/);
    assert.match(scss, /body\[data-layout-mode="dark"\] \.btn-danger:disabled/);
});
