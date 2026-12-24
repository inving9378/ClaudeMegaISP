// #1898 — rutas fijas por puerto en «Dispositivos y conexiones»: lógica pura (sin Vue) para poder probarla en Node.
import { puertoDeElemento } from "./trazoSite.js";

// Cada puerto es independiente: se guarda el id del elemento del puerto, no el de la conexión.
export const TOPE_RUTAS_FIJAS = 12;
export const AVISO_TOPE = `Puedes tener hasta ${TOPE_RUTAS_FIJAS} rutas encendidas; apaga una para encender otra`;

export const claveAlmacen = (usuarioId, siteId) => `mapared-rutas-fijas:${usuarioId ?? "anon"}:${siteId ?? "sin-site"}`;

export const cargarFijas = (almacen, clave) => {
    try {
        const v = JSON.parse(almacen?.getItem(clave) ?? "[]");
        return Array.isArray(v) ? [...new Set(v.filter((x) => typeof x === "string" && x))].slice(0, TOPE_RUTAS_FIJAS) : [];
    } catch (e) {
        return [];
    }
};

export const guardarFijas = (almacen, clave, lista) => {
    try {
        almacen?.setItem(clave, JSON.stringify(lista));
        return true;
    } catch (e) {
        return false;
    }
};

/**
 * #2047 — qué ruta representa un id de la lista. Tipos: «hilo-<id>» (o el elemento de un hilo en el lienzo,
 * «polyline-port-<hilo>-<entrada>»), «hilos-<id>.<id>» (un buffer), «zona-<puerto PON>», «caja-<id>» y, para todo lo
 * demás (las rutas guardadas de antes), el puerto = número final del id del elemento.
 */
export const refDeRuta = (elementId) => {
    const s = String(elementId ?? "");
    let m = /^(caja|hilo|zona)-(\d+)$/.exec(s);
    if (m) return { tipo: m[1], ref: m[2] };
    m = /^hilos-(\d+(?:\.\d+)*)$/.exec(s);
    if (m) return { tipo: "hilos", ref: m[1].split(".").join(",") };
    m = /^polyline-port-(\d+)-\d+$/.exec(s);
    if (m) return { tipo: "hilo", ref: m[1] };
    m = /(\d+)$/.exec(s);
    return m ? { tipo: "puerto", ref: m[1] } : null;
};
export const urlDeRuta = (elementId) => {
    const r = refDeRuta(elementId);
    return r ? `/mapa-red/api/rutas-encendidas/${r.tipo}/${r.ref}` : null;
};
/** Id de lista de un buffer: sus hilos (`mapared_fibers.id`). Un solo hilo = «hilo-<id>». */
export const idDeHilos = (ids) => {
    const l = [...new Set((ids ?? []).map(Number).filter((n) => n > 0))].sort((a, b) => a - b);
    return l.length === 0 ? null : l.length === 1 ? `hilo-${l[0]}` : `hilos-${l.join(".")}`;
};
export const MOTIVO_SIN_FIBRA = "Este puerto no lleva fibra a una OLT: no hay ruta que encender.";
/** Aviso ANTES de encender: null si la respuesta trae algo que dibujar. */
export const motivoSinRuta = (elementId, datos) => {
    if ((datos?.tramos ?? []).length || (datos?.cajas ?? []).length) return null;
    if (datos?.sin_olt && refDeRuta(elementId)?.tipo === "puerto") return MOTIVO_SIN_FIBRA;
    return datos?.motivo || "No se encontró un camino dibujado para esta ruta: no hay nada que encender.";
};

/** Enciende/apaga un puerto. No muta: devuelve { lista, aviso, cambio }. */
export const alternarFija = (lista, puertoId) => {
    if (!puertoId) return { lista, aviso: null, cambio: false };
    if (lista.includes(puertoId)) return { lista: lista.filter((x) => x !== puertoId), aviso: null, cambio: true };
    if (lista.length >= TOPE_RUTAS_FIJAS) return { lista, aviso: AVISO_TOPE, cambio: false };
    return { lista: [...lista, puertoId], aviso: null, cambio: true };
};

// #2053 — el puntito de cada puerto es el control de la ruta y su estado sale de TODAS las rutas guardadas.
// SUPUESTO POR RATIFICAR: los puertos intermedios (ODF, organizador, tarjeta PON) también se encienden;
// con `false` solo los extremos (y el puerto donde se encendió).
export const INTERMEDIOS_ENCENDIDOS = true;
export const TITULO_PUNTO = "Doble clic para encender/apagar";
export const etiquetaPunto = (encendido) => `${encendido ? "Apagar" : "Encender"} ruta de este puerto`;

