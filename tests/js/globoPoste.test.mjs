// node --test tests/js/globoPoste.test.mjs
// #2744: el globo del poste muestra siempre Propietario, Altura (m) y Transformador, aunque el poste
// solo tenga `name` capturado; la capacidad kVA sale solo con transformador.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = readFileSync(new URL('../../resources/js/components/module/mapared/helper/mapUtils.js', import.meta.url), 'utf8');
const tramo = (desde, hasta) => {
    const i = fuente.indexOf(desde);
    const j = fuente.indexOf(hasta, i);
    assert.ok(i >= 0 && j > i, `no se encontró ${desde}`);
    return fuente.slice(i, j);
};
// Solo las piezas puras del globo (sin Leaflet ni turf).
const codigo = [
    tramo('export const objectProperties', 'export const excludesProperties'),
    tramo('export const excludesProperties', '];') + '];',
    tramo('const escaparHtml =', 'const longitudDesdeCoords'),
    tramo('const POSTE_SIEMPRE', 'export const getLayersInPolygon'),
].join('\n').replace(/export const /g, 'const ');
const getContentPopupFromObject = new Function(`${codigo}\nreturn getContentPopupFromObject;`)();

test('poste con solo name: Propietario «...», Altura «...», Transformador «No», sin kVA', () => {
    const html = getContentPopupFromObject({ dialog: 'pole', text: 'Poste 10475', properties: { name: 'Poste 10475' } });
    assert.match(html, /Propietario: <\/b>\.\.\./);
    assert.match(html, /Altura \(m\): <\/b>\.\.\./);
    assert.match(html, /Transformador: <\/b>No/);
    assert.doesNotMatch(html, /kVA/);
    assert.doesNotMatch(html, /q-py-xs""/);
});

test('poste con transformador muestra su capacidad kVA', () => {
    const html = getContentPopupFromObject({
        dialog: 'pole', text: 'P1',
        properties: { name: 'P1', height: 9, has_transformer: true, transformer_kva: 75, owner: 'CFE' },
    });
    assert.match(html, /Transformador: <\/b>Sí/);
    assert.match(html, /Capacidad \(kVA\): <\/b>75/);
    assert.match(html, /Propietario: <\/b>CFE/);
    assert.match(html, /Altura \(m\): <\/b>9/);
});

test('otro objeto (no poste) sigue sin rótulos de claves ausentes', () => {
    const html = getContentPopupFromObject({ dialog: 'pack', text: 'Caja', properties: { name: 'Caja' } });
    assert.doesNotMatch(html, /Propietario|Altura|Transformador/);
});
