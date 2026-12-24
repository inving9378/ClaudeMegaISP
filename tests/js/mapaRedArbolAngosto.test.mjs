import test from "node:test";
import assert from "node:assert/strict";
import { arbolArrancaCerrado } from "../../resources/js/components/module/mapared/helper/capasMapaBase.js";

test("en celular el árbol arranca cerrado aunque no se haya minimizado", () => {
    assert.equal(arbolArrancaCerrado(390, false), true);
});

test("en computadora se respeta lo que la persona dejó", () => {
    assert.equal(arbolArrancaCerrado(1366, false), false);
    assert.equal(arbolArrancaCerrado(1366, true), true);
    assert.equal(arbolArrancaCerrado(600, false), false);
});
