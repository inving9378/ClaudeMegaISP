// node resources/js/components/module/mapared/helper/potenciaHilo.test.mjs
import assert from "node:assert/strict";
import { MENSAJE_RANGO, alternarSigno, armarLote, detallePotencia, fechaLectura, hoy, leerDbm, medidoAt, potenciaPorExtremo, textoLectura, tooltipEstimado, tooltipPropia } from "./potenciaHilo.js";

assert.equal(textoLectura(undefined), "sin medir");
assert.equal(textoLectura({ dbm: 3.75, medido_at: "2026-12-21 10:00:00" }), "+3.75 dBm · 21/12");
assert.equal(textoLectura({ dbm: -18.2, medido_at: "2026-01-05 23:59:59" }), "-18.20 dBm · 05/01");
assert.equal(textoLectura({ dbm: 0, medido_at: "2026-01-05 00:00:00" }), "0.00 dBm · 05/01");

assert.deepEqual(leerDbm("-18,5"), { valor: -18.5 });
assert.deepEqual(leerDbm("+20"), { valor: 20 });
assert.deepEqual(leerDbm("-40"), { valor: -40 });
for (const malo of ["", null, "abc", "20.01", "-40.5", "1.234", "1e1"]) assert.equal(leerDbm(malo).error, MENSAJE_RANGO, String(malo));

assert.equal(detallePotencia({ medido_por_nombre: "Persona Ficticia", nota: "nota" }), "Midió Persona Ficticia · nota");

assert.equal(hoy(new Date(2026, 0, 5, 23, 0)), "2026-01-05");
assert.equal(medidoAt("2026-12-21", "2026-12-21"), null);
assert.equal(medidoAt("2026-12-01", "2026-12-21"), "2026-12-01 12:00:00");

assert.equal(fechaLectura("2026-01-05 09:30:15"), "05/01/2026 09:30");
assert.equal(fechaLectura("2026-01-05 12:00:00"), "05/01/2026");
assert.equal(fechaLectura(null), "");

assert.equal(alternarSigno("18.5"), "-18.5");
assert.equal(alternarSigno("-18.5"), "18.5");
assert.equal(alternarSigno("+3"), "-3");
assert.equal(alternarSigno(""), "-");

assert.deepEqual(armarLote([{ fiber_id: 1, texto: "-18,5" }, { fiber_id: 2, texto: "  " }, { fiber_id: 3, texto: "3" }]), {
    hilos: [{ fiber_id: 1, dbm: -18.5 }, { fiber_id: 3, dbm: 3 }],
    errores: {},
});
assert.deepEqual(armarLote([{ fiber_id: 4, texto: "99" }, { fiber_id: 5, texto: "-" }]).errores, { 4: MENSAJE_RANGO, 5: MENSAJE_RANGO });
assert.deepEqual(armarLote([{ fiber_id: 6, texto: "" }]), { hilos: [], errores: {} });

// #3337 — estimado en el otro extremo. El mismo cable entra por E1 (10) y sale por E2 (20); E3 (30) es otro cable.
const fibra = (id) => ({ id, buffer: 1, number: 1, color: "blue" });
const cables = [
    { route_id: 10, current_input: 1, fibers: [fibra(100)] },
    { route_id: 20, current_input: 2, fibers: [fibra(100)] },
    { route_id: 30, current_input: 3, fibers: [fibra(300)] },
];
const fusion = (id, de, a, perdida, extra = {}) => ({
    id, connection_type: "fiber-to-fiber", from_route_id: de[0], from_id: de[1], to_route_id: a[0], to_id: a[1], data: { loss_insertion_db: perdida, ...extra },
});
const lectura = (entrada_id, fiber_id, dbm, medido_at = "2026-12-22 13:29:00") => ({ entrada_id, fiber_id, dbm, medido_at });

let x = potenciaPorExtremo(cables, [fusion(1, [10, 100], [20, 100], 0.5)], [lectura(10, 100, -12.5)]);
assert.equal(x.get("10:100").propia.dbm, -12.5);
assert.equal(x.get("10:100").estimado, null);
assert.equal(x.get("20:100").propia, null);
assert.equal(x.get("20:100").estimado.dbm, -13);
assert.equal(
    tooltipEstimado(x.get("20:100").estimado),
    "Potencia estimada. Declarado en E1 · buffer 1 · hilo 1: -12.50 dBm (22/12/2026 13:29). Menos fusión: 0.50 dB. Estimado en este extremo: -13.00 dBm. Dato manual de técnicos, solo informativo. Lo real es lo que recibe la ONT.",
);

// Sin dato de pérdida, o con una pérdida solo estimada, no se inventa.
for (const u of [fusion(1, [10, 100], [20, 100], null), fusion(1, [10, 100], [20, 100], 0.1, { estimado: true })]) {
    assert.equal(potenciaPorExtremo(cables, [u], [lectura(10, 100, -12.5)]).get("20:100").estimado.dbm, null);
}

// En serie se suman, desde el extremo medido más cercano.
const serie = [fusion(1, [10, 100], [20, 100], 0.5), fusion(2, [20, 100], [30, 300], 0.2)];
assert.equal(potenciaPorExtremo(cables, serie, [lectura(10, 100, -12.5)]).get("30:300").estimado.dbm, -13.2);
assert.equal(potenciaPorExtremo(cables, serie, [lectura(10, 100, -12.5), lectura(20, 100, -14)]).get("30:300").estimado.dbm, -14.2);

// Con medición propia en los dos lados: se muestra la propia y la diferencia.
x = potenciaPorExtremo(cables, serie, [lectura(10, 100, -12.5), lectura(20, 100, -13.3)]).get("20:100");
assert.equal(x.propia.dbm, -13.3);
assert.match(tooltipPropia(x.propia, x.estimado), /Diferencia contra el estimado \(-13\.00 dBm\): -0\.30 dB/);

// Lectura sin entrada (anterior): se toma la de número más bajo y se dice. La de entrada conocida manda.
x = potenciaPorExtremo(cables, serie, [lectura(null, 100, -12.5)]);
assert.equal(x.get("10:100").propia.supuesta, true);
assert.equal(x.get("20:100").estimado.dbm, -13);
assert.match(tooltipEstimado(x.get("20:100").estimado), /no registró la entrada/);
x = potenciaPorExtremo(cables, serie, [lectura(null, 100, -9, "2026-12-23 00:00:00"), lectura(10, 100, -12.5)]);
assert.equal(x.get("10:100").propia.dbm, -12.5);

// Cable que pasa sin cortar: no pierde. Sin fusión ni lectura: nada.
assert.equal(potenciaPorExtremo(cables, [fusion(null, [10, 100], [20, 100], null)], [lectura(10, 100, -12.5)]).get("20:100").estimado.dbm, -12.5);
assert.equal(potenciaPorExtremo(cables, [], [lectura(10, 100, -12.5)]).has("30:300"), false);
assert.equal(potenciaPorExtremo(cables, serie, null).size, 0);

console.log("potenciaHilo: ok");
