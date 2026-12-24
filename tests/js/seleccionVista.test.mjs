// #3183: selector «Vista» (municipios y zonas). Correr: node --test tests/js/seleccionVista.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { MODOS_VISTA, zonasElegidas, regionesDeVista, limitesDeRegiones, marcasDeVista } from '../../resources/js/components/module/mapared/helper/seleccionVista.js';

const catalogo = [
    { id: 12, municipality_id: 5 },
    { id: 10, municipality_id: 5 },
    { id: 11, municipality_id: 7 },
    { id: 13, municipality_id: null },
];

test('tres modos; «Mi tarea» deshabilitada con «Próximamente»', () => {
    assert.deepEqual(MODOS_VISTA.map((m) => m.value), ['zona', 'todo', 'tarea']);
    assert.deepEqual(MODOS_VISTA.filter((m) => m.disable).map((m) => [m.value, m.caption]), [['tarea', 'Próximamente']]);
});

test('el municipio equivale a sus zonas; se combina con zonas sueltas sin repetir', () => {
    assert.deepEqual(zonasElegidas({ municipios: [5], zonas: [], catalogo }), [10, 12]);
    assert.deepEqual(zonasElegidas({ municipios: [5], zonas: [13, 10], catalogo }), [10, 12, 13]);
    assert.deepEqual(zonasElegidas({ municipios: [5, 7], catalogo }), [10, 11, 12]);
    assert.deepEqual(zonasElegidas({ municipios: ['7'], zonas: ['13'], catalogo }), [11, 13]);
});

test('sin selección, sin catálogo o con ids inexistentes no sale nada; una zona sin municipio no cae en el id 0', () => {
    assert.deepEqual(zonasElegidas({ municipios: [], zonas: [], catalogo }), []);
    assert.deepEqual(zonasElegidas({ municipios: [5], zonas: [10] }), []);
    assert.deepEqual(zonasElegidas({ municipios: [0, 99], zonas: [999], catalogo }), []);
});

test('solo «Por zona» filtra', () => {
    const seleccion = { municipios: [7], zonas: [], catalogo };
    assert.deepEqual(regionesDeVista({ modo: 'zona', ...seleccion }), [11]);
    assert.equal(regionesDeVista({ modo: 'todo', ...seleccion }), null);
    assert.equal(regionesDeVista({ modo: 'tarea', ...seleccion }), null);
});

test('la caja abarca solo las regiones elegidas, con anillos anidados y sin puntos vacíos', () => {
    const nodos = [
        { id: 10, dialog: 'region', coords: [[{ lat: 19.1, lng: -99.3 }, { lat: 19.2, lng: -99.1 }, { lat: 0, lng: 0 }]] },
        { id: '11', dialog: 'region', coords: [{ lat: '19.4', lng: '-99.5' }, [19.0, -99.2]] },
        { id: 12, dialog: 'region', coords: [{ lat: 25, lng: -100 }] },
        { id: 13, dialog: 'route', coords: [{ lat: 30, lng: -110 }] },
    ];
    assert.deepEqual(limitesDeRegiones(nodos, [10, 11, 13]), { sur: 19.0, norte: 19.4, oeste: -99.5, este: -99.1 });
});

test('sin trazo no hay caja', () => {
    const nodos = [{ id: 10, dialog: 'region', coords: [] }, { id: 11, dialog: 'region', coords: null }];
    assert.equal(limitesDeRegiones(nodos, [10, 11]), null);
    assert.equal(limitesDeRegiones(nodos, []), null);
    assert.equal(limitesDeRegiones(undefined, [10]), null);
});

test('#3184: al cambiar de vista solo se apaga lo que encendió el selector', () => {
    const uno = marcasDeVista({ marcados: ['layer-1'], claves: ['layer-1', 'layer-10'] });
    assert.deepEqual(uno, { marcados: ['layer-1', 'layer-10'], delSelector: ['layer-10'] });
    const dos = marcasDeVista({ ...uno, claves: ['layer-11'] });
    assert.deepEqual(dos, { marcados: ['layer-1', 'layer-11'], delSelector: ['layer-11'] });
    assert.deepEqual(marcasDeVista({ ...dos, claves: [] }), { marcados: ['layer-1'], delSelector: [] });
});

test('#3184: lo que ya se apagó a mano no sigue contando como del selector', () => {
    assert.deepEqual(marcasDeVista({ marcados: [], delSelector: ['layer-10'], claves: [] }), { marcados: [], delSelector: [] });
});
