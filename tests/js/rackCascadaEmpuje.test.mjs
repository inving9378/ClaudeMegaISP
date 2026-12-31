import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = readFileSync(new URL('../../resources/js/components/module/mapared/helper/moverEquipo.js', import.meta.url), 'utf8');
const { cascadaRack, textoEmpuje } = await import(`data:text/javascript,${encodeURIComponent(fuente)}`);

const eq = (id, rack_u, alto_u = 1) => ({ id, nombre: `Equipo ${id}`, rack_u, alto_u });

test('bajar una U sobre el vecino lo empuja a la U siguiente', () => {
    const r = cascadaRack([eq(2, 6)], 6, 1, 42); // el que estaba en U5 baja a U6
    assert.equal(r.ok, true);
    assert.deepEqual(r.empujados, [{ id: 2, nombre: 'Equipo 2', rack_u_antes: 6, rack_u: 7 }]);
    assert.equal(textoEmpuje(r.empujados), ' · empuja a «Equipo 2» a U7');
});

test('cascada de dos vecinos pegados', () => {
    const r = cascadaRack([eq(2, 6), eq(3, 7)], 6, 1, 42);
    assert.deepEqual(r.empujados.map((e) => [e.id, e.rack_u]), [[2, 7], [3, 8]]);
});

test('sin encimado no empuja a nadie', () => {
    const r = cascadaRack([eq(2, 10)], 5, 2, 42);
    assert.deepEqual(r, { ok: true, motivo: null, empujados: [] });
});

test('al fondo del rack empuja hacia arriba', () => {
    const r = cascadaRack([eq(2, 41)], 41, 2, 42);
    assert.equal(r.ok, true);
    assert.deepEqual(r.empujados.map((e) => [e.id, e.rack_u]), [[2, 40]]);
});

test('se sale del rack: ok=false con motivo', () => {
    assert.equal(cascadaRack([], 0, 1, 42).ok, false);
    const r = cascadaRack([], 42, 2, 42);
    assert.equal(r.ok, false);
    assert.match(r.motivo, /No cabe/);
    const lleno = cascadaRack([eq(2, 1, 2)], 2, 1, 2);
    assert.equal(lleno.ok, false);
});
