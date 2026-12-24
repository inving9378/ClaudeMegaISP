import test from "node:test";
import assert from "node:assert/strict";
import { seleccionarPorArea } from "./capaPorArea.js";

const nodos = [
    { key: "layer-1", dialog: "pole", coords: { lat: 1, lng: 1 } },
    { key: "client-1", dialog: "client", coords: { lat: 1, lng: 1 } },
    { key: "client-2", dialog: "client", coords: { lat: 1, lng: 1 } },
    { key: "layer-2", dialog: "service_box", coords: { lat: 1, lng: 1 } },
];
const base = { nodos, zoom: 18, encendidas: { postes: true, clientes: true }, permitida: () => false };

test("pinta postes y clientes del área aunque no estén marcados; nada más", () => {
    const r = seleccionarPorArea(base);
    assert.deepEqual(r.pintar.map((n) => n.key), ["layer-1", "client-1", "client-2"]);
    assert.deepEqual(r.avisos, { postes: "", clientes: "" });
});

test("no repite lo que ya dibuja el árbol", () => {
    const r = seleccionarPorArea({ ...base, permitida: (k) => k === "client-1" });
    assert.deepEqual(r.pintar.map((n) => n.key), ["layer-1", "client-2"]);
});

test("zoom mínimo y casilla apagada", () => {
    assert.deepEqual(seleccionarPorArea({ ...base, zoom: 16 }).pintar.map((n) => n.key), ["layer-1"]);
    assert.equal(seleccionarPorArea({ ...base, encendidas: {} }).pintar.length, 0);
});

test("sin datos en la vista", () => {
    assert.deepEqual(seleccionarPorArea({ ...base, nodos: [] }).avisos, { postes: "sin datos", clientes: "sin datos" });
    assert.equal(seleccionarPorArea({ ...base, nodos: [], truncado: true }).avisos.postes, "acerca el mapa");
});

test("con solo de rutas encendidas no agrega clientes", () => {
    const r = seleccionarPorArea({ ...base, soloDeRutas: true });
    assert.deepEqual(r.pintar.map((n) => n.key), ["layer-1"]);
    assert.equal(r.avisos.clientes, "solo de rutas encendidas");
});
