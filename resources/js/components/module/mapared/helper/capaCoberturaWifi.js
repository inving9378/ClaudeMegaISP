// #2523: la capa «cobertura» del panel Capas dibuja un círculo de señal alrededor de cada caja de
// servicio con puertos libres. Es cobertura Wi-Fi (radio estimado), no la cobertura comercial por
// zonas, que tendrá su propio nombre («Zona de cobertura»). La key interna sigue siendo «cobertura».
// El radio lo define el servidor: config('mapared.cobertura.radio_metros') (MAPARED_COBERTURA_RADIO_METROS).
export const CAPA_COBERTURA_WIFI = Object.freeze({
    key: "cobertura",
    label: "Cobertura Wi-Fi",
    icon: "mdi-vector-polygon",
    dialogs: [],
});

// Nace apagada: encendida junto con «Clientes» satura el mapa.
export const COBERTURA_WIFI_ENCENDIDA_POR_DEFECTO = false;

// #2525 (opción A de Irving): la capa dibuja con su PROPIO radio, «Radio de señal (m)», separado del
// radio de la consulta de cobertura vendible (config('mapared.cobertura.radio_metros'), 300 m por defecto
// desde #2735; este campo no lo modifica).
// El servidor manda un polígono ya calculado por NAP; aquí solo se toma su centro y se dibuja un
// círculo con el radio visual.
export const RADIO_SENAL_INICIAL_M = 30;
export const RADIO_SENAL_MIN_M = 5;
export const RADIO_SENAL_MAX_M = 5000;
export const COLOR_COBERTURA_WIFI = "#1E88E5";

// Valor del campo → metros válidos; lo que no sea número cae al inicial.
export function normalizarRadioSenal(valor) {
    const n = Math.round(Number(valor));
    if (!Number.isFinite(n) || n <= 0) return RADIO_SENAL_INICIAL_M;
    return Math.min(RADIO_SENAL_MAX_M, Math.max(RADIO_SENAL_MIN_M, n));
}

// Centro {lat, lng} de una feature: Point directo, o promedio de los vértices del anillo exterior
// del Polygon (sin repetir el punto de cierre). null si no hay geometría usable.
export function centroDeCobertura(feature) {
    const g = feature?.geometry;
    if (!g) return null;
    if (g.type === "Point" && Array.isArray(g.coordinates)) {
        const [lng, lat] = g.coordinates;
        return Number.isFinite(lat) && Number.isFinite(lng) ? { lat, lng } : null;
    }
    if (g.type !== "Polygon" || !Array.isArray(g.coordinates?.[0])) return null;
    let anillo = g.coordinates[0].filter((p) => Array.isArray(p) && Number.isFinite(p[0]) && Number.isFinite(p[1]));
    if (anillo.length > 1) {
        const [a, b] = [anillo[0], anillo[anillo.length - 1]];
        if (a[0] === b[0] && a[1] === b[1]) anillo = anillo.slice(0, -1);
    }
    if (!anillo.length) return null;
    const suma = anillo.reduce((s, [lng, lat]) => ({ lat: s.lat + lat, lng: s.lng + lng }), { lat: 0, lng: 0 });
    return { lat: suma.lat / anillo.length, lng: suma.lng / anillo.length };
}
