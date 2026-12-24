// #3205 — vista Atrás: cada ODF muestra su propia bandeja de llegada, no solo el primero.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { bandejasDeSite, cableDeOdf } from "../../resources/js/components/module/mapared/helper/bandejaLlegada.js";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../${r}`, import.meta.url)), "utf8");
const base = "resources/js/components/module/mapared/components";

const odfs = [{ id: 1 }, { id: 2 }, { id: 3 }];
const conLlegada = { cable_id: 10, conexiones: [{ equipo_id: 1, tubo: 1, hilo: 1, puerto_id: 100 }] };

test("3 ODF, uno con llegada y dos sin: se pinta bandeja en los 3", () => {
    const bandejas = bandejasDeSite(odfs, 1);
    assert.deepEqual(bandejas.map((b) => b.id), [1, 2, 3]);
    assert.deepEqual(bandejas.map((b) => b.principal), [true, false, false]);
    assert.deepEqual(bandejas.map((b) => cableDeOdf([conLlegada], null, b.id, b.principal)?.cable_id ?? null), [10, null, null]);
});

test("un cable sin hilos colocados lo ofrece solo el ODF principal; soltado sobre otro, lo muestra ese", () => {
    const libre = { cable_id: 11, conexiones: [] };
    assert.equal(cableDeOdf([conLlegada, libre], null, 2, false), null);
    assert.equal(cableDeOdf([conLlegada, libre], null, 2, true), libre);
    assert.equal(cableDeOdf([conLlegada, libre], 11, 3, false), libre);
    assert.equal(cableDeOdf([], null, 1, true), null);
});

test("la pantalla monta una columna por ODF y cada una limpia solo sus marcas", () => {
    const site = leer(`${base}/configuration/SiteConfiguration.vue`);
    const columna = leer(`${base}/others/BandejaLlegadaColumna.vue`);
    assert.match(site, /v-for="b in bandejasOdf"/);
    assert.match(columna, /Sin cable de llegada/);
    assert.doesNotMatch(columna, /querySelectorAll\("\.mr-puerto--blc-fila/);
});
