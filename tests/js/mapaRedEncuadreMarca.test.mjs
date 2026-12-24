// node --test tests/js/mapaRedEncuadreMarca.test.mjs
// #3163: al marcar una rama con N troncales, las N entran en el cuadro y el mapa se acerca si no se distinguirían.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { limitesDeTroncales, convieneEncuadrar } from '../../resources/js/components/module/mapared/helper/encuadreMarca.js';

const troncal = (coords) => ({ dialog: 'route', coords });
const rama = [
    troncal([{ lat: 19.1, lng: -99.3 }, { lat: 19.2, lng: -99.2 }]),
    troncal([[19.3, -99.1], [19.25, -99.15]]),
    troncal([[[19.05, -99.4], [19.06, -99.39]]]),
    { dialog: 'service_box', coords: { lat: 30, lng: -110 } }, // los cierres no cambian el cuadro
];
const pais = { sur: 8, norte: 36, oeste: -125, este: -80 };

test('el cuadro abarca las N troncales de la rama y nada más', () => {
    assert.deepEqual(limitesDeTroncales(rama), { sur: 19.05, norte: 19.3, oeste: -99.4, este: -99.1 });
});

test('sin vista guardada (zoom 5, todo el país) el mapa se acerca a la rama', () => {
    assert.equal(convieneEncuadrar({ caja: limitesDeTroncales(rama), vista: pais, zoom: 5, zoomIdeal: 12 }), true);
});

test('líneas fuera de la vista: se mueve aunque el zoom sea parecido', () => {
    const vista = { sur: 25, norte: 26, oeste: -101, este: -100 };
    assert.equal(convieneEncuadrar({ caja: limitesDeTroncales(rama), vista, zoom: 12, zoomIdeal: 12 }), true);
});

test('quien ya está mirando la zona no pierde su vista', () => {
    const vista = { sur: 19.1, norte: 19.12, oeste: -99.3, este: -99.28 };
    assert.equal(convieneEncuadrar({ caja: limitesDeTroncales(rama), vista, zoom: 16, zoomIdeal: 12 }), false);
});

test('una sola troncal, sin trazo o con puntos (0,0) no mueve el mapa', () => {
    assert.equal(limitesDeTroncales([rama[0]]), null);
    assert.equal(limitesDeTroncales([rama[0], troncal([]), troncal([[0, 0]]), troncal(null)]), null);
    assert.equal(convieneEncuadrar({ caja: null, vista: pais, zoom: 5, zoomIdeal: 12 }), false);
});
