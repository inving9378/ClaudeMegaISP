// #1948 — Pintor de grupos del árbol lateral: lotes progresivos, tope de elementos, nivel de detalle
// según el zoom y solo lo visible en el viewport. Sin Vue: recibe L y el mapa; no toca el árbol.
import { getArbolElementos } from "./arbol-request";

// #3029: TOPE_ENCENDIDOS es el máximo de puntos DIBUJADOS a la vez en la zona visible (las rutas no cuentan).
// TOPE_CARGA es el techo de memoria de lo descargado (también sin contar rutas).
export const TOPE_ENCENDIDOS = 5000;
export const TOPE_CARGA = 20000;
export const COLORES_TIPO = { service_box: "#2e7d32", junction_box: "#ef6c00", site: "#1565c0", route: "#039be5", region: "#546e7a", kmz: "#8d6e63", pole: "#795548", note: "#fbc02d", cupboard: "#00838f", cliente: "#d81b60" };
export const colorTipo = (tipo) => COLORES_TIPO[tipo] || "#3388ff";
export const cuentaParaTope = (el) => el.tipo !== "route";
export const POR_LOTE = 200;
// De lejos solo troncales, sitios, cajas y clientes (#3028: el grupo Colonia solo trae clientes); de cerca, todo.
export const TIPOS_DE_LEJOS = ["site", "route", "junction_box", "service_box", "region", "cliente"];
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
    let total = 0; // elementos descargados que cuentan para el tope (sin rutas)
    let topado = false;
    let recortado = false;

    const marcador = (el) =>
        L.circleMarker([el.lat, el.lng], { renderer, radius: el.tipo === "cliente" ? 3 : 5, weight: 1, fillOpacity: 0.8, color: colorTipo(el.tipo), fillColor: colorTipo(el.tipo) })
            .bindTooltip(textoPunto(el), { sticky: true });

    const pintarVisibles = (g) => {
        const zoom = map.getZoom();
        const bounds = map.getBounds().pad(0.25);
        g.elementos.forEach((el) => {
            let visible = esVisible(el, zoom, bounds);
            if (visible && cuentaParaTope(el) && !g.marcadores.has(el.key)) {
                if (dibujadosContados >= TOPE_ENCENDIDOS) {
                    visible = false;
                    recortado = true;
                } else dibujadosContados++;
            }
            const m = g.marcadores.get(el.key);
            if (visible && !m) {
                const nuevo = marcador(el);
                g.marcadores.set(el.key, nuevo);
                capa.addLayer(nuevo);
            } else if (!visible && m) {
                if (cuentaParaTope(el)) dibujadosContados--;
                capa.removeLayer(m);
                g.marcadores.delete(el.key);
            }
        });
    };

    let dibujadosContados = 0; // marcadores dibujados que cuentan para el tope (sin rutas)
    const refrescar = () => {
        actualizarLeyenda();
        recortado = false;
        grupos.forEach(pintarVisibles);
        if (recortado) onTope(TOPE_ENCENDIDOS);
    };
    map.on("moveend zoomend", refrescar);

    // #3029: leyenda de colores por tipo, solo mientras hay grupos encendidos.
    const leyenda = L.control({ position: "bottomleft" });
    leyenda.onAdd = () => {
        const div = L.DomUtil.create("div", "leyenda-colores-tipo");
        div.style.cssText = "background:rgba(255,255,255,.92);color:#222;padding:6px 8px;border-radius:4px;font:11px/1.5 sans-serif;box-shadow:0 1px 4px rgba(0,0,0,.3)";
        div.innerHTML = Object.keys(COLORES_TIPO)
            .map((t) => `<div><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:${COLORES_TIPO[t]};margin-right:5px"></span>${ETIQUETAS_TIPO[t] || t}</div>`)
            .join("");
        return div;
    };
    let leyendaPuesta = false;
    const actualizarLeyenda = () => {
        if (grupos.size && !leyendaPuesta) { leyenda.addTo(map); leyendaPuesta = true; }
        else if (!grupos.size && leyendaPuesta) { leyenda.remove(); leyendaPuesta = false; }
    };

    const siguienteCuadro = () => new Promise((r) => requestAnimationFrame(() => r()));

    const encender = async (clave, agrupar, id) => {
        if (grupos.has(clave)) return;
        const g = { elementos: [], marcadores: new Map(), cancelado: false };
        grupos.set(clave, g);
        actualizarLeyenda();
        let page = 1;
        for (;;) {
            const r = await getArbolElementos(agrupar, id, page, POR_LOTE);
            if (g.cancelado || !r) return;
            let cupo = TOPE_CARGA - total;
            const lote = [];
            for (const el of r.data) {
                if (!cuentaParaTope(el)) lote.push(el);
                else if (cupo > 0) {
                    lote.push(el);
                    cupo--;
                }
            }
            g.elementos.push(...lote);
            total += lote.filter(cuentaParaTope).length;
            recortado = false;
            pintarVisibles(g);
            onCambio({ total, grupos: grupos.size });
            if (recortado) onTope(TOPE_ENCENDIDOS);
            if (lote.length < r.data.length || total >= TOPE_CARGA) {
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
        g.marcadores.forEach((m, k) => {
            capa.removeLayer(m);
            const el = g.elementos.find((e) => e.key === k);
            if (el && cuentaParaTope(el)) dibujadosContados--;
        });
        total -= g.elementos.filter(cuentaParaTope).length;
        grupos.delete(clave);
        actualizarLeyenda();
        if (total < TOPE_CARGA) topado = false;
        onCambio({ total, grupos: grupos.size });
    };

    const destruir = () => {
        map.off("moveend zoomend", refrescar);
        [...grupos.keys()].forEach(apagar);
        map.removeLayer(capa);
        leyenda.remove();
    };

    return { encender, apagar, destruir, refrescar, estado: () => ({ total, grupos: grupos.size, topado, dibujados: capa.getLayers().length }) };
};
