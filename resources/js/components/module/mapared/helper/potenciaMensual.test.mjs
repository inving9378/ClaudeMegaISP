// Correr: node --test resources/js/components/module/mapared/helper/potenciaMensual.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { TODOS, opcionesCliente, seriesMensuales } from "./potenciaMensual.js";

const resp = {
    meses: [{ mes: "2027-01", promedio: -20, minima: -22, maxima: -18 }],
    clientes: [{ client_id: 7, numero: "000123", meses: [{ mes: "2027-01", promedio: -18 }] }],
};

test("toda la caja: promedio, mínima y máxima", () => {
    const s = seriesMensuales(resp, TODOS);
    assert.deepEqual(s.map((x) => x.data[0].y), [-20, -22, -18]);
});

test("un cliente: solo su línea", () => {
    assert.equal(seriesMensuales(resp, 7)[0].data[0].y, -18);
    assert.equal(opcionesCliente(resp)[1].label, "Cliente 000123");
});

test("sin capturas no hay series", () => {
    assert.deepEqual(seriesMensuales({ meses: [], clientes: [] }), []);
});
