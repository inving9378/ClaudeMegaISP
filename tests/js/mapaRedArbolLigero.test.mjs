// node --test tests/js/mapaRedArbolLigero.test.mjs
// #2226: interruptor del árbol ligero, posición de un nodo, lotes y completado.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    arbolLigeroActivo, fijarArbolPorDefecto, tienePosicion, enLotes, completarSobre,
} from '../../resources/js/components/module/mapared/helper/arbolLigero.js';
import { hojasDeRama } from '../../resources/js/components/module/mapared/helper/permitidoMapa.js';

const navegador = (search = '', guardado = {}) => {
    const datos = { ...guardado };
    return {
        location: { search },
        localStorage: { getItem: (k) => datos[k] ?? null, setItem: (k, v) => { datos[k] = String(v); } },
        datos,
    };
};

test('apagado por defecto; la configuración lo enciende para quien no eligió', () => {
    fijarArbolPorDefecto(false);
    assert.equal(arbolLigeroActivo(navegador()), false);
    fijarArbolPorDefecto(true);
    assert.equal(arbolLigeroActivo(navegador()), true);
    fijarArbolPorDefecto(false);
});

test('el parámetro de la URL queda guardado en ese navegador', () => {
    const win = navegador('?arbol=ligero');
    assert.equal(arbolLigeroActivo(win), true);
    win.location.search = '';
    assert.equal(arbolLigeroActivo(win), true);
    win.location.search = '?arbol=completo';
    assert.equal(arbolLigeroActivo(win), false);
});

test('«completo» apaga aunque la configuración encienda', () => {
    fijarArbolPorDefecto(true);
    assert.equal(arbolLigeroActivo(navegador('?arbol=completo')), false);
    fijarArbolPorDefecto(false);
});

test('la carga por zona tiene prioridad', () => {
    assert.equal(arbolLigeroActivo(navegador('?arbol=ligero', { 'mapared-zona': '1' })), false);
});

test('posición por coordenadas o por has_coords', () => {
    assert.equal(tienePosicion({ coords: { lat: 1, lng: 2 } }), true);
    assert.equal(tienePosicion({ has_coords: true }), true);
    assert.equal(tienePosicion({ has_coords: false }), false);
    assert.equal(tienePosicion(null), false);
});

test('«encender rama» cuenta los elementos del esqueleto y no las carpetas', () => {
    const rama = { key: 'project-1', has_coords: false, children: [
        { key: 'layer-1', has_coords: true, children: [] },
        { key: 'project-2', has_coords: false, children: [{ key: 'client-3', has_coords: true }] },
    ] };
    assert.deepEqual(hojasDeRama(rama).sort(), ['client-3', 'layer-1']);
});

test('lotes y completado', () => {
    assert.deepEqual(enLotes([1, 2, 3, 4, 5], 2), [[1, 2], [3, 4], [5]]);
    const nodo = { key: 'layer-1', level: 3, ligero: true, has_coords: true, children: [] };
    completarSobre(nodo, { key: 'layer-1', coords: [1, 2] });
    assert.deepEqual(nodo, { key: 'layer-1', children: [], coords: [1, 2] });
});
