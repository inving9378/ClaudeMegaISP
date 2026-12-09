// node --test tests/js/mapaRedMarcasArbol.test.mjs
// #2338: contador «N marcados» y «Desmarcar todo» del árbol del Mapa de Red.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    textoMarcados, pideConfirmacion, sinMarcas,
} from '../../resources/js/components/module/mapared/helper/marcasArbol.js';
import {
    conjuntoPermitido, sincronizarMarcas,
} from '../../resources/js/components/module/mapared/helper/permitidoMapa.js';

test('el contador concuerda en número', () => {
    assert.equal(textoMarcados(0), '0 marcados');
    assert.equal(textoMarcados(1), '1 marcado');
    assert.equal(textoMarcados(12), '12 marcados');
});

test('solo pide confirmación con cinco marcas o más', () => {
    assert.equal(pideConfirmacion(4), false);
    assert.equal(pideConfirmacion(5), true);
});

test('sin rutas, desmarcar todo no deja nada que pintar', () => {
    const { marcados, porRuta, ramas } = sinMarcas();
    assert.deepEqual(ramas, {});
    const r = sincronizarMarcas({ marcados, porRuta });
    assert.equal(conjuntoPermitido(r.marcados).size, 0);
});

test('con una ruta encendida, la ruta se sigue viendo y no vuelve a marcarse sola', () => {
    const ruta = ['layer-1', 'layer-2'];
    const { marcados, porRuta } = sinMarcas();
    const r = sincronizarMarcas({ marcados, porRuta, antes: ruta, ahora: ruta });
    assert.deepEqual(r.marcados, []);
    assert.deepEqual(r.porRuta, []);
    assert.deepEqual([...conjuntoPermitido(r.marcados, ruta)], ruta);
});
