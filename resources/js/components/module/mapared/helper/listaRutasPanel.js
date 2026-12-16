// #2882 — panel «Rutas encendidas»: cada ruta de la lista puede estar encendida o apagada, y se quita aparte.
// Lógica pura (sin Vue ni Leaflet) para probarla en Node. La lista es un arreglo de { id, apagada }.
export const PREFIJO_APAGADAS = "mapared-rutas-apagadas:";

export const MENSAJES_RUTAS = {
    apagada: "Ruta apagada. Sigue en la lista para volverla a encender.",
    encendida: "Ruta encendida otra vez.",
    quitada: "Se quitó de la lista. Si la vuelves a encender desde el árbol, regresa aquí.",
    vacia: "No hay rutas en la lista. Enciende una desde el árbol y aparece aquí.",
};

export const contarRutas = (lista) => {
    const apagadas = lista.filter((r) => r.apagada).length;
    return { encendidas: lista.length - apagadas, apagadas };
};

/** «N encendidas · M apagadas» con singular y plural correctos. */
export const resumenRutas = (lista) => {
    const { encendidas, apagadas } = contarRutas(lista);
    return `${encendidas} ${encendidas === 1 ? "encendida" : "encendidas"} · ${apagadas} ${apagadas === 1 ? "apagada" : "apagadas"}`;
};

/** Alterna una ruta entre encendida y apagada sin cambiar el orden ni perder la fila. */
export const alternarEnLista = (lista, id) => lista.map((r) => (r.id === id ? { ...r, apagada: !r.apagada } : r));

/** Saca la ruta de la lista (si estaba encendida, igual sale). */
export const quitarDeLista = (lista, id) => lista.filter((r) => r.id !== id);

export const claveApagadas = (usuarioId) => `${PREFIJO_APAGADAS}${usuarioId ?? "anon"}`;

export const leerApagadas = (almacen, usuarioId) => {
    try {
        const v = JSON.parse(almacen?.getItem(claveApagadas(usuarioId)) ?? "[]");
        return Array.isArray(v) ? v.filter((x) => typeof x === "string" && x) : [];
    } catch (e) {
        return [];
    }
};

export const guardarApagadas = (almacen, usuarioId, ids) => {
    try { almacen?.setItem(claveApagadas(usuarioId), JSON.stringify([...new Set(ids)])); } catch (e) { /* sin persistencia */ }
};
