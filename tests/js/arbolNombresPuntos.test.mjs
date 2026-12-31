// node --test tests/js/arbolNombresPuntos.test.mjs
// #4273: el nombre de las filas profundas del árbol se encoge y termina en «…» en vez de cortarse en seco.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/mapared/components/ProjectsComponent.vue', import.meta.url), 'utf8');

function regla(selector) {
    const i = vue.indexOf(selector + ' {');
    assert.ok(i >= 0, `falta la regla ${selector}`);
    return vue.slice(i, vue.indexOf('}', i));
}

for (const sel of ['.mapared-fila .q-tree__node-header > .q-tree__node-header-content', '.mapared-fila .node-wrapper']) {
    test(`${sel} se encoge`, () => {
        const r = regla(sel);
        assert.match(r, /min-width:\s*0/);
        assert.match(r, /flex:\s*1 1 auto/);
        assert.doesNotMatch(r, /flex:\s*1 0 auto/);
    });
}

test('la sección del nombre no fija min-width: 7em', () => {
    assert.doesNotMatch(vue, /min-width:\s*7em/);
    assert.match(regla('.mapared-nombre-fila'), /min-width:\s*0/);
    assert.doesNotMatch(vue, /class="mapared-nombre-fila" style=/);
});
