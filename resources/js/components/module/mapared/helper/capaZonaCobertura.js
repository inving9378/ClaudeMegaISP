// #2529 (Z1): capa «Zona de cobertura» — zonas comerciales (tabla mapared_coverage_areas, API
// /mapa-red/api/cobertura-declarada). Separada de «Cobertura Wi-Fi» (#2523, capaCoberturaWifi.js):
// esa dibuja círculos de señal por caja; esta solo el contorno de cada zona, sin red.
// Funciones puras (sin axios ni Leaflet) para poder probarlas con node --test.

export const CAPA_ZONA_COBERTURA = Object.freeze({
    key: "zonasCobertura",
    label: "Zona de cobertura",
    icon: "mdi-map-marker-radius-outline",
    dialogs: [],
});

export const ZONA_COBERTURA_ENCENDIDA_POR_DEFECTO = false;

// #3113: las zonas van en su propio pane, DEBAJO de los trazos (overlayPane = 400) y sin eventos, para que no
// tapen ni roben el clic a rutas, cajas y puntos. Arriba de «Cobertura vendible» (380/381, #2691). Mismo
// relleno y borde que siempre (estiloZona no cambia).
export const PANE_ZONAS_COBERTURA = Object.freeze({ nombre: "zonasCobertura", zIndex: 390 });

export const COLOR_ZONA_POR_DEFECTO = "#1E88E5";

// «con servicio» usa el color propio de la zona; los otros dos estados se distinguen por color fijo.
export const ESTADOS_ZONA = Object.freeze([
    { value: "con_servicio", label: "Con servicio", color: null },
    { value: "en_construccion", label: "En construcción", color: "#FB8C00" },
    { value: "sin_servicio", label: "Sin servicio", color: "#9E9E9E" },
]);

export const etiquetaEstado = (estado) =>
    ESTADOS_ZONA.find((e) => e.value === estado)?.label ?? "Con servicio";

export const colorZona = (props = {}) => {
    const fijo = ESTADOS_ZONA.find((e) => e.value === props.estado)?.color;
    if (fijo) {
        return fijo;
    }
    return /^#[0-9A-Fa-f]{6}$/.test(props.color ?? "") ? props.color : COLOR_ZONA_POR_DEFECTO;
};

// Contorno y relleno suave; el borrador (no publicada) lleva trazo punteado.
export const estiloZona = (props = {}) => {
    const color = colorZona(props);
    return {
        color,
        weight: 2,
        fillColor: color,
        fillOpacity: 0.12,
        dashArray: props.publicada ? null : "6 6",
    };
};

// En el mapa de trabajo solo van las publicadas, también para quien administra (#2684): los borradores
// se ven únicamente dentro de «Administrar zonas de cobertura». Para quien no administra, el servidor
// ya filtra; esto es la segunda barrera.
export const zonasVisibles = (features) => (features ?? []).filter((f) => f?.properties?.publicada);

// Punto [lng, lat] dentro de un anillo GeoJSON (rayo; sin turf para que esto siga siendo puro).
const dentroDeAnillo = ([x, y], anillo = []) => {
    let dentro = false;
    for (let i = 0, j = anillo.length - 1; i < anillo.length; j = i++) {
        const [xi, yi] = anillo[i];
        const [xj, yj] = anillo[j];
        if (yi > y !== yj > y && x < ((xj - xi) * (y - yi)) / (yj - yi) + xi) {
            dentro = !dentro;
        }
    }
    return dentro;
};

// Punto dentro de una geometría Polygon/MultiPolygon GeoJSON (respeta huecos).
export const puntoEnZona = (geometry, punto) => {
    const polys = geometry?.type === "MultiPolygon" ? geometry.coordinates : geometry?.type === "Polygon" ? [geometry.coordinates] : [];
    return polys.some((poly) => dentroDeAnillo(punto, poly?.[0]) && !(poly ?? []).slice(1).some((hueco) => dentroDeAnillo(punto, hueco)));
};

// #2684 — con «Solo de rutas encendidas» y alguna ruta encendida, solo las zonas que contienen algún
// punto de esas rutas (cajas y clientes, [lat, lng]). No hay columna que una ruta con zona: la unión es
// geométrica. `activo` falso = sin filtro (como siempre).
export const zonasDeRutas = (features, { activo, puntos = [] }) => {
    const lista = features ?? [];
    if (!activo) {
        return lista;
    }
    const pts = puntos.filter((p) => Array.isArray(p) && p[0] != null && p[1] != null).map(([lat, lng]) => [Number(lng), Number(lat)]);
    return lista.filter((f) => pts.some((p) => puntoEnZona(f?.geometry, p)));
};

const escapar = (s) =>
    String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);

export const popupZona = (props = {}) =>
    `<b>${escapar(props.nombre || "Zona")}</b><br>${etiquetaEstado(props.estado)}${
        props.publicada ? "" : "<br><i>Borrador (no publicada)</i>"
    }`;

// GeoJSON (Polygon/MultiPolygon, [lng,lat]) → formato de la API: un anillo [[lat,lng],...] o
// varias partes. Solo anillos exteriores, sin el punto de cierre repetido.
export const poligonoDesdeGeometria = (geometry) => {
    if (!geometry) {
        return null;
    }
    const polys = geometry.type === "MultiPolygon" ? geometry.coordinates : geometry.type === "Polygon" ? [geometry.coordinates] : [];
    const partes = polys
        .map((poly) => {
            const anillo = (poly?.[0] ?? []).map(([lng, lat]) => [lat, lng]);
            if (anillo.length > 1) {
                const [a, b] = [anillo[0], anillo[anillo.length - 1]];
                if (a[0] === b[0] && a[1] === b[1]) {
                    anillo.pop();
                }
            }
            return anillo;
        })
        .filter((a) => a.length >= 3);
    if (!partes.length) {
        return null;
    }
    return partes.length === 1 ? partes[0] : partes;
};

// LatLngs de un L.Polygon editado (anidados 1, 2 o 3 niveles) → formato de la API.
export const poligonoDesdeLatLngs = (latlngs) => {
    const esPunto = (p) => p && typeof p.lat === "number";
    let polys;
    if (esPunto(latlngs?.[0])) {
        polys = [[latlngs]];
    } else if (esPunto(latlngs?.[0]?.[0])) {
        polys = [latlngs];
    } else {
        polys = latlngs ?? [];
    }
    const partes = polys
        .map((poly) => (poly?.[0] ?? []).map((p) => [p.lat, p.lng]))
        .filter((a) => a.length >= 3);
    if (!partes.length) {
        return null;
    }
    return partes.length === 1 ? partes[0] : partes;
};

// Formato de la API → latlngs para L.polygon (una parte = anillo; varias = multipolígono).
export const latLngsDesdePoligono = (polygon) => {
    if (!Array.isArray(polygon) || !polygon.length) {
        return [];
    }
    const multi = Array.isArray(polygon[0]?.[0]);
    return multi ? polygon.map((parte) => [parte]) : polygon;
};

// Cuadro inicial (~lado metros) alrededor de un punto, para «Nueva zona».
export const cuadroAlrededor = (lat, lng, lado = 300) => {
    const dLat = lado / 2 / 111320;
    const dLng = lado / 2 / (111320 * Math.cos((lat * Math.PI) / 180));
    return [
        [lat + dLat, lng - dLng],
        [lat + dLat, lng + dLng],
        [lat - dLat, lng + dLng],
        [lat - dLat, lng - dLng],
    ];
};
