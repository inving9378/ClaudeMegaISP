// #3023 — la ficha de potencia dice de cuándo y de dónde es la lectura, y cuándo se puede pedir otra en vivo.
import test from "node:test";
import assert from "node:assert/strict";
import { textoLectura, resumenFicha } from "../../resources/js/components/module/mapared/helper/potenciaCajaFicha.js";

test("sin hora de lectura no hay renglón", () => {
    assert.equal(textoLectura(null), null);
    assert.equal(textoLectura({ hora: null, origen: "guardada" }), null);
});

test("guardada o en vivo, con hora", () => {
    assert.match(textoLectura({ hora: "2026-01-10 08:05:00", origen: "guardada", enfriamiento_restante_seg: 0 }), /^Lectura guardada · 10\/01/);
    assert.match(textoLectura({ hora: "2026-01-10T08:05:00-06:00", origen: "vivo", enfriamiento_restante_seg: 0 }), /^Lectura en vivo · /);
});

test("con enfriamiento avisa en cuántos minutos hay nueva lectura en vivo", () => {
    assert.match(textoLectura({ hora: "2026-01-10 08:05:00", origen: "vivo", enfriamiento_restante_seg: 61 }), / · nueva lectura en vivo en 2 min$/);
    assert.doesNotMatch(textoLectura({ hora: "2026-01-10 08:05:00", origen: "vivo", enfriamiento_restante_seg: 0 }), /nueva lectura/);
});

test("el resumen de la ficha trae el renglón de la lectura", () => {
    const r = resumenFicha({ semaforo: "verde", lectura: { hora: "2026-01-10 08:05:00", origen: "guardada", enfriamiento_restante_seg: 0 }, faltantes: [] });
    assert.match(r.lectura, /^Lectura guardada · /);
});
