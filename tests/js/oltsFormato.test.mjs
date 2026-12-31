// #2074 — «actualizado hace…», duraciones y filtros heredados. Correr: node tests/js/oltsFormato.test.mjs
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const cargar = (ruta) =>
    import(`data:text/javascript,${encodeURIComponent(readFileSync(new URL(ruta, import.meta.url), "utf8"))}`);

const { avisoDatosViejos, duracion, fechaCorta, haceCuanto, tonoTemperatura } = await cargar("../../resources/js/components/module/olts/ui/formato.js");
const { traducirFiltros } = await cargar("../../resources/js/components/module/olts/ui/filtrosHeredados.js");

const ahora = Date.parse("2026-03-10T12:00:00-06:00");
const antes = (s) => new Date(ahora - s * 1000).toISOString();

assert.equal(haceCuanto(null, ahora), "sin sincronizar");
assert.equal(haceCuanto(antes(20), ahora), "hace un momento");
assert.equal(haceCuanto(antes(60), ahora), "hace 1 minuto");
assert.equal(haceCuanto(antes(125), ahora), "hace 2 minutos");
assert.equal(haceCuanto(antes(7200), ahora), "hace 2 horas");
assert.equal(haceCuanto(antes(86400), ahora), "hace 1 día");
assert.equal(haceCuanto(antes(-30), ahora), "hace un momento");

assert.equal(duracion(31 * 86400 + 12 * 3600 + 59), "31 d 12 h");
assert.equal(duracion(5 * 3600 + 180), "5 h 3 min");
assert.equal(duracion(30), "menos de 1 min");
assert.equal(duracion(NaN), "—");

assert.deepEqual(
    traducirFiltros({ olt_id: 2, status: "Power fail", signal: ["Warning", "Critical"], desconocido: 1, board: null }),
    { olt: [2], estado: ["sin_energia"], senal: ["advertencia", "critica"] }
);

assert.deepEqual(
    [null, 40, 41, 65, 66].map(tonoTemperatura),
    ["gris", "verde", "ambar", "ambar", "rojo"]
);

// Aviso de datos viejos: solo con más de 24 h.
assert.equal(avisoDatosViejos(null, "Origen", ahora), null);
assert.equal(avisoDatosViejos("no es fecha", "Origen", ahora), null);
assert.equal(avisoDatosViejos(antes(3600), "Origen", ahora), null);
assert.equal(avisoDatosViejos(antes(86400), "Origen", ahora), null);
assert.equal(
    avisoDatosViejos(antes(86401), "Origen", ahora),
    `Datos de hace 1 día: la copia local no se sincroniza con Origen desde ${fechaCorta(antes(86401))}`
);
assert.match(avisoDatosViejos(antes(16 * 86400 + 5), null, ahora), /^Datos de hace 16 días: .* con el origen desde /);

console.log("ok oltsFormato");
