// #3206 — abrir las 3 charolas en orden; si la petición falla se muestra el error (con Reintentar), nunca cargando sin fin.
import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { ESPERA_MAXIMA_CAJA_MS, datosCajaListos, estadoCharola, sinVistaNueva } from "../../resources/js/components/module/mapared/helper/cargaCharola.js";

const base = "resources/js/components/module/mapared/";
const vue = readFileSync(`${base}components/configuration/ServiceBoxConfiguration.vue`, "utf8");

test("las 3 charolas: cargando, luego listas en orden", () => {
    for (const _ of [1, 2, 3]) {
        assert.equal(estadoCharola({ esCharola: true, completaLista: false, configCargada: false }), "cargando");
        assert.equal(estadoCharola({ esCharola: true, completaLista: true, configCargada: false }), "cargando");
        assert.equal(estadoCharola({ esCharola: true, completaLista: true, configCargada: true }), "lista");
    }
});

test("la petición falla o vence: error con Reintentar, sin caer a la vista vieja", () => {
    for (const e of [{ response: { status: 500 } }, { response: { status: 504 } }, { code: "ECONNABORTED" }]) {
        assert.equal(sinVistaNueva(e), false);
    }
    assert.equal(estadoCharola({ esCharola: true, completaLista: true, configCargada: true, error: true }), "error");
    assert.ok(ESPERA_MAXIMA_CAJA_MS > 0);
    assert.match(vue, /label="Reintentar" @click="reintentar"/);
    assert.match(vue, /timeout: ESPERA_MAXIMA_CAJA_MS/);
});

test("sin permiso o sin caja queda la vista existente; fuera de charola no se espera", () => {
    assert.equal(sinVistaNueva({ response: { status: 403 } }), true);
    assert.equal(sinVistaNueva({ response: { status: 404 } }), true);
    assert.equal(estadoCharola({ esCharola: false, completaLista: false, configCargada: false, error: true }), "lista");
});

test("#3227: sin datos completos nunca se monta la tira vieja de drops", () => {
    for (const completaLista of [false, true]) {
        for (const configCargada of [false, true]) {
            for (const error of [false, true]) {
                assert.equal(datosCajaListos({ completaLista, configCargada, error }), completaLista && configCargada && !error);
            }
        }
    }
    const pie = vue.slice(vue.indexOf("<q-footer"), vue.indexOf("<drop-out"));
    assert.match(pie, /datosListos &&\s+dropOut/);
    assert.match(vue, />Cargando caja…</);
    assert.doesNotMatch(vue, /Cargando charola/);
});
