// node --test tests/js/flotasTextosVigentes.test.mjs
// Las geocercas ya detectan entrada/salida (GeofenceDetectionService); sus pantallas no deben hablar de una sub-fase pendiente.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const lee = (n) => readFileSync(new URL(`../../resources/js/components/module/flotas/${n}.vue`, import.meta.url), 'utf8');

for (const n of ['FleetGeofenceShow', 'FleetGeofenceForm']) {
    test(`${n} sin avisos vencidos de sub-fase`, () => {
        const v = lee(n);
        assert.doesNotMatch(v, /Sub-fase|pendiente \(/);
        assert.doesNotMatch(v, /flt-gs-banner/);
    });
}
