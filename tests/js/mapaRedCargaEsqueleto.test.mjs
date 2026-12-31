// node --test tests/js/mapaRedCargaEsqueleto.test.mjs
// #4253 (fase 2 de #3571): la carga del árbol del Mapa de Red — (a) esqueleto primero, (b) respaldo a getProjects si
// el esqueleto falla o viene vacío, (c) con más de 2000 pendientes se baja el árbol completo en vez de pedir lotes.
// Sin tocar la app: un hook de ESM (solo en esta prueba) resuelve imports sin extensión y sustituye request.js y las
// dependencias de mapa/Quasar que useNodeMap trae; los pedidos HTTP se simulan con globalThis.axios.
import { register } from 'node:module';
import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

const DEP_MAPA = /(maps\/helper\/mapUtils|useMapConnections|hook\/comunValues|useLocalStorage)(\.js)?$/;
const REQUEST = /mapared\/helper\/request(\.js)?$/;
const stub = (codigo) => ({ url: 'data:text/javascript,' + encodeURIComponent(codigo), shortCircuit: true });
const hook = `
export async function resolve(spec, ctx, next) {
  const deUseNodeMap = (ctx.parentURL || '').endsWith('/composables/useNodeMap.js');
  if (deUseNodeMap && ${DEP_MAPA}.test(spec)) return (${stub.toString()})('export const routes={};export const currentSearch=()=>"";export const getFromLocalStorage=()=>null;export const setToLocalStorage=()=>{};');
  if (deUseNodeMap && ${REQUEST}.test(spec)) return (${stub.toString()})('export const getHijos=async()=>[];export const zonaActiva=()=>true;export const getDetalle=(k)=>globalThis.__req.getDetalle(k);export const getProjects=()=>globalThis.__req.getProjects();');
  if (spec.startsWith('.') && !/\\.\\w+$/.test(spec)) { try { return await next(spec + '.js', ctx); } catch (e) {} }
  return next(spec, ctx);
}`;
register('data:text/javascript,' + encodeURIComponent(hook));

const store = {};
globalThis.window = { localStorage: { getItem: (k) => store[k] ?? null, setItem: (k, v) => { store[k] = String(v); } }, location: { search: '' } };
globalThis.__req = {};

const RAIZ = '../../resources/js/';
const { getEsqueleto, getProjects: getProjectsReal } = await import(RAIZ + 'components/module/mapared/helper/request.js');
const { arbolLigeroActivo } = await import(RAIZ + 'components/module/mapared/helper/arbolLigero.js');
const nodeMap = await import(RAIZ + 'composables/useNodeMap.js');

// Misma línea que ProjectsComponent.loadData (#2226).
const cargar = async () => (arbolLigeroActivo() && (await getEsqueleto())) || (await getProjectsReal());

const ligeros = (n) => Array.from({ length: n }, (_, i) => ({ key: `layer-${i}`, id: i, ligero: true, has_coords: true, dialog: 'service_box' }));
const completos = (nodos) => nodos.map((n) => ({ key: n.key, id: n.id, coords: [1, 2], dialog: n.dialog }));

beforeEach(() => {
    for (const k of Object.keys(store)) delete store[k];
    window.location.search = '';
    nodeMap.setNodes([]);
});

test('(a) con el árbol ligero se pide primero el esqueleto y no se baja el árbol completo', async () => {
    store['mapared-arbol-ligero'] = '1';
    const urls = [];
    globalThis.axios = { get: async (url) => { urls.push(url); return { data: [{ key: 'a' }, { key: 'b' }] }; } };
    const nodos = await cargar();
    assert.deepEqual(urls, ['/mapa-red/api/projects/esqueleto']);
    assert.ok(nodos.every((n) => n.ligero === true));
});

test('(b) si el esqueleto falla o viene vacío, respaldo a /projects completo', async () => {
    store['mapared-arbol-ligero'] = '1';
    for (const esqueleto of [() => { throw new Error('500'); }, () => ({ data: [] })]) {
        const urls = [];
        globalThis.axios = { get: async (url) => { urls.push(url); if (url.endsWith('/esqueleto')) return esqueleto(); return { data: [{ key: 'x', coords: [0, 0] }] }; } };
        const nodos = await cargar();
        assert.deepEqual(urls, ['/mapa-red/api/projects/esqueleto', '/mapa-red/api/projects']);
        assert.equal(nodos[0].ligero, undefined);
    }
});

test('(b) con ?arbol=completo ni se pide el esqueleto', async () => {
    window.location.search = '?arbol=completo';
    const urls = [];
    globalThis.axios = { get: async (url) => { urls.push(url); return { data: [{ key: 'x' }] }; } };
    await cargar();
    assert.deepEqual(urls, ['/mapa-red/api/projects']);
});

test('(c) hasta 2000 pendientes se completan por lotes de detalle', async () => {
    const lista = ligeros(2000);
    nodeMap.setNodes(lista);
    const lotes = [];
    let completoPedido = 0;
    globalThis.__req.getDetalle = async (keys) => { lotes.push(keys.length); return completos(keys.map((k) => lista.find((n) => n.key === k) ?? { key: k })); };
    globalThis.__req.getProjects = async () => { completoPedido++; return []; };
    await nodeMap.completarNodos(lista);
    assert.equal(completoPedido, 0);
    assert.ok(lotes.length > 1 && lotes.every((t) => t <= 400));
    assert.equal(lotes.reduce((a, b) => a + b, 0), 2000);
    assert.ok(lista.every((n) => !n.ligero && n.coords));
});

test('(c) con más de 2000 pendientes se baja el árbol completo una sola vez y no se piden lotes', async () => {
    const lista = ligeros(2001);
    nodeMap.setNodes(lista);
    let completoPedido = 0;
    let detalle = 0;
    globalThis.__req.getDetalle = async () => { detalle++; return []; };
    globalThis.__req.getProjects = async () => { completoPedido++; return completos(lista); };
    await nodeMap.completarNodos(lista);
    assert.equal(completoPedido, 1);
    assert.equal(detalle, 0);
    assert.ok(lista.every((n) => !n.ligero && n.coords));
});
