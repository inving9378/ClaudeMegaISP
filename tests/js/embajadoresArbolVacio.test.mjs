// node --test tests/js/embajadoresArbolVacio.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { arbolVacio } from '../../resources/js/components/module/embajadores/helper/arbolVacio.js';

test('solo la raíz (embajador sin referidos) es árbol vacío', () => {
    assert.equal(arbolVacio([{ id: 1 }]), true);
    assert.equal(arbolVacio([]), true);
    assert.equal(arbolVacio(null), true);
});

test('con al menos un referido ya no es vacío', () => {
    assert.equal(arbolVacio([{ id: 1 }, { id: 2 }]), false);
});
