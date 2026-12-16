// node --test tests/js/conservarDataEquipos.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { conservarDataEquipos } from '../../resources/js/composables/conservarDataEquipos.js';

const cuad = { cols: 12, rows: 8, buffer: true };

test('conserva data.cuadricula si el equipo nuevo llega sin ella', () => {
    const r = conservarDataEquipos([{ id: 1, data: { cuadricula: cuad, otro: 1 } }], [{ id: 1, data: { otro: 2 } }]);
    assert.deepEqual(r[0].data, { otro: 2, cuadricula: cuad });
});
test('conserva aunque el nuevo no traiga data', () => {
    assert.deepEqual(conservarDataEquipos([{ id: 1, data: { cuadricula: cuad } }], [{ id: 1 }])[0].data, { cuadricula: cuad });
});
test('no pisa lo que sí trae el nuevo', () => {
    const n = { cols: 6 };
    assert.deepEqual(conservarDataEquipos([{ id: 1, data: { cuadricula: cuad } }], [{ id: 1, data: { cuadricula: n } }])[0].data.cuadricula, n);
});
test('equipos nuevos y entradas inválidas', () => {
    assert.deepEqual(conservarDataEquipos([], [{ id: 2 }]), [{ id: 2 }]);
    assert.deepEqual(conservarDataEquipos([{ id: 1 }], undefined), []);
});
