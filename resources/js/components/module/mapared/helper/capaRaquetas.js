// #2781 — geometría y dibujo de las raquetas (reserva de fibra) sobre las troncales.
// La raqueta es solo un icono sobre la línea: aquí NO se recalcula ninguna distancia de caja (eso lo entrega la API).
// Las posiciones viajan en metros del trazo guardado (`largo_geometrico_m`); el dibujo las escala a la línea en pantalla.

export const AZUL_RAQUETA = "#1E88E5";
export const ZOOM_POSICION = 17; // desde este zoom se rotula «1700 m» debajo del icono
export const ZOOM_AGRUPAR = 15; // por debajo, las raquetas de una troncal se agrupan en un icono con la cantidad

const R = 6371008.8;
const rad = (g) => (g * Math.PI) / 180;
export const distanciaM = (a, b) => {
    const dLat = rad(b.lat - a.lat);
    const dLng = rad(b.lng - a.lng);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLng / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
};

/** Aplana getLatLngs() (línea simple o multi) a una lista de {lat,lng}. */
export const puntosDeLinea = (latlngs) => {
    const plano = Array.isArray(latlngs?.[0]) ? latlngs[0] : latlngs;
    return (plano ?? []).map((p) => ({ lat: p.lat, lng: p.lng }));
};

export const largoLineaM = (pts) => pts.slice(1).reduce((s, p, i) => s + distanciaM(pts[i], p), 0);

/** Punto de la línea a `m` metros (en escala del trazo guardado) desde el primer vértice. */
export const puntoEnLinea = (pts, m, largoGuardado) => {
    const total = largoLineaM(pts);
    if (pts.length < 2 || total <= 0) return pts[0] ?? null;
    const escala = largoGuardado > 0 ? total / largoGuardado : 1;
    let objetivo = Math.min(Math.max(m * escala, 0), total);
    for (let i = 1; i < pts.length; i++) {
        const seg = distanciaM(pts[i - 1], pts[i]);
        if (objetivo <= seg || i === pts.length - 1) {
            const f = seg > 0 ? Math.min(objetivo / seg, 1) : 0;
            return { lat: pts[i - 1].lat + (pts[i].lat - pts[i - 1].lat) * f, lng: pts[i - 1].lng + (pts[i].lng - pts[i - 1].lng) * f };
        }
        objetivo -= seg;
    }
    return pts[pts.length - 1];
};

/** Posición (m del trazo guardado) del punto de la línea más cercano a `latlng`; siempre queda sobre la troncal. */
export const posicionMasCercana = (pts, latlng, largoGuardado) => {
    const total = largoLineaM(pts);
    if (pts.length < 2 || total <= 0) return 0;
    // Plano local en metros alrededor del punto: suficiente para proyectar sobre segmentos cortos.
    const k = Math.cos(rad(latlng.lat));
    const xy = (p) => [rad(p.lng - latlng.lng) * R * k, rad(p.lat - latlng.lat) * R];
    let mejor = { d2: Infinity, a: 0 };
    let acum = 0;
    for (let i = 1; i < pts.length; i++) {
        const [x1, y1] = xy(pts[i - 1]);
        const [x2, y2] = xy(pts[i]);
        const dx = x2 - x1;
        const dy = y2 - y1;
        const l2 = dx * dx + dy * dy;
        const t = l2 > 0 ? Math.min(1, Math.max(0, -(x1 * dx + y1 * dy) / l2)) : 0;
        const d2 = (x1 + t * dx) ** 2 + (y1 + t * dy) ** 2;
        const seg = distanciaM(pts[i - 1], pts[i]);
        if (d2 < mejor.d2) mejor = { d2, a: acum + t * seg };
        acum += seg;
    }
    return Math.round((mejor.a / (total / (largoGuardado > 0 ? largoGuardado : total))) * 100) / 100;
};

const fmt = (n) => `${Number(n).toLocaleString("en-US", { maximumFractionDigits: 2 })} m`;
export const textoMetros = fmt;

/** HTML del icono: círculo 26 px, borde azul, rizo adentro; largo arriba y (con zoom) posición abajo. */
export const htmlRaqueta = ({ largo, posicion, seleccionada, conPosicion }) => {
    const borde = seleccionada ? 3 : 2;
    const relleno = seleccionada ? "#E6F1FB" : "#fff";
    const peso = seleccionada ? "700" : "400";
    return `<div class="mr-raq" style="display:flex;flex-direction:column;align-items:center;width:60px;margin-left:-17px">
<span style="font-size:10px;line-height:11px;color:#5f6368;font-weight:${peso};background:#ffffffcc;padding:0 2px;border-radius:3px">${fmt(largo)}</span>
<span style="width:26px;height:26px;border-radius:50%;background:${relleno};border:${borde}px solid ${AZUL_RAQUETA};box-sizing:border-box;display:flex;align-items:center;justify-content:center">
<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="${AZUL_RAQUETA}" stroke-width="1.6" stroke-linecap="round"><path d="M2 11h3.2c2.6 0 3.2-6 5.4-6 2.4 0 2.4 6.4 0 6.4-2.2 0-2.8-6.4-5.4-6.4"/><path d="M10.6 11H14"/></svg></span>
${conPosicion ? `<span style="font-size:10px;line-height:11px;color:#5f6368;background:#ffffffcc;padding:0 2px;border-radius:3px">${fmt(posicion)}</span>` : ""}</div>`;
};

export const htmlGrupo = (cantidad) =>
    `<div class="mr-raq" style="width:26px;height:26px;margin-left:-4px;border-radius:50%;background:#fff;border:2px solid ${AZUL_RAQUETA};box-sizing:border-box;display:flex;align-items:center;justify-content:center;font:700 11px/1 sans-serif;color:${AZUL_RAQUETA}">${cantidad}</div>`;
