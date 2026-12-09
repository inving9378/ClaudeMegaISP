// node --test tests/js/mapaRedProyectoActivo.test.mjs
// #2535 (A2): chip «Dibujando en», selector de proyecto y destino de las altas con la barra nueva.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    textoChip, mensajeGuardado, opcionesProyectos, conBuscador, filtrarProyectos, nodoDeProyecto, destinoDibujo,
    TEXTO_SIN_PROYECTO, MENSAJE_SIN_PROYECTO, TOPE_SIN_BUSCADOR,
} from '../../resources/js/components/module/mapared/helper/proyectoActivo.js';

const filas = [
    { key: 'project-10', id: 10, name: 'Norte', tipo: 'carpeta' },
    { key: 'project-11', id: 11, name: 'Sur', tipo: 'carpeta' },
    { key: 'layer-5', id: 5, name: 'Caja suelta', tipo: 'junction_box' },
];

test('chip sin proyecto activo y con activo', () => {
    assert.equal(textoChip(null), TEXTO_SIN_PROYECTO);
    assert.equal(textoChip({ id: 10, name: 'Norte' }), 'Dibujando en: Norte');
});

test('aviso de éxito con el nombre del proyecto', () => {
    assert.equal(mensajeGuardado({ name: 'Norte' }), 'Guardado en Norte');
    assert.equal(mensajeGuardado(null), null);
});

test('opciones: solo carpetas de Proyectos, activo con palomita', () => {
    const o = opcionesProyectos(filas, { id: 11, name: 'Sur' });
    assert.deepEqual(o.map((x) => x.id), [10, 11]);
    assert.equal(o.find((x) => x.id === 11).activo, true);
    assert.equal(o.find((x) => x.id === 10).activo, false);
});

test('la red principal nunca es opción de destino', () => {
    const o = opcionesProyectos([...filas, { key: 'network-20', id: 20, name: 'Red', tipo: 'carpeta' }], null);
    assert.ok(!o.some((x) => x.id === 20));
});

test('activo en subcarpeta: se agrega primero', () => {
    const o = opcionesProyectos(filas, { id: 99, name: 'T0P1' });
    assert.equal(o[0].id, 99);
    assert.equal(o[0].activo, true);
});

test('buscador solo con más de 8 y filtro sin acentos', () => {
    const muchas = Array.from({ length: TOPE_SIN_BUSCADOR + 1 }, (_, i) => ({ id: i, name: `P${i}` }));
    assert.equal(conBuscador(muchas.slice(0, TOPE_SIN_BUSCADOR)), false);
    assert.equal(conBuscador(muchas), true);
    assert.deepEqual(filtrarProyectos([{ id: 1, name: 'Región Ñandú' }, { id: 2, name: 'Otro' }], 'region').map((x) => x.id), [1]);
});

test('destino: sin proyecto activo con barra nueva → mensaje claro', () => {
    assert.deepEqual(destinoDibujo({ barraNueva: true }), { proyecto: null, mensaje: MENSAJE_SIN_PROYECTO });
});

test('destino: con activo y sin selección → el activo', () => {
    const d = destinoDibujo({ barraNueva: true, activo: { id: 10, name: 'Norte' } });
    assert.equal(d.origen, 'activo');
    assert.equal(d.proyecto.id, 10);
    assert.equal(d.proyecto.classification, 'project');
});

test('destino: la carpeta elegida en el árbol manda sobre el activo', () => {
    const sel = { id: 77, key: 'project-77', classification: 'project', name: 'Elegida' };
    const d = destinoDibujo({ barraNueva: true, seleccion: sel, activo: { id: 10, name: 'Norte' } });
    assert.equal(d.origen, 'arbol');
    assert.equal(d.proyecto.id, 77);
});

test('destino: cambio de proyecto activo reemplaza el nodo puesto desde el activo anterior', () => {
    const viejo = nodoDeProyecto({ id: 10, name: 'Norte' });
    const d = destinoDibujo({ barraNueva: true, seleccion: viejo, activo: { id: 11, name: 'Sur' } });
    assert.equal(d.proyecto.id, 11);
    assert.equal(d.origen, 'activo');
});

test('barra vieja: sin cambios (sin selección no hay destino ni mensaje nuevo)', () => {
    assert.deepEqual(destinoDibujo({ barraNueva: false, activo: { id: 10, name: 'Norte' } }), { proyecto: null, mensaje: null });
    const sel = { id: 77, classification: 'project', name: 'Elegida' };
    assert.equal(destinoDibujo({ barraNueva: false, seleccion: sel }).proyecto, sel);
});
