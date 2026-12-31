// Correr: node --test resources/js/components/module/mapared/helper/potenciaHistorialTab.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import { AYUDA_MEDICIONES, resumenHistorial } from "./potenciaHistorialTab.js";

const p = (fecha, tipo, v) => ({ fecha, tipo, rx_mejor_dbm: v });
const tol = { verde: 1, ambar: 2 };

test("sin historial: aviso claro y ningún número", () => {
    const r = resumenHistorial({ puntos: [], tolerancias_db: tol });
    assert.equal(r.vacio, true);
    assert.equal(r.aviso, "Aún no hay mediciones guardadas");
    assert.equal(r.tarjetas, null);
});

test("baja de 1.5 dB: alerta ámbar y tabla con la más reciente arriba", () => {
    const r = resumenHistorial({ tolerancias_db: tol, puntos: [p("2026-01-01", "primera", -20), p("2026-04-01", "trimestral", -21.5)] });
    assert.equal(r.alerta.nivel, "ambar");
    assert.match(r.alerta.texto, /bajó 1\.5 dB/);
    assert.equal(r.tarjetas.cambio.valor, "-1.5 dB");
    assert.equal(r.filas[0].tipo, "Trimestral");
    assert.equal(r.filas[1].tipo, "Primera medición");
});

test("baja de más de 2 dB: roja; si sube o es hasta 1 dB no hay alerta", () => {
    assert.equal(resumenHistorial({ tolerancias_db: tol, puntos: [p("a", "primera", -20), p("b", "trimestral", -22.5)] }).alerta.nivel, "rojo");
    assert.equal(resumenHistorial({ tolerancias_db: tol, puntos: [p("a", "primera", -20), p("b", "trimestral", -20.8)] }).alerta, null);
    assert.equal(resumenHistorial({ tolerancias_db: tol, puntos: [p("a", "primera", -20), p("b", "trimestral", -19)] }).alerta, null);
});

test("bandas respetan los umbrales recibidos", () => {
    const r = resumenHistorial({ tolerancias_db: { verde: 0.5, ambar: 3 }, puntos: [p("a", "primera", -20)] });
    assert.equal(r.bandas[0].desde, -20.5);
    assert.equal(r.bandas[1].desde, -23);
});

test("el texto de ayuda coincide con la programación real de la captura", () => {
    const kernel = fs.readFileSync(new URL("../../../../../../app/Console/Kernel.php", import.meta.url), "utf8");
    assert.match(kernel, /mapared:potencia-historial-capturar --aplicar --programada'\)->cron\('30 5 1 1,4,7,10 \*'\)/);
    assert.match(AYUDA_MEDICIONES, /1 de enero, abril, julio y octubre/);
});
