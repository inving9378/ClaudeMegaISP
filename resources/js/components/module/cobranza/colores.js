// Color de cada campaña (4-dic, pedido de Irving). La campaña guarda su lugar (1–8) en la paleta
// (cobranza_campanas.color); el tono es uno en claro y otro en oscuro.
//
// Paleta validada (dataviz: daltonismo y visión normal, en este orden) contra el fondo blanco y el
// #2a3042 del modo oscuro. En claro, el naranja, el verde agua, el amarillo y el rosa quedan bajo
// 3:1 contra el fondo: por eso un color nunca va solo, siempre con el nombre de la campaña.
export const PALETA = {
    claro:  ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'],
    oscuro: ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#9887ef', '#eb6263'],
};

export const NOMBRES = ['Azul', 'Naranja', 'Verde agua', 'Amarillo', 'Rosa', 'Verde', 'Morado', 'Rojo'];

// «Otras» (más de 8 campañas en una gráfica): gris neutro.
export const OTRAS = { claro: '#878d99', oscuro: '#8a92a6' };

export function colorCampana(lugar, oscuro = false) {
    const tonos = PALETA[oscuro ? 'oscuro' : 'claro'];
    const i = parseInt(lugar, 10);
    return i >= 1 && i <= tonos.length ? tonos[i - 1] : tonos[0];
}

// Variables CSS --cd-c1 … --cd-c8 para el tono de cada lugar (en un contenedor).
export function variablesPaleta(oscuro = false) {
    const v = {};
    PALETA[oscuro ? 'oscuro' : 'claro'].forEach((hex, i) => { v[`--cd-c${i + 1}`] = hex; });
    return v;
}
