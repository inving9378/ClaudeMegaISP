import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = readFileSync(new URL('../../resources/js/components/module/releases/torre-control/helper/bandejaOptimista.js', import.meta.url), 'utf8');
const { quitarTarjeta, mostrarCargando } = await import(`data:text/javascript,${encodeURIComponent(fuente)}`);

test('la tarjeta desaparece al instante y vuelve en su lugar si el servidor falla', () => {
    const l = [{ id: 1 }, { id: 2 }, { id: 3 }];
    const r = quitarTarjeta(l, 2);
    assert.deepEqual(r.lista.map((x) => x.id), [1, 3]);
    assert.deepEqual(r.restaurar(r.lista).map((x) => x.id), [1, 2, 3]);
});

test('el panel no se vacía mientras recarga si ya había datos', () => {
    assert.equal(mostrarCargando(true, true), false);
    assert.equal(mostrarCargando(true, false), true);
    assert.equal(mostrarCargando(false, false), false);
});
