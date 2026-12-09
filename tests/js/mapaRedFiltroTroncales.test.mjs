// node --test tests/js/mapaRedFiltroTroncales.test.mjs
// #2500: con ruta encendida, la capa Troncales dibuja solo las de la ruta y las marcadas a mano.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { filtroDeTroncales, visiblePorRutas } from '../../resources/js/components/module/mapared/helper/permitidoMapa.js';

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
    const marcados = new Set(['layer-2']);
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-1' }, filtros, new Set(), marcados), true);
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-2' }, filtros, new Set(), marcados), true);
    assert.equal(visiblePorRutas({ dialog: 'route', key: 'layer-9' }, filtros, new Set(), marcados), false);
});

test('lo marcado a mano se dibuja siempre: caja, cliente y troncal; lo no marcado fuera de la ruta se oculta', () => {
    const filtros = { cajas: new Set(['layer-1']), clientes: new Set(['client-1']), troncales: new Set(['layer-1']) };
    const marcados = new Set(['layer-5', 'client-5', 'layer-6']);
    for (const [dialog, key] of [['service_box', 'layer-5'], ['junction_box', 'layer-5'], ['client', 'client-5'], ['route', 'layer-6']]) {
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
