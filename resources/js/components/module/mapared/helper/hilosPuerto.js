// #2158 — qué hilo está conectado a cada puerto, a partir de la respuesta de `ducto-lineas` (no pide nada más).
// Lógica PURA (sin DOM ni red): se prueba con Node (tests/Unit/js/hilosPuerto.harness.mjs).

export const textoHiloPuerto = (h) => `${h.cable} · buffer ${h.tubo} · hilo ${h.hilo}`;

/**
 * `calidad(db)` (#2178) clasifica la fusión del hilo; solo los hilos con `fusion_db` llevan `calidad`.
 * @returns {Map<number, Array<{cable_id,cable,tubo,hilo,hilo_id,origen,hex,calidad?}>>} por id de puerto.
 */
export const mapaHilosPuerto = (cables = [], color = () => "#1e88e5", calidad = () => null) => {
    const mapa = new Map();
    for (const c of cables ?? []) {
        for (const k of c.conexiones ?? []) {
            if (!k.puerto_id) continue; // conectado por nombre, sin puerto registrado
            const lista = mapa.get(k.puerto_id) ?? [];
            lista.push({ cable_id: c.cable_id, cable: c.nombre, tubo: k.tubo, hilo: k.hilo, hilo_id: k.hilo_id, origen: k.origen, hex: color(k.hilo),
                ...(k.fusion_db === undefined || k.fusion_db === null ? {} : { calidad: calidad(k.fusion_db) }) });
            mapa.set(k.puerto_id, lista);
        }
    }
    return mapa;
};

/** Hilos que se pueden desconectar desde aquí: los conectados en el lienzo (los del mapa viejo no se borran desde la placa). */
export const hilosDesconectables = (hilos = []) => hilos.filter((h) => h.origen === "lienzo" && h.hilo_id).map((h) => h.hilo_id);

/** Puertos donde llega algún hilo de ese cable. */
export const puertosDeCable = (mapa, cableId) => [...mapa].filter(([, hs]) => hs.some((h) => h.cable_id === cableId)).map(([id]) => id);

/** Las parejas «hilo → puerto» de la previsualización de «Conectar cable completo», en orden. */
export const lineasPares = (r) => (r?.pares ?? []).map((p) => `Buffer ${p.tubo} · hilo ${p.hilo} → puerto ${p.puerto}`);

/** Ids de todos los puertos donde ya está conectado lo que se pidió conectar («Ver dónde»). */
export const puertosDeDonde = (r) => (r?.donde ?? []).flatMap((d) => d.puerto_ids ?? []);
