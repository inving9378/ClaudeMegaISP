// #1948 — Pintor de grupos del árbol lateral: lotes progresivos, tope de elementos, nivel de detalle
// según el zoom y solo lo visible en el viewport. Sin Vue: recibe L y el mapa; no toca el árbol.
import { getArbolElementos } from "./arbol-request";

export const TOPE_ENCENDIDOS = 5000;
export const POR_LOTE = 200;
// De lejos solo troncales, sitios y cajas; de cerca, todo (puertos, hilos, clientes…).
export const TIPOS_DE_LEJOS = ["site", "route", "junction_box", "service_box", "region"];
export const ZOOM_DETALLE = 16;

// #2750: el tooltip del punto enseña «nombre · tipo legible», no solo el número capturado.
const ETIQUETAS_TIPO = { service_box: "Caja NAP", junction_box: "Empalme", kmz: "Marcador KMZ", pole: "Poste", site: "Sitio", route: "Ruta", region: "Región", note: "Nota", cupboard: "Gabinete", cliente: "Cliente" };
export const textoPunto = (el) => [String(el.name ?? el.key), ETIQUETAS_TIPO[el.tipo] || el.tipo].filter(Boolean).join(" · ");

export const tiposVisibles = (zoom) => (zoom >= ZOOM_DETALLE ? null : TIPOS_DE_LEJOS);

export const esVisible = (el, zoom, bounds) => {
    if (el.lat == null || el.lng == null) return false;
    const tipos = tiposVisibles(zoom);
    if (tipos && !tipos.includes(el.tipo)) return false;
    return !bounds || bounds.contains([el.lat, el.lng]);
};

export const crearPintor = (L, map, { onTope = () => {}, onCambio = () => {} } = {}) => {
    const renderer = L.canvas({ padding: 0.3 }); // el canvas solo dibuja lo que cae en pantalla
    const capa = L.layerGroup().addTo(map);
    const grupos = new Map(); // clave de grupo → { elementos:[], marcadores:Map, cancelado:bool }
    let total = 0;
    let topado = false;

    const marcador = (el) =>
        L.circleMarker([el.lat, el.lng], { renderer, radius: el.tipo === "cliente" ? 3 : 5, weight: 1, fillOpacity: 0.8 })
            .bindTooltip(textoPunto(el), { sticky: true });

    const pintarVisibles = (g) => {
        const zoom = map.getZoom();
        const bounds = map.getBounds().pad(0.25);
        g.elementos.forEach((el) => {
            const visible = esVisible(el, zoom, bounds);
            const m = g.marcadores.get(el.key);
            if (visible && !m) {
                const nuevo = marcador(el);
                g.marcadores.set(el.key, nuevo);
                capa.addLayer(nuevo);
            } else if (!visible && m) {
                capa.removeLayer(m);
                g.marcadores.delete(el.key);
            }
        });
    };

    const refrescar = () => grupos.forEach(pintarVisibles);
    map.on("moveend zoomend", refrescar);

    const siguienteCuadro = () => new Promise((r) => requestAnimationFrame(() => r()));

    const encender = async (clave, agrupar, id) => {
        if (grupos.has(clave)) return;
        const g = { elementos: [], marcadores: new Map(), cancelado: false };
        grupos.set(clave, g);
        let page = 1;
        for (;;) {
            const r = await getArbolElementos(agrupar, id, page, POR_LOTE);
            if (g.cancelado || !r) return;
            const cupo = TOPE_ENCENDIDOS - total;
            const lote = r.data.slice(0, Math.max(0, cupo));
            g.elementos.push(...lote);
            total += lote.length;
            pintarVisibles(g);
            onCambio({ total, grupos: grupos.size });
            if (lote.length < r.data.length || total >= TOPE_ENCENDIDOS) {
                topado = true;
                onTope(TOPE_ENCENDIDOS);
                return;
            }
            if (page * POR_LOTE >= r.meta.total) return;
            page++;
            await siguienteCuadro(); // pintado progresivo: el mapa responde entre lotes
        }
    };

    const apagar = (clave) => {
        const g = grupos.get(clave);
        if (!g) return;
        g.cancelado = true;
        g.marcadores.forEach((m) => capa.removeLayer(m));
        total -= g.elementos.length;
        grupos.delete(clave);
        if (total < TOPE_ENCENDIDOS) topado = false;
        onCambio({ total, grupos: grupos.size });
    };

    const destruir = () => {
        map.off("moveend zoomend", refrescar);
        [...grupos.keys()].forEach(apagar);
        map.removeLayer(capa);
    };

    return { encender, apagar, destruir, refrescar, estado: () => ({ total, grupos: grupos.size, topado, dibujados: capa.getLayers().length }) };
};
