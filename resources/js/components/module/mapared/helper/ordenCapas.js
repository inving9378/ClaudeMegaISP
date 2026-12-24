// #3115 — Orden de las capas del mapa (qué queda encima de qué). Lógica pura, sin Leaflet, para probarla con node --test.
// La lista va de arriba (más encima) a abajo (al fondo). `dialogs` = tipos de elemento del grupo;
// `capas` = casillas del panel «Capas» que el ojo enciende/apaga.
export const GRUPOS_ORDEN = Object.freeze([
    { key: "clientes", nombre: "Clientes", tipo: "puntos", dialogs: ["client"], capas: ["clientes"] },
    { key: "cajas", nombre: "Cajas y postes", tipo: "puntos", dialogs: ["site", "junction_box", "service_box", "pole"], capas: ["olt", "mufas", "naps", "postes"] },
    { key: "drops", nombre: "Drops", tipo: "lineas", dialogs: ["drop"], capas: ["drops"] },
    { key: "rutas", nombre: "Rutas y troncales", tipo: "lineas", dialogs: ["route"], capas: ["troncales", "raquetas"] },
    { key: "ductos", nombre: "Ductos", tipo: "lineas", dialogs: ["ducto_tunel"], capas: ["ductos"] },
    { key: "zonas", nombre: "Zonas (polígonos)", tipo: "zonas", dialogs: [], capas: ["zonasCobertura"] },
]);

export const ORDEN_FABRICA = Object.freeze(GRUPOS_ORDEN.map((g) => g.key));

export const grupoPorClave = (key) => GRUPOS_ORDEN.find((g) => g.key === key);

export const grupoDeDialog = (dialog) => GRUPOS_ORDEN.find((g) => g.dialogs.includes(dialog))?.key ?? null;

// Lo desconocido o repetido se descarta; un grupo nuevo entra solo en su posición de fábrica
// (justo encima del primer grupo que de fábrica va debajo de él).
export const normalizarOrden = (orden) => {
    const limpio = [...new Set(Array.isArray(orden) ? orden : [])].filter((k) => ORDEN_FABRICA.includes(k));
    ORDEN_FABRICA.forEach((key, i) => {
        if (limpio.includes(key)) return;
        const debajo = ORDEN_FABRICA.slice(i + 1);
        const pos = limpio.findIndex((k) => debajo.includes(k));
        limpio.splice(pos < 0 ? limpio.length : pos, 0, key);
    });
    return limpio;
};

export const esDeFabrica = (orden) => normalizarOrden(orden).join() === ORDEN_FABRICA.join();

/** Sube (paso -1) o baja (paso +1) un lugar; en el extremo no cambia. */
export const moverCapa = (orden, key, paso) => {
    const lista = normalizarOrden(orden);
    const i = lista.indexOf(key);
    const j = i + paso;
    if (i < 0 || j < 0 || j >= lista.length) return lista;
    [lista[i], lista[j]] = [lista[j], lista[i]];
    return lista;
};

// Con un orden propio cada grupo tiene su pane: arriba del dibujo (overlayPane 400) y de las rutas (410),
// alrededor de los marcadores (600) y debajo de los globos (650).
export const zDeGrupo = (orden, key) => {
    const lista = normalizarOrden(orden);
    return 601 + (lista.length - 1 - lista.indexOf(key)) * 2;
};

export const claveOrden = (usuarioId) => `mapared:orden-capas:${usuarioId ?? ""}`;

export const leerOrden = (usuarioId, storage = globalThis.localStorage) => {
    try {
        return normalizarOrden(JSON.parse(storage.getItem(claveOrden(usuarioId)) ?? "null"));
    } catch (e) {
        return [...ORDEN_FABRICA];
    }
};

export const guardarOrden = (usuarioId, orden, storage = globalThis.localStorage) => {
    try {
        if (esDeFabrica(orden)) storage.removeItem(claveOrden(usuarioId));
        else storage.setItem(claveOrden(usuarioId), JSON.stringify(normalizarOrden(orden)));
    } catch (e) { /* sin persistencia */ }
};
