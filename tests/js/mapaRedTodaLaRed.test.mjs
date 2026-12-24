// node --test tests/js/mapaRedTodaLaRed.test.mjs
// #3091: casilla maestra «Toda la red» del panel Capas.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { elementosPorCapa, estadoTodaLaRed, encenderTodaLaRed, apagarTodaLaRed, textoTodaLaRed } from '../../resources/js/components/module/mapared/helper/todaLaRed.js';

const nodos = [
    { key: 'p', dialog: 'folder' },
    { key: 's1', dialog: 'site', coords: [1, 1] },
    { key: 't1', dialog: 'route', has_coords: true },
    { key: 't2', dialog: 'route', has_coords: true },
    { key: 'm1', dialog: 'junction_box', coords: [1, 1] },
    { key: 'n1', dialog: 'service_box', coords: [1, 1] },
    { key: 'sin', dialog: 'service_box' },
    { key: 'po', dialog: 'pole', coords: [1, 1] },
];
const todas = { olt: true, troncales: true, mufas: true, naps: true };
const porCapa = elementosPorCapa(nodos);
const claves = ['s1', 't1', 't2', 'm1', 'n1'];

test('solo entran las capas principales con posición', () => {
    assert.deepEqual(porCapa.flatMap((c) => c.claves), claves);
});

test('encender marca todo, respeta lo ya marcado y apagar lo quita menos lo de una ruta', () => {
    const r = encenderTodaLaRed({ porCapa, marcados: ['po', 't1'], porRuta: ['t1'] });
    assert.deepEqual([...r.marcados].sort(), ['po', ...claves].sort());
    assert.deepEqual(r.porRuta, []);
    assert.deepEqual(apagarTodaLaRed({ porCapa, marcados: r.marcados }), ['po']);
    assert.deepEqual(apagarTodaLaRed({ porCapa, marcados: r.marcados, porRuta: ['t1'] }).sort(), ['po', 't1']);
});

test('estado encendido, apagado y mixto', () => {
    const estado = (marcados, encendidas = todas) => estadoTodaLaRed({ porCapa, marcados: new Set(marcados), encendidas });
    assert.equal(estado(claves), 'on');
    assert.equal(estado([]), 'off');
    assert.equal(estado(['po']), 'off');
    assert.equal(estado(['t1']), 'mixto');
    assert.equal(estado(claves, { ...todas, naps: false }), 'mixto');
    assert.equal(estado(claves, {}), 'off');
    assert.equal(estadoTodaLaRed({}), 'off');
});

test('el tope es por capa y se avisa en el texto', () => {
    const topadas = elementosPorCapa(nodos, 1);
    const r = encenderTodaLaRed({ porCapa: topadas });
    assert.deepEqual(r.marcados, ['s1', 't1', 'm1', 'n1']);
    assert.equal(estadoTodaLaRed({ porCapa: topadas, marcados: new Set(r.marcados), encendidas: todas }), 'on');
    const texto = textoTodaLaRed({ porCapa: topadas, marcados: new Set(r.marcados), dibujadas: new Set(['s1', 't1']), pendientes: new Map([['m1', {}]]) });
    assert.equal(texto, 'Pintados 2 de 5 · 1 fuera de vista (se pintan al mover el mapa) · tope alcanzado en Rutas y troncales');
});

test('lo de una capa apagada no cuenta como pintado', () => {
    const texto = textoTodaLaRed({ porCapa, marcados: new Set(claves), dibujadas: new Set(claves), encendidas: { ...todas, troncales: false } });
    assert.equal(texto, 'Pintados 3 de 5');
});

test('sin nada pintado no hay texto', () => {
    assert.equal(textoTodaLaRed({ porCapa }), '');
});
