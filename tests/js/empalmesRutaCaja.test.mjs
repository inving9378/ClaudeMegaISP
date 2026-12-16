// #3003 — textos de los empalmes: la ficha cuenta los de la ruta; «Lo conectado» dice que los suyos son los de la caja.
import test from "node:test";
import assert from "node:assert/strict";
import { resumenConectado } from "../../resources/js/components/module/mapared/helper/cajaFormulario.js";
import { textoConcepto } from "../../resources/js/components/module/mapared/helper/presupuestoCaja.js";
import { contextoFicha, resumenFicha } from "../../resources/js/components/module/mapared/helper/potenciaCajaFicha.js";

test("«Lo conectado» nombra las fusiones de la propia caja y remite a la ficha", () => {
    const f = resumenConectado({ puertos: { ocupados: 1, total: 8 }, empalmes: { total: 1 }, clientes: { total: 1, activos: 1 } });
    assert.equal(f[1].etiqueta, "Empalmes en esta caja");
    assert.equal(f[1].valor, "1");
    assert.match(f[1].ayuda, /Potencia de la caja/);
});

test("el presupuesto distingue la caja de paso y la entrada al equipo", () => {
    assert.equal(textoConcepto({ concepto: "empalme_caja", detalle: { caja_de_empalme: "paso" } }), "Empalme en caja (de paso)");
    assert.equal(textoConcepto({ concepto: "empalme_caja", detalle: { caja_de_empalme: "entrada_equipo" } }), "Empalme en caja (entrada al equipo)");
    assert.equal(textoConcepto({ concepto: "empalme_caja", detalle: {} }), "Empalme en caja");
});

test("la ficha muestra el número real de empalmes de la ruta", () => {
    const d = {
        semaforo: "ambar",
        diferencia_db: -1.4,
        desglose: {
            filas: { olt: 0.3, conectores: 0.4, fibra: 1.305, empalmes: 1.1, splitters: 27.6 },
            total_db: 30.705,
            detalle: { fibra_m: 5216.2, fibra_db_km: 0.25, empalmes: 11, conectores: 2, splitters: [{ relacion: "1:16", db: 13.8 }, { relacion: "1:16", db: 13.8 }] },
        },
    };
    assert.equal(contextoFicha(d), "5.2 km desde el site · 11 empalmes · 2 splitters");
    const fila = resumenFicha(d).filas.find((x) => x.clave === "empalmes");
    assert.equal(fila.nombre, "Empalmes (11 × 0.1 dB)");
    assert.equal(fila.db, "1.10 dB");
});
