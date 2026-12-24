// #3348 / #3350 — Postes y Clientes del área visible, aunque no estén marcados en el árbol (excepción a #2048
// solo para estas dos capas). Se pide lo que cabe en la vista; lo que el árbol ya dibuja no se repite.

export const AZUL_POSTE = "#1E88E5";

export const CAPAS_POR_AREA = Object.freeze([
    { capa: "postes", dialog: "pole", zoomMin: 15 },
    { capa: "clientes", dialog: "client", zoomMin: 17 },
]);

/**
 * Qué pintar y qué aviso va junto a cada casilla encendida.
 * permitida(key): la dibuja el árbol (no se repite). soloDeRutas: con rutas encendidas, Clientes queda limitado a ellas (#2152).
 */
export const seleccionarPorArea = ({ nodos = [], zoom, encendidas, permitida, soloDeRutas = false, truncado = false }) => {
    const pintar = [];
    const avisos = {};
    CAPAS_POR_AREA.forEach(({ capa, dialog, zoomMin }) => {
        avisos[capa] = "";
        if (!encendidas[capa] || zoom < zoomMin) return;
        if (capa === "clientes" && soloDeRutas) {
            avisos[capa] = "solo de rutas encendidas";
            return;
        }
        const delTipo = nodos.filter((n) => n.dialog === dialog && n.coords?.lat != null && n.coords?.lng != null);
        if (!delTipo.length) {
            avisos[capa] = truncado ? "acerca el mapa" : "sin datos";
            return;
        }
        pintar.push(...delTipo.filter((n) => !permitida(n.key)));
    });
    return { pintar, avisos };
};

const texto = (etiqueta, contenido) => {
    const el = document.createElement(etiqueta);
    el.textContent = contenido;
    return el;
};

const globoCliente = (nodo) => {
    const div = document.createElement("div");
    const id = nodo.properties?.client_id;
    div.appendChild(texto("b", `Cliente #${id}`));
    div.appendChild(document.createElement("br"));
    const liga = texto("a", "Abrir ficha");
    liga.href = `/cliente/editar/${encodeURIComponent(id)}`;
    liga.target = "_blank";
    liga.rel = "noopener";
    div.appendChild(liga);
    return div;
};

const globoPoste = (nodo, nombreDeRuta) => {
    const div = document.createElement("div");
    div.appendChild(texto("b", nodo.name || `Poste #${nodo.id}`));
    const rutas = (Array.isArray(nodo.layers) ? nodo.layers : []).filter((r) => r != null);
    div.appendChild(document.createElement("br"));
    div.appendChild(
        texto("span", rutas.length ? `Sirve a: ${rutas.map((r) => nombreDeRuta(r) || `ruta #${r}`).join(", ")}` : "Sin cajas ni rutas ligadas")
    );
    return div;
};

export const crearCapaPorArea = (L, map, { pedir, encendidas, permitida, soloDeRutas, nombreDeRuta, avisar }) => {
    const grupo = L.layerGroup().addTo(map);
    let espera = null;
    let turno = 0;
    let ultimo = null; // última respuesta, para repintar sin volver a pedir

    const activas = () => CAPAS_POR_AREA.filter((c) => encendidas()[c.capa] && map.getZoom() >= c.zoomMin);

    const marcador = (nodo) => {
        const punto = [Number(nodo.coords.lat), Number(nodo.coords.lng)];
        if (nodo.dialog === "client") {
            return L.circleMarker(punto, { radius: 5, weight: 1, color: "#FFFFFF", fillColor: nodo.color, fillOpacity: 1 })
                .bindPopup(() => globoCliente(nodo));
        }
        const icon = L.divIcon({
            className: "mapared-poste-area",
            iconSize: [9, 9],
            html: `<span style="display:block;width:9px;height:9px;background:${AZUL_POSTE};border:1px solid #fff;"></span>`,
        });
        return L.marker(punto, { icon, keyboard: false }).bindPopup(() => globoPoste(nodo, nombreDeRuta));
    };

    const pintar = () => {
        const { pintar: nodos, avisos } = seleccionarPorArea({
            nodos: ultimo?.nodes ?? [],
            truncado: !!ultimo?.truncated,
            zoom: map.getZoom(),
            encendidas: encendidas(),
            permitida,
            soloDeRutas: soloDeRutas(),
        });
        grupo.clearLayers();
        nodos.forEach((n) => marcador(n).addTo(grupo));
        Object.entries(avisos).forEach(([capa, aviso]) => avisar(capa, ultimo ? aviso : ""));
    };

    const cargar = async () => {
        const mio = ++turno;
        if (!activas().length) {
            ultimo = null;
            pintar();
            return;
        }
        const data = await pedir(map.getBounds(), Math.round(map.getZoom()));
        if (mio !== turno) return; // llegó tarde: se movió o se apagó
        ultimo = data ?? null;
        pintar();
        if (!data) activas().forEach((c) => avisar(c.capa, "no se pudo cargar"));
    };

    const actualizar = () => {
        clearTimeout(espera);
        espera = setTimeout(cargar, 300);
    };
    map.on("moveend", actualizar);

    return { actualizar, repintar: pintar };
};
