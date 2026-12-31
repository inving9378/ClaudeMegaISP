// Zona fija de México para que la prueba valga en cualquier equipo.
process.env.TZ = "America/Mexico_City";
import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync, readdirSync } from "node:fs";

const dir = new URL("../../resources/js/components/module/flotas/", import.meta.url);
// Solo los archivos ya migrados a fechaLocal() (FleetTabGps usa timestamps completos a propósito).
const migrados = ["FleetTabAsignacion.vue", "FleetTabMantenimientos.vue", "FleetTabCombustible.vue",
    "FleetDashboard.vue", "FleetDocumentsDashboard.vue", "FleetExpenseComparison.vue", "FleetVehicleForm.vue"];

test("las pestañas de vehículo migradas no sacan la fecha de hoy en hora universal", () => {
    for (const f of migrados) {
        const src = readFileSync(new URL(f, dir), "utf8");
        assert.doesNotMatch(src, /toISOString\(\)\.split\(['"]T['"]\)\[0\]/, f);
        assert.doesNotMatch(src, /toISOString\(\)\.(slice|substring)\(0, ?10\)/, f);
        assert.match(src, /fechaLocal\(/, f);
    }
});

test("fechaLocal después de las 6 de la tarde sigue siendo hoy", async () => {
    const { fechaLocal } = await import("../../resources/js/helpers/fechaLocal.js");
    assert.equal(fechaLocal(new Date(2026, 11, 24, 19, 30)), "2026-12-24");
});

test("ningún archivo de flotas saca una fecha de calendario con toISOString", () => {
    for (const f of readdirSync(dir).filter((n) => /\.(vue|js)$/.test(n))) {
        const src = readFileSync(new URL(f, dir), "utf8");
        assert.doesNotMatch(src, /toISOString\(\)\.split\(['"]T['"]\)\[0\]/, f);
        assert.doesNotMatch(src, /toISOString\(\)\.(slice|substring)\(0, ?10\)/, f);
    }
});
