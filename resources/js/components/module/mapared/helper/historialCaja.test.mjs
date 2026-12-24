// Correr: node --test resources/js/components/module/mapared/helper/historialCaja.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { CLASES_SUBPESTANAS, SUBPESTANAS, claveRenglon, fechaCorta, hoy, subpestanaValida, subpestanasDe, urlComentarios } from "./historialCaja.js";

test("dos subpestañas, con el mismo modelo que las principales", () => {
    assert.deepEqual(SUBPESTANAS.map((s) => s.label), ["Potencia", "Órdenes de servicio"]);
    assert.ok(CLASES_SUBPESTANAS.startsWith("mr-carpetas mr-pestanas-caja"));
});

test("subpestaña guardada: solo las conocidas", () => {
    assert.equal(subpestanaValida("ordenes"), "ordenes");
    assert.equal(subpestanaValida("otra"), "potencia");
    assert.equal(subpestanaValida(null), "potencia");
});

test("fechas y rutas", () => {
    assert.equal(hoy(new Date(2027, 0, 5)), "2027-01-05");
    assert.equal(fechaCorta("2027-01-31 14:05:00"), "31/01/2027 14:05");
    assert.equal(fechaCorta("2027-01-31"), "31/01/2027");
    assert.equal(fechaCorta(null), "—");
    assert.equal(urlComentarios(4), "/mapa-red/api/cajas/4/comentarios");
    assert.equal(urlComentarios(4, 9), "/mapa-red/api/cajas/4/comentarios/9");
});

test("caja de empalme: solo órdenes; claves de renglón", () => {
    assert.deepEqual(subpestanasDe("empalme").map((s) => s.name), ["ordenes"]);
    assert.equal(subpestanaValida("potencia", "empalme"), "ordenes");
    assert.equal(claveRenglon({ tipo: "orden", ref: "T-1" }), "T-1");
    assert.equal(claveRenglon({ tipo: "fusion", fecha: "2027-01-05", responsable: "A" }), "f2027-01-05-A");
    assert.equal(claveRenglon({ tipo: "comentario", comentario: { id: 3 } }), "c3");
});
