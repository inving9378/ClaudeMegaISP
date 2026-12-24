// #3091 — casilla maestra «Toda la red» del panel Capas: enciende o apaga las capas principales de una vez.
// Lógica pura (sin Vue ni Leaflet) para poder probarla en Node.
import { apagarRama, encenderRama } from "./permitidoMapa.js";

export const CAPAS_PRINCIPALES = [
    { capa: "olt", dialog: "site", nombre: "Sites" },
    { capa: "troncales", dialog: "route", nombre: "Rutas y troncales" },
    { capa: "mufas", dialog: "junction_box", nombre: "Cajas de empalme" },
    { capa: "naps", dialog: "service_box", nombre: "Cajas de servicio" },
];

/**
 * De los nodos del árbol, los elementos (con posición) de cada capa principal.
 * El tope es por capa: `claves` es lo que se enciende, `todas` lo que existe.
 */
export const elementosPorCapa = (nodos = [], tope = Infinity) => {
    const porDialog = new Map(CAPAS_PRINCIPALES.map((c) => [c.dialog, new Set()]));
    for (const n of nodos) {
        if (n?.coords || n?.has_coords) porDialog.get(n.dialog)?.add(n.key);
    }
    return CAPAS_PRINCIPALES.map((c) => {
        const todas = [...porDialog.get(c.dialog)];
        return { ...c, todas, claves: todas.slice(0, tope) };
    });
};

/** 'on' = todas las capas principales completas · 'off' = ninguna · 'mixto' = mezcla. Las capas sin elementos no cuentan. */
export const estadoTodaLaRed = ({ porCapa = [], marcados = new Set(), encendidas = {} }) => {
    const estados = porCapa
        .filter((c) => c.claves.length)
        .map((c) => {
            if (encendidas[c.capa] && c.claves.every((k) => marcados.has(k))) return "on";
            return !encendidas[c.capa] || !c.todas.some((k) => marcados.has(k)) ? "off" : "mixto";
        });
    if (!estados.length || estados.every((e) => e === "off")) return "off";
    return estados.every((e) => e === "on") ? "on" : "mixto";
};

/** Marca todo lo de las capas principales; lo que ya había marcado una ruta pasa a ser de la persona. */
export const encenderTodaLaRed = ({ porCapa = [], marcados = [], porRuta = [] }) =>
    encenderRama({ marcados, porRuta, hojas: porCapa.flatMap((c) => c.claves) });

/** Desmarca lo de las capas principales, menos lo que tiene encendido una ruta. */
export const apagarTodaLaRed = ({ porCapa = [], marcados = [], porRuta = [] }) => {
    const deRuta = new Set(porRuta);
    return apagarRama({ marcados, agregadas: porCapa.flatMap((c) => c.todas).filter((k) => !deRuta.has(k)) });
};

const miles = (n) => n.toLocaleString("es-MX");

/** Estado visible (lo de una capa apagada no cuenta como pintado). `dibujadas` = claves que ya tienen capa en el mapa; `pendientes` = las que esperan a que se mueva. */
export const textoTodaLaRed = ({ porCapa = [], marcados = new Set(), dibujadas = new Set(), pendientes = new Set(), encendidas = null }) => {
    let pintados = 0, total = 0, fuera = 0;
    for (const c of porCapa) {
        total += c.todas.length;
        if (encendidas && !encendidas[c.capa]) continue;
        for (const k of c.todas) {
            if (!marcados.has(k)) continue;
            if (dibujadas.has(k)) pintados++;
            else if (pendientes.has(k)) fuera++;
        }
    }
    if (!pintados && !fuera) return "";
    const topadas = porCapa.filter((c) => c.todas.length > c.claves.length).map((c) => c.nombre);
    return [
        `Pintados ${miles(pintados)} de ${miles(total)}`,
        fuera ? `${miles(fuera)} fuera de vista (se pintan al mover el mapa)` : null,
        topadas.length ? `tope alcanzado en ${topadas.join(", ")}` : null,
    ].filter(Boolean).join(" · ");
};
