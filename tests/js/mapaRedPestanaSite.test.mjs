// node --test tests/js/mapaRedPestanaSite.test.mjs
// #2301: «Configurar site» abre en la última pestaña que dejó abierta ese usuario.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = readFileSync(new URL('../../resources/js/components/module/mapared/helper/pestanaSite.js', import.meta.url), 'utf8');
const { recuerdoDePestana } = await import(`data:text/javascript,${encodeURIComponent(fuente)}`);

const montar = ({ guardada, cargar } = {}) => {
    const v = { tab: { value: 'marker-information' }, site: 1, guardadas: [], restauradas: [], lecturas: 0 };
    let valor = guardada;
    v.recuerdo = recuerdoDePestana({
        preferencias: {
            cargar: async () => { v.lecturas++; return cargar ? cargar() : { pestana: valor }; },
            guardar: async (_, p) => { valor = p; v.guardadas.push(p); },
        },
        tab: v.tab,
        siteAbierto: () => v.site,
        alRestaurar: () => v.restauradas.push(v.tab.value),
    });
    // Lo que hace el watch de la ventana tras cada cambio, venga de donde venga.
    v.abrir = async (enlace) => {
        const antes = v.tab.value;
        const fin = v.recuerdo.abrir(enlace);
        if (v.tab.value !== antes) v.recuerdo.cambio(v.tab.value);
        const intermedia = v.tab.value;
        await fin;
        if (v.tab.value !== intermedia) v.recuerdo.cambio(v.tab.value);
    };
    v.elegir = (p) => { v.tab.value = p; v.recuerdo.cambio(p); };
    return v;
};
const diferida = () => { let soltar; const promesa = new Promise((r) => (soltar = r)); return { promesa, soltar }; };

test('un usuario sin preferencia abre en Información y no guarda nada', async () => {
    const v = montar();
    await v.abrir();
    assert.equal(v.tab.value, 'marker-information');
    assert.deepEqual([v.guardadas, v.restauradas], [[], []]);
});

for (const pestana of ['marker-config', 'material', 'evidencias']) {
    test(`abre en la guardada (${pestana}) como si se eligiera a mano, sin volver a guardarla`, async () => {
        const v = montar({ guardada: pestana });
        await v.abrir();
        assert.equal(v.tab.value, pestana);
        assert.deepEqual([v.guardadas, v.restauradas], [[], [pestana]]);
    });
}

test('guarda lo que elige el usuario y reabrir lo recupera; el reinicio al abrir no lo pisa', async () => {
    const v = montar();
    await v.abrir();
    v.elegir('marker-config');
    v.elegir('material');
    await v.abrir();
    assert.equal(v.tab.value, 'material');
    assert.deepEqual(v.guardadas, ['marker-config', 'material']);
});

test('volver a Información también se recuerda', async () => {
    const v = montar({ guardada: 'material' });
    await v.abrir();
    v.elegir('marker-information');
    await v.abrir();
    assert.equal(v.tab.value, 'marker-information');
    assert.deepEqual(v.guardadas, ['marker-information']);
});

test('el enlace directo manda, no lee ni sobrescribe la preferencia', async () => {
    const v = montar({ guardada: 'material' });
    await v.abrir('marker-config');
    assert.equal(v.tab.value, 'marker-config');
    assert.deepEqual([v.lecturas, v.guardadas], [0, []]);
});

test('un valor desconocido o un error de red dejan Información', async () => {
    for (const opciones of [{ guardada: 'ya-no-existe' }, { cargar: () => Promise.reject(new Error('red')) }]) {
        const v = montar(opciones);
        await v.abrir();
        assert.equal(v.tab.value, 'marker-information');
        assert.deepEqual([v.guardadas, v.restauradas], [[], []]);
    }
});

test('si el usuario cambia de pestaña antes de que llegue la lectura, gana su elección', async () => {
    const d = diferida();
    const v = montar({ cargar: () => d.promesa });
    const fin = v.abrir();
    v.elegir('material');
    v.elegir('marker-information');
    d.soltar({ pestana: 'marker-config' });
    await fin;
    assert.equal(v.tab.value, 'marker-information');
    assert.deepEqual(v.restauradas, []);
});

test('si el diálogo se cerró o cambió de site, la lectura se descarta', async () => {
    for (const site of [null, 2]) {
        const d = diferida();
        const v = montar({ cargar: () => d.promesa });
        const fin = v.abrir();
        v.site = site;
        d.soltar({ pestana: 'marker-config' });
        await fin;
        assert.equal(v.tab.value, 'marker-information');
        assert.deepEqual(v.restauradas, []);
    }
});
