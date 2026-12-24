// node --test tests/js/mapaRedDualSite.test.mjs
// #3150: SFP dual → puertos A y B del mismo ODF desde «Dispositivos y conexiones» del site.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { pasoDualSite } from '../../resources/js/components/module/mapared/helper/conexionDual.js';

const sfp = { id: 10, device_id: 1, device_type: 'switch', transceiver_modo: 'dual' };
const odf = (id, equipo = 2) => ({ id, device_id: equipo, device_type: 'organizer' });

test('elige el puerto A', () => {
    assert.equal(pasoDualSite(null, sfp, odf(21)).paso, 'elegirA');
});

test('tocar A otra vez cancela', () => {
    assert.equal(pasoDualSite(odf(21), sfp, odf(21)).paso, 'cancelarA');
});

test('B del mismo ODF conecta', () => {
    assert.equal(pasoDualSite(odf(21), sfp, odf(22)).paso, 'conectar');
});

test('B de otro ODF se rechaza', () => {
    const r = pasoDualSite(odf(21), sfp, odf(31, 3));
    assert.equal(r.paso, 'rechazar');
    assert.match(r.error, /mismo ODF/);
});

test('origen no dual sigue el flujo normal', () => {
    assert.equal(pasoDualSite(null, { ...sfp, transceiver_modo: 'simple' }, odf(21)).paso, 'normal');
});

test('origen dual hacia algo que no es ODF se rechaza', () => {
    const r = pasoDualSite(null, sfp, { id: 40, device_id: 4, device_type: 'olt' });
    assert.equal(r.paso, 'rechazar');
    assert.match(r.error, /ODF/);
});

test('orden inverso (ODF y luego SFP dual) se rechaza', () => {
    assert.equal(pasoDualSite(null, odf(21), sfp).paso, 'rechazar');
});

test('SFP dual y luego ODF: nunca sigue al flujo de línea simple', () => {
    assert.notEqual(pasoDualSite(null, sfp, odf(21)).paso, 'normal');
    assert.notEqual(pasoDualSite(odf(21), sfp, odf(22)).paso, 'normal');
});

// #3181: el rack y el site comparten la regla.
for (const vista of ['RackConfiguration', 'SiteConfiguration']) {
    test(`${vista} decide con pasoDualSite`, () => {
        const ruta = `../../resources/js/components/module/mapared/components/configuration/${vista}.vue`;
        const fuente = readFileSync(new URL(ruta, import.meta.url), 'utf8');
        assert.match(fuente, /pasoDualSite\(dualOdfA\.value, origen, port\)/);
    });
}
