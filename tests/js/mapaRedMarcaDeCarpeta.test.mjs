// node --test tests/js/mapaRedMarcaDeCarpeta.test.mjs
// #3079: marcar una carpeta (o «Encender toda la rama») cuenta como clic propio para todo lo que agrega, así sus
// troncales pasan el filtro de «Solo de rutas encendidas» y no se desmarcan al apagar la ruta (#2819, #3035).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { clicsDeMarca, registrarClics, filtroDeTroncales, visiblePorRutas, troncalesAQuitarAlApagar } from '../../resources/js/components/module/mapared/helper/permitidoMapa.js';

test('la casilla de una carpeta suma como clic propio todo lo que agrega, menos lo de la ruta', () => {
    const r = clicsDeMarca({ clics: ['layer-1'], antes: ['layer-1', 'layer-9'], ahora: ['layer-1', 'layer-9', 'layer-2', 'layer-3', 'layer-4'], porRuta: ['layer-4'] });
    assert.deepEqual(r, ['layer-1', 'layer-2', 'layer-3']);
});

test('sin claves nuevas devuelve los mismos clics y no repite', () => {
    const clics = ['layer-1'];
    assert.equal(clicsDeMarca({ clics, antes: ['layer-1'], ahora: ['layer-1'] }), clics);
    assert.deepEqual(clicsDeMarca({ clics, antes: [], ahora: ['layer-1', 'layer-2', 'layer-2'] }), ['layer-1', 'layer-2']);
});

test('registrarClics las conserva mientras sigan marcadas y las suelta al desmarcar la carpeta', () => {
    const clics = clicsDeMarca({ antes: [], ahora: ['layer-2', 'layer-3'] });
    assert.deepEqual(registrarClics({ antes: [], ahora: ['layer-2', 'layer-3'], clics }), ['layer-2', 'layer-3']);
    assert.deepEqual(registrarClics({ antes: ['layer-2', 'layer-3'], ahora: [], clics }), []);
});

test('con ruta encendida y «Solo de rutas encendidas»: las troncales de la carpeta se dibujan', () => {
    const clics = clicsDeMarca({ antes: [], ahora: ['layer-2', 'layer-3'] });
    const f = filtroDeTroncales({ activo: true, hayRutas: true, elementos: ['layer-1', ...clics] });
    for (const key of ['layer-1', 'layer-2', 'layer-3']) {
        assert.equal(visiblePorRutas({ dialog: 'route', key }, { troncales: f }, new Set(), new Set()), true, key);
    }
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-7' }, { troncales: f }, new Set(), new Set(['layer-7'])), false);
});

test('al apagar la ruta no se quita lo marcado con la carpeta; lo de otra sesión sí', () => {
    const clics = clicsDeMarca({ antes: ['layer-8'], ahora: ['layer-8', 'layer-2', 'layer-3'] });
    const quitar = troncalesAQuitarAlApagar({
        marcados: ['layer-2', 'layer-3', 'layer-7'], antes: [], clics, porRuta: [], esTroncal: () => true,
    });
    assert.deepEqual(quitar, ['layer-7']);
});

test('F5 con una ruta recordada: las marcas recordadas cuentan como propias y no se desmarcan al apagar la ruta', () => {
    // Lo que useNodeMap hace al leer «tickeds-nodes»: todo lo recordado menos lo que puso la ruta.
    const recordadas = ['layer-10', 'layer-11', 'layer-12', 'layer-50'];
    const porRuta = ['layer-50'];
    const clics = clicsDeMarca({ clics: [], ahora: recordadas, porRuta });
    assert.deepEqual(clics, ['layer-10', 'layer-11', 'layer-12']);
    // Con la ruta encendida, sus troncales pasan el filtro «Solo de rutas encendidas».
    const f = filtroDeTroncales({ activo: true, hayRutas: true, elementos: [...porRuta, ...clics] });
    assert.ok(visiblePorRutas({ dialog: 'route', key: 'layer-11' }, { troncales: f }));
    // Al apagar la ruta, aunque el «antes» se haya tomado vacío (la ruta se restauró antes que las marcas), no se quita ninguna.
    const quitar = troncalesAQuitarAlApagar({ marcados: recordadas, antes: [], clics, porRuta, esTroncal: () => true });
    assert.deepEqual(quitar, []);
});
