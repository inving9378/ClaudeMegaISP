// node --test tests/js/embajadoresDetalleReferidos.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ESTADOS_REFERIDO, referidoEstado, referidoNombre } from '../../resources/js/components/module/embajadores/referidosDetalle.js';

test('las cuatro etiquetas de estado', () => {
    assert.deepEqual(ESTADOS_REFERIDO, {
        pending_threshold: 'En espera de umbral', active: 'Activo', completed: 'Completado', cancelled: 'Cancelado',
    });
    assert.equal(referidoEstado('otro'), 'otro');
    assert.equal(referidoEstado(null), '—');
});

test('el nombre sale de client_main_information y cae a #id', () => {
    assert.equal(referidoNombre({ referred_client: { id: 5, client_main_information: { name: 'Ana', father_last_name: 'Prueba' } } }), 'Ana Prueba');
    assert.equal(referidoNombre({ referred_client_id: 9, referred_client: { id: 9 } }), '#9');
});
