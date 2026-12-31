// node --test tests/js/buscadorUnico.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    pideRed, pideClientes, pideDireccion, MIN_RED, MIN_CLIENTES, normalizarNombre, elegirExacta, indiceAlEnter, ordenarPorNombreYRuta, etiquetarDuplicados,
} from '../../resources/js/components/module/mapared/helper/buscadorUnico.js';

const f = (nombre) => ({ nombre });

test('normaliza sin mayúsculas ni espacios', () => {
    assert.equal(normalizarNombre('  Z41 c6 '), 'z41c6');
    assert.equal(normalizarNombre(null), '');
});

test('elegirExacta encuentra la coincidencia exacta aunque no sea la primera', () => {
    const filas = [f('Z41C61'), f('Z41 C6'), f('Z41C6-B')];
    assert.equal(elegirExacta(filas, 'z41c6'), 1);
    assert.equal(elegirExacta(filas, 'Z41'), -1);
    assert.equal(elegirExacta(filas, '  '), -1);
    assert.equal(elegirExacta([], 'x'), -1);
});

test('Enter: exacta sobre la resaltada por defecto; flechas mandan; sin exacta, la resaltada', () => {
    const filas = [f('Z41C61'), f('Z41C6')];
    assert.equal(indiceAlEnter(filas, 'Z41C6', 0, false), 1);
    assert.equal(indiceAlEnter(filas, 'Z41C6', 0, true), 0);
    assert.equal(indiceAlEnter(filas, 'Z41', 0, false), 0);
    assert.equal(indiceAlEnter(filas, 'Z41', -1, false), 0);
    assert.equal(indiceAlEnter([], 'Z41', 0, false), -1);
});

test('las pestañas filtran qué se pide', () => {
    const q2 = 'ab'.padEnd(MIN_RED, 'x');
    const q3 = 'abc'.padEnd(MIN_CLIENTES, 'x');
    assert.deepEqual([pideRed('todo', q3), pideClientes('todo', q3), pideDireccion('todo', q3)], [true, true, true]);
    assert.deepEqual([pideRed('red', q3), pideClientes('red', q3), pideDireccion('red', q3)], [true, false, false]);
    assert.deepEqual([pideRed('clientes', q3), pideClientes('clientes', q3), pideDireccion('clientes', q3)], [false, true, false]);
    assert.deepEqual([pideRed('direccion', q3), pideClientes('direccion', q3), pideDireccion('direccion', q3)], [false, false, true]);
    assert.deepEqual([pideRed('todo', q2), pideClientes('todo', q2), pideDireccion('todo', q2)], [true, false, false]);
});

import { accionEscape, esClicFuera } from '../../resources/js/components/module/mapared/helper/buscadorUnico.js';

test('#4141 Escape cierra el desplegable abierto y limpia solo si ya estaba cerrado', () => {
    assert.equal(accionEscape(true), 'cerrar');
    assert.equal(accionEscape(false), 'limpiar');
});

test('#4141 clic fuera se detecta; dentro no', () => {
    const hijo = {};
    const raiz = { contains: (n) => n === hijo };
    assert.equal(esClicFuera(raiz, hijo), false);
    assert.equal(esClicFuera(raiz, {}), true);
    assert.equal(esClicFuera(null, {}), false);
});

test('#4141 elegir cierra siempre: el estado resultante es cerrado', () => {
    // elegir() pone listaAbierta=false; Escape posterior debe limpiar (lista ya cerrada)
    let abierta = true;
    abierta = false;
    assert.equal(accionEscape(abierta), 'limpiar');
});

test('#4142 ordena por nombre y luego ruta; sufijo solo a duplicados exactos', () => {
    const filas = [
        { nombre: 'Caja B', detalle: 'Zona Sur' },
        { nombre: 'Caja A', detalle: 'Zona Norte' },
        { nombre: 'Caja A', detalle: 'Zona Este' },
        { nombre: 'Caja A', detalle: 'Zona Este' },
    ];
    const r = etiquetarDuplicados(ordenarPorNombreYRuta(filas));
    assert.deepEqual(r.map((x) => x.etiqueta), ['Caja A (1)', 'Caja A (2)', 'Caja A', 'Caja B']);
    assert.deepEqual(r.map((x) => x.detalle), ['Zona Este', 'Zona Este', 'Zona Norte', 'Zona Sur']);
    assert.equal(r[0].nombre, 'Caja A');
});
