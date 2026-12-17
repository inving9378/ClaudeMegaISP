// node --test tests/js/mapaRedProyectoActivo.test.mjs
// #2535 (A2): chip «Dibujando en», selector de proyecto y destino de las altas con la barra nueva.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    textoChip, mensajeGuardado, opcionesProyectos, conBuscador, filtrarProyectos, nodoDeProyecto, destinoDibujo,
    esCarpetaDeRed, gemelaDeProyectos, avisoDibujoEnGemela,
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

// #2725: acción «Ver en el árbol» del aviso de alta.
import { ofrecerVerEnArbol, ramasDelNodo } from '../../resources/js/components/module/mapared/helper/proyectoActivo.js';

test('la acción solo se ofrece con proyecto y elemento con clave', () => {
    assert.equal(ofrecerVerEnArbol({ id: 10, name: 'Norte' }, { key: 'layer-5' }), true);
    assert.equal(ofrecerVerEnArbol(null, { key: 'layer-5' }), false);
    assert.equal(ofrecerVerEnArbol({ id: 10, name: 'Norte' }, null), false);
    assert.equal(ofrecerVerEnArbol({ id: 10, name: 'Norte' }, {}), false);
});

test('ramas hasta el nodo, de la raíz hacia abajo; cortan en ciclo o padre sin cargar', () => {
    const nodos = {
        'root-node': { key: 'root-node', parent_key: null },
        'project-10': { key: 'project-10', parent_key: 'root-node' },
        'folder-3': { key: 'folder-3', parent_key: 'project-10' },
        'layer-5': { key: 'layer-5', parent_key: 'folder-3' },
        'layer-9': { key: 'layer-9', parent_key: 'folder-x' },
        'a': { key: 'a', parent_key: 'b' },
        'b': { key: 'b', parent_key: 'a' },
    };
    const buscar = (k) => nodos[k] ?? null;
    assert.deepEqual(ramasDelNodo('layer-5', buscar), ['root-node', 'project-10', 'folder-3']);
    assert.deepEqual(ramasDelNodo('layer-9', buscar), ['folder-x']);
    assert.deepEqual(ramasDelNodo('nada', buscar), []);
    assert.deepEqual(ramasDelNodo('a', buscar), ['b']);
});

// #3083: «Agregar elemento» con una carpeta de «Red» elegida dibuja en su gemela de Proyectos (misma fila).
const carpetaRed = { id: 42, key: 'network-42', name: 'Troncal A', classification: 'network', parent_id: 7, is_layer: false, dialog: 'folder' };

test('carpeta de Red: destino = su gemela de Proyectos, con aviso de planeado', () => {
    const d = destinoDibujo({ barraNueva: true, seleccion: carpetaRed, activo: { id: 10, name: 'Norte' } });
    assert.equal(d.origen, 'red');
    assert.equal(d.proyecto.id, 42);
    assert.equal(d.proyecto.key, 'project-42');
    assert.equal(d.proyecto.classification, 'project');
    assert.equal(d.proyecto.parent_id, 7);
    assert.equal(d.aviso, 'Se dibuja en Proyectos › Troncal A (planeado)');
    assert.equal(d.aviso, avisoDibujoEnGemela('Troncal A'));
});

test('carpeta de Red: la gemela ya puesta sigue avisando y manda sobre el activo', () => {
    const gemela = gemelaDeProyectos(carpetaRed);
    const d = destinoDibujo({ barraNueva: true, seleccion: gemela, activo: { id: 10, name: 'Norte' } });
    assert.equal(d.proyecto, gemela);
    assert.equal(d.origen, 'red');
    assert.ok(d.aviso.includes('Troncal A'));
    assert.equal(mensajeGuardado(gemela), 'Guardado en Proyectos › Troncal A (planeado)');
});

test('carpeta de Red: también con la barra vieja y sin proyecto activo', () => {
    assert.equal(destinoDibujo({ seleccion: carpetaRed }).proyecto.key, 'project-42');
});

test('no son carpeta de Red: la raíz, un elemento con posición, una capa o una carpeta de Proyectos', () => {
    assert.equal(esCarpetaDeRed({ id: null, key: 'network-root', classification: 'network' }), false);
    assert.equal(esCarpetaDeRed({ ...carpetaRed, key: 'layer-42', is_layer: true }), false);
    assert.equal(esCarpetaDeRed({ ...carpetaRed, has_coords: true }), false);
    assert.equal(esCarpetaDeRed({ id: 42, key: 'project-42', classification: 'project' }), false);
    assert.equal(gemelaDeProyectos({ id: 5, key: 'layer-5', classification: 'network', is_layer: true }), null);
    assert.deepEqual(destinoDibujo({ barraNueva: true, seleccion: { id: null, key: 'network-root', classification: 'network' } }),
        { proyecto: null, mensaje: MENSAJE_SIN_PROYECTO });
});

test('carpeta de Proyectos: sigue igual (sin aviso de gemela)', () => {
    const sel = { id: 77, key: 'project-77', classification: 'project', name: 'Elegida' };
    const d = destinoDibujo({ barraNueva: true, seleccion: sel });
    assert.equal(d.origen, 'arbol');
    assert.equal(d.aviso, undefined);
    assert.equal(mensajeGuardado(sel), 'Guardado en Elegida');
});