/**
 * Rutas guardadas a las que pertenece un puerto. `puertosPorRuta[id]` = los `puertos` [{id, extremo}] que devolvió
 * el servidor para esa ruta; la ruta guardada con el propio puerto cuenta aunque aún no haya respuesta.
 */
export const rutasDelPuerto = (lista, puertosPorRuta, puertoId, intermedios = INTERMEDIOS_ENCENDIDOS) => {
    const n = Number(puertoId);
    return (lista ?? []).filter((id) => {
        const r = refDeRuta(id);
        if (r?.tipo === "puerto" && Number(r.ref) === n) return true;
        return (puertosPorRuta?.[id] ?? []).some((p) => p.id === n && (intermedios || p.extremo));
    });
};

/** Puertos (id numérico) cuyo puntito va encendido. Una pasada por las rutas, sin consultas por puerto. */
export const puertosEncendidos = (lista, puertosPorRuta, intermedios = INTERMEDIOS_ENCENDIDOS) => {
    const s = new Set();
    for (const id of lista ?? []) {
        const r = refDeRuta(id);
        if (r?.tipo === "puerto") s.add(Number(r.ref));
        for (const p of puertosPorRuta?.[id] ?? []) if (intermedios || p.extremo) s.add(p.id);
    }
    return s;
};

/**
 * Eventos del puntito (`v-on`). El clic simple no hace nada y no sube (no selecciona ni arrastra); doble clic,
 * Enter o Espacio encienden/apagan.
 */
export const eventosDelPunto = (alternar) => {
    const parar = (ev) => ev.stopPropagation();
    const activar = (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
        if (!ev.repeat) alternar();
    };
    return {
        click: parar,
        pointerdown: parar,
        mousedown: parar,
        dblclick: activar,
        keydown: (ev) => { if (ev.key === "Enter" || ev.key === " ") activar(ev); },
        keyup: (ev) => { if (ev.key === " ") ev.preventDefault(); },
    };
};

export const textoContador = (n) => `${n} ${n === 1 ? "ruta encendida" : "rutas encendidas"}`;

// #2065 — botón de la barra: apaga las encendidas o vuelve a encender las últimas que se apagaron.
/** Otro prefijo a propósito: las listas «mapared-rutas-fijas:…» son las ENCENDIDAS y encienden puntitos. */
export const claveUltimas = (clave) => (clave ? clave.replace("mapared-rutas-fijas:", "mapared-rutas-ultimas:") : null);
/** Las recién apagadas van primero; nunca más del tope. */
export const recordarApagadas = (ultimas, apagadas) => [...new Set([...(apagadas ?? []), ...(ultimas ?? [])])].slice(0, TOPE_RUTAS_FIJAS);
export const tituloBotonRutas = (encendidas, hayUltimas) => {
    if (encendidas) return `Apagar todas las rutas, incluidas las de otros sites y del mapa (${textoContador(encendidas)})`;
    return hayUltimas ? "Volver a encender las últimas rutas" : "No hay rutas encendidas";
};

/** Conexiones a pintar fijas: las que tengan al menos un extremo encendido. El hover no interviene. */
export const conexionesFijas = (conexiones, lista) => {
    const s = new Set(lista);
    return (conexiones ?? []).filter((c) => c && c.visible && c.pathPasillo && tocaRuta(c, s));
};
const tocaRuta = (c, s) => s.has(c.from_element) || s.has(c.to_element);

/**
 * #3145 — conexiones OCULTAS que pertenecen al trazo encendido: claves (`_k`, o `id`). Misma regla que las visibles
 * (ruta directa, o los dos extremos encendidos). Sin rutas encendidas no hay ninguna.
 */
export const conexionesOcultasDeRuta = (conexiones, listaRutasFijas, puertoEncendido) => {
    const s = new Set(listaRutasFijas);
    const claves = new Set();
    if (!s.size) return claves;
    const encendido = (el) => {
        const id = puertoDeElemento(el);
        return !!id && puertoEncendido(id);
    };
    for (const c of conexiones ?? []) {
        if (!c || c.visible !== false) continue;
        if (tocaRuta(c, s) || (encendido(c.from_element) && encendido(c.to_element))) claves.add(c._k ?? c.id);
    }
    return claves;
};

/** #2412 — puertos (id numérico) que toca una ruta encendida: el propio de la ruta y los que devolvió el servidor. */
export const puertosDeRuta = (r) => {
    const ref_ = refDeRuta(r?.id);
    const propio = ref_?.tipo === "puerto" ? [Number(ref_.ref)] : [];
    return [...propio, ...(r?.datos?.puertos ?? []).map((p) => Number(p.id))];
};
