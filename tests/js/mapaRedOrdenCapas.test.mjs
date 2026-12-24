import test from "node:test";
import assert from "node:assert/strict";
import { ORDEN_FABRICA, normalizarOrden, moverCapa, esDeFabrica, zDeGrupo, leerOrden, guardarOrden, grupoDeDialog } from "../../resources/js/components/module/mapared/helper/ordenCapas.js";

import { alternarGrupo, grupoVisible } from "../../resources/js/components/module/mapared/helper/controlOrdenCapas.js";

const almacen = () => {
    const m = new Map();
    return { getItem: (k) => m.get(k) ?? null, setItem: (k, v) => m.set(k, v), removeItem: (k) => m.delete(k) };
};

test("de fábrica las zonas quedan al fondo, debajo de las rutas", () => {
    assert.equal(ORDEN_FABRICA.at(-1), "zonas");
    assert.ok(zDeGrupo(ORDEN_FABRICA, "zonas") < zDeGrupo(ORDEN_FABRICA, "rutas"));
    assert.equal(grupoDeDialog("route"), "rutas");
});

test("subir y bajar cambia el z-index; en el extremo no cambia", () => {
    const orden = moverCapa(ORDEN_FABRICA, "zonas", -1);
    assert.ok(zDeGrupo(orden, "zonas") > zDeGrupo(orden, "ductos"));
    assert.deepEqual(moverCapa(orden, "clientes", -1), orden);
    assert.ok(esDeFabrica(moverCapa(orden, "zonas", 1)));
});

test("se guarda por usuario y restablecer lo borra", () => {
    const s = almacen();
    const orden = moverCapa(ORDEN_FABRICA, "rutas", -1);
    guardarOrden(7, orden, s);
    assert.deepEqual(leerOrden(7, s), orden);
    assert.deepEqual(leerOrden(8, s), [...ORDEN_FABRICA]);
    guardarOrden(7, ORDEN_FABRICA, s);
    assert.deepEqual(leerOrden(7, s), [...ORDEN_FABRICA]);
});

test("una capa nueva entra en su posición de fábrica y lo desconocido se descarta", () => {
    assert.equal(normalizarOrden(["zonas", "clientes", "x", "zonas"]).length, ORDEN_FABRICA.length);
    assert.deepEqual(normalizarOrden(["clientes", "cajas", "rutas", "ductos", "zonas"]), [...ORDEN_FABRICA]);
    assert.deepEqual(normalizarOrden(null), [...ORDEN_FABRICA]);
});

test("el ojo y las casillas son el mismo estado; al volver a encender repone lo que había", () => {
    const capas = { olt: true, mufas: true, naps: true, postes: false };
    const recordadas = {};
    alternarGrupo(capas, "cajas", recordadas);
    assert.equal(grupoVisible(capas, "cajas"), false);
    alternarGrupo(capas, "cajas", recordadas);
    assert.deepEqual(capas, { olt: true, mufas: true, naps: true, postes: false });
});
