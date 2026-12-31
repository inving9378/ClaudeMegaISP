import assert from "node:assert/strict";
import test from "node:test";
import { borrarSiConfirma, opcionesConfirmarBorrado } from "./confirmarBorradoRuta.js";

const ruta = { dialog: "route", name: "Ruta de ejemplo" };

test("la confirmación de ruta lleva nombre, texto y colores", () => {
    const o = opcionesConfirmarBorrado(ruta, "ruta");
    assert.match(o.title, /Ruta de ejemplo/);
    assert.equal(o.text, "Esta acción quita la ruta del mapa.");
    assert.equal(o.cancelButtonText, "Cancelar");
    assert.equal(o.confirmButtonText, "Eliminar");
    assert.equal(o.cancelButtonColor, "#1E88E5");
    assert.equal(o.confirmButtonColor, "#d33");
});

test("otros tipos conservan el diálogo anterior", () => {
    const o = opcionesConfirmarBorrado({ dialog: "pole" }, "poste");
    assert.equal(o.confirmButtonText, "Si");
    assert.match(o.text, /poste/);
});

test("Cancelar no borra y Eliminar sí", async () => {
    let borrados = 0;
    const borrar = async () => { borrados++; };
    const cancela = { fire: async () => ({ isConfirmed: false }) };
    const acepta = { fire: async () => ({ isConfirmed: true }) };
    assert.equal(await borrarSiConfirma(cancela, {}, borrar), false);
    assert.equal(borrados, 0);
    assert.equal(await borrarSiConfirma(acepta, {}, borrar), true);
    assert.equal(borrados, 1);
});
