// node --test tests/js/dashboardSinPermisos.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { haySinPermisosDashboard } from '../../resources/js/components/module/dashboard/haySinPermisos.js';

test('sin ningún dashboard_view_* hay aviso', () => {
    assert.equal(haySinPermisosDashboard({}), true);
    assert.equal(haySinPermisosDashboard(null), true);
    assert.equal(haySinPermisosDashboard({ 'clientes.view': 1 }), true);
});
test('con algún dashboard_view_* no hay aviso', () => {
    assert.equal(haySinPermisosDashboard({ dashboard_view_block_client: 1 }), false);
});
test('super-administrator no ve aviso', () => {
    assert.equal(haySinPermisosDashboard({ 'super-administrator': 1 }), false);
});
