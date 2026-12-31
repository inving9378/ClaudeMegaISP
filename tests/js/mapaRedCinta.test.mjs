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

test('fábrica: Vista, Dibujar y Capas arriba; Mostrador izquierda; Zona de trabajo arriba (dentro de la pestaña Proyecto)', () => {
    const g = C.acomodoFabrica().grupos;
    assert.deepEqual([g.vista.borde, g.dibujar.borde, g.capas.borde, g.mostrador.borde, g.zona.borde], ['arriba', 'arriba', 'arriba', 'izquierda', 'arriba']);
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

test('#3021: fijar la sección deja Dibujar, Trazar red y Agregar elemento a la vista en cualquier pestaña', () => {
    const e = C.fijar({ ...C.acomodoFabrica(), pestana: 'dibujar' });
    assert.equal(e.pestana, 'inicio');
    for (const pestana of ['inicio', 'filtros', 'capas', 'proyecto']) {
        const vista = { ...e, pestana };
        const fijos = C.GRUPOS_CINTA.filter((g) => C.zonaDeGrupo(g, vista) === 'fijada');
        assert.deepEqual(fijos.map((g) => g.id), ['dibujar', 'trazar', 'alta']);
        assert.ok(fijos.every((g) => C.grupoVisible(g, vista)));
    }
});

test('#3021: regresar abre su pestaña, cerrar la recoge, y los grupos vuelven a su borde', () => {
    const base = C.acomodoFabrica();
    base.grupos.trazar.borde = 'abajo';
    const fija = C.fijar(base);
    assert.equal(C.regresar(fija).pestana, 'dibujar');
    assert.equal(C.cerrarFijada(fija).pestana, 'inicio');
    const trazar = C.GRUPOS_CINTA.find((g) => g.id === 'trazar');
    assert.equal(C.zonaDeGrupo(trazar, fija), 'fijada');
    assert.equal(C.zonaDeGrupo(trazar, C.cerrarFijada(fija)), 'abajo');
});

test('#3021: se recuerda por usuario y en celular no se aplica', () => {
    const a = almacen();
    C.guardarCinta(7, C.fijar(C.acomodoFabrica()), a);
    assert.equal(C.leerCinta(7, a).fijada, true);
    assert.equal(C.leerCinta(8, a).fijada, false);
    assert.equal(C.efectivo(C.leerCinta(7, a), true).fijada, false);
});

test('#3488: varias secciones fijas a la vez, cada una en su zona, sin encimarse', () => {
    const e = C.fijar(C.fijar(C.acomodoFabrica(), 'dibujar'), 'filtros');
    assert.deepEqual(e.fijadas, ['dibujar', 'filtros']);
    const zona = (id) => C.zonaDeGrupo(C.GRUPOS_CINTA.find((g) => g.id === id), e);
    assert.equal(zona('trazar'), 'fijada');
    assert.equal(zona('analizar'), 'fijada-filtros');
    assert.equal(zona('capas'), 'arriba');
    const sin = C.cerrarFijada(e, 'filtros');
    assert.deepEqual(sin.fijadas, ['dibujar']);
    assert.equal(sin.fijada, true);
    assert.equal(C.regresar(sin, 'dibujar').pestana, 'dibujar');
    assert.deepEqual(C.regresar(sin, 'dibujar').fijadas, []);
});

test('#3488: la preferencia antigua fijada:true migra a fijadas:[dibujar]; basura se ignora', () => {
    const a = almacen();
    a.setItem('mapared.cinta.5', JSON.stringify({ fijada: true }));
    assert.deepEqual(C.leerCinta(5, a).fijadas, ['dibujar']);
    assert.deepEqual(C.normalizar({ fijadas: ['filtros', 'x', 'filtros'] }).fijadas, ['filtros']);
    assert.deepEqual(C.efectivo(C.fijar(C.acomodoFabrica(), 'filtros'), true).fijadas, []);
});

test('#4146: esCompacta según el ancho de la barra (umbral 800)', () => {
    assert.equal(C.esCompacta(799), true);
    assert.equal(C.esCompacta(800), false);
    assert.equal(C.esCompacta(0), false);
    assert.equal(C.esCompacta(500, 400), false);
});

test('#4147: barra de 700 px = compacta (una fila, iconos, sin etiquetas de grupo); de 1100 px conserva etiquetas', () => {
    const fuente = readFileSync(new URL('../../resources/js/components/module/mapared/components/BarraHerramientasMapa.vue', import.meta.url), 'utf8');
    // Con 700 px de contenedor la barra entra en modo compacto; con 1100 no.
    assert.equal(C.esCompacta(700), true);
    assert.equal(C.esCompacta(1100), false);
    // La pestaña Inicio no cambia de pestañas por el ancho: sigue siendo la misma fila.
    assert.equal(C.efectivo(C.acomodoFabrica(), false).pestana, C.acomodoFabrica().pestana);
    // La plantilla liga «compacta» a solo iconos y a la clase que oculta las etiquetas de grupo.
    assert.match(fuente, /'mc--iconos': vista\.modo === 'iconos' \|\| compacta/);
    assert.match(fuente, /'mc--compacta': compacta/);
    assert.match(fuente, /\.mc--compacta \.mc-nombre\s*\{\s*display: none;/);
    // Los botones compactos son de ancho fijo (solo icono): una sola fila.
    assert.match(fuente, /\.mc--iconos \.mc-zona \.mrb-btn[^{]*\{ width: 34px;/);
    // El ancho que se mide es el de la propia barra (no el de la ventana).
    assert.match(fuente, /compacta\.value = esCompacta\(mcArriba\.value\.offsetWidth\)/);
});

// #4266: la cabecera de la cinta no se parte en dos renglones.
test('compactoCabecera: lupa si no cabe, normal si cabe, Rutas solo icono si la lupa no basta', () => {
    assert.deepEqual(C.compactoCabecera(900, 700, 100), { buscador: 'normal', rutasSoloIcono: false });
    assert.deepEqual(C.compactoCabecera(650, 700, 100), { buscador: 'lupa', rutasSoloIcono: false });
    assert.deepEqual(C.compactoCabecera(500, 700, 100), { buscador: 'lupa', rutasSoloIcono: true });
});
test('BarraHerramientasMapa: .mc-cab sin wrap y el buscador recibe cabeceraApretada', () => {
    const vue = readFileSync(new URL(base + '../components/BarraHerramientasMapa.vue', import.meta.url), 'utf8');
    assert.doesNotMatch(vue, /\.mc-cab \{[^}]*flex-wrap: wrap/);
    assert.match(vue, /:compacto="angosto \|\| cabeceraApretada"/);
});
