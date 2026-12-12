// #2523: la capa «cobertura» del panel Capas dibuja un círculo de señal alrededor de cada caja de
// servicio con puertos libres. Es cobertura Wi-Fi (radio estimado), no la cobertura comercial por
// zonas, que tendrá su propio nombre («Zona de cobertura»). La key interna sigue siendo «cobertura».
// El radio lo define el servidor: config('mapared.cobertura.radio_metros') (MAPARED_COBERTURA_RADIO_METROS).
export const CAPA_COBERTURA_WIFI = Object.freeze({
    key: "cobertura",
    label: "Cobertura Wi-Fi",
    icon: "mdi-wifi",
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

// #2682: «Cobertura Wi-Fi» dibuja la señal de la ONU de cada cliente (la caja no emite Wi-Fi): un
// círculo con degradado radial azul por cliente con ONU, en un solo canvas. Los puntos los manda
// GET /mapa-red/api/cobertura/wifi (MapaRedCoberturaWifiService). El centro por NAP (centroDeCobertura)
// se conserva: lo usa «Cobertura vendible».

// Mismo zoom que la capa Clientes: antes los círculos de 30 m no se distinguen.
export const ZOOM_MIN_COBERTURA_WIFI = 17;
// Tope de círculos por dibujo (solo cuentan los del área visible).
export const MAX_CIRCULOS_WIFI = 3000;
/**
 * Puntos a dibujar: dentro del recuadro {sur, norte, oeste, este}, de los clientes del filtro
 * («Solo de rutas encendidas»: Set de claves client-N, o null = todos) y como máximo `tope`.
 */
export function puntosWifiVisibles(puntos, { recuadro, filtro = null, tope = MAX_CIRCULOS_WIFI } = {}) {
    const fuera = [];
    for (const p of puntos ?? []) {
        if (fuera.length >= tope) break;
        if (!p || !Number.isFinite(p.lat) || !Number.isFinite(p.lng)) continue;
        if (filtro && !filtro.has(p.key)) continue;
        if (recuadro && (p.lat < recuadro.sur || p.lat > recuadro.norte || p.lng < recuadro.oeste || p.lng > recuadro.este)) continue;
        fuera.push(p);
    }
    return fuera;
}

// Degradado radial: intenso al centro y se desvanece a la orilla; la ONU fuera de línea, tenue.
const RGB = "30, 136, 229"; // #1E88E5
export function paradasDegradado(enLinea = true) {
    const f = enLinea ? 1 : 0.35;
    const a = (x) => Math.round(x * f * 1000) / 1000;
    return [
        [0, `rgba(${RGB}, ${a(0.45)})`],
        [0.55, `rgba(${RGB}, ${a(0.18)})`],
        [1, `rgba(${RGB}, 0)`],
    ];
}

// Metros → píxeles a la latitud dada (1° de latitud ≈ 111,320 m).
export function radioEnPixeles(map, lat, lng, metros) {
    const a = map.latLngToContainerPoint([lat, lng]);
    const b = map.latLngToContainerPoint([lat + metros / 111320, lng]);
    return Math.abs(a.y - b.y);
}

/**
 * Capa Leaflet de UN solo canvas con todos los círculos (no un objeto por círculo). Se redibuja al
 * terminar de mover o hacer zoom; durante la animación de zoom Leaflet la oculta (leaflet-zoom-hide).
 */
export function crearCapaCoberturaWifi(L) {
    const Capa = L.Layer.extend({
        initialize() {
            this._puntos = [];
            this._filtro = null;
            this._radio = RADIO_SENAL_INICIAL_M;
        },
        onAdd(map) {
            this._map = map;
            this._canvas = L.DomUtil.create("canvas", "leaflet-zoom-hide mr-cobertura-wifi");
            this._canvas.style.pointerEvents = "none";
            const pane = map.getPanes().overlayPane;
            pane.insertBefore(this._canvas, pane.firstChild);
            map.on("moveend zoomend resize viewreset", this._redibujar, this);
            this._redibujar();
        },
        onRemove(map) {
            map.off("moveend zoomend resize viewreset", this._redibujar, this);
            L.DomUtil.remove(this._canvas);
            this._canvas = null;
            this._map = null;
        },
        setDatos({ puntos, filtro, radio } = {}) {
            if (puntos !== undefined) this._puntos = puntos ?? [];
            if (filtro !== undefined) this._filtro = filtro;
            if (radio !== undefined) this._radio = radio;
            this._redibujar();
            return this;
        },
        _redibujar() {
            const map = this._map;
            const canvas = this._canvas;
            if (!map || !canvas) return;
            const size = map.getSize();
            const dpr = window.devicePixelRatio || 1;
            canvas.width = Math.round(size.x * dpr);
            canvas.height = Math.round(size.y * dpr);
            canvas.style.width = `${size.x}px`;
            canvas.style.height = `${size.y}px`;
            L.DomUtil.setPosition(canvas, map.containerPointToLayerPoint([0, 0]));
            const ctx = canvas.getContext("2d");
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, size.x, size.y);
            if (map.getZoom() < ZOOM_MIN_COBERTURA_WIFI || !this._puntos.length) return;

            // Recuadro visible + un margen del tamaño del círculo para no cortar los de la orilla.
            const b = map.getBounds();
            const margen = this._radio / 111320;
            const recuadro = {
                sur: b.getSouth() - margen,
                norte: b.getNorth() + margen,
                oeste: b.getWest() - margen * 1.5,
                este: b.getEast() + margen * 1.5,
            };
            const visibles = puntosWifiVisibles(this._puntos, { recuadro, filtro: this._filtro });
            if (!visibles.length) return;
            const centro = map.getCenter();
            const r = radioEnPixeles(map, centro.lat, centro.lng, this._radio);
            if (r < 0.5) return;
            const paradas = { true: paradasDegradado(true), false: paradasDegradado(false) };
            for (const p of visibles) {
                const c = map.latLngToContainerPoint([p.lat, p.lng]);
                const g = ctx.createRadialGradient(c.x, c.y, 0, c.x, c.y, r);
                paradas[!!p.en_linea].forEach(([o, color]) => g.addColorStop(o, color));
                ctx.fillStyle = g;
                ctx.beginPath();
                ctx.arc(c.x, c.y, r, 0, 2 * Math.PI);
                ctx.fill();
            }
        },
    });
    return new Capa();
}
