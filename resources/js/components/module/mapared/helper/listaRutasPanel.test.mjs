// Correr: node --test resources/js/components/module/mapared/helper/listaRutasPanel.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { contarRutas, resumenRutas, alternarEnLista, quitarDeLista, leerApagadas, guardarApagadas } from "./listaRutasPanel.js";

const lista = [{ id: "a", apagada: false }, { id: "b", apagada: true }, { id: "c", apagada: false }];

test("cuenta encendidas y apagadas por separado", () => {
    assert.deepEqual(contarRutas(lista), { encendidas: 2, apagadas: 1 });
    assert.deepEqual(contarRutas([]), { encendidas: 0, apagadas: 0 });
});

test("el resumen usa singular y plural", () => {
    assert.equal(resumenRutas(lista), "2 encendidas · 1 apagada");
    assert.equal(resumenRutas([{ id: "a", apagada: false }]), "1 encendida · 0 apagadas");
});

test("alternar apaga y vuelve a encender sin perder la fila ni el orden", () => {
    const apagada = alternarEnLista(lista, "a");
    assert.deepEqual(apagada.map((r) => r.id), ["a", "b", "c"]);
    assert.equal(apagada[0].apagada, true);
    assert.equal(alternarEnLista(apagada, "a")[0].apagada, false);
    assert.equal(lista[0].apagada, false); // no muta
});

test("quitar saca la fila, esté encendida o apagada", () => {
    assert.deepEqual(quitarDeLista(lista, "a").map((r) => r.id), ["b", "c"]);
    assert.deepEqual(quitarDeLista(lista, "b").map((r) => r.id), ["a", "c"]);
    assert.equal(quitarDeLista(lista, "zzz").length, 3);
});

test("persistencia de apagadas: guardar, leer y tolerar basura", () => {
    const mem = new Map();
    const alm = { getItem: (k) => mem.get(k) ?? null, setItem: (k, v) => mem.set(k, v) };
    assert.deepEqual(leerApagadas(alm, "7"), []);
    guardarApagadas(alm, "7", ["a", "b", "a"]);
    assert.deepEqual(leerApagadas(alm, "7"), ["a", "b"]);
    mem.set("mapared-rutas-apagadas:7", "{no es json");
    assert.deepEqual(leerApagadas(alm, "7"), []);
    assert.deepEqual(leerApagadas(null, "7"), []);
});
