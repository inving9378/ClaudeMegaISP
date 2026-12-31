// #2521 — centro de la caja de empalme: una sola etiqueta por rombo y nada encimado.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { anchoEtiqueta, cajaRombo, colocarEtiquetas, etiquetaEmpalme } from "../../resources/js/components/module/mapared/helper/etiquetasEmpalme.js";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../${r}`, import.meta.url)), "utf8");
const u = (type, db) => ({ data: { type, loss_insertion_db: db } });
const encima = (a, b) => a.x0 < b.x1 && b.x0 < a.x1 && a.y0 < b.y1 && b.y0 < a.y1;

test("con medición la etiqueta es la pérdida en dB; sin medición, el tipo y la marca sin dato", () => {
    assert.deepEqual(etiquetaEmpalme({ uniones: [u("fusion", "0.05")] }), { texto: "0.05 dB", sinDato: false });
    assert.deepEqual(etiquetaEmpalme({ uniones: [u("fusion", null)] }), { texto: "Fusión", sinDato: true });
    assert.deepEqual(etiquetaEmpalme({ uniones: [u("fusion", "0.1"), u("fusion", "0.3")] }), { texto: "2h · 0.1–0.3 dB", sinDato: false });
    assert.deepEqual(etiquetaEmpalme({ uniones: [] }), { texto: "", sinDato: true });
});

test("12 hilos en filas de 22px: ninguna etiqueta pisa a otra ni a un rombo", () => {
    // Rombos en columna como en la caja de Irving (hilo n de un lado con el n del otro) más otros a media fila.
    const puntos = Array.from({ length: 12 }, (_, i) => ({ x: 400, y: 40 + i * 22 }))
        .concat(Array.from({ length: 6 }, (_, i) => ({ x: 404, y: 51 + i * 44 })));
    const rombos = puntos.map((p) => cajaRombo(p.x, p.y, 11));
    const etiquetas = puntos.map((p) => ({ ...p, ancho: anchoEtiqueta({ texto: "Fusión", sinDato: true }) }));
    const lados = colocarEtiquetas(etiquetas, rombos, { hueco: 12 });
    const cajas = etiquetas.map((e, i) => lados[i] && (lados[i] > 0 ? { x0: e.x + 12, x1: e.x + 12 + e.ancho } : { x0: e.x - 12 - e.ancho, x1: e.x - 12 }))
        .map((c, i) => c && { ...c, y0: etiquetas[i].y - 7.5, y1: etiquetas[i].y + 7.5 });
    const puestas = cajas.filter(Boolean);
    assert.ok(puestas.length >= 12, "al menos una por fila se ve");
    puestas.forEach((a, i) => puestas.slice(i + 1).forEach((b) => assert.ok(!encima(a, b), "dos etiquetas encimadas")));
    puestas.forEach((a) => rombos.forEach((r) => assert.ok(!encima(a, r), "etiqueta sobre un rombo")));
});

test("una etiqueta que no cabe de ningún lado no se pinta", () => {
    const zona = { x0: 0, x1: 1000, y0: 0, y1: 100 };
    assert.deepEqual(colocarEtiquetas([{ x: 500, y: 50, ancho: 40 }], [zona]), [null]);
    assert.deepEqual(colocarEtiquetas([{ x: 500, y: 50, ancho: 40 }, { x: 500, y: 52, ancho: 40 }]), [1, -1]);
});

test("LineasBanderas usa la etiqueta única y ya no pinta «sin dato» suelto encima del rombo", () => {
    const vue = leer("resources/js/components/module/mapared/components/configuration/LineasBanderas.vue");
    assert.match(vue, /colocarEtiquetas\(/);
    assert.match(vue, /<small v-if="t\.etiqueta\.sinDato" class="mr-lin__sindato-aviso">sin dato<\/small>/);
    assert.doesNotMatch(vue, /t\.y - 13/);
    assert.doesNotMatch(vue, /cabeTexto/);
});

test("#4267 una zona ocupada a la derecha manda la etiqueta a la izquierda; a ambos lados no se pinta", () => {
    const derecha = { x0: 510, x1: 700, y0: 0, y1: 100 };
    const izquierda = { x0: 300, x1: 490, y0: 0, y1: 100 };
    assert.deepEqual(colocarEtiquetas([{ x: 500, y: 50, ancho: 40 }], [derecha], { hueco: 12 }), [-1]);
    assert.deepEqual(colocarEtiquetas([{ x: 500, y: 50, ancho: 40 }], [derecha, izquierda], { hueco: 12 }), [null]);
});

test("#4267 LineasBanderas mide .mr-band y la pasa a colocarEtiquetas, no a `tarjetas`", () => {
    const vue = leer("resources/js/components/module/mapared/components/configuration/LineasBanderas.vue");
    assert.match(vue, /const banderasAbiertas = \[\.\.\.raiz\.querySelectorAll\("\.mr-band"\)\]/);
    assert.match(vue, /\[\.\.\.tarjetas, \.\.\.banderasAbiertas, \.\.\.rombos\]/);
    assert.doesNotMatch(vue, /const tarjetas = \[[^\n]*mr-band/);
});
