// #2412 — el foco del cliente lee los puertos de las rutas encendidas, vengan de la OLT o del cliente.
import test from "node:test";
import assert from "node:assert/strict";
import { puertosDeRuta } from "../../resources/js/components/module/mapared/helper/rutasFijas.js";

test("ruta encendida desde el cliente: cuenta su propio puerto antes de que responda el servidor", () => {
    assert.deepEqual(puertosDeRuta({ id: "cliente-port-in-7" }), [7]);
});
test("ruta encendida desde la OLT: incluye los puertos que devolvió el servidor, también el del cliente", () => {
    const r = { id: "puerto-3", datos: { puertos: [{ id: 3 }, { id: 7, extremo: true }] } };
    assert.ok(puertosDeRuta(r).includes(7));
});
test("rutas de hilo o zona no inventan puertos", () => {
    assert.deepEqual(puertosDeRuta({ id: "hilo-5" }), []);
});
