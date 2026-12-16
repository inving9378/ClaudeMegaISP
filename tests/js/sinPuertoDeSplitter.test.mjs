import test from "node:test";
import assert from "node:assert/strict";
import { sinPuertoDeSplitter } from "../../resources/js/components/module/mapared/helper/derivacionCaja.js";

const P = "App\\Models\\MapaRedDevicePort";
const devices = [
  { type: "client", ports: [{ id: 1, client_id: 10 }] },
  { type: "client", ports: [{ id: 2, client_id: 11 }] },
  { type: "client", ports: [{ id: 3, client_id: 12 }] },
  { type: "splitter", ports: [{ id: 50, type: "out" }, { id: 51, type: "in" }] },
];
const con = (a, b) => ({ from_type: P, from_id: a, to_type: P, to_id: b });
const ctx = (connections) => ({ connections, devices });

test("unido a salida de splitter: no se señala", () => {
  assert.equal(sinPuertoDeSplitter(10, ctx([con(1, 50)])), false);
  assert.equal(sinPuertoDeSplitter(10, ctx([con(50, 1)])), false);
});
test("sin conexión, sin tarjeta o unido a otra cosa: se señala", () => {
  assert.equal(sinPuertoDeSplitter(11, ctx([con(1, 50)])), true);
  assert.equal(sinPuertoDeSplitter(99, ctx([])), true);
  assert.equal(sinPuertoDeSplitter(12, ctx([con(3, 51)])), true);
  assert.equal(sinPuertoDeSplitter(12, ctx([con(3, 1)])), true);
});
