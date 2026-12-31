// node --test tests/js/flotasAltaVehiculo.test.mjs
// #3614: el alta de vehículo del portal usa «Mis operadores» y el GPS se vincula solo desde la ficha.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const form = readFileSync(new URL('../../resources/js/components/module/flotas/FleetVehicleForm.vue', import.meta.url), 'utf8');
const vista = readFileSync(new URL('../../app/Modules/Addons/PortalCliente/views/flotas_app.blade.php', import.meta.url), 'utf8');

test('la vista del portal monta el formulario con modo="portal"', () => {
    assert.match(vista, /<fleet-vehicle-form[^>]*modo="portal"/);
});

test('el formulario usa /api/operadores en el portal', () => {
    assert.match(form, /modo: \{ type: String/);
    assert.match(form, /props\.modo === 'portal'/);
    assert.match(form, /\$\{props\.baseUrl\}\/api\/operadores/);
    assert.match(form, /client_operator_id/);
    assert.match(form, /o escribe el nombre/);
});

test('sin sección GPS ni «Fase 2»', () => {
    assert.doesNotMatch(form, /gps_imei|has_gps|gps_brand/);
    assert.doesNotMatch(form, /Fase 2/);
    assert.match(form, /El GPS se vincula después, desde la pestaña Tracking GPS de la ficha/);
});
