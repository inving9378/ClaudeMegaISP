// node --test tests/js/mapaRedFiltroArbol.test.mjs
// #2096: filtro del árbol del Mapa de Red (coincidencias, conteo, ramas abiertas y limpiar).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    filtrarArbol, resumenCoincidencias, memoriaDeRamas, tipoDeNodo, marcarCoincidencias, mismasRamas,
} from '../../resources/js/components/module/mapared/helper/filtroArbol.js';

const carpeta = (key, padre, name) => ({ key, parent_key: padre, name, dialog: 'folder', is_layer: false });
const capa = (key, padre, name, dialog) => ({ key, parent_key: padre, name, dialog, is_layer: true });
const nodos = [
    { key: 'root-node', parent_key: null, name: 'Meganet' },
    { key: 'network-root', parent_key: 'root-node', name: 'Red' },
    carpeta('network-1', 'network-root', 'Distrito Álamo'),
    carpeta('network-2', 'network-1', 'Sector Norte'),
    carpeta('network-3', 'network-root', 'Distrito Sur'),
    capa('layer-1', 'network-2', 'Troncal Alamo 48', 'route'),
    capa('layer-2', 'network-2', 'Caja Roble 01', 'service_box'),
    capa('layer-3', 'network-3', 'Site Cedro', 'site'),
    capa('layer-4', 'network-3', 'Mufa Alamo', 'junction_box'),
    capa('layer-5', 'network-3', 'Alamo región', 'region'),
];

test('con menos de dos letras no se filtra', () => {
    assert.equal(filtrarArbol(nodos, ''), null);
    assert.equal(filtrarArbol(nodos, ' a '), null);
    assert.equal(filtrarArbol(nodos, null), null);
});

test('busca por carpeta, troncal, caja y site', () => {
    const casos = [['sector', 'network-2'], ['troncal alamo', 'layer-1'], ['ROBLE', 'layer-2'], ['cedro', 'layer-3']];
    for (const [texto, clave] of casos) {
        assert.deepEqual([...filtrarArbol(nodos, texto).claves], [clave], texto);
    }
    // Las raíces, las mufas y las regiones no son de los cuatro tipos pedidos.
    assert.equal(filtrarArbol(nodos, 'meganet').total, 0);
    assert.equal(tipoDeNodo(nodos.at(-1)), null);
});

test('cuenta sin distinguir acentos, por tipo y por rama, y abre solo las ramas con coincidencias', () => {
    const r = filtrarArbol(nodos, 'álamo');
    assert.equal(r.total, 2);
    assert.deepEqual(r.porTipo, { site: 0, carpeta: 1, troncal: 1, caja: 0 });
    assert.deepEqual(r.ramas, ['root-node', 'network-root', 'network-1', 'network-2']);
    assert.equal(r.porRama['network-root'], 2);
    assert.equal(r.porRama['network-1'], 1);
    assert.equal(r.porRama['network-3'], undefined);
    assert.equal(resumenCoincidencias(r), '2 coincidencias en el árbol: 1 carpeta, 1 troncal');
    assert.match(resumenCoincidencias(filtrarArbol(nodos, 'zzz')), /no tiene carpetas/);
});

test('con demasiadas filas deja ramas sin abrir y lo dice, sin dejar de contar', () => {
    const corto = filtrarArbol([...nodos, capa('layer-9', 'network-3', 'Caja Alamo sur', 'service_box')], 'alamo', 1);
    assert.equal(corto.total, 3);
    assert.equal(corto.sinAbrir, 2);
    assert.ok(!corto.ramas.includes('network-3'));
    assert.match(resumenCoincidencias(corto), /Sin abrir: 2/);
});

test('limpiar devuelve el árbol exactamente como estaba', () => {
    const m = memoriaDeRamas();
    const antes = ['root-node', 'network-root', 'network-3'];
    let abiertas = m.abrir(antes, filtrarArbol(nodos, 'sector').ramas);
    assert.deepEqual(abiertas, ['root-node', 'network-root', 'network-3', 'network-1']);
    // Otra consulta parte de lo de antes: no se acumulan las ramas de la anterior.
    abiertas = m.abrir(abiertas, filtrarArbol(nodos, 'cedro').ramas);
    assert.deepEqual(abiertas, antes);
    // Aunque la persona cierre o abra ramas mientras busca.
    assert.deepEqual(m.guardar(['root-node']), antes);
    assert.deepEqual(m.limpiar(['root-node']), antes);
    // Sin búsqueda en curso no cambia nada.
    assert.deepEqual(m.limpiar(['root-node']), ['root-node']);
    assert.deepEqual(m.guardar(['root-node']), ['root-node']);
});

