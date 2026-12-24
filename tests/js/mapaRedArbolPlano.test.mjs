// #3271 — node --test tests/js/mapaRedArbolPlano.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import {
    filasVisibles,
    casillas,
    siguienteDeParcial,
    marcarNodo,
    todasAbiertas,
} from "../../resources/js/components/module/mapared/helper/arbolPlano.js";

const n = (key, children = [], extra = {}) => ({ key, children, ...extra });
const arbol = () => [n("raiz", [n("a", [n("a1"), n("a2")]), n("b", [n("b1")]), n("perezosa", [], { lazy: true })])];
const claves = (filas) => filas.map((f) => f.key);

test("solo se ven las ramas abiertas, en orden y con sus ancestros", () => {
    assert.deepEqual(claves(filasVisibles(arbol(), new Set())), ["raiz"]);
    const filas = filasVisibles(arbol(), new Set(["raiz", "a"]));
    assert.deepEqual(claves(filas), ["raiz", "a", "a1", "a2", "b", "perezosa"]);
    assert.deepEqual(filas[2].ancestros, ["raiz", "a"]);
    assert.equal(filas[1].abierta, true);
    assert.equal(filas[2].conFlecha, false);
});

test("una rama abierta dentro de una cerrada no se ve", () => {
    assert.deepEqual(claves(filasVisibles(arbol(), new Set(["a"]))), ["raiz"]);
});

test("la rama sin pedir lleva flecha y no lleva casilla; ya cargada, sí", () => {
    const fila = filasVisibles(arbol(), new Set(["raiz"])).find((f) => f.key === "perezosa");
    assert.equal(fila.conFlecha, true);
    assert.equal(casillas(arbol(), new Set()).get("perezosa").sinCasilla, true);
    const cargada = new Set(["perezosa"]);
    assert.equal(casillas(arbol(), new Set(), cargada).get("perezosa").sinCasilla, false);
    assert.equal(filasVisibles(arbol(), new Set(["raiz"]), cargada).at(-1).conFlecha, false);
});

test("la carpeta queda marcada, parcial o vacía según sus hojas", () => {
    const parcial = casillas(arbol(), new Set(["a1"]));
    assert.equal(parcial.get("a").parcial, true);
    assert.equal(parcial.get("raiz").parcial, true);
    const completa = casillas(arbol(), new Set(["a1", "a2"]));
    assert.equal(completa.get("a").marcado, true);
    assert.equal(completa.get("a").parcial, false);
    assert.equal(completa.get("b").marcado, false);
    assert.equal(completa.get("raiz").parcial, true);
});

test("marcar una carpeta marca sus hojas; desmarcarla quita también las carpetas", () => {
    const c = casillas(arbol(), new Set());
    assert.deepEqual(marcarNodo(["b1"], c.get("a"), true), ["b1", "a1", "a2"]);
    assert.deepEqual(marcarNodo(["a", "a1", "b1", "a2"], c.get("a"), false), ["b1"]);
});

test("clic en parcial: marca todo si ningún hijo está completo; si no, desmarca", () => {
    assert.equal(siguienteDeParcial(casillas(arbol(), new Set(["a1"])).get("raiz")), true);
    assert.equal(siguienteDeParcial(casillas(arbol(), new Set(["b1"])).get("raiz")), false);
});

test("expandir todo abre cada rama con hijos sin perder las abiertas", () => {
    assert.deepEqual(todasAbiertas(arbol(), ["otra"]), ["otra", "raiz", "a", "b"]);
});
