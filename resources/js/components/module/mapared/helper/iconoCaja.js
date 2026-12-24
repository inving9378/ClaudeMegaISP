// #3048 — Icono de las cajas en el mapa (gota con caja adentro). Lógica PURA, sin Leaflet ni Vue:
// devuelve el HTML/SVG; mapUtils.js lo envuelve en L.divIcon.
//  · Empalme: UN solo estilo (gota roja, círculo blanco, icono rojo). Nunca toma color de hilo.
//  · Servicio: gota = color del hilo, icono = color del buffer (catálogo helpers/coloresFibra).
//    Sin ruta completa: gota gris neutro + icono blanco (no se inventa color).
//  · Halo bajo la gota = semáforo de potencia. Sin lectura: gris. Solo servicio.
// `resolver(nombre|hex)` → {hex} lo inyecta mapUtils.js con el catálogo (helpers/coloresFibra); así esto corre en Node.

export const ROJO_EMPALME = "#D32F2F";
export const ROJO_BORDE = "#9A0007";
export const GRIS_SIN_RUTA = "#9E9E9E";
export const CONTORNO = "#37474F";
export const HALO = { en_rango: "#43A047", atencion: "#FDD835", fuera_de_rango: "#E53935", sin_lectura: "#BDBDBD" };

// Bandera simple: con false el halo no se dibuja cuando la caja está en rango. Inicial: siempre visible.
export const HALO_SOLO_ALERTAS = false;

const claro = (hex) => {
    const h = String(hex ?? "").replace("#", "");
    if (h.length !== 6) return false;
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
    return 0.299 * r + 0.587 * g + 0.114 * b > 190;
};

/** Colores de una caja de servicio. `ruta` = { hilo, buffer } (nombre o hex); sin ellos → sin ruta. */
export const coloresServicio = (ruta, resolverColor = () => null) => {
    const hilo = ruta?.hilo ? resolverColor(ruta.hilo) : null;
    const buffer = ruta?.buffer ? resolverColor(ruta.buffer) : null;
    if (!hilo) return { gota: GRIS_SIN_RUTA, icono: "#FFFFFF", conRuta: false };
    return { gota: hilo.hex, icono: buffer?.hex ?? "#FFFFFF", conRuta: true };
};

/** Estado de halo a partir de `potencia.estado` (en_rango|atencion|fuera_de_rango); otro valor = sin lectura. */
export const estadoHalo = (potencia) => (HALO[potencia?.estado] && potencia.estado !== "sin_lectura" ? potencia.estado : "sin_lectura");

const gota = (relleno, borde, interior, iconoColor, haloColor, glifo, sinFigura = false) => {
    const iconoBorde = claro(iconoColor) ? `stroke="${CONTORNO}" stroke-width="0.6"` : "";
    return (
        `<svg xmlns="http://www.w3.org/2000/svg" width="30" height="46" viewBox="0 0 30 46">` +
        (haloColor ? `<ellipse cx="15" cy="42" rx="11" ry="3.6" fill="none" stroke="${haloColor}" stroke-width="2.4"/>` : "") +
        `<path d="M15 39C15 39 2 24 2 14.5A13 13 0 0 1 28 14.5C28 24 15 39 15 39Z" fill="${relleno}" stroke="${borde}" stroke-width="1.2"/>` +
        `<circle cx="15" cy="14.5" r="7.5" fill="${interior}"/>` +
        (sinFigura ? "" : `<path d="M15 9.5l5 2.6v5.2l-5 2.6-5-2.6v-5.2z" fill="${iconoColor}" ${iconoBorde}/>`) +
        `</svg>`
    );
};

// #3229 — con modelo elegido, su icono (Material Design Icons) va sobre el círculo en lugar de la figura.
const conModelo = (svg, iconoModelo, color) => {
    const sombra = claro(color) ? `;text-shadow:0 0 1px ${CONTORNO},0 0 1px ${CONTORNO}` : "";
    return (
        `<span style="position:relative;display:block;width:30px;height:46px">${svg}` +
        `<i class="mdi ${iconoModelo}" style="position:absolute;left:9px;top:8.5px;width:12px;height:12px;font-size:12px;line-height:12px;text-align:center;color:${color}${sombra}"></i></span>`
    );
};

/** HTML del marcador de una caja. `obj` = capa (dialog, data); `ruta`/`potencia` opcionales (de data o del servidor). */
export const htmlIconoCaja = (obj, { ruta = null, potencia = null, soloAlertas = HALO_SOLO_ALERTAS, resolverColor, iconoModelo = null } = {}) => {
    // El nombre del icono entra en un atributo HTML: solo se acepta la forma mdi-xxx.
    const modelo = /^mdi-[a-z0-9-]+$/.test(iconoModelo ?? "") ? iconoModelo : null;
    if (obj?.dialog === "junction_box") {
        // Halo blanco fino por fuera + sin semáforo de potencia.
        const empalme = gota(ROJO_EMPALME, ROJO_BORDE, "#FFFFFF", ROJO_EMPALME, null, "", !!modelo).replace("<path d=\"M15 39", `<path d="M15 39C15 39 2 24 2 14.5A13 13 0 0 1 28 14.5C28 24 15 39 15 39Z" fill="none" stroke="#FFFFFF" stroke-width="3" opacity="0.9"/><path d="M15 39`);
        return modelo ? conModelo(empalme, modelo, ROJO_EMPALME) : empalme;
    }
    const c = coloresServicio(ruta, resolverColor);
    const estado = estadoHalo(potencia);
    const haloVisible = !(soloAlertas && estado === "en_rango");
    const svg = gota(c.gota, CONTORNO, c.conRuta ? "#FFFFFF" : "#BDBDBD", c.icono, haloVisible ? HALO[estado] : null, "", !!modelo);
    return modelo ? conModelo(svg, modelo, c.icono) : svg;
};

export const textoRuta = (ruta, resolverColor) => (coloresServicio(ruta, resolverColor).conRuta ? null : "Sin ruta completa");
