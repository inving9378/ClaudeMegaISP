// Correr: node --test resources/js/components/module/mapared/helper/potenciaCajaFicha.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { resumenFicha, dbm } from "./potenciaCajaFicha.js";

test("ejemplo -19.9 dBm: esperada, real, diferencia y desglose", () => {
    const r = resumenFicha({
        semaforo: "verde", esperada_dbm: -19.9, real_dbm: -20.4, diferencia_db: -0.5, clientes_con_lectura: 2,
        origen_olt: { dbm: 3, origen: "olt" },
        desglose: { potencia_inicial_dbm: 3, total_db: 22.9, filas: { olt: 0.5, fibra: 2.4, splitters: 20 } },
        mejor_cliente: { client_id: 7, rx_dbm: -21, acometida_db: 0.6, acometida_origen: "catalogo" },
        peor_cliente: { client_id: 9, rx_dbm: -25 }, faltantes: [],
    });
    assert.equal(r.esperada, "-19.9 dBm");
    assert.equal(r.diferencia, "-0.5 dB");
    assert.equal(r.estado.texto, "En rango");
    assert.equal(r.total, "22.90 dB");
    assert.equal(r.filas.length, 3);
    assert.match(r.peor, /Cliente 9/);
});
test("sin datos: etiqueta y faltantes, nunca ceros", () => {
    const r = resumenFicha({ semaforo: null, esperada_dbm: null, real_dbm: null, desglose: { filas: {} }, faltantes: [{ motivo: "x" }] });
    assert.equal(r.estado.texto, "Sin datos suficientes");
    assert.equal(r.sinDatos, true);
    assert.equal(r.esperada, "Sin dato");
    assert.deepEqual(r.faltantes, ["x"]);
    assert.equal(dbm(null), "Sin dato");
});
test("leyenda usa las tolerancias del catálogo, sin números fijos", async () => {
    const { leyenda } = await import("./potenciaCajaFicha.js");
    assert.match(leyenda({ verde: 1, ambar: 2 }), /hasta 1 dB.*hasta 2 dB.*más de 2 dB/);
    assert.match(leyenda({ verde: 1.5, ambar: 3 }), /hasta 1\.5 dB.*hasta 3 dB/);
    assert.equal(leyenda(null), null);
});
