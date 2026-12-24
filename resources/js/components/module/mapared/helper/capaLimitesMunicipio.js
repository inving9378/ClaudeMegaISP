// #3196 — capa «Municipios»: límites oficiales del INEGI (GET /mapa-red/api/limites/municipios). Solo se pide
// lo que cabe en la vista; va debajo de zonas, rutas y puntos, y no recibe clics.

export const CAPA_LIMITES_MUNICIPIO = Object.freeze({
    key: "limitesMunicipio",
    label: "Municipios",
    icon: "mdi-map-outline",
    dialogs: [],
});

// Debajo de «Cobertura vendible» (380) y de las zonas (390).
const PANE = Object.freeze({ nombre: "limitesMunicipio", zIndex: 370 });
const ESTILO = Object.freeze({ color: "#1E88E5", weight: 1, fillColor: "#1E88E5", fillOpacity: 0.05 });
const ZOOM_ETIQUETAS = 11;

export const crearCapaLimitesMunicipio = (L, map, avisar = () => {}) => {
    const pane = map.getPane(PANE.nombre) || map.createPane(PANE.nombre);
    pane.style.zIndex = String(PANE.zIndex);
    pane.style.pointerEvents = "none";
    const grupo = L.layerGroup();
    let fuente = null;
    let pedido = 0;
    let espera = null;

    const quitarFuente = () => {
        if (fuente) map.attributionControl?.removeAttribution(fuente);
        fuente = null;
    };

    const cargar = async () => {
        const turno = ++pedido;
        const b = map.getBounds();
        const zoom = Math.round(map.getZoom());
        const limitar = (v, m) => Math.max(-m, Math.min(m, v));
        let data;
        try {
            ({ data } = await axios.get("/mapa-red/api/limites/municipios", {
                params: {
                    sur: limitar(b.getSouth(), 90),
                    norte: limitar(b.getNorth(), 90),
                    oeste: limitar(b.getWest(), 180),
                    este: limitar(b.getEast(), 180),
                    zoom,
                },
            }));
        } catch (e) {
            if (turno === pedido) avisar("no se pudo cargar");
            return;
        }
        if (turno !== pedido || !map.hasLayer(grupo)) return; // llegó tarde: se movió o se apagó
        grupo.clearLayers();
        quitarFuente();
        if (!data.hay_datos) {
            avisar("sin datos importados");
            return;
        }
        fuente = data.fuente;
        map.attributionControl?.addAttribution(fuente);
        avisar(data.truncado ? "acerca el mapa para ver todos" : "");
        L.geoJSON(data, {
            pane: PANE.nombre,
            interactive: false,
            style: () => ESTILO,
            onEachFeature: (f, capa) => {
                if (zoom < ZOOM_ETIQUETAS) return;
                const texto = document.createElement("span");
                texto.textContent = f.properties.nombre;
                capa.bindTooltip(texto, { permanent: true, direction: "center", pane: PANE.nombre });
            },
        }).addTo(grupo);
    };

    const alMover = () => {
        clearTimeout(espera);
        espera = setTimeout(cargar, 300);
    };

    return {
        poner(encendida) {
            clearTimeout(espera);
            map.off("moveend", alMover);
            if (encendida) {
                grupo.addTo(map);
                map.on("moveend", alMover);
                cargar();
                return;
            }
            pedido++;
            grupo.clearLayers();
            map.removeLayer(grupo);
            quitarFuente();
            avisar("");
        },
    };
};
