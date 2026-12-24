// Correr: node --test resources/js/components/module/mapared/helper/potenciaCaja.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { colorPotencia, valorChip, leyendaChip, peorCliente, esperadaBarra, esperadaBarraTexto, salidaSplitterBarra } from "./potenciaCaja.js";

const p = { cliente_mas_fuerte_dbm: -19.5, cliente_mas_debil_dbm: -26.8, salida_splitter_dbm: -15 };

test("el chip muestra el mejor cliente y rotula «Mejor cliente»", () => {
    assert.equal(valorChip(p), -19.5);
    assert.equal(leyendaChip(p, "123"), "Mejor cliente · ID 123");
    assert.equal(leyendaChip(p), "Mejor cliente");
});
test("sin lecturas cae a la salida del splitter", () => {
    const s = { cliente_mas_fuerte_dbm: null, cliente_mas_debil_dbm: null, salida_splitter_dbm: -15 };
    assert.equal(valorChip(s), -15);
    assert.equal(leyendaChip(s), "salida del splitter");
    assert.equal(peorCliente(s), null);
});
test("el peor cliente conserva su color de aviso", () => {
    assert.deepEqual(peorCliente(p), { dbm: -26.8, color: "text-warning" });
    assert.equal(colorPotencia(-27), "text-negative");
    assert.equal(colorPotencia(-24), "text-warning");
    assert.equal(colorPotencia(-19.5), "");
    assert.equal(colorPotencia(null), "");
});
test("la barra toma esperada y salida del splitter; sin datos da null", () => {
    assert.equal(esperadaBarra({ esperada_dbm: -19.9 }), -19.9);
    assert.equal(esperadaBarra({ esperada_dbm: null }), null);
    assert.equal(esperadaBarra(null), null);
    assert.equal(salidaSplitterBarra({ real_dbm: -21.4 }), -21.4);
    assert.equal(salidaSplitterBarra({ real_dbm: null, salida_splitter_dbm: -15 }), null);
    assert.equal(salidaSplitterBarra(null), null);
});

test("#3380 texto de la barra: valor, cota con motivo, motivo o genérico", () => {
    assert.equal(esperadaBarraTexto({ esperada_dbm: -24.44 }), "-24.4 dBm");
    assert.equal(esperadaBarraTexto({ esperada_dbm: null, esperada_cota_dbm: -20.06, esperada_motivo: "falta_splitter" }), "≤ -20.1 dBm (cota) · Falta el splitter");
    assert.equal(esperadaBarraTexto({ esperada_dbm: null, esperada_motivo: "sin_camino_pon" }), "Sin camino a un PON");
    assert.equal(esperadaBarraTexto(null), "Sin datos suficientes");
});
