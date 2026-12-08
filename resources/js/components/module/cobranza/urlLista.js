// Lo que las pantallas de Campañas/Blaster recuerdan en la URL (4-dic): filtros, orden y página, para
// que sobrevivan a atrás/adelante y a F5. Se escribe con useTableUrlState (hook/useTableUrlState.js):
// antes cada pantalla hacía replaceState con window.location.pathname al cargar y, al llegar por el
// menú (spa-nav monta Vue antes de su pushState), le borraba la query a la página anterior.
//
// El término de búsqueda nunca va en la URL (#9990815): va en history.state («privado» del hook).
// Puras: probadas en tests/js/urlCampanas.test.mjs.

/** Lista de campañas. «buscar» se administra solo para quitarlo de las URL viejas que lo traían. */
export const PARAMETROS_CAMPANAS = ['buscar', 'estado', 'tipo', 'orden', 'dir', 'por_pagina', 'pagina'];

export const POR_PAGINA = [10, 25, 50, 100];

/**
 * Filtros de la lista desde lo que devuelve useTableUrlState().leer(). Lo que no es válido queda en
 * su valor por omisión. La búsqueda sale de history.state; una URL vieja con «buscar» todavía se lee
 * (y al guardar se quita de la URL).
 */
export function filtrosCampanasDeUrl({ url = {}, privado = {} } = {}, { estados = [], tipos = [], ordenes = [] } = {}) {
    const buscar = typeof privado.buscar === 'string' ? privado.buscar : (typeof url.buscar === 'string' ? url.buscar : '');

    return {
        buscar,
        estado: estados.includes(url.estado) ? url.estado : '',
        tipo: tipos.includes(url.tipo) ? url.tipo : '',
        orden: ordenes.includes(url.orden) ? url.orden : 'creada',
        dir: url.dir === 'asc' ? 'asc' : 'desc',
        por_pagina: POR_PAGINA.includes(Number(url.por_pagina)) ? Number(url.por_pagina) : 25,
        pagina: Math.max(1, Math.floor(Number(url.pagina)) || 1),
    };
}

/** Lo que se guarda: en la URL solo lo que no es el valor por omisión; la búsqueda, aparte. */
export function urlDeFiltrosCampanas(filtros, pagina) {
    const ordenPorOmision = filtros.orden === 'creada' && filtros.dir === 'desc';
    const buscar = String(filtros.buscar || '').trim();

    return {
        url: {
            buscar: '',
            estado: filtros.estado || '',
            tipo: filtros.tipo || '',
            orden: ordenPorOmision ? '' : filtros.orden,
            dir: ordenPorOmision ? '' : filtros.dir,
            por_pagina: Number(filtros.por_pagina) !== 25 ? String(filtros.por_pagina) : '',
            pagina: pagina > 1 ? String(pagina) : '',
        },
        privado: buscar ? { buscar } : {},
    };
}

/** Dashboard de campañas. */
export const PARAMETROS_DASHBOARD = ['desde', 'hasta', 'campanas', 'resultado', 'marco_1', 'grabacion', 'dia'];

/**
 * Lo que el Dashboard deja en la URL: el rango (si no es el de por omisión: 7 días; en la página de
 * una campaña, toda la campaña), las campañas y los filtros.
 */
export function urlDashboard({ rangoActivo, desde, hasta, elegidas = [], filtros = {}, rangoPorOmision = '7' }) {
    const otroRango = rangoActivo !== rangoPorOmision;

    return {
        desde: otroRango ? desde : '',
        hasta: otroRango ? hasta : '',
        campanas: elegidas.length ? elegidas.join(',') : '',
        resultado: filtros.resultado || '',
        marco_1: filtros.marco_1 ? '1' : '',
        grabacion: filtros.con_grabacion ? '1' : '',
        dia: filtros.dia || '',
    };
}
