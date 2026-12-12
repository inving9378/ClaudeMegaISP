// node --test tests/js/mapaRedFiltroTroncales.test.mjs
// #2500: con ruta encendida, la capa Troncales dibuja solo las de la ruta y las marcadas a mano.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { filtroDeTroncales, visiblePorRutas, registrarClics, origenDeMarca, rotuloDeTroncal } from '../../resources/js/components/module/mapared/helper/permitidoMapa.js';

const base = { activo: true, hayRutas: true, elementos: ['layer-1'] };

test('sin rutas, interruptor apagado o «mostrar todas»: sin filtro', () => {
    assert.equal(filtroDeTroncales({ ...base, hayRutas: false }), null);
    assert.equal(filtroDeTroncales({ ...base, activo: false }), null);
    assert.equal(filtroDeTroncales({ ...base, mostrarTodas: true }), null);
});

test('con ruta: solo las de la ruta y las marcadas en el árbol', () => {
    const f = filtroDeTroncales(base);
    assert.deepEqual([...f], ['layer-1']);
    const filtros = { troncales: f };
    const marcados = new Set(['layer-2']); // #2819: estar marcada (rama/sesión) ya no basta
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-1' }, filtros, new Set(), marcados), true);
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-2' }, filtros, new Set(), marcados), false);
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-9' }, filtros, new Set(), marcados), false);
});

test('lo marcado a mano se dibuja siempre: caja, cliente y troncal; lo no marcado fuera de la ruta se oculta', () => {
    const filtros = { cajas: new Set(['layer-1']), clientes: new Set(['client-1']), troncales: new Set(['layer-1']) };
    const marcados = new Set(['layer-5', 'client-5', 'layer-6']);
    for (const [dialog, key] of [['service_box', 'layer-5'], ['junction_box', 'layer-5'], ['client', 'client-5']]) {
        assert.equal(visiblePorRutas({ dialog, key }, filtros, new Set(), marcados), true, key);
    }
    for (const [dialog, key] of [['service_box', 'layer-8'], ['client', 'client-8'], ['route', 'layer-9']]) {
        assert.equal(visiblePorRutas({ dialog, key }, filtros, new Set(), marcados), false, key);
    }
});

test('barra vieja (sin marcados ni filtro de troncales): como hoy', () => {
    assert.equal(filtroDeTroncales({ ...base, activo: false }), null);
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-9' }, { troncales: null }), true);
});

test('no afecta a otras capas', () => {
    const filtros = { troncales: new Set() };
    assert.equal(visiblePorRutas({ dialog: 'ducto', key: 'layer-9' }, filtros), true);
});

test('#2683: barra vieja con ruta: troncales de la ruta + marcadas a mano (vía elementos), las demás se ocultan', () => {
    const f = filtroDeTroncales({ activo: true, hayRutas: true, elementos: ['layer-1', 'layer-6'] });
    const filtros = { troncales: f };
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-1' }, filtros), true);
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-6' }, filtros), true);
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-9' }, filtros), false);
    assert.equal(visiblePorRutas({ dialog: 'service_box', key: 'layer-9' }, filtros), true);
});

test('#2819: ruta con 4 troncales; marcas por rama con casilla: solo las 4 y la de clic propio', () => {
    const ruta = ['t1', 't2', 't3', 't4'];
    const marcas = ['site-1', 't1', 't2', 't3', 't4', 'r1', 'r2'];
    const clics = registrarClics({ antes: marcas, ahora: [...marcas, 't9'], clics: [], porRuta: ruta });
    assert.deepEqual(clics, ['t9']);
    const f = filtroDeTroncales({ activo: true, hayRutas: true, elementos: [...ruta, ...clics] });
    const ver = (k) => visiblePorRutas({ dialog: 'route', key: k }, { troncales: f }, new Set(), new Set([...marcas, 't9']));
    assert.deepEqual(['t1', 't2', 't3', 't4', 't9'].map(ver), [true, true, true, true, true]);
    assert.deepEqual(['r1', 'r2'].map(ver), [false, false]);
    assert.equal(visiblePorRutas({ dialog: 'site', key: 'site-1' }, { troncales: f }), true);
    // casilla apagada: se ven todas
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'r1' }, { troncales: filtroDeTroncales({ activo: false, hayRutas: true, elementos: ruta }) }), true);
});

test('#2819: registrarClics — varias claves a la vez (rama) no son clic; desmarcar lo quita', () => {
    assert.deepEqual(registrarClics({ antes: [], ahora: ['a', 'b'], clics: [] }), []);
    assert.deepEqual(registrarClics({ antes: ['a'], ahora: ['a', 'b'], clics: [] }), ['b']);
    assert.deepEqual(registrarClics({ antes: ['a', 'b'], ahora: ['a'], clics: ['b'] }), []);
});

test('#2819: rótulo de origen', () => {
    const o = { marcados: new Set(['m', 'r', 'o', 's']), clics: new Set(['m']), enRama: new Set(['r']), porRuta: new Set(['o']), hayRutas: true };
    assert.equal(origenDeMarca('m', o), 'mano');
    const rot = (key) => rotuloDeTroncal({ dialog: 'route', key }, o);
    assert.deepEqual(['m', 'r', 'o', 's'].map(rot), ['marcada a mano', 'por rama', 'de otra ruta encendida', 'de otra sesión']);
    assert.equal(rotuloDeTroncal({ dialog: 'route', key: 'm' }, { ...o, enRuta: new Set(['m']) }), null);
    assert.equal(rotuloDeTroncal({ dialog: 'route', key: 'm' }, { ...o, hayRutas: false }), null);
});
