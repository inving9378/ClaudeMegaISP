// node --test tests/js/rutasEncendidasNota.test.mjs
// #2090: el cuadro «Rutas encendidas» no dice «0 clientes» cuando la ruta se corta por datos incompletos.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';

registerHooks({
    resolve(spec, context, nextResolve) {
        const deMapared = context.parentURL?.includes('/mapared/helper/');
        return nextResolve(deMapared && spec.startsWith('.') && !spec.endsWith('.js') ? `${spec}.js` : spec, context);
    },
    load(url, context, nextLoad) {
        return nextLoad(url, url.includes('/mapared/helper/') ? { ...context, format: 'module' } : context);
    },
});
const { notaDeRuta } = await import('../../resources/js/components/module/mapared/helper/rutasEncendidasMapa.js');
const sinLigar = [{ ultima: true, clientes: 0, sin_clientes_motivo: 'x' }];

test('ruta cortada sin clientes: no afirma que hay cero', () => {
    const nota = notaDeRuta({ total_clientes: 0, cajas: sinLigar, avisos: [{ motivo: 'Unión sin corte registrado', ramas: 19 }] });
    assert.equal(nota, 'No se sabe cuántos clientes: 19 ramas cortadas por falta de datos');
});

test('ruta cortada con clientes: avisa que puede haber más', () => {
    assert.equal(notaDeRuta({ total_clientes: 2, avisos: [{ motivo: 'm', ramas: 1 }] }),
        '2 clientes y puede haber más: 1 rama cortada por falta de datos');
});

test('ruta completa: igual que antes', () => {
    assert.equal(notaDeRuta({ total_clientes: 0, cajas: sinLigar }), '0 clientes ligados (sin enlaces ni nomenclatura ligados)');
    assert.equal(notaDeRuta({ total_clientes: 5, cajas: [] }), '5 clientes');
});

test("ruta cortada: dice cuántos clientes se pueden pintar", () => {
    const nota = notaDeRuta({ total_clientes: 5, clientes_mapa: [{ id: 1 }, { id: 2 }], avisos: [{ motivo: 'm', ramas: 1 }] });
    assert.ok(nota.startsWith("5 clientes · 2 con ubicación en el mapa y puede haber más"), nota);
});

const { bloqueSinUbicacion, urlSinUbicacion } = await import('../../resources/js/components/module/mapared/helper/rutasEncendidasMapa.js');

test('#2186: la URL del listado sale de la de la ruta', () => {
    assert.equal(urlSinUbicacion('zona-7'), '/mapa-red/api/rutas-sin-ubicacion/zona/7');
});

test('#2186: lista y CSV solo si hay alguien sin ubicación; el nombre va escapado', () => {
    const sin = { total_clientes: 3, sin_ubicacion: 1, sin_identificar: 1, clientes: [{ numero: 5, nombre: '<b>x', caja: 'Caja A' }] };
    const cerrada = bloqueSinUbicacion('caja-1', sin, false);
    assert.match(cerrada, /1 sin ubicación · 1 sin ficha identificada/);
    assert.match(cerrada, /rutas-sin-ubicacion\/caja\/1\?formato=csv/);
    assert.ok(!cerrada.includes('Caja A'));
    assert.ok(bloqueSinUbicacion('caja-1', sin, true).includes('&lt;b&gt;x'));
    assert.ok(!bloqueSinUbicacion('caja-1', { total_clientes: 1, sin_ubicacion: 0, clientes: [] }, true).includes('CSV'));
    assert.equal(bloqueSinUbicacion('caja-1', undefined, false), '');
});
