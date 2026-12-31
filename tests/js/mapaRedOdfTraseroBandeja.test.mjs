// #2978 (fase 3 de #2975) — ODF trasero: cuadrículas de 96 (8x12) y 48, orden de colores, línea junto a la letra,
// bandeja de llegada con círculos alineados, selección de fila/columna, posiciones guardadas y sin overflow-x.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { filaColumna, numeroPorFilaColumna, colorHiloBuffer, encabezadoFibras, CODIGOS_FIBRA, cuadriculaDe, columnaUltimaFila, espejarFilas } from "../../resources/js/components/module/mapared/helper/placaRack.js";
import { posicionesPuertos, lugaresGuardados } from "../../resources/js/components/module/mapared/helper/disposicionRack.js";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../${r}`, import.meta.url)), "utf8");
const placa = leer("resources/js/components/module/mapared/components/others/PlacaFrontal.vue");
const bandeja = leer("resources/js/components/module/mapared/components/others/BandejaLlegadaColumna.vue");

const TIA = ["Azul", "Naranja", "Verde", "Café", "Gris", "Blanco", "Rojo", "Negro", "Amarillo", "Violeta", "Rosa", "Aqua"].map((nombre, i) => ({ nombre, hex: `#${String(i).padStart(6, "0")}` }));

test("ODF de 96 puertos (8 buffers x 12): fila, columna y número son inversos", () => {
    const vistos = new Set();
    for (let n = 1; n <= 96; n++) {
        const { fila, columna } = filaColumna(n, 12);
        assert.ok(fila >= 1 && fila <= 8 && columna >= 1 && columna <= 12);
        assert.equal(numeroPorFilaColumna(fila, columna, 12), n);
        vistos.add(`${fila}:${columna}`);
    }
    assert.equal(vistos.size, 96);
});

test("ODF de 48 puertos (4 buffers x 12) con buffer encendido", () => {
    const c = cuadriculaDe("organizer", { cuadricula: true, columns: 12, rows: 4, buffer12: true });
    assert.deepEqual([c.cols, c.filas, c.buffer], [12, 4, true]);
    assert.equal(filaColumna(48, 12).fila, 4);
});

test("orden de colores TIA-598: columna = hilo, fila = buffer, y se repite pasado el 12", () => {
    assert.deepEqual(TIA.slice(0, 3).map((c) => c.nombre), ["Azul", "Naranja", "Verde"]);
    const a = colorHiloBuffer(1, TIA);
    assert.deepEqual([a.hilo.nombre, a.buffer.nombre], ["Azul", "Azul"]);
    const b = colorHiloBuffer(26, TIA); // fila 3, columna 2
    assert.deepEqual([b.buffer.nombre, b.hilo.nombre], ["Verde", "Naranja"]);
    const c = colorHiloBuffer(96, TIA); // fila 8, columna 12
    assert.deepEqual([c.buffer.nombre, c.hilo.nombre], ["Negro", "Aqua"]);
    assert.equal(colorHiloBuffer(1, []), null);
    const enc = encabezadoFibras(TIA);
    assert.equal(enc.length, 12);
    assert.deepEqual(enc.map((f) => f.codigo), CODIGOS_FIBRA);
    assert.equal(enc[11].nombre, "Aqua");
});

test("la línea de color va junto a la letra del buffer (no un cuadrito antes) y el código de fibra va arriba del color", () => {
    assert.match(placa, /<span class="mr-buffer__letra">\{\{ textoBuffer\(c\.n, rotuloCorto\) \}\}<\/span><span v-if="c\.color" class="mr-buffer__linea"/);
    assert.doesNotMatch(placa, /mr-buffer__chip/);
    assert.match(placa, /<span class="mr-fibra__codigo">\{\{ f\.codigo \}\}<\/span><span class="mr-fibra__color"/);
    assert.match(placa, /\.mr-buffer__linea \{[^}]*width: 3px/);
});

