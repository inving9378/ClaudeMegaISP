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

// Quien no administra solo ve las publicadas (el servidor ya filtra; esto es la segunda barrera).
export const zonasVisibles = (features, puedeAdministrar) =>
    (features ?? []).filter((f) => puedeAdministrar || f?.properties?.publicada);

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
