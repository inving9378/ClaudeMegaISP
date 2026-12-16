// #3000 — racks legibles sin límite de ancho: una sola fila, separación constante y el borde del cuarto que los envuelve.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { cuartoDeFila, filaDeRacks, ordenDeFila, seTocan } from "../../resources/js/components/module/mapared/helper/lienzoSite.js";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../${r}`, import.meta.url)), "utf8");
const ANCHO = 640; // ancho legible de hoy (ANCHO_RACK_OBJETIVO)
const PASILLO = 80;
const MIN = 20;
const fila = (n, altos = []) =>
    filaDeRacks(n, { ancho: ANCHO, pasillo: PASILLO, min: MIN }).map((x, i) => ({ tipo: "rack", x, y: MIN, ancho: ANCHO, alto: altos[i] ?? 2400 }));

for (const n of [1, 3, 6]) {
    test(`${n} rack(s): en fila, separación constante, ninguno encimado y el borde los envuelve a todos`, () => {
        const racks = fila(n, [2400, 3500, 1800, 2400, 2600, 900]);
        assert.equal(racks.length, n);
        racks.forEach((r, i) => {
            assert.equal(r.y, MIN, "todos a la misma altura");
            if (i) assert.equal(r.x - (racks[i - 1].x + ANCHO), PASILLO, "misma separación (el pasillo)");
            racks.forEach((o, j) => { if (j !== i) assert.equal(seTocan(r, o, PASILLO - 1), false, "con pasillo libre"); });
        });
        const c = cuartoDeFila(racks, { margen: PASILLO });
        assert.equal(c.ancho, MIN + n * ANCHO + (n - 1) * PASILLO + PASILLO);
        assert.equal(c.alto, MIN + Math.max(...racks.map((r) => r.alto)) + PASILLO);
        racks.forEach((r) => assert.ok(r.x + r.ancho <= c.ancho && r.y + r.alto <= c.alto, "dentro del borde"));
    });
}

test("el ancho del rack no depende del cuarto: 6 racks pasan de cualquier cuarto chico sin achicarse", () => {
    const xs = filaDeRacks(6, { ancho: ANCHO, pasillo: PASILLO, min: MIN });
    assert.deepEqual(xs, [20, 740, 1460, 2180, 2900, 3620]);
});

test("sin racks no hay borde calculado (se queda el guardado) y uno solo tiene un mínimo", () => {
    assert.equal(cuartoDeFila([]), null);
    assert.deepEqual(cuartoDeFila([{ x: 20, y: 20, ancho: 100, alto: 100 }], { margen: 10 }), { ancho: 400, alto: 300 });
    assert.deepEqual(filaDeRacks(0, { ancho: ANCHO }), []);
});

test("se conserva el orden que se veía (izquierda a derecha) y un rack nuevo va al final", () => {
    const guardados = [{ id: 7, x: 1200, y: 120 }, { id: 3, x: 20, y: 200 }, { id: 5, x: 610, y: 140 }];
    const orden = ordenDeFila(guardados);
    assert.deepEqual(orden, [3, 5, 7], "de izquierda a derecha, no por id ni por la lista");
    // ya en fila (otras x), con uno nuevo que nació en cualquier hueco: va al final y los demás no se mueven
    assert.deepEqual(ordenDeFila([{ id: 3, x: 80, y: 80 }, { id: 5, x: 800, y: 80 }, { id: 7, x: 1520, y: 80 }, { id: 9, x: 20, y: 3000 }], orden), [3, 5, 7, 9]);
    // se quitó uno: los demás conservan su orden
    assert.deepEqual(ordenDeFila([{ id: 3, x: 80, y: 80 }, { id: 7, x: 1520, y: 80 }], orden), [3, 7]);
    // encimados (misma x): primero el de arriba; empate total, el de la lista
    assert.deepEqual(ordenDeFila([{ id: 2, x: 20, y: 300 }, { id: 1, x: 20, y: 100 }, { id: 4, x: 20, y: 100 }]), [1, 4, 2]);
});

test("la pantalla del site usa la fila, no limita el ancho por el cuarto y encuadra todos los racks al abrir", () => {
    const vue = leer("resources/js/components/module/mapared/components/configuration/SiteConfiguration.vue");
    assert.match(vue, /filaDeRacks\(/, "acomoda los racks en fila");
    assert.match(vue, /ordenDeFila\(/, "en el orden que ya se veía");
    assert.match(vue, /cuartoDeFila\(/, "el borde envuelve a los racks");
    assert.doesNotMatch(vue, /cuartoAncho:\s*cuarto\.value/, "el ancho del rack ya no lo limita el cuarto");
    assert.doesNotMatch(vue, /separarEncimados\(\)/, "ya no se manda un rack encimado fuera de la vista");
    assert.doesNotMatch(vue, /mr-cuarto__asa/, "el borde crece solo: sin asa para cambiarlo a mano");
});
