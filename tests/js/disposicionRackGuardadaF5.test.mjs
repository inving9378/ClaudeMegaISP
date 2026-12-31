// #3566 (seguimiento de #3554/#2944) — posicionesPuertos y puertosConDisposicion (placaRack) usan fila/columna/etiqueta
// guardadas por puerto, con respaldo a la fórmula. Correr: node --test tests/js/disposicionRackGuardadaF5.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { posicionesPuertos } from "../../resources/js/components/module/mapared/helper/disposicionRack.js";
import { puertosConDisposicion } from "../../resources/js/components/module/mapared/helper/placaRack.js";

const puerto = (n, extra = {}) => ({ id: n, name: `Gi${n}`, type: "eth", ...extra });
const lugares = (r) => r.principales.map((x) => [x.fila, x.columna]);
const formulaDe = (n, d) => posicionesPuertos(n, d).posiciones.map((p) => [p.fila, p.columna]);

test("sin guardados: el rack dibuja por la fórmula y no agrega etiqueta", () => {
    const disp = { filas: 2, orden: "impares_arriba" };
    const r = puertosConDisposicion("switch", [puerto(1), puerto(2), puerto(3), puerto(4)], { disposicion: disp });
    assert.deepEqual(lugares(r), formulaDe(4, disp));
    assert.ok(r.principales.every((x) => !("etiqueta" in x)));
});

test("con fila/columna guardadas el puerto se dibuja ahí y no donde diría la fórmula", () => {
    const disp = { filas: 1 };
    const r = puertosConDisposicion("switch", [puerto(1, { fila: 2, columna: 5 }), puerto(2, { fila: 1, columna: 1 })], { disposicion: disp });
    assert.deepEqual(lugares(r), [[2, 5], [1, 1]]);
    assert.notDeepEqual(lugares(r), formulaDe(2, disp));
    assert.equal(r.filas, 2);
    assert.equal(r.columnas, 5);
});

test("mezcla: el sin guardado toma la primera celda libre de la fórmula", () => {
    const r = puertosConDisposicion("switch", [puerto(1, { fila: 1, columna: 1 }), puerto(2), puerto(3, { fila: 1, columna: 2 })], { disposicion: { filas: 1 } });
    assert.deepEqual(lugares(r), [[1, 1], [1, 3], [1, 2]]);
});

test("una guardada a medias (solo fila) no cuenta: todo sigue por la fórmula", () => {
    const disp = { filas: 1 };
    const r = puertosConDisposicion("switch", [puerto(1, { fila: 2 }), puerto(2, { columna: 7 })], { disposicion: disp });
    assert.deepEqual(lugares(r), formulaDe(2, disp));
});

test("etiqueta guardada manda (recortada); la vacía queda en null", () => {
    const r = puertosConDisposicion(
        "switch",
        [puerto(1, { fila: 1, columna: 1, etiqueta: " A1 " }), puerto(2, { fila: 1, columna: 2, etiqueta: "  " }), puerto(3)],
        { disposicion: { filas: 1 } },
    );
    assert.deepEqual(r.principales.map((x) => x.etiqueta), ["A1", null, null]);
});

test("la numeración sigue el camino de numeración aunque el lugar sea guardado", () => {
    const r = puertosConDisposicion("switch", [puerto(2, { fila: 1, columna: 9 }), puerto(1, { fila: 1, columna: 3 })], { disposicion: { filas: 1 } });
    assert.deepEqual(r.principales.map((x) => [x.numero, x.p.name, x.columna]), [[1, "Gi1", 3], [2, "Gi2", 9]]);
});

test("equipos sin disposición (no router/switch) devuelven null", () => {
    assert.equal(puertosConDisposicion("organizer", [puerto(1, { fila: 1, columna: 1 })], { disposicion: { filas: 1 } }), null);
    assert.equal(puertosConDisposicion("switch", [puerto(1)], {}), null);
});
