// #2944 — lugares guardados por puerto (fila/columna/etiqueta) frente a la fórmula. Correr: node --test tests/js/lugaresGuardados.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { lugaresGuardados, posicionesPuertos } from "../../resources/js/components/module/mapared/helper/disposicionRack.js";

const formula = (n, d) => posicionesPuertos(n, d).posiciones;

test("sin posiciones guardadas = la fórmula", () => {
    const f = formula(4, { filas: 2 });
    const r = lugaresGuardados([{}, {}, {}, {}], f);
    assert.deepEqual(r.lugares.map(({ fila, columna }) => ({ fila, columna })), f.map(({ fila, columna }) => ({ fila, columna })));
});

test("con posiciones guardadas se respetan y crecen las medidas", () => {
    const r = lugaresGuardados([{ fila: 2, columna: 5 }, { fila: 1, columna: 1 }], formula(2, {}));
    assert.deepEqual(r.lugares.map((l) => [l.fila, l.columna]), [[2, 5], [1, 1]]);
    assert.equal(r.filas, 2);
    assert.equal(r.columnas, 5);
});

test("mezcla: los sin posición van a la primera celda libre en el orden de hoy", () => {
    const r = lugaresGuardados([{ fila: 1, columna: 1 }, {}, { fila: 1, columna: 2 }], formula(3, {}));
    assert.deepEqual(r.lugares.map((l) => [l.fila, l.columna]), [[1, 1], [1, 3], [1, 2]]);
});

test("celda repetida: el segundo cae a la fórmula", () => {
    const r = lugaresGuardados([{ fila: 1, columna: 1 }, { fila: 1, columna: 1 }], formula(2, {}));
    assert.deepEqual(r.lugares.map((l) => [l.fila, l.columna]), [[1, 1], [1, 2]]);
});

test("etiquetas: se usa la guardada y se ignora la vacía", () => {
    const r = lugaresGuardados([{ fila: 1, columna: 1, etiqueta: " A1 " }, { fila: 1, columna: 2, etiqueta: "  " }, {}], formula(3, {}));
    assert.deepEqual(r.lugares.map((l) => l.etiqueta), ["A1", null, null]);
});
