// node --test tests/js/buscadorArbol.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
    consultaValida, agrupar, enOrden, moverResaltado, sumarPagina, caminoTexto, sidebarPlegado, irAResultado,
} from '../../resources/js/components/module/mapared/helper/buscadorArbol.js';

const r = (grupo, id, extra = {}) => ({ grupo, tipo: grupo, id, nombre: `${grupo} ${id}`, camino: [], ...extra });

test('consulta desde dos letras', () => {
    assert.equal(consultaValida(' a '), false);
    assert.equal(consultaValida('ab'), true);
    assert.equal(consultaValida(null), false);
});

test('agrupa en el orden fijo y el primero es el índice resaltado', () => {
    const grupos = agrupar([r('cliente', 1), r('troncal', 2), r('site', 3), r('olt', 4), r('equipo', 5), r('mufa', 6), r('caja', 7)], ['caja']);
    assert.deepEqual(grupos.map((g) => g.titulo), ['Site', 'OLT', 'Caja', 'Caja de empalme', 'Troncal', 'Equipo', 'Clientes']);
    assert.deepEqual(enOrden(grupos).map((i) => i.indice), [0, 1, 2, 3, 4, 5, 6]);
    assert.equal(enOrden(grupos)[0].grupo, 'site');
    assert.equal(grupos.find((g) => g.grupo === 'caja').hayMas, true);
    assert.deepEqual(agrupar([]), []);
});

test('las flechas recorren y dan la vuelta', () => {
    assert.equal(moverResaltado(0, 'ArrowDown', 3), 1);
    assert.equal(moverResaltado(2, 'ArrowDown', 3), 0);
    assert.equal(moverResaltado(0, 'ArrowUp', 3), 2);
    assert.equal(moverResaltado(0, 'ArrowDown', 0), -1);
});

test('la página siguiente se suma sin repetir y actualiza «ver más»', () => {
    const s = sumarPagina([r('caja', 1)], ['caja', 'mufa'], 'caja', { resultados: [r('caja', 1), r('caja', 2)], mas: [] });
    assert.deepEqual(s.resultados.map((i) => i.id), [1, 2]);
    assert.deepEqual(s.mas, ['mufa']);
});

test('camino y sidebar plegado', () => {
    assert.equal(caminoTexto(['Red', 'Distrito', 'OLT']), 'Red › Distrito › OLT');
    assert.equal(sidebarPlegado(0), true);
    assert.equal(sidebarPlegado(350), false);
});

const dobles = (nodos) => {
    const pasos = [];
    return {
        pasos,
        deps: {
            cargarRama: async (k) => pasos.push(`rama ${k}`),
            mezclar: (n) => pasos.push(`mezclar ${n[0].key}`),
            buscarNodo: async (k) => nodos[k] ?? null,
            abrir: (ramas) => pasos.push(`abrir ${ramas.join(',')}`),
            marcar: (n) => pasos.push(`marcar ${n.key}`),
            resaltar: (k) => pasos.push(`resaltar ${k}`),
            centrar: (n) => pasos.push(`centrar ${n.key}`),
            avisar: (t) => pasos.push(`aviso ${t}`),
        },
    };
};

test('abre las ramas en orden, marca el nodo y centra el mapa', async () => {
    const { pasos, deps } = dobles({ 'layer-5': { key: 'layer-5', coords: { lat: 1, lng: 2 } } });
    const ok = await irAResultado({ tipo: 'service_box', nombre: 'C', clave: 'layer-5', ubicado: true, ramas: ['root-node', 'network-root'] }, deps);
    assert.equal(ok, true);
    assert.deepEqual(pasos, ['rama root-node', 'rama network-root', 'abrir root-node,network-root', 'marcar layer-5', 'resaltar layer-5', 'centrar layer-5']);
});

test('sin coordenadas: lo marca y avisa, sin centrar', async () => {
    const { pasos, deps } = dobles({ 'layer-5': { key: 'layer-5', coords: null } });
    assert.equal(await irAResultado({ tipo: 'service_box', nombre: 'C', clave: 'layer-5', ubicado: false, ramas: [] }, deps), false);
    assert.ok(pasos.includes('marcar layer-5'));
    assert.ok(pasos.includes('aviso «C» no tiene ubicación en el mapa'));
    assert.ok(!pasos.some((p) => p.startsWith('centrar')));
});

test('una carpeta se resalta sin marcar lo que cuelga', async () => {
    const { pasos, deps } = dobles({ 'network-3': { key: 'network-3', coords: null } });
    await irAResultado({ tipo: 'folder', nombre: 'Distrito', clave: 'network-3', ramas: ['root-node'] }, deps);
    assert.ok(pasos.includes('resaltar network-3'));
    assert.ok(!pasos.some((p) => p.startsWith('marcar')));
});

