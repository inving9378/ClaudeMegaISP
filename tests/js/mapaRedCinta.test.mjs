// node --test tests/js/mapaRedCinta.test.mjs
// #3088: cinta de herramientas — acomodo de fábrica, preferencia guardada y que ningún botón se pierda.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const cargar = (ruta) =>
    import('data:text/javascript,' + encodeURIComponent(readFileSync(new URL(ruta, import.meta.url), 'utf8').replace(/^import .*$/gm, '')));
const base = '../../resources/js/components/module/mapared/helper/';
const C = await cargar(base + 'cintaMapa.js');
const { HERRAMIENTAS } = await cargar(base + 'guiaHerramientas.js');

const almacen = (inicial = {}) => {
    const d = { ...inicial };
    return { getItem: (k) => d[k] ?? null, setItem: (k, v) => { d[k] = v; } };
};

test('ningún botón del catálogo se queda fuera de la cinta', () => {
    const enCinta = new Set(C.GRUPOS_CINTA.flatMap((g) => g.items));
    // zoom sigue en su control; capas, rutas y zonas van como piezas fijas o especiales
    const aparte = new Set(['acercar', 'alejar', 'ajustar', 'capas', 'rutas', 'zonas']);
    assert.deepEqual(HERRAMIENTAS.filter((h) => !enCinta.has(h.id) && !aparte.has(h.id)).map((h) => h.id), []);
});

test('fábrica: Vista, Dibujar y Capas arriba; Mostrador izquierda; Zona de trabajo derecha', () => {
    const g = C.acomodoFabrica().grupos;
    assert.deepEqual([g.vista.borde, g.dibujar.borde, g.capas.borde, g.mostrador.borde, g.zona.borde], ['arriba', 'arriba', 'arriba', 'izquierda', 'derecha']);
});

test('preferencia ausente o dañada: acomodo de fábrica', () => {
    assert.deepEqual(C.leerCinta(1, almacen()), C.acomodoFabrica());
    assert.deepEqual(C.leerCinta(1, almacen({ 'mapared.cinta.1': '{mal' })), C.acomodoFabrica());
    const raro = C.normalizar({ modo: 'x', pestana: 'x', grupos: { vista: { borde: 'centro', filas: 'si' }, nada: {} } });
    assert.deepEqual(raro, C.acomodoFabrica());
});

test('se guarda y se recupera por usuario en cada borde', () => {
    const a = almacen();
    for (const borde of ['arriba', 'izquierda', 'derecha', 'abajo']) {
        const e = C.acomodoFabrica();
        e.modo = 'iconos';
        e.pestana = 'filtros';
        e.grupos.vista = { borde, filas: true };
        C.guardarCinta(7, e, a);
        assert.deepEqual(C.leerCinta(7, a), e);
    }
    assert.deepEqual(C.leerCinta(8, a), C.acomodoFabrica());
});

test('almacenamiento roto no rompe nada', () => {
    const roto = { getItem() { throw new Error('x'); }, setItem() { throw new Error('x'); } };
    assert.deepEqual(C.leerCinta(1, roto), C.acomodoFabrica());
    assert.doesNotThrow(() => C.guardarCinta(1, C.acomodoFabrica(), roto));
});

test('celular: todo arriba y solo iconos, sin tocar lo guardado', () => {
    const e = C.acomodoFabrica();
    const f = C.efectivo(e, C.esAngosto(390));
    assert.equal(f.modo, 'iconos');
    assert.ok(Object.values(f.grupos).every((g) => g.borde === 'arriba' && !g.filas));
    assert.equal(e.grupos.mostrador.borde, 'izquierda');
    assert.equal(C.efectivo(e, C.esAngosto(1200)), e);
});
