// node --test tests/js/flotasPestanaGps.test.mjs
// #3613: la pestaña Tracking GPS del portal no ofrece acciones que dan 404 y los mapas usan el mapa compartido.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const leer = (f) => readFileSync(new URL(`../../resources/js/components/module/flotas/${f}`, import.meta.url), 'utf8');
const gps = leer('FleetTabGps.vue');

test('la ficha pasa :modo a la pestaña GPS', () => {
    assert.match(leer('FleetVehicleShow.vue'), /<fleet-tab-gps[^>]*?:modo="modo"/s);
});

test('en el portal lee `reglas` y enlaza a /contactos', () => {
    assert.match(gps, /isPortal \? data\?\.reglas : data\?\.rules/);
    assert.match(gps, /`\$\{baseUrl\}\/contactos`/);
});

test('el panel puede quitar el GPS y el alta arranca en ruptela', () => {
    assert.match(gps, /axios\.delete\(`\$\{props\.baseUrl\}\/api\/vehiculos\/\$\{props\.vehicleId\}\/gps\/device`\)/);
    assert.match(gps, /brand: 'ruptela'/);
});

test('ambos mapas usan initBaseLeafletMap, sin L.tileLayer propio', () => {
    for (const f of ['FleetTabGps.vue', 'FleetClientsAdmin.vue']) {
        const s = leer(f);
        assert.ok(!s.includes('L.tileLayer('), f);
        assert.match(s, /initBaseLeafletMap\(/, f);
    }
});
