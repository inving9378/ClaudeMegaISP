// Correr: node --test resources/js/components/module/mapared/helper/potenciaCajaFicha.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { resumenFicha, dbm, etiquetaEstado } from "./potenciaCajaFicha.js";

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
    assert.equal(r.estado.texto, "Normal");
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
test("#2860: etiqueta, contexto, renglón por splitter y datos de la real", () => {
    const d = {
        semaforo: "ambar", esperada_dbm: -19.9, real_dbm: -22, diferencia_db: -2.1,
        desglose: { total_db: 22.9, filas: { fibra: 2.8, empalmes: 2.5, splitters: 17.7 },
            detalle: { fibra_m: 14000, fibra_db_km: 0.2, empalmes: 5, conectores: 0, splitters: [{ relacion: "1:4", db: 7.2 }, { relacion: "1:8", db: 10.5 }] } },
        mejor_cliente: { client_id: 7, rx_dbm: -21.4, acometida_db: 0.6, acometida_origen: "medida" },
        peor_cliente: { client_id: 9, rx_dbm: -25.4 }, faltantes: [],
    };
    const r = resumenFicha(d);
    assert.equal(r.estado.texto, "Atención · 2.1 dB peor");
    assert.equal(r.contexto, "14.0 km desde el site · 5 empalmes · 2 splitters");
    assert.deepEqual(r.filas.map((f) => f.nombre), ["Fibra (14.0 km × 0.2 dB/km)", "Empalmes (5 × 0.5 dB)", "Splitter 1:4", "Splitter 1:8"]);
    assert.equal(r.mejorRx, "-21.4 dBm");
    assert.equal(r.acometida, "0.60 dB");
    assert.equal(r.salida, "-22.0 dBm");
    assert.equal(r.peorDato, "peor cliente -25.4 dBm, 4.0 dB bajo el mejor");
    assert.equal(etiquetaEstado({ ...d, semaforo: "rojo", diferencia_db: -3.04 }), "Revisar la planta · 3.0 dB peor");
    assert.equal(etiquetaEstado({ semaforo: "verde", diferencia_db: 0.2 }), "Normal");
});
