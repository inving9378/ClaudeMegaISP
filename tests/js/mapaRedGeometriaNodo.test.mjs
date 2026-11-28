// node --test tests/js/mapaRedGeometriaNodo.test.mjs
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const fuente = readFileSync(new URL("../../resources/js/components/module/mapared/helper/geometriaNodo.js", import.meta.url), "utf8");
const { puntoDe, geometriaValida, dibujable } = await import(`data:text/javascript,${encodeURIComponent(fuente)}`);

test("punto válido como arreglo u objeto", () => {
    assert.deepEqual(puntoDe([1.5, -2]), [1.5, -2]);
    assert.deepEqual(puntoDe({ lat: "1.5", lng: "-2" }), [1.5, -2]);
    assert.deepEqual(puntoDe([0, 0]), [0, 0]);
});

test("punto inválido", () => {
    for (const c of [undefined, null, [], [1], {}, [null, null], ["", ""], { lat: null, lng: 1 }, { lat: "x", lng: 1 }, [NaN, 1], [[1, 2], [3, 4]]]) {
        assert.equal(puntoDe(c), null, JSON.stringify(c));
    }
});

test("geometría por tipo", () => {
    assert.equal(geometriaValida({ type: "marker", coords: [] }), false);
    assert.equal(geometriaValida({ type: "polyline", coords: [] }), false);
    assert.equal(geometriaValida({ type: "polyline", coords: [[1, 2], [3, 4]] }), true);
    assert.equal(geometriaValida({ type: "polygon", coords: {} }), false);
    assert.equal(geometriaValida({ coords: [1, 2] }), false);
});

test("un nodo inválido se avisa con su id y no corta la tanda", (t) => {
    const aviso = t.mock.method(console, "warn", () => {});
    const nodos = [
        { id: 1, type: "marker", coords: [1, 2] },
        { id: 2, type: "marker", coords: [] },
        { id: 3, type: "marker" },
        { id: 4, type: "marker", coords: { lat: 3, lng: 4 } },
    ];
    assert.deepEqual(nodos.filter(dibujable).map((n) => n.id), [1, 4]);
    assert.equal(aviso.mock.callCount(), 1);
    assert.match(aviso.mock.calls[0].arguments[0], /nodo 2 /);
});
