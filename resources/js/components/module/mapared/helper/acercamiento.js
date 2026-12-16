// #1401 (M-S5) — reglas puras del acercamiento a un equipo (sin imports: se prueban con Node).

export const ZOOM_MIN = 0.25;
export const ZOOM_MAX = 8;

/** Verde para APC, azul para UPC; gris si el conector no se conoce. */
export const colorConector = (conector) => {
    // #3062: mismos colores que COLOR_CONECTOR de placaRack.js (placa frontal) para que Frente y Atrás coincidan;
    // se repiten aquí porque este archivo no importa nada (se prueba con Node).
    const c = String(conector ?? "").toUpperCase();
    if (c.includes("APC")) return "#639922";
    if (c.includes("UPC")) return "#1E88E5";
    return "#B4B2A9";
};

/** SC = cuadrado, LC = estrecho. */
export const formaConector = (conector) =>
    String(conector ?? "").toUpperCase().startsWith("LC") ? { w: 14, h: 22 } : { w: 22, h: 22 };

export const limitarZoom = (z) => Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, z));

/**
 * Zoom centrado en el cursor: el punto del contenido bajo (cx, cy) no se mueve.
 * @returns {{zoom:number,x:number,y:number}}
 */
export const zoomEnPunto = (vista, factor, cx, cy) => {
    const zoom = limitarZoom(vista.zoom * factor);
    const k = zoom / vista.zoom;
    return { zoom, x: cx - (cx - vista.x) * k, y: cy - (cy - vista.y) * k };
};

/** Equipo anterior/siguiente en la lista del rack (sin dar la vuelta). */
export const vecino = (vecinos, id, delta) => {
    const i = vecinos.findIndex((v) => v.id === id);
    if (i < 0) return null;
    return vecinos[i + delta] ?? null;
};

/** 'sc_apc' → 'SC/APC'; sin dato → `vacio`. */
export const nombreConector = (c, vacio = "—") => (c ? String(c).toUpperCase().replace(/[_-]/g, "/") : vacio);

/** Conteo por conector y metros de latiguillos de las conexiones del equipo. */
export const materialDe = (conexiones) => {
    const porConector = {};
    let metros = 0;
    for (const c of conexiones) {
        const k = c.conector || "Sin conector";
        porConector[k] = (porConector[k] ?? 0) + 1;
        metros += Number(c.largo_m) || 0;
    }
    return { porConector, metros: Math.round(metros * 100) / 100 };
};

/**
 * #2044 — sin rejillas el servidor manda `escala_trazo_m_px` y el largo de cada conexión es el manual; si no tiene,
 * su trazo por pasillos (`trazos`: Map id → px) × escala + holgura. Sin escala no cambia nada.
 */
export const conLargoDeTrazo = (datos, trazos) => {
    const escala = Number(datos?.escala_trazo_m_px);
    if (!escala) return datos;
    const conexiones = datos.conexiones.map((c) => {
        const px = trazos.get(c.id);
        if ((c.largo_manual_m ?? null) !== null || !px) return c;
        return { ...c, largo_m: Math.round((px * escala + (Number(c.holgura_m) || 0)) * 100) / 100 };
    });
    return { ...datos, conexiones, material: { ...datos.material, metros: materialDe(conexiones).metros } };
};

/** Puertos en filas de `porFila`, agrupados por su zona (UPLINK, PON…) conservando el orden. */
export const gruposDePuertos = (puertos, porFila = 12) => {
    const grupos = [];
    for (const p of puertos) {
        const z = p.zone || p.card || (p.type ? String(p.type).toUpperCase() : "");
        let g = grupos.find((x) => x.titulo === z);
        if (!g) grupos.push((g = { titulo: z, puertos: [] }));
        g.puertos.push(p);
    }
    return grupos.map((g) => ({ ...g, porFila }));
};
