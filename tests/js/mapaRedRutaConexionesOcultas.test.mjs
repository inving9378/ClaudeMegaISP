// #3145 — conexiones ocultas que se dibujan al encender una ruta. Uso: node --test tests/js/mapaRedRutaConexionesOcultas.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { conexionesOcultasDeRuta } from "../../resources/js/components/module/mapared/helper/rutasFijas.js";

const conexion = (_k, a, b, visible = false) => ({ _k, from_element: `port-${a}`, to_element: `port-${b}`, visible });
const encendidos = (...ids) => (id) => ids.includes(id);
const claves = (...args) => [...conexionesOcultasDeRuta(...args)];

test("sin rutas encendidas no hay ocultas", () => {
    assert.deepEqual(claves([conexion("a", 1, 2)], [], encendidos()), []);
});

test("la oculta del trazo se incluye, por ambos extremos o por ruta directa", () => {
    assert.deepEqual(claves([conexion("a", 1, 2)], ["port-9"], encendidos(1, 2)), ["a"]);
    assert.deepEqual(claves([conexion("a", 1, 2)], ["port-1"], encendidos()), ["a"]);
});

test("sin _k se usa el id", () => {
    const c = { id: 7, from_element: "port-1", to_element: "port-2", visible: false };
    assert.deepEqual(claves([c], ["port-9"], encendidos(1, 2)), [7]);
});

test("la visible del trazo no se incluye", () => {
    assert.deepEqual(claves([conexion("a", 1, 2, true)], ["port-1"], encendidos(1, 2)), []);
});

test("la oculta fuera del trazo no se incluye", () => {
    assert.deepEqual(claves([conexion("a", 3, 4)], ["port-1"], encendidos(1, 2)), []);
});

test("un solo extremo encendido no basta", () => {
    assert.deepEqual(claves([conexion("a", 1, 3)], ["port-9"], encendidos(1)), []);
});

test("un hilo de cable no cuenta como puerto", () => {
    const c = { _k: "a", from_element: "polyline-port-5-1", to_element: "port-2", visible: false };
    assert.deepEqual(claves([c], ["port-9"], encendidos(1, 2)), []);
});

test("ruta apagada (lista vacía) no deja ocultas aunque queden puertos marcados", () => {
    assert.deepEqual(claves([conexion("a", 1, 2)], [], encendidos(1, 2)), []);
});
