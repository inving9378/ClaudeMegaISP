// node --test tests/js/mapaRedMunicipioZona.test.mjs
// #3191: selector «Municipio» de la ficha de la región.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    opcionesMunicipio, filtrarMunicipios, municipioDeZona, hayQueGuardarMunicipio,
} from '../../resources/js/components/module/mapared/helper/municipioZona.js';

const opciones = opcionesMunicipio([
    { id: 7, name: 'San José', estado: 'Norte' },
    { id: '8', name: 'San José', estado: 'Sur' },
    { id: 9, name: 'Otro', estado: null },
]);

test('opciones por id, con estado para distinguir nombres repetidos', () => {
    assert.deepEqual(opciones.map((o) => o.value), [7, 8, 9]);
    assert.deepEqual(opciones.map((o) => o.label), ['San José, Norte', 'San José, Sur', 'Otro']);
});

test('filtro sin acentos ni mayúsculas', () => {
    assert.deepEqual(filtrarMunicipios(opciones, 'san jose').map((o) => o.value), [7, 8]);
    assert.equal(filtrarMunicipios(opciones, '  ').length, 3);
});

test('municipio actual de la zona por id', () => {
    const zonas = [{ id: 3, municipality_id: 8 }, { id: 4, municipality_id: null }];
    assert.equal(municipioDeZona(zonas, '3'), 8);
    assert.equal(municipioDeZona(zonas, 4), null);
    assert.equal(municipioDeZona(zonas, undefined), null);
});

test('solo se guarda con permiso, valor leído y cambio; quitar cuenta como cambio', () => {
    const base = { puede: true, cargado: true, original: 8, elegido: 7 };
    assert.equal(hayQueGuardarMunicipio(base), true);
    assert.equal(hayQueGuardarMunicipio({ ...base, elegido: null }), true);
    assert.equal(hayQueGuardarMunicipio({ ...base, elegido: 8 }), false);
    assert.equal(hayQueGuardarMunicipio({ ...base, puede: false }), false);
    assert.equal(hayQueGuardarMunicipio({ ...base, cargado: false }), false);
});
