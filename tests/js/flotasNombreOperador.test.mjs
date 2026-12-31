// node --test tests/js/flotasNombreOperador.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { nombreOperador } from '../../resources/js/components/module/flotas/operadorNombre.js';

const dir = 'resources/js/components/module/flotas/';

test('nombre escrito a mano, usuario del sistema y vacío', () => {
    assert.equal(nombreOperador({ operator_name: 'Operador Uno', operator: null }), 'Operador Uno');
    assert.equal(nombreOperador({ operator: { name: 'Usuario Dos' } }), 'Usuario Dos');
    assert.equal(nombreOperador({ operator_name: 'A', operator: { name: 'B' } }), 'A');
    assert.equal(nombreOperador(null), null);
    assert.equal(nombreOperador({}), null);
});

test('los tres .vue importan la función y ya no leen operator?.name directo', () => {
    for (const f of ['FleetVehicleShow.vue', 'FleetDashboard.vue', 'FleetTabAsignacion.vue']) {
        const s = readFileSync(dir + f, 'utf8');
        assert.match(s, /from '\.\/operadorNombre\.js'/, f);
        assert.ok(!s.includes('operator?.name ||'), f);
    }
});