test('el cliente se agrega al árbol con el nodo que manda el servidor', async () => {
    const { pasos, deps } = dobles({ 'client-9': { key: 'client-9', coords: { lat: 1, lng: 2 } } });
    await irAResultado({ tipo: 'cliente', nombre: 'X', clave: 'client-9', ubicado: true, nodo: { key: 'client-9' }, ramas: ['client-root'] }, deps);
    assert.deepEqual(pasos.slice(0, 2), ['rama client-root', 'mezclar client-9']);
    assert.ok(pasos.includes('centrar client-9'));
});

test('sin clave en el árbol solo avisa', async () => {
    const { pasos, deps } = dobles({});
    await irAResultado({ tipo: 'cliente', nombre: 'X', clave: null, ubicado: false, ramas: [] }, deps);
    assert.deepEqual(pasos, ['aviso «X» no tiene ubicación en el mapa']);
});

test('un solo buscador: el panel y la lupa usan el mismo componente y el mapa ya no trae el suyo', () => {
    const base = '../../resources/js/components/module/mapared/';
    const leer = (f) => readFileSync(new URL(base + f, import.meta.url), 'utf8');
    const mapa = leer('LeafletMapRed.vue');
    const arbol = leer('components/ProjectsComponent.vue');
    assert.equal(mapa.match(/<buscador-mapa-red/g).length, 1, 'solo el de la lupa');
    assert.match(mapa, /sidebarPlegado\(splitterModel\)[\s\S]{0,900}<buscador-mapa-red/);
    assert.equal(arbol.match(/<buscador-mapa-red/g).length, 1);
    assert.doesNotMatch(arbol, /Filtrar\.\.\./);
    assert.doesNotMatch(mapa, /mapared-buscador-overlay/);
});

test('#2862: abre el globo al llegar y apaga el indicador', async () => {
    const { pasos, deps } = dobles({ 'layer-8': { key: 'layer-8', coords: [[1, 2]] } });
    deps.abrirGlobo = async (n) => pasos.push('globo ' + n.key);
    deps.ocupado = (t) => pasos.push('ocupado ' + t);
    assert.equal(await irAResultado({ tipo: 'ducto_tunel', nombre: 'T', clave: 'layer-8', ubicado: true, ramas: [] }, deps), true);
    assert.deepEqual([pasos[0], pasos.at(-2), pasos.at(-1)], ['ocupado Abriendo «T»…', 'globo layer-8', 'ocupado null']);
});

test('#2862: si tarda avisa «Sigue cargando» y no se calla', async () => {
    const { pasos, deps } = dobles({ 'layer-8': { key: 'layer-8', coords: [[1, 2]] } });
    deps.lentoMs = 10;
    deps.ocupado = (t) => pasos.push('ocupado ' + t);
    deps.cargarRama = () => new Promise((r) => setTimeout(r, 40));
    await irAResultado({ tipo: 'caja', nombre: 'C', clave: 'layer-8', ubicado: true, ramas: ['a'] }, deps);
    assert.ok(pasos.includes('ocupado Sigue cargando «C»…'));
});

test('#2862: si falla una rama avisa el motivo y apaga el indicador', async () => {
    const { pasos, deps } = dobles({});
    deps.ocupado = (t) => pasos.push('ocupado ' + t);
    deps.cargarRama = async () => { throw new Error('500'); };
    assert.equal(await irAResultado({ tipo: 'caja', nombre: 'C', clave: 'layer-8', ramas: ['a'] }, deps), false);
    assert.ok(pasos.includes('aviso No se pudo abrir «C»: falló las ramas del árbol (500)'));
    assert.equal(pasos.at(-1), 'ocupado null');
});

test('#2862: nodo ausente avisa y el indicador se apaga', async () => {
    const { pasos, deps } = dobles({});
    deps.ocupado = (t) => pasos.push('ocupado ' + t);
    assert.equal(await irAResultado({ tipo: 'caja', nombre: 'C', clave: 'layer-9', ramas: [] }, deps), false);
    assert.ok(pasos.some((p) => p.includes('no se encontró')));
    assert.equal(pasos.at(-1), 'ocupado null');
});

import { caminoFinal as caminoFinal4143 } from '../../resources/js/components/module/mapared/helper/buscadorArbol.js';

test('#4143: tres filas con el mismo nombre se distinguen por el final de su ruta', () => {
    const rutas = [
        ['Red', 'Zona Norte', 'Distrito A', 'Caja 1'],
        ['Red', 'Zona Sur', 'Distrito B', 'Caja 1'],
        ['Red', 'Zona Este', 'Distrito C', 'Caja 1'],
    ];
    const textos = rutas.map((r) => caminoFinal4143(r));
    assert.equal(new Set(textos).size, 3);
    assert.equal(textos[0], '… › Distrito A › Caja 1');
    assert.equal(caminoFinal4143(['Red', 'Zona']), 'Red › Zona');
    assert.equal(caminoFinal4143([]), '');
});
