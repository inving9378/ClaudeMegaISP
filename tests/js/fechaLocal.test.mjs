// Zona fija de México para que la prueba valga en cualquier equipo.
process.env.TZ = "America/Mexico_City";
import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync, readdirSync } from "node:fs";

const { fechaLocal, semanaLocal } = await import("../../resources/js/helpers/fechaLocal.js");

test("después de las 6 de la tarde sigue siendo hoy", () => {
    const noche = new Date(2026, 11, 24, 19, 30);
    assert.equal(noche.toISOString().substring(0, 10), "2026-12-25"); // lo que salía antes
    assert.equal(fechaLocal(noche), "2026-12-24");
});

test("la semana va de lunes a domingo, también en domingo y al cambiar de año", () => {
    const semana = { desde: "2026-12-21", hasta: "2026-12-27" };
    assert.deepEqual(semanaLocal(new Date(2026, 11, 21, 0, 5)), semana);
    assert.deepEqual(semanaLocal(new Date(2026, 11, 24, 23, 0)), semana);
    assert.deepEqual(semanaLocal(new Date(2026, 11, 27, 12, 0)), semana);
    assert.deepEqual(semanaLocal(new Date(2027, 0, 1, 9, 0)), { desde: "2026-12-28", hasta: "2027-01-03" });
});

test("ninguna pantalla de Talento vuelve a sacar la fecha de hoy en hora universal", () => {
    const dir = new URL("../../resources/js/components/module/talento/", import.meta.url);
    const malas = readdirSync(dir, { recursive: true }).filter((f) => f.endsWith(".vue")
        && /\.toISOString\(\)\.(substring|slice|substr)\(0, ?10\)/.test(readFileSync(new URL(f, dir), "utf8")));
    assert.deepEqual(malas, []);
});
