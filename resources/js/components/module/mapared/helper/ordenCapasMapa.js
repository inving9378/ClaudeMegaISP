// #3115 — Aplica en vivo el orden de capas sobre Leaflet.
// De fábrica nada cambia de sitio: trazos en el canvas compartido (se ordena el dibujo: ductos, rutas, drops),
// puntos en markerPane y zonas en su pane al fondo (#3113). Con un orden propio cada grupo pasa a su pane;
// los trazos usan SVG porque un canvas encima se quedaría con todos los clics.
import { esDeFabrica, grupoDeDialog, grupoPorClave, normalizarOrden, zDeGrupo, ORDEN_FABRICA } from "./ordenCapas";
import { PANE_ZONAS_COBERTURA } from "./capaZonaCobertura";
import { PANE_RUTAS } from "./rutasEncendidasMapa";

const Z_RUTAS_ENCENDIDAS = 410;
const nombrePane = (key) => `mapared-orden-${key}`;

export const crearOrdenCapasMapa = (L, map, { capas }) => {
    let orden = [...ORDEN_FABRICA];
    const renderers = {};
    let pendiente = null;

    const rendererDe = (key) => {
        if (!renderers[key]) {
            renderers[key] = L.svg({ padding: 0.4, pane: nombrePane(key) }).addTo(map);
            if (renderers[key]._container) renderers[key]._container.style.pointerEvents = "none"; // solo los trazos reciben clic
        }
        return renderers[key];
    };

    // Mueve una capa a su pane (o la regresa al original); si ya está dibujada se vuelve a meter.
    const ubicar = (capa, propio) => {
        const key = grupoDeDialog(capa.properties?.dialog);
        if (!key) return;
        const esTrazo = grupoPorClave(key).tipo === "lineas";
        const pane = propio ? nombrePane(key) : esTrazo ? "overlayPane" : "markerPane";
        const actual = capa.options.pane ?? (esTrazo ? "overlayPane" : "markerPane");
        if (actual === pane) return;
        const dibujada = !!capa._map;
        if (dibujada) map.removeLayer(capa);
        capa.options.pane = pane;
        if (esTrazo) capa.options.renderer = propio ? rendererDe(key) : undefined;
        if (dibujada) map.addLayer(capa);
    };

    const aplicar = () => {
        pendiente = null;
        const propio = !esDeFabrica(orden);
        if (propio) {
            orden.forEach((key) => {
                if (grupoPorClave(key).tipo === "zonas") return;
                const pane = map.getPane(nombrePane(key)) || map.createPane(nombrePane(key));
                pane.style.zIndex = String(zDeGrupo(orden, key));
            });
        }
        const paneZonas = map.getPane(PANE_ZONAS_COBERTURA.nombre);
        if (paneZonas) paneZonas.style.zIndex = String(propio ? zDeGrupo(orden, "zonas") : PANE_ZONAS_COBERTURA.zIndex);
        const paneRutas = map.getPane(PANE_RUTAS);
        if (paneRutas) paneRutas.style.zIndex = String(propio ? zDeGrupo(orden, "rutas") : Z_RUTAS_ENCENDIDAS);

        const todas = capas();
        todas.forEach((capa) => ubicar(capa, propio));
        if (!propio) {
            // Mismo canvas: manda el orden de dibujo (y de clic); se trae al frente de abajo hacia arriba.
            [...orden].reverse().filter((k) => grupoPorClave(k).tipo === "lineas").forEach((key) => {
                todas.forEach((capa) => {
                    if (capa._map && grupoDeDialog(capa.properties?.dialog) === key) capa.bringToFront?.();
                });
            });
        }
    };

    return {
        poner: (nuevo) => {
            orden = normalizarOrden(nuevo);
            aplicar();
        },
        /** Tras agregar capas: una sola pasada por tanda. */
        reaplicar: () => {
            if (pendiente === null) pendiente = setTimeout(aplicar, 150);
        },
        destruir: () => clearTimeout(pendiente),
    };
};
