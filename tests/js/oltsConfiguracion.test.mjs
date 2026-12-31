// #2074 etapa 4: la Configuración nueva no muestra las credenciales de SmartOLT y no escribe morado a mano.
import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const base = "resources/js/components/module/olts/";
const panel = readFileSync(base + "components/settings/SettingsPanel.vue", "utf8");
const raiz = readFileSync(base + "OltsPanel.vue", "utf8");

test("las credenciales solo existen en la Configuración anterior", () => {
    assert.match(panel, /<q-tab v-if="!nuevo" name="credentials"/);
    assert.match(panel, /<q-tab-panel v-if="!nuevo" name="credentials"/);
});

test("la Configuración nueva lleva el tema azul y el modo oscuro", () => {
    assert.match(raiz, /configuracionNueva \? \['olt-ui', 'olt-panel'/);
    assert.match(panel, /'olt-ui', \{ 'olt-oscuro': darkMode \}/);
});

test("sin morado escrito a mano", () => {
    for (const t of [panel, raiz]) assert.doesNotMatch(t, /purple|#[6-9a-f][0-9a-f]?[0-9a-f]?[0-9a-f]?[0-9a-f]?[0-9a-f]?\b.*violet/i);
});
