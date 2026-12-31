// #3550 — pruebas de #2979: el rack dibuja cada U (libre, marcada u ocupada) y los puertos de los equipos
// activos van azul (en uso) / gris claro (libre). Helpers puros y contrato del código fuente; no tocan BD.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { tramosRack, textoMarcadas } from "../../resources/js/components/module/mapared/helper/placaRack.js";

const base = "resources/js/components/module/mapared/components/";
const site = readFileSync(base + "configuration/SiteConfiguration.vue", "utf8");
const placa = readFileSync(base + "others/PlacaFrontal.vue", "utf8");
const unidades = (tramos) => tramos.reduce((n, t) => n + (t.tipo === "equipo" ? 0 : t.n), 0);

test("rack vacío de 42U: un solo tramo libre que cubre U1–U42 (se dibuja una U por una)", () => {
    const t = tramosRack([], 42);
    assert.deepEqual(t, [{ tipo: "libre", desde: 1, hasta: 42, n: 42 }]);
});

test("rack lleno: sin tramos libres", () => {
    const t = tramosRack([{ id: 1, rack_u: 1, alto_u: 2 }, { id: 2, rack_u: 3, alto_u: 1 }], 3);
    assert.deepEqual(t.map((x) => x.tipo), ["equipo", "equipo"]);
});

test("huecos entre equipos: cada hueco es un tramo libre con su rango exacto y la capacidad editable se respeta", () => {
    const t = tramosRack([{ id: 1, rack_u: 3, alto_u: 2 }, { id: 2, rack_u: 8, alto_u: 1 }], 10);
    const libres = t.filter((x) => x.tipo === "libre").map((x) => [x.desde, x.hasta, x.n]);
    assert.deepEqual(libres, [[1, 2, 2], [5, 7, 3], [9, 10, 2]]);
    assert.equal(unidades(t) + 3, 10, "U libres + U de equipos = capacidad");
    assert.equal(tramosRack([], 24).at(-1).hasta, 24);
});

test("las U marcadas libres cuentan como tramo propio y se rotulan «U libre (2U)»", () => {
    const t = tramosRack([], 6, [{ id: 9, unidad_inicial: 3, cantidad: 2, etiqueta: "Ventilación" }]);
    const m = t.find((x) => x.tipo === "marcada");
    assert.equal(m.n, 2);
    assert.equal(textoMarcadas(m), "U libre (2U) · Ventilación");
    assert.equal(textoMarcadas({ n: 2, bloque: {} }), "U libre (2U)");
});

test("SiteConfiguration dibuja cada U libre con su número y «U libre», sin franja colapsada", () => {
    assert.match(site, /v-for="u in t\.n"[^>]*class="mr-libres__u"/);
    assert.match(site, /U\{\{ t\.desde \+ u - 1 \}\}/);
    assert.match(site, /U libre<\/span>/);
    assert.doesNotMatch(site, /libresAbiertos\.has\(t\.clave\) \? 'expand_less'/);
    assert.match(site, /\.mr-libres__u \{[^}]*border: 1px dashed/);
});

test("PlacaFrontal: switch, router y OLT son «activos»; puerto en uso azul #1E88E5 y libre gris claro", () => {
    assert.match(placa, /\['switch', 'router', 'olt'\]\.includes\(device\.type\)/);
    assert.match(placa, /\.mr-placa-equipo--activo \.mr-puerto--ocupado \{[^}]*#1e88e5/i);
    assert.match(placa, /\.mr-placa-equipo--activo \.mr-puerto \{[^}]*background: #e3e6ec/i);
});
