// node --test tests/js/dashboardRefrescoServidor.test.mjs
// #3674: el refresco del bloque servidor del Dashboard ya no se detiene con un 500 ni recarga la página.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { crearRefrescoServidor, VUELTAS_MAX } from '../../resources/js/components/module/dashboard/helper/refresco.js';

function armar(respuestas, inicio = 0) {
    const e = { datos: null, contador: inicio, esperas: [] };
    const cola = [...respuestas];
    const refrescar = crearRefrescoServidor({
        pedir: async () => { const r = cola.shift(); if (r instanceof Error) throw r; return r; },
        aplicar: (d) => { e.datos = d; },
        leerContador: () => e.contador,
        fijarContador: (n) => { e.contador = n; },
        esperar: async (ms) => { e.esperas.push(ms); },
    });
    return { e, refrescar };
}

test('un fallo seguido de un éxito reintenta a los 3 s y guarda el dato', async () => {
    const { e, refrescar } = armar([new Error('500'), { cpu: 7 }]);
    assert.equal(await refrescar(), true);
    assert.deepEqual(e.esperas, [3000]);
    assert.deepEqual(e.datos, { cpu: 7 });
    assert.equal(e.contador, 1);
});

test('dos fallos esperan 3 s y 10 s; si el tercero también falla el ciclo sigue', async () => {
    const { e, refrescar } = armar([new Error('a'), new Error('b'), new Error('c')]);
    assert.equal(await refrescar(), false);
    assert.deepEqual(e.esperas, [3000, 10000]);
    assert.equal(e.datos, null);
    assert.equal(e.contador, 1);
});

test('a las 500 vueltas reinicia el contador sin recargar la página', async () => {
    globalThis.location = { reload() { throw new Error('no debe recargar'); } };
    const { e, refrescar } = armar([{ ok: 1 }], VUELTAS_MAX - 1);
    await refrescar();
    assert.equal(e.contador, 0);
    delete globalThis.location;
});
