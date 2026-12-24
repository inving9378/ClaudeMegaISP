import test from "node:test";
import assert from "node:assert/strict";
import { textoCoordenadas, textoEscala, textoFiltros, textoRegistro, textoVista } from "../../resources/js/components/module/mapared/helper/estadoMapa.js";

test("coordenadas y escala", () => {
    assert.equal(textoCoordenadas(null), "—");
    assert.equal(textoCoordenadas({ lat: 19.4, lng: -99.1 }), "19.400000, -99.100000");
    assert.equal(textoEscala(0, 17), "100 px ≈ 120 m");
    assert.equal(textoEscala(0, 10), "100 px ≈ 15 km");
    assert.equal(textoEscala(NaN, 10), "—");
});

test("vista, filtros y registro", () => {
    assert.equal(textoVista(0), "Toda la red");
    assert.equal(textoVista(2), "Por zona (2)");
    assert.equal(textoFiltros({ tipos: [] }), "Sin filtros");
    assert.equal(
        textoFiltros({ tipos: ["pole"], proyecto: 3, estado: "en_ejecucion" }, [{ id: 3, nombre: "Red A" }]),
        "Postes · Red A · Estado: en ejecucion"
    );
    assert.equal(textoRegistro(null), "sin registrar");
    assert.match(textoRegistro({ por: "Persona", en: "2026-12-17T06:00:00-06:00" }), /^Persona · \d{2}\/\d{2}/);
});
