// node --test tests/js/centroProyectoEstilos.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const dir = new URL('../../resources/js/components/module/centroproyecto/', import.meta.url);
const vue = readFileSync(new URL('CentroProyecto.vue', dir), 'utf8');
const tpl = vue.split('<script>')[0];

test('el componente importa su propio css y soporta modo oscuro', () => {
    assert.match(vue, /import\s+["']\.\/centroproyecto\.css["']/);
    assert.match(tpl, /tc-wrap/);
    assert.match(tpl, /'tc-dark':\s*darkMode/);
});

test('las clases propias usan solo prefijo tc- o cp- (más utilidades de Bootstrap)', () => {
    const propias = new Set();
    for (const m of tpl.matchAll(/class="([^"]+)"/g)) m[1].split(/\s+/).forEach((c) => /^(tc|cp)-/.test(c) && propias.add(c));
    assert.ok(propias.has('tc-card') && propias.has('tc-h2'));
    const css = readFileSync(new URL('centroproyecto.css', dir), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
    for (const m of css.matchAll(/\.([a-z][\w-]*)/g)) assert.match(m[1], /^(tc-|cp-|centro-proyecto)/);
});
