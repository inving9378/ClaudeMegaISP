// #3210 — búsquedas del Mapa de red: terminan siempre, se cancelan y se pueden limpiar.
import test from "node:test";
import assert from "node:assert/strict";
import {
    conTope,
    crearMarcaBusqueda,
    rutaAQuitar,
    TARDO_DEMASIADO,
    ESPERA_MAXIMA_BUSQUEDA_MS,
} from "../../resources/js/components/module/mapared/helper/estadoBusqueda.js";
import { buscarEnMapa, cancelarBusquedaEnMapa } from "../../resources/js/components/module/mapared/helper/buscar-request.js";

// axios de mentira: cada petición queda pendiente hasta que la prueba la resuelve o se aborta.
const pendientes = [];
globalThis.axios = {
    isCancel: (e) => e?.code === "ERR_CANCELED",
    get: (url, config) =>
        new Promise((resolve, reject) => {
            pendientes.push({ config, resolve, reject });
            config.signal.addEventListener("abort", () => reject({ code: "ERR_CANCELED" }));
        }),
};

test("conTope resuelve aunque la promesa nunca conteste o falle", async () => {
    assert.equal(await conTope(new Promise(() => {}), 10), null);
    assert.equal(await conTope(Promise.reject(new Error("x")), 10), null);
    assert.deepEqual(await conTope(Promise.resolve([1]), 10), [1]);
});

test("la petición lleva tiempo límite y al vencer da un error claro", async () => {
    pendientes.length = 0;
    const p = buscarEnMapa("abc", { canal: "barra" });
    assert.equal(pendientes[0].config.timeout, ESPERA_MAXIMA_BUSQUEDA_MS);
    pendientes[0].reject({ code: "ECONNABORTED" });
    assert.deepEqual(await p, { ok: false, message: TARDO_DEMASIADO });
});

test("una búsqueda nueva cancela la anterior del mismo campo y no la de otro", async () => {
    pendientes.length = 0;
    const vieja = buscarEnMapa("ab", { canal: "barra" });
    const otra = buscarEnMapa("ab", { canal: "ruta-cliente" });
    const nueva = buscarEnMapa("abc", { canal: "barra" });
    assert.deepEqual(await vieja, { ok: false, cancelado: true });
    pendientes[1].resolve({ data: 1 });
    pendientes[2].resolve({ data: 2 });
    assert.deepEqual(await otra, { ok: true, data: 1 });
    assert.deepEqual(await nueva, { ok: true, data: 2 });
});

test("limpiar cancela la búsqueda en curso", async () => {
    pendientes.length = 0;
    const p = buscarEnMapa("abc", { canal: "barra" });
    cancelarBusquedaEnMapa("barra");
    assert.equal((await p).cancelado, true);
});

test("limpiar entrega lo marcado y deja sin efecto lo que venía en camino", () => {
    const marca = crearMarcaBusqueda();
    assert.equal(marca.anotar(marca.turno(), ["a"]), true);
    const enCamino = marca.turno();
    assert.deepEqual(marca.vaciar(), ["a"]);
    assert.equal(marca.anotar(enCamino, ["b"]), false);
    assert.deepEqual(marca.vaciar(), []);
});

test("una ruta fija del usuario no se apaga al limpiar", () => {
    assert.equal(rutaAQuitar("r1", []), "r1");
    assert.equal(rutaAQuitar("r1", ["r1"]), null);
    assert.equal(rutaAQuitar(null, []), null);
});