test('lo elegido en la lista se queda abierto al limpiar', () => {
    const m = memoriaDeRamas();
    m.elegir(['network-9']); // sin búsqueda no recuerda nada
    m.abrir(['root-node'], ['network-root']);
    m.elegir(['root-node', 'network-1']);
    assert.deepEqual(m.limpiar([]), ['root-node', 'network-1']);
});

test('las marcas del árbol solo cambian en las claves que cambian', () => {
    const tocadas = [];
    const claves = new (class extends Set {
        add(k) { if (!this.has(k)) tocadas.push(`+${k}`); return super.add(k); }
        delete(k) { tocadas.push(`-${k}`); return super.delete(k); }
    })();
    const porRama = {};
    marcarCoincidencias(claves, porRama, filtrarArbol(nodos, 'alamo'));
    assert.deepEqual([...claves], ['network-1', 'layer-1']);
    assert.equal(porRama['network-root'], 2);
    tocadas.length = 0;
    marcarCoincidencias(claves, porRama, filtrarArbol(nodos, 'alam'));
    assert.deepEqual(tocadas, []);
    marcarCoincidencias(claves, porRama, filtrarArbol(nodos, 'troncal alamo'));
    assert.deepEqual(tocadas, ['-network-1']);
    assert.equal(porRama['network-root'], 1);
    marcarCoincidencias(claves, porRama, null);
    assert.equal(claves.size, 0);
    assert.deepEqual(porRama, {});
});

test('las mismas ramas en otro orden no cuentan como cambio', () => {
    assert.ok(mismasRamas(['a', 'b'], ['b', 'a']));
    assert.ok(!mismasRamas(['a'], ['a', 'b']));
    assert.ok(!mismasRamas(['a', 'c'], ['a', 'b']));
});

test('al renombrar un nodo se busca por el nombre nuevo', () => {
    const lista = [carpeta('network-7', null, 'Antes')];
    assert.equal(filtrarArbol(lista, 'antes').total, 1);
    lista[0].name = 'Después';
    assert.equal(filtrarArbol(lista, 'antes').total, 0);
    assert.equal(filtrarArbol(lista, 'despues').total, 1);
});

// #3249 — Escape/X: limpiar cancela lo pendiente y una carga tardía no vuelve a filtrar.
const { esperasDeFiltro } = await import("../../resources/js/components/module/mapared/helper/filtroArbol.js");
const { accionEscape } = await import("../../resources/js/components/module/mapared/helper/buscadorArbol.js");

test("Escape limpia si hay texto y cierra si está vacío", () => {
    assert.equal(accionEscape("ab"), "limpiar");
    assert.equal(accionEscape(""), "cerrar");
    assert.equal(accionEscape(null), "cerrar");
});

test("cancelar descarta las esperas y la carga que venía en camino", async (t) => {
    t.mock.timers.enable({ apis: ["setTimeout"] });
    const hecho = [];
    let resolver;
    const esperas = esperasDeFiltro({
        aplicar: () => hecho.push("aplicar"),
        completar: () => new Promise((r) => (resolver = r)),
        ocupado: (si) => hecho.push(si),
    });
    esperas.programar();
    esperas.cancelar();
    t.mock.timers.tick(5000);
    assert.deepEqual(hecho.filter((x) => x === "aplicar"), []);

    esperas.programar();
    t.mock.timers.tick(300);
    t.mock.timers.tick(1200);
    esperas.cancelar();
    hecho.length = 0;
    resolver();
    await new Promise((r) => setImmediate(r));
    assert.deepEqual(hecho, []);
});

test("sin nada que completar no hay indicador ni segundo filtrado", (t) => {
    t.mock.timers.enable({ apis: ["setTimeout"] });
    const hecho = [];
    const esperas = esperasDeFiltro({
        aplicar: () => hecho.push("aplicar"),
        completar: () => null,
        ocupado: (si) => hecho.push(si),
    });
    esperas.programar();
    hecho.length = 0;
    t.mock.timers.tick(5000);
    assert.deepEqual(hecho, ["aplicar"]);
});
