import assert from "node:assert/strict";
import test from "node:test";
import { ESPERA_MAXIMA_GUARDADO_MS, mensajeFallaGuardado, nuevaClaveAlta, unaALaVez } from "./altaSegura.js";

test("la clave de alta no se repite y cabe en el límite del servidor", () => {
    const claves = new Set(Array.from({ length: 200 }, nuevaClaveAlta));
    assert.equal(claves.size, 200);
    for (const c of claves) assert.match(c, /^[a-z0-9-]{8,64}$/);
    assert.ok(ESPERA_MAXIMA_GUARDADO_MS > 0);
});

test("el mensaje distingue tiempo agotado, sin respuesta, validación y falla del servidor", () => {
    assert.match(mensajeFallaGuardado({ code: "ECONNABORTED" }), /tardó demasiado/);
    assert.match(mensajeFallaGuardado({}), /No hubo respuesta/);
    assert.equal(mensajeFallaGuardado({ response: { status: 422, data: { errors: { a: ["Falta la carpeta"] } } } }), "Falta la carpeta");
    assert.equal(mensajeFallaGuardado({ response: { status: 403, data: { message: "Sin permiso" } } }), "Sin permiso");
    assert.match(mensajeFallaGuardado({ response: { status: 500, data: { message: "SQLSTATE" } } }), /no pudo guardar/);
});

test("un segundo clic mientras guarda no dispara otra petición, y después sí se puede reintentar", async () => {
    let llamadas = 0;
    let liberar;
    const guardar = unaALaVez(() => {
        llamadas++;
        return new Promise((resolve) => (liberar = resolve));
    });
    const primero = guardar();
    assert.equal(await guardar(), undefined);
    liberar("ok");
    assert.equal(await primero, "ok");
    guardar();
    assert.equal(llamadas, 2);
});
