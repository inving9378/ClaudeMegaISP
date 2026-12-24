// #3069 — línea fija al costado de cada tramo de la ruta encendida: su color dice el TAMAÑO del cable (tabla editable
// en «Catálogos del mapa»); las hormigas siguen diciendo el color del hilo. Lógica pura, sin Vue ni Leaflet.
export const URL_COLORES_TAMANO = "/mapa-red/api/catalogos/colores-tamano";
export const GRIS_TAMANO = "#9e9e9e";
export const SEPARACION_PX = 7; // del centro del tramo al centro de la línea fija (queda a ~4 px de las hormigas)

/** Tabla del servidor; si falla, vacía (todas las líneas salen en gris con su tamaño). */
export const cargarColoresTamano = async (axios) => {
    try {
        const { data } = await axios.get(URL_COLORES_TAMANO);
        return Array.isArray(data) ? data : [];
    } catch (e) {
        return [];
    }
};

/** {color, texto, sinColor} del cable de `hilos` según la tabla. */
export const tamanoDeCable = (hilos, tabla) => {
    const n = Number(hilos);
    if (!Number.isInteger(n) || n < 1) return { color: GRIS_TAMANO, texto: "Tamaño de cable sin registrar", sinColor: true };
    const fila = (tabla ?? []).find((f) => Number(f.numero_hilos) === n);
    const color = /^#[0-9a-f]{6}$/i.test(fila?.color ?? "") ? fila.color : null;
    return { color: color ?? GRIS_TAMANO, texto: `${fila?.etiqueta || `FO${n}`}, ${n} ${n === 1 ? "hilo" : "hilos"}`, sinColor: !color };
};

/** Paralela a una polilínea en píxeles [{x,y}], a `d` px del mismo lado en todo el trazo. En los quiebres se acota la punta. */
export const paralela = (puntos, d) => {
    const p = puntos.filter((q, i) => i === 0 || Math.hypot(q.x - puntos[i - 1].x, q.y - puntos[i - 1].y) > 0.01);
    if (p.length < 2) return p.map((q) => ({ x: q.x, y: q.y }));
    const normales = [];
    for (let i = 0; i < p.length - 1; i++) {
        const dx = p[i + 1].x - p[i].x, dy = p[i + 1].y - p[i].y, l = Math.hypot(dx, dy);
        normales.push({ x: -dy / l, y: dx / l });
    }
    return p.map((q, i) => {
        const a = normales[i - 1] ?? normales[i];
        const b = normales[i] ?? a;
        const mx = a.x + b.x, my = a.y + b.y, l = Math.hypot(mx, my);
        if (l < 1e-6) return { x: q.x + a.x * d, y: q.y + a.y * d }; // vuelta en U
        const ux = mx / l, uy = my / l;
        const k = d / Math.max(ux * a.x + uy * a.y, 0.5);
        return { x: q.x + ux * k, y: q.y + uy * k };
    });
};

/** HTML de la leyenda color-tamaño del panel «Capas». */
export const leyendaTamanos = (tabla) => {
    const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (m) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[m]));
    const item = (color, texto) => `<span class="capas-panel__tamano"><i style="background:${color}"></i>${esc(texto)}</span>`;
    return (tabla ?? []).map((f) => item(tamanoDeCable(f.numero_hilos, tabla).color, f.etiqueta)).join("") + item(GRIS_TAMANO, "Sin color");
};
