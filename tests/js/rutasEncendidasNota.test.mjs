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

const { cortesDeRuta, bloqueCortes, letreroCorte, textoCorte, motivoCorto } = await import('../../resources/js/components/module/mapared/helper/rutasEncendidasMapa.js');
const MOTIVO = 'Unión sin corte registrado: el cable pasa por la caja y el hilo no tiene corte ahí';
const conCortes = (n) => ({
    total_clientes: 0,
    avisos: [{ motivo: MOTIVO, ramas: n, detalle: Array.from({ length: n }, (_, i) => ({ caja: `C${i}` })) }],
    cajas: Array.from({ length: n }, (_, i) => ({ id: 100 + i, etiqueta: `C${i}`, corte_motivo: MOTIVO, posicion: { lat: 19 + i, lng: -99 } })),
});

test('#2509: motivo corto y letrero del corte sin el texto largo', () => {
    assert.equal(motivoCorto(MOTIVO), 'unión sin corte registrado');
    const c = cortesDeRuta(conCortes(1))[0];
    assert.deepEqual(c.pos, [19, -99]);
    assert.equal(textoCorte(c, 'Zona Z1'), 'Ruta cortada en esta caja: unión sin corte registrado · C0 · Zona Z1');
    assert.ok(!letreroCorte(c, '<x>').includes('el cable pasa'));
    assert.ok(letreroCorte(c, '<x>').includes('&lt;x&gt;'));
});

test('#2511: los 4 motivos del backend dan un texto corto legible', () => {
    assert.equal(motivoCorto('Entrada desconocida: la unión no indica una entrada de este cable en la caja.'), 'entrada desconocida');
    assert.equal(motivoCorto('No se puede saber a qué tramo del hilo pertenece la unión (falta el trazo o la posición de las cajas).'), 'no se sabe a qué tramo del hilo va la unión');
    assert.equal(motivoCorto('La unión está a medio segmento, en una caja sin corte de este hilo.'), 'unión a medio tramo, sin corte del hilo');
    assert.equal(motivoCorto(null), 'motivo sin registrar');
});

test('#2509: el panel muestra el total y máximo 5 renglones; «ver todos» abre el resto', () => {
    const cortes = cortesDeRuta(conCortes(13));
    const corto = bloqueCortes('zona-7', cortes, false);
    assert.match(corto, /13 cortes/);
    assert.equal((corto.match(/data-ir-corte/g) || []).length, 5);
    assert.match(corto, /ver todos \(\+8 más\)/);
    assert.equal((bloqueCortes('zona-7', cortes, true).match(/data-ir-corte/g) || []).length, 13);
    assert.doesNotMatch(bloqueCortes('zona-7', cortesDeRuta(conCortes(1)), false), /ver todos/);
    assert.equal(bloqueCortes('zona-7', [], false), '');
});

test('#2509: con la lista en el panel la nota no repite «(+N más)»', () => {
    assert.match(notaDeRuta(conCortes(9)), /\(\+8 más\)/);
    assert.equal(notaDeRuta(conCortes(9), { sinDetalle: true }), 'No se sabe cuántos clientes: 9 ramas cortadas por falta de datos');
});

test('#2771: las ramas sin caja dibujada se cuentan aparte', () => {
    const nota = notaDeRuta({ total_clientes: 0, avisos: [{ motivo: 'm', ramas: 3 }], cortes: { total: 3, dibujados: 1, sin_geometria: 2 } });
    assert.equal(nota, 'No se sabe cuántos clientes: 3 ramas cortadas por falta de datos (2 sin geometría visible)');
});
