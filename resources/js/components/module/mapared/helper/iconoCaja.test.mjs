// Correr: node --test resources/js/components/module/mapared/helper/iconoCaja.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { htmlIconoCaja, coloresServicio, textoRuta, estadoHalo, GRIS_SIN_RUTA, ROJO_EMPALME } from "./iconoCaja.js";

const resolver = (n) => ({ azul: { hex: "#1E88E5" }, naranja: { hex: "#FB8C00" }, verde: { hex: "#43A047" } })[n] ?? null;

test("sin ruta: gota gris y texto «Sin ruta completa»", () => {
    assert.equal(coloresServicio(null).gota, GRIS_SIN_RUTA);
    assert.equal(textoRuta(null), "Sin ruta completa");
});
test("con ruta: gota = hilo, icono = buffer", () => {
    const c = coloresServicio({ hilo: "naranja", buffer: "azul" }, resolver);
    assert.equal(c.conRuta, true);
    assert.notEqual(c.gota, c.icono);
});
test("empalme siempre rojo, sin halo de potencia", () => {
    const h = htmlIconoCaja({ dialog: "junction_box" }, { ruta: { hilo: "verde" }, potencia: { estado: "fuera_de_rango" }, resolverColor: resolver });
    assert.ok(h.includes(ROJO_EMPALME));
    assert.ok(!h.includes("<ellipse"));
});
test("halo: sin lectura gris; solo alertas oculta en rango", () => {
    assert.equal(estadoHalo(null), "sin_lectura");
    assert.ok(htmlIconoCaja({ dialog: "service_box" }).includes("<ellipse"));
    assert.ok(!htmlIconoCaja({ dialog: "service_box" }, { potencia: { estado: "en_rango" }, soloAlertas: true }).includes("<ellipse"));
});
