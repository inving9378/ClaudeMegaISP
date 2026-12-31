// node --test tests/js/bannerActualizacion.test.mjs
// #3177: «No se pudo iniciar la actualización» solo sale si falla la petición; el banner registra el modal.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const raiz = new URL('../../', import.meta.url).pathname;
const sfc = readFileSync(raiz + 'resources/js/components/module/releases/UpdateBanner.vue', 'utf8');
const script = sfc.match(/<script>([\s\S]*?)<\/script>/)[1]
    .replace(/^import .*$/gm, '')
    .replace('export default', 'return');

const Modal = { name: 'DeployProgressModal' };

const montar = (post, abrir) => {
    const avisos = [];
    const abiertos = [];
    const consultas = [];
    const axios = {
        post,
        get: async (url) => { consultas.push(url); return { data: { status: 'success', steps: [] } }; },
    };
    const ref = (value) => ({ value });
    const computed = (f) => ({ get value() { return f(); } });
    const Swal = { fire: (...a) => { avisos.push(a); return Promise.resolve(); } };
    const opciones = new Function('ref', 'computed', 'onMounted', 'nextTick', 'axios', 'Swal', 'DeployProgressModal', script)(
        ref, computed, () => {}, async () => {}, axios, Swal, Modal,
    );
    const vm = opciones.setup();
    vm.progressModal.value = { open: abrir ?? ((id, version) => abiertos.push([id, version])) };
    vm.updateAvailable.value = true;
    return { vm, opciones, avisos, abiertos, consultas };
};

const ok = async () => ({ data: { success: true, deployment_id: 7, version: 'V9' } });
const http = (status, data) => async () => { throw Object.assign(new Error('http'), { response: { status, data } }); };

test('el banner registra el modal de progreso que usa en su plantilla', () => {
    const { opciones } = montar(ok);
    assert.equal(opciones.components.DeployProgressModal, Modal);
    assert.match(sfc, /<deploy-progress-modal\s+ref="progressModal"/);
    assert.match(sfc, /import DeployProgressModal from "\.\/DeployProgressModal\.vue";/);
});

test('éxito: abre el modal, se engancha y no avisa nada', async () => {
    const { vm, avisos, abiertos, consultas } = montar(ok);
    await vm.applyUpdate();
    assert.deepEqual(avisos, []);
    assert.deepEqual(abiertos, [[7, 'V9']]);
    assert.equal(consultas[0], '/releases/deployment/7/status');
    assert.equal(vm.updateAvailable.value, false);
    assert.equal(vm.applying.value, false);
});

test('si el modal truena, no sale el aviso de «no se pudo iniciar»', async (t) => {
    const warn = t.mock.method(console, 'warn', () => {});
    const { vm, avisos } = montar(ok, () => { throw new TypeError('open is not a function'); });
    await vm.applyUpdate();
    assert.deepEqual(avisos, []);
    assert.equal(warn.mock.callCount(), 1);
    assert.equal(vm.activeDeploy.value.id, 7);
    assert.equal(vm.applying.value, false);
});

for (const [status, data, texto] of [
    [422, { success: false, message: 'No hay actualización disponible.' }, 'No hay actualización disponible.'],
    [500, {}, 'No se pudo iniciar la actualización.'],
    [409, { success: false, message: 'Ya hay una actualización en curso.' }, 'Ya hay una actualización en curso.'],
]) {
    test(`${status} sin actualización a la cual engancharse: sí avisa`, async () => {
        const { vm, avisos, abiertos } = montar(http(status, data));
        await vm.applyUpdate();
        assert.deepEqual(avisos, [['Error', texto, 'error']]);
        assert.deepEqual(abiertos, []);
        assert.equal(vm.activeDeploy.value, null);
        assert.equal(vm.updateAvailable.value, true);
        assert.equal(vm.applying.value, false);
    });
}

test('409 con deployment_id: se engancha a la que está en curso, sin avisar error', async () => {
    const { vm, avisos, abiertos, consultas } = montar(http(409, { success: false, deployment_id: 12 }));
    await vm.applyUpdate();
    assert.deepEqual(avisos, []);
    assert.deepEqual(abiertos, [[12, null]]);
    assert.equal(consultas[0], '/releases/deployment/12/status');
    assert.equal(vm.applying.value, false);
});
