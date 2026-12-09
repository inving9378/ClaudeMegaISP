// #2460 — la caja de empalme puede ocultar «Equipos y puertos» (clave mapared.caja_empalme.mostrar_equipos) sin borrar nada.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../${r}`, import.meta.url)), "utf8");
const caja = leer("resources/js/components/module/mapared/components/configuration/JunctionBoxConfiguration.vue");

test("la vista «Equipos y puertos» solo se ofrece con la clave encendida", () => {
    assert.match(caja, /\.\.\.\(ajustes\.value\.mostrar_equipos \? \[\{ label: "Equipos y puertos", value: "equipos" \}\] : \[\]\)/);
    // «Banderas» siempre está: es la vista con la que abre la caja.
    assert.match(caja, /\{ label: "Banderas \(nueva\)", value: "banderas" \}/);
});

test("con una sola vista no se dibuja el selector de vistas", () => {
    assert.match(caja, /class="mr-vistas"\s+v-if="!esPestanaFicha && vistas\.length > 1"/);
});

test("la caja abre en Banderas y nada la manda a «Equipos y puertos»", () => {
    assert.match(caja, /const vista = ref\("banderas"\);/);
    assert.doesNotMatch(caja, /vista\.value = "equipos"/);
});

test("solo se oculta: el lienzo de «Equipos y puertos» y sus piezas siguen en el código", () => {
    assert.match(caja, /v-show="vista === 'equipos' && !esPestanaFicha"/);
    assert.match(caja, /<route-component/);
    assert.match(caja, /<splitter-component/);
    assert.match(caja, /<svg-connections/);
});
