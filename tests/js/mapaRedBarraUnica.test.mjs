// node --test tests/js/mapaRedBarraUnica.test.mjs
// #2510: barra única — qué queda solo con icono según el ancho y el desplegable de rutas encendidas.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';

registerHooks({
    resolve(spec, context, nextResolve) {
        const deMapared = context.parentURL?.includes('/mapared/helper/');
        return nextResolve(deMapared && spec.startsWith('.') && !spec.endsWith('.js') ? `${spec}.js` : spec, context);
    },
    load(url, context, nextLoad) {
        return nextLoad(url, url.includes('/mapared/helper/') ? { ...context, format: 'module' } : context);
    },
});

const { siguienteNivel, NIVEL_MAX, HISTERESIS, ICONOS_MENU, tituloRutasEncendidas, globitoRutas, ladoListaRutas, anchoListaRutas } =
    await import('../../resources/js/components/module/mapared/helper/barraUnica.js');
const { MENUS } = await import('../../resources/js/components/module/mapared/helper/guiaHerramientas.js');

// #2642: el compactado se decide con el ancho real de la franja (no el de la ventana) y por niveles.
test('cabe: se queda con texto', () => {
    assert.equal(siguienteNivel({ nivel: 0, disponible: 1500, necesario: 1200 }), 0);
});

test('no cabe: sube un nivel a la vez (texto primero, buscador al final)', () => {
    let nivel = 0;
    const anchos = {};
    const natural = [1400, 1000, 960, 720]; // ancho natural de la barra en cada nivel
    const disponible = 740; // 1366 con el árbol abierto, por ejemplo
    for (let i = 0; i < 10; i++) {
        const sig = siguienteNivel({ nivel, disponible, necesario: natural[nivel], anchos });
        if (sig === nivel) break;
        if (sig > nivel) anchos[nivel] = natural[nivel];
        nivel = sig;
    }
    assert.equal(nivel, NIVEL_MAX);
});

test('nunca pasa del último nivel', () => {
    assert.equal(siguienteNivel({ nivel: NIVEL_MAX, disponible: 300, necesario: 900 }), NIVEL_MAX);
});

test('al cerrar el árbol vuelve el texto, con margen para no parpadear', () => {
    const anchos = { 0: 1400 };
    assert.equal(siguienteNivel({ nivel: 1, disponible: 1400 + HISTERESIS - 1, necesario: 1000, anchos }), 1, 'dentro del margen se queda');
    assert.equal(siguienteNivel({ nivel: 1, disponible: 1400 + HISTERESIS, necesario: 1000, anchos }), 0);
});

test('sin medida (mapa oculto) no cambia el nivel', () => {
    assert.equal(siguienteNivel({ nivel: 2, disponible: 0, necesario: 900 }), 2);
    assert.equal(siguienteNivel({ nivel: 2, disponible: 900, necesario: 0 }), 2);
});

test('cada menú de la barra tiene su icono para el modo angosto', () => {
    for (const g of MENUS) assert.ok(ICONOS_MENU[g], `falta icono de ${g}`);
});

test('rutas encendidas: título, globito y nada con 0', () => {
    assert.equal(tituloRutasEncendidas(3), 'Rutas encendidas · 3 de 12');
    assert.equal(globitoRutas(0), null);
    assert.equal(globitoRutas(1), '1');
    assert.equal(globitoRutas(12), '12');
});

test('#2587: la lista de rutas encendidas se abre hacia donde cabe dentro del mapa', () => {
    const mapa = { left: 300, right: 1366 };
    // Botón a ~240 px del borde izquierdo del mapa: hacia la izquierda no cabe, se abre a la derecha.
    assert.equal(ladoListaRutas({ left: 540, right: 574 }, mapa, 340), 'der');
    // Botón pegado al borde derecho: a la derecha no cabe, a la izquierda sí.
    assert.equal(ladoListaRutas({ left: 1300, right: 1334 }, mapa, 340), 'izq');
    // Mapa angosto: no cabe en ninguno, gana el lado con más espacio.
    assert.equal(ladoListaRutas({ left: 400, right: 434 }, { left: 300, right: 600 }, 340), 'der');
    assert.equal(ladoListaRutas({ left: 500, right: 534 }, { left: 300, right: 600 }, 340), 'izq');
});

// #2698: la lista no se sale del mapa (se recortaba o quedaba bajo el árbol): el ancho se topa al espacio del lado elegido.
test('ancho de la lista de rutas: completo si cabe, topado si no', () => {
    const mapa = { left: 300, right: 1366 };
    assert.equal(anchoListaRutas({ left: 540, right: 574 }, mapa, 340), 340);
    // Mapa angosto (árbol abierto): a la derecha hay 200 px → 190 con el margen.
    assert.equal(anchoListaRutas({ left: 400, right: 434 }, { left: 300, right: 600 }, 340), 190);
    // A la izquierda hay 234 px → 224.
    assert.equal(anchoListaRutas({ left: 500, right: 534 }, { left: 300, right: 600 }, 340), 224);
    // Nunca menos del mínimo legible.
    assert.equal(anchoListaRutas({ left: 400, right: 434 }, { left: 300, right: 500 }, 340), 180);
});
