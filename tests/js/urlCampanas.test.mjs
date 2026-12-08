// node --test tests/js/urlCampanas.test.mjs
// Lo que Campañas y su Dashboard recuerdan en la URL (resources/js/components/module/cobranza/urlLista.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    PARAMETROS_CAMPANAS, PARAMETROS_DASHBOARD, filtrosCampanasDeUrl, urlDeFiltrosCampanas, urlDashboard,
} from '../../resources/js/components/module/cobranza/urlLista.js';

const CATALOGOS = { estados: ['activa', 'pausada', 'borrador'], tipos: ['cobranza', 'aviso'], ordenes: ['nombre', 'estado', 'creada'] };

test('sin nada guardado: los valores por omisión', () => {
    assert.deepEqual(filtrosCampanasDeUrl({ url: {}, privado: {} }, CATALOGOS), {
        buscar: '', estado: '', tipo: '', orden: 'creada', dir: 'desc', por_pagina: 25, pagina: 1,
    });
    assert.equal(filtrosCampanasDeUrl(undefined, CATALOGOS).pagina, 1);
});

test('lee los filtros válidos y descarta lo que no existe', () => {
    const f = filtrosCampanasDeUrl({ url: { estado: 'pausada', tipo: 'aviso', orden: 'nombre', dir: 'asc', por_pagina: '50', pagina: '3' } }, CATALOGOS);
    assert.deepEqual(f, { buscar: '', estado: 'pausada', tipo: 'aviso', orden: 'nombre', dir: 'asc', por_pagina: 50, pagina: 3 });

    const raro = filtrosCampanasDeUrl({ url: { estado: 'borrada', tipo: '<x>', orden: 'saldo', dir: 'x', por_pagina: '7', pagina: '-4' } }, CATALOGOS);
    assert.deepEqual(raro, { buscar: '', estado: '', tipo: '', orden: 'creada', dir: 'desc', por_pagina: 25, pagina: 1 });
    assert.equal(filtrosCampanasDeUrl({ url: { pagina: 'abc' } }, CATALOGOS).pagina, 1);
});

test('la búsqueda viene de history.state, no de la URL', () => {
    assert.equal(filtrosCampanasDeUrl({ url: {}, privado: { buscar: 'diciembre' } }, CATALOGOS).buscar, 'diciembre');
    // Si las dos traen algo, gana la de history.state.
    assert.equal(filtrosCampanasDeUrl({ url: { buscar: 'vieja' }, privado: { buscar: 'nueva' } }, CATALOGOS).buscar, 'nueva');
    // Una URL vieja con «buscar» todavía se lee…
    assert.equal(filtrosCampanasDeUrl({ url: { buscar: 'vieja' }, privado: {} }, CATALOGOS).buscar, 'vieja');
});

test('al guardar, la búsqueda nunca queda en la URL (y se quita la de las URL viejas)', () => {
    const { url, privado } = urlDeFiltrosCampanas({ buscar: '  cobranza  ', estado: '', tipo: '', orden: 'creada', dir: 'desc', por_pagina: 25 }, 1);
    assert.equal(url.buscar, '');                       // '' = el hook quita el parámetro
    assert.deepEqual(privado, { buscar: 'cobranza' });
    assert.ok(PARAMETROS_CAMPANAS.includes('buscar'));  // por eso el hook lo administra
    assert.ok(!Object.values(url).some(v => String(v).includes('cobranza')));
});

test('en la URL solo lo que no es el valor por omisión', () => {
    const vacio = urlDeFiltrosCampanas({ buscar: '', estado: '', tipo: '', orden: 'creada', dir: 'desc', por_pagina: 25 }, 1);
    assert.ok(Object.values(vacio.url).every(v => v === ''));
    assert.deepEqual(vacio.privado, {});

    const lleno = urlDeFiltrosCampanas({ buscar: '', estado: 'activa', tipo: 'aviso', orden: 'nombre', dir: 'asc', por_pagina: 100 }, 2);
    assert.deepEqual(lleno.url, { buscar: '', estado: 'activa', tipo: 'aviso', orden: 'nombre', dir: 'asc', por_pagina: '100', pagina: '2' });

    // Cambiar solo la dirección también se guarda (el orden va con ella).
    const dir = urlDeFiltrosCampanas({ buscar: '', estado: '', tipo: '', orden: 'creada', dir: 'asc', por_pagina: 25 }, 1);
    assert.equal(dir.url.orden, 'creada');
    assert.equal(dir.url.dir, 'asc');
});

test('ida y vuelta: lo que se guarda se vuelve a leer igual', () => {
    const filtros = { buscar: 'aviso', estado: 'pausada', tipo: 'cobranza', orden: 'estado', dir: 'asc', por_pagina: 10 };
    const { url, privado } = urlDeFiltrosCampanas(filtros, 4);
    const enUrl = Object.fromEntries(Object.entries(url).filter(([, v]) => v !== ''));   // como quedaría en la barra
    assert.deepEqual(filtrosCampanasDeUrl({ url: enUrl, privado }, CATALOGOS), { ...filtros, pagina: 4 });
});

test('Dashboard: el rango de 7 días no va en la URL; los demás sí', () => {
    const base = { desde: '2026-11-28', hasta: '2026-12-04', elegidas: [], filtros: {} };
    const siete = urlDashboard({ ...base, rangoActivo: '7' });
    assert.ok(Object.values(siete).every(v => v === ''));

    const mes = urlDashboard({ ...base, rangoActivo: 'mes' });
    assert.equal(mes.desde, '2026-11-28');
    assert.equal(mes.hasta, '2026-12-04');
});

test('Dashboard: campañas, resultado y casillas', () => {
    const u = urlDashboard({
        rangoActivo: '7', desde: '', hasta: '', elegidas: [3, 12],
        filtros: { resultado: 'contestada', marco_1: true, con_grabacion: true, dia: '2026-12-01', buscar: 'algo' },
    });
    assert.deepEqual(u, { desde: '', hasta: '', campanas: '3,12', resultado: 'contestada', marco_1: '1', grabacion: '1', dia: '2026-12-01' });
    assert.deepEqual(Object.keys(u).sort(), [...PARAMETROS_DASHBOARD].sort());
    assert.ok(!Object.values(u).includes('algo'));   // la búsqueda del Dashboard no va en la URL
});
