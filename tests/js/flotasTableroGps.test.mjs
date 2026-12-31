// node --test tests/js/flotasTableroGps.test.mjs
// #3610: el tablero de Flotas muestra «En movimiento» y el estado GPS reales.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { GPS_COLORES, GPS_ETIQUETAS } from '../../resources/js/components/module/flotas/gpsEstado.js';

const lee = (n) => readFileSync(new URL(`../../resources/js/components/module/flotas/${n}`, import.meta.url), 'utf8');

test('gpsEstado.js tiene los 4 estados con etiqueta y color', () => {
    for (const k of ['moving', 'stopped', 'idle', 'offline']) {
        assert.ok(GPS_ETIQUETAS[k], k);
        assert.match(GPS_COLORES[k], /^#[0-9a-f]{6}$/);
    }
    assert.equal(GPS_ETIQUETAS.moving, 'En movimiento');
});

test('FleetDashboard.vue ya no tiene los restos de la Fase 2', () => {
    const v = lee('FleetDashboard.vue');
    assert.doesNotMatch(v, /Fase 2/);
    assert.doesNotMatch(v, /Otros/);
    assert.ok(!v.includes('flt-metric-value">0<'));
    assert.match(v, /\/api\/gps\/flota/);
});

test('FleetMap.vue usa gpsEstado.js', () => {
    assert.match(lee('FleetMap.vue'), /from '\.\/gpsEstado'/);
});