test("la bandeja de llegada dibuja buffers e hilos como círculos (#3039)", () => {
    assert.match(bandeja, /\.mr-blc__buf \{[^}]*width: 20px; height: 20px;[^}]*border-radius: 50%/);
    assert.match(bandeja, /\.mr-blc__hilo \{[^}]*border-radius: 50%/);
    assert.match(bandeja, /\.mr-blc \{[^}]*position: absolute;[^}]*width: 140px/);
});

test("bandeja dentro del ODF: círculo C, líneas B, H y Fusión, y los tres gestos de arrastre (#3039)", () => {
    assert.match(bandeja, /<Teleport v-if="destino" :to="destino">/);
    assert.match(bandeja, /data-blc-cable/);
    assert.match(bandeja, /data-blc-linea-b/);
    assert.match(bandeja, /data-blc-linea-h/);
    assert.match(bandeja, /data-blc-linea-f/);
    assert.match(bandeja, /tipo: 'cable'/);
    assert.match(bandeja, /tipo: 'buffer'/);
    assert.match(bandeja, /tipo: 'hilo'/);
    assert.match(bandeja, /const undoMs = 6000;/);
});

test("selección: encender un buffer lo marca y alterna; el puerto resalta su fila y su columna", () => {
    assert.match(bandeja, /@click="encendido = encendido === b\.tubo \? null : b\.tubo"/);
    assert.match(bandeja, /'mr-blc__buf--on': encendido === b\.tubo/);
    assert.match(placa, /'mr-buffer--cruce': cruce\?\.fila === c\.n/);
    assert.match(placa, /'mr-fibra--cruce': cruce\?\.columna === f\.columna/);
    assert.match(placa, /c\.hilo\.fila === cruce\.fila \|\| c\.hilo\.columna === cruce\.columna/);
    assert.match(placa, /const nuevo = c\?\.hilo \? \{ fila: c\.hilo\.fila, columna: c\.hilo\.columna \} : null/);
});

test("posiciones guardadas sin cambio: respetan fila/columna; sin ellas, la fórmula", () => {
    const formula = posicionesPuertos(48, { filas: 1, origen: "izq" }).posiciones;
    const sin = lugaresGuardados(Array.from({ length: 48 }, () => ({})), formula);
    assert.deepEqual(sin.lugares.map((l) => [l.fila, l.columna]), formula.map((f) => [f.fila, f.columna]));
    const guardados = [{ fila: 2, columna: 5, etiqueta: " A " }, {}, { fila: 2, columna: 5 }];
    const r = lugaresGuardados(guardados, posicionesPuertos(3, { filas: 1 }).posiciones);
    assert.deepEqual([r.lugares[0].fila, r.lugares[0].columna, r.lugares[0].etiqueta], [2, 5, "A"]);
    assert.notDeepEqual([r.lugares[2].fila, r.lugares[2].columna], [2, 5]); // celda repetida: cae a la fórmula
});

test("espejo con origen der no cambia los números, solo el orden de dibujo", () => {
    const lista = Array.from({ length: 24 }, (_, i) => i + 1);
    const e = espejarFilas(lista, 12, "der");
    assert.deepEqual([...e].sort((a, b) => a - b), lista);
    assert.equal(e[0], 12);
    assert.equal(espejarFilas(lista, 12, "izq"), lista);
    assert.equal(columnaUltimaFila(0, 24, 12, "der"), null); // fila completa: nada que fijar
});

test("sin overflow-x: la placa se escala al ancho disponible", () => {
    assert.doesNotMatch(placa, /overflow-x:\s*(auto|scroll)/);
});

test("#2974: el encabezado inferior es espejo — línea de color pegada a la última fila y siglas debajo", () => {
    assert.match(placa, /\.mr-fibras--abajo \.mr-fibra \{[^}]*flex-direction: column-reverse/);
    assert.match(placa, /\.mr-fibras--abajo \.mr-fibra__codigo \{[^}]*margin: 1px 0 0/);
    // el encabezado inferior reutiliza el mismo marcado que el superior (mismo orden de colores)
    assert.match(placa, /v-if="b\.fibras && fibrasAbajo" class="mr-fibras mr-fibras--abajo"/);
});
