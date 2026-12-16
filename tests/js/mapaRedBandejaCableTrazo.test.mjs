// #3040 — vista Atrás: trazo del cable del ducto a la bandeja de llegada.
import { test } from "node:test";
import assert from "node:assert/strict";
import { trazoCableABandeja } from "../../resources/js/components/module/mapared/helper/bandejaLlegada.js";

const caja = (left, top, right, bottom) => ({ left, top, right, bottom, width: right - left, height: bottom - top });

test("sin cajas no hay trazo", () => {
    assert.equal(trazoCableABandeja(null, caja(0, 0, 10, 10)), null);
    assert.equal(trazoCableABandeja(caja(0, 0, 10, 10), null), null);
});

test("cable a la izquierda: llega al borde izquierdo de la bandeja en trazo ortogonal", () => {
    const t = trazoCableABandeja(caja(100, 200, 100, 300), caja(400, 100, 590, 500));
    assert.match(t.d, /^M100 200H250V114H400$/);
});

test("cable a la derecha: llega al borde derecho", () => {
    const t = trazoCableABandeja(caja(900, 50, 900, 80), caja(400, 100, 590, 500));
    assert.ok(t.d.endsWith("H590"));
});
