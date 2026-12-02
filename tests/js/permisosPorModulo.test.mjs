// 2-dic-2026 (Irving): los permisos van a su módulo, como el menú lateral, y no a «Otros».
// Correr: node --test tests/js/permisosPorModulo.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { buildModuleTabs, moduloDePermiso, etiquetaPermiso } from '../../resources/js/components/module/adminstration/rol/helper/constants.js';

const catalogo = [
    'talento.work_orders.view', 'talento.compensation.manage', 'talento.custody.view',
    'mapa_red_catalogo_view', 'voip.extensiones.ver', 'billing_payment_sellers', 'prefijo_inventado_ver',
];
const contextos = { 'talento.custody.view': 'portal' };

test('cada permiso va a su módulo y «Otros» queda solo para lo desconocido', () => {
    const tabs = buildModuleTabs(catalogo, {}, contextos);
    assert.deepEqual(tabs.talento.fields.map((f) => f.field).sort(), ['talento.compensation.manage', 'talento.custody.view', 'talento.work_orders.view']);
    assert.deepEqual(tabs.mapa_red.fields.map((f) => f.field), ['mapa_red_catalogo_view']);
    assert.deepEqual(tabs.voip.fields.map((f) => f.field), ['voip.extensiones.ver']);
    assert.deepEqual(tabs.finance.fields.map((f) => f.field), ['billing_payment_sellers']);
    assert.deepEqual(tabs.otros.fields.map((f) => f.field), ['prefijo_inventado_ver']);
});

test('Talento se agrupa por área y un grupo solo del portal no sale en la web', () => {
    const tabs = buildModuleTabs(catalogo, {}, contextos);
    const grupos = tabs.talento.accordions.map((a) => a.title);
    assert.ok(grupos.includes('Órdenes de trabajo'));
    assert.ok(grupos.includes('Pago y compensación'));
    assert.ok(!grupos.includes('Cajas, custodia y ventas'), 'custody.view es del portal: su grupo no se dibuja en la web');
    assert.equal(moduloDePermiso('talento.custody.view'), 'Talento');
});

test('las etiquetas y los grupos salen en español, y el permiso de ver va primero', () => {
    const tabs = buildModuleTabs(catalogo, { 'voip.extensiones.ver': 'Ver extensiones' }, contextos);
    const ordenes = tabs.talento.fields.find((f) => f.field === 'talento.work_orders.view');
    assert.equal(ordenes.label, 'Ver órdenes');
    assert.equal(etiquetaPermiso('talento.attendance.checkin'), 'Registrar su entrada y salida');
    assert.deepEqual(tabs.finance.accordions.map((a) => a.title), ['Cobranza']);
    assert.equal(tabs.mapa_red.accordions[0].title, 'Mapa de Red');
    // un permiso sin etiqueta conserva su nombre legible
    assert.equal(tabs.otros.fields[0].label, 'Prefijo inventado ver');
});
