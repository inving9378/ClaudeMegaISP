// #1744 — corre el helper REAL helper/presupuestoCaja.js en Node con la fixture ficticia y escribe JSON.
// Uso: node presupuestoCaja.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";
import path from "node:path";
import { pathToFileURL } from "node:url";

const raiz = path.resolve(process.argv[2] ?? ".");
const h = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/presupuestoCaja.js")).href);
const f = JSON.parse(readFileSync(path.join(raiz, "tests/Unit/js/presupuestoCaja.fixture.json"), "utf8"));

console.log(JSON.stringify({
    semaforos: [0, 1, -1, 1.01, -2, 2.01, null].map((d) => h.semaforoDeDesviacion(d).clave),
    formatos: [h.formatoDb(0.3), h.formatoDbm(-1.5), h.formatoDesviacion(0.5), h.formatoDesviacion(-0.5), h.formatoDb(null)],
    filas: h.filasCalculo(f),
    resumen: h.resumenPresupuesto(f),
    resumen_vacio: h.resumenPresupuesto({ motivo: "sin ruta", exacta: false }),
    pon: [h.textoPon(f.pon), h.textoPon({ dbm: 2, origen: "olt" }), h.textoPon(null)],
    excepcion_sin_motivo: h.validarExcepcionPuerto({ frontal_trasera_db: 0.5, motivo: " " }),
    excepcion_ok: h.validarExcepcionPuerto({ frontal_trasera_db: 0.5, motivo: "sucio" }),
    declarada: [h.validarDeclarada(-20), h.validarDeclarada(-80), h.validarDeclarada(NaN)],
    alertas: h.alertasPresupuesto(f),
    acciones: h.accionesPermitidas((p) => p === h.PERMISOS_PRESUPUESTO.ver),
    urls: [h.urlPresupuesto(7), h.urlDeclarada(7), h.urlPuertoPon(3), h.urlOrganizador(4), h.urlExcepcionPuerto(5), h.urlTroncal(6)],
}));
