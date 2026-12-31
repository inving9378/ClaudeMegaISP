// node --test tests/js/planesDuplicar.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { prepararDuplicado, accionPlan, idPlan } from '../../resources/js/helpers/duplicarPlan.js';

const lee = (r) => readFileSync(new URL(`../../${r}`, import.meta.url), 'utf8');

test('el título lleva sufijo «copia» y el resto del plan se conserva', () => {
    const d = prepararDuplicado({ id: 7, title: 'Plan Demo 10', price: 299 });
    assert.equal(d.title, 'Plan Demo 10 (copia)');
    assert.equal(d.price, 299);
    assert.equal(d.id, null);
});

test('duplicar una copia no apila sufijos', () => {
    assert.equal(prepararDuplicado({ title: 'X (copia)' }).title, 'X (copia)');
});

test('un duplicado se guarda como alta y sin id', () => {
    assert.equal(accionPlan('update/7', true), 'add');
    assert.equal(accionPlan('update/7', false), 'update/7');
    assert.equal(idPlan('7', true), null);
    assert.equal(idPlan('7', false), '7');
});

for (const c of ['Internet', 'Voz', 'Custom', 'Bundle']) {
    test(`${c}Crud usa el prellenado`, () => {
        const v = lee(`resources/js/components/module/planes/${c}Crud.vue`);
        assert.match(v, /prepararDuplicado/);
        assert.match(v, /duplicar: Boolean/);
    });
}

for (const m of ['internet', 'voz', 'custom', 'paquetes']) {
    test(`la vista de edición de ${m} pasa duplicar`, () => {
        assert.match(lee(`resources/views/meganet/module/${m}/edit.blade.php`), /duplicar/);
    });
}

test('el botón Duplicar exige permiso de alta y de edición', () => {
    const v = lee('resources/views/meganet/shared/table/actions.blade.php');
    assert.match(v, /duplicar=1/);
    assert.match(v, /_add_/);
});
