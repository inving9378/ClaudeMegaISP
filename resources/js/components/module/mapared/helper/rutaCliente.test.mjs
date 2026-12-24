import assert from "node:assert/strict";
import test from "node:test";
import { avisoSinRuta, avisoTramoFinal, posicionValida, puntosDeEncuadre, rotuloTramoFinal, tramosFinales } from "./rutaCliente.js";

test("la posición del cliente descarta vacíos y 0,0", () => {
    assert.deepEqual(posicionValida({ lat: "1.5", lng: "-2" }), [1.5, -2]);
    assert.equal(posicionValida({ lat: 0, lng: 0 }), null);
    assert.equal(posicionValida(undefined), null);
});

test("el encuadre incluye toda la ruta y al cliente", () => {
    const tramos = [{ coords: [[1, 1], [2, 2]] }, { coords: [[3, 3]] }];
    assert.deepEqual(puntosDeEncuadre(tramos, [4, 4]), [[1, 1], [2, 2], [3, 3], [4, 4]]);
    assert.equal(puntosDeEncuadre(tramos, null).length, 3);
    assert.deepEqual(puntosDeEncuadre([], null), []);
});

test("el aviso sin ruta dice dónde quedó el mapa", () => {
    assert.match(avisoSinRuta("Sin puerto.", { cliente: true }), /^Sin puerto\. .*ubicación del cliente/);
    assert.match(avisoSinRuta(null, { caja: true }), /caja de servicio/);
    assert.match(avisoSinRuta(null, {}), /Tampoco hay ubicación/);
});

test("el tramo final no se repite por caja y avisa lo que falta", () => {
    const recta = { coords: [[1, 1], [2, 2]], aproximado: true, aviso: "Sin traza." };
    const puertos = [{ tramo_final: recta }, { tramo_final: recta }, { tramo_final: { coords: null, aviso: "Sin ubicación." } }, {}];
    assert.deepEqual(tramosFinales(puertos), [{ coords: recta.coords, aproximado: true }]);
    assert.equal(avisoTramoFinal(puertos), "Sin traza. Sin ubicación.");
    assert.equal(avisoTramoFinal(undefined), "");
    assert.deepEqual(tramosFinales(undefined), []);
    assert.match(rotuloTramoFinal({ aproximado: true }), /aproximado/);
    assert.match(rotuloTramoFinal({ aproximado: false }), /postes/);
});
