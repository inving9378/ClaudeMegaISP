// #2781 — raquetas (reserva de fibra) sobre las troncales del mapa: dibujo, alta, edición, arrastre y borrado con Deshacer.
// Solo muestra y guarda lo que entrega la API (#2796–#2798); no calcula distancias de cajas.
import { reactive, ref } from "vue";
import { htmlRaqueta, htmlGrupo, puntosDeLinea, puntoEnLinea, posicionMasCercana, ZOOM_POSICION, ZOOM_AGRUPAR } from "./capaRaquetas";
import { marcadoresPorLotes } from "./marcadoresPorLotes";

const BASE = "/mapa-red/api";
// #3079: con toda la red encendida (miles de troncales) una sola URL con todos los ids daba 414 y no salía ninguna
// raqueta; se piden por lotes que caben en la URL y en el tope del servidor (500 ids por petición).
export const IDS_POR_PETICION = 400;

export const useRaquetasMapa = ({ L, getMap, rutasDibujadas, encendida, notify, puedeEditar }) => {
    const datos = reactive({}); // rutaId => {cable_id, largo_geometrico_m, raquetas[]}
    const sel = ref(null); // {rutaId, cableId, largo, raqueta}
    const posArrastre = ref(null);
    const guardando = ref(false);
    const error = ref("");
    let grupo = null;
    let pintando = 0;

    const rutas = () => rutasDibujadas().filter((l) => l.properties?.dialog === "route" && l.properties?.id != null);
    const lineaDe = (rutaId) => rutas().find((l) => Number(l.properties.id) === Number(rutaId));
    const puntosDe = (rutaId) => { const l = lineaDe(rutaId); return l ? puntosDeLinea(l.getLatLngs()) : []; };

    const cargar = async () => {
        const ids = rutas().map((l) => l.properties.id);
        if (!ids.length || !encendida()) { Object.keys(datos).forEach((k) => delete datos[k]); return pintar(); }
        const peticion = ++pintando;
        try {
            const partes = await Promise.all(marcadoresPorLotes(ids, IDS_POR_PETICION).map((lote) =>
                window.axios.get(`${BASE}/rutas/raquetas`, { params: { ids: lote.join(",") } })));
            if (peticion !== pintando) return;
            Object.keys(datos).forEach((k) => delete datos[k]);
            partes.forEach((r) => Object.assign(datos, r.data ?? {}));
        } catch { /* sin raquetas: el mapa queda como siempre */ }
        pintar();
    };

    const limpiar = () => { if (grupo) { grupo.clearLayers(); } };

    const pintar = () => {
        const map = getMap();
        if (!map) return;
        if (!grupo) grupo = L.layerGroup();
        limpiar();
        if (!encendida()) { if (map.hasLayer(grupo)) map.removeLayer(grupo); return; }
        if (!map.hasLayer(grupo)) grupo.addTo(map);
        const zoom = map.getZoom();
        const lista = Object.entries(datos).map(([rutaId, d]) => ({ rutaId, d }));
        if (sel.value && !sel.value.raqueta.id) lista.push({ rutaId: sel.value.rutaId, d: { cable_id: sel.value.cableId, largo_geometrico_m: sel.value.largo, raquetas: [] }, borrador: sel.value.raqueta });
        lista.forEach(({ rutaId, d, borrador }) => {
            const pts = puntosDe(rutaId);
            if (pts.length < 2) return;
            const todas = [...(d.raquetas ?? []), ...(borrador ? [borrador] : [])];
            if (todas.length > 1 && zoom < ZOOM_AGRUPAR && !(sel.value && Number(sel.value.rutaId) === Number(rutaId))) {
                const c = puntoEnLinea(pts, todas[0].posicion_m, d.largo_geometrico_m);
                L.marker(c, { icon: L.divIcon({ className: "", html: htmlGrupo(todas.length), iconSize: [26, 26], iconAnchor: [13, 13] }), keyboard: false })
                    .on("click", () => map.setView(c, ZOOM_AGRUPAR + 1)).addTo(grupo);
                return;
            }
            todas.forEach((r) => {
                const sele = !!sel.value && Number(sel.value.rutaId) === Number(rutaId) && (sel.value.raqueta.id ?? "nueva") === (r.id ?? "nueva");
                const p = puntoEnLinea(pts, sele ? Number(sel.value.raqueta.posicion_m) : r.posicion_m, d.largo_geometrico_m);
                const m = L.marker(p, {
                    draggable: puedeEditar() && sele,
                    keyboard: false,
                    zIndexOffset: sele ? 600 : 400,
                    icon: L.divIcon({ className: "", html: htmlRaqueta({ largo: sele ? sel.value.raqueta.largo_m : r.largo_m, posicion: sele ? sel.value.raqueta.posicion_m : r.posicion_m, seleccionada: sele, conPosicion: zoom >= ZOOM_POSICION }), iconSize: [26, 50], iconAnchor: [13, 37] }),
                });
                m.on("click", (e) => { L.DomEvent.stopPropagation(e); abrir(rutaId, r); });
                m.on("drag", (e) => {
                    const pos = posicionMasCercana(pts, e.target.getLatLng(), d.largo_geometrico_m);
                    e.target.setLatLng(puntoEnLinea(pts, pos, d.largo_geometrico_m));
                    posArrastre.value = pos;
                    sel.value.raqueta = { ...sel.value.raqueta, posicion_m: pos };
                });
                m.addTo(grupo);
            });
        });
    };

    const abrir = (rutaId, raqueta) => {
        error.value = "";
        posArrastre.value = null;
        const d = datos[rutaId] ?? { cable_id: null, largo_geometrico_m: 0 };
        sel.value = { rutaId, cableId: d.cable_id, largo: d.largo_geometrico_m, raqueta: { ...raqueta } };
        pintar();
    };

    const cerrar = () => { sel.value = null; posArrastre.value = null; error.value = ""; pintar(); };

    // «Agregar raqueta» desde el clic derecho: nace en el punto del clic, con largo 0, y abre el formulario.
    const agregar = async (rutaId, latlng) => {
        if (!puedeEditar()) return notify({ type: "info", message: "No tienes permiso para editar cajas y troncales." });
        const pts = puntosDe(rutaId);
        let d = datos[rutaId];
        let largo = d?.largo_geometrico_m;
        if (!d) {
            try { const r = await window.axios.post(`${BASE}/rutas/${rutaId}/cable`); datos[rutaId] = d = { cable_id: r.data.cable_id, largo_geometrico_m: r.data.largo_geometrico_m, raquetas: [] }; largo = d.largo_geometrico_m; }
            catch (e) { return notify({ type: "negative", message: e.response?.data?.message || e.response?.data?.errors?.ruta_id?.[0] || "No se pudo preparar la troncal." }); }
        }
        const pos = latlng ? posicionMasCercana(pts, latlng, largo) : Math.round(largo / 2);
        abrir(rutaId, { id: null, posicion_m: pos, largo_m: 0, nota: null });
    };

    // #2836: desde la lista de la Entrada — centra el mapa en la raqueta y abre su panel.
    const centrar = (rutaId, raqueta) => {
        const map = getMap();
        const pts = puntosDe(rutaId);
        if (!map || pts.length < 2) return notify({ type: "info", message: "La troncal no está dibujada en el mapa." });
        const d = datos[rutaId] ?? { cable_id: null, largo_geometrico_m: 0 };
        map.setView(puntoEnLinea(pts, raqueta.posicion_m, d.largo_geometrico_m), Math.max(map.getZoom(), ZOOM_AGRUPAR + 1));
        abrir(rutaId, raqueta);
    };

    const mover = (pos) => { if (sel.value) { sel.value.raqueta = { ...sel.value.raqueta, posicion_m: Number(pos) || 0 }; pintar(); } };

    const mensaje = (e) => e.response?.data?.message || Object.values(e.response?.data?.errors ?? {})[0]?.[0] || "No se pudo guardar la raqueta.";

    const guardar = async (form) => {
        if (!sel.value) return;
        if (!(Number(form.largo_m) > 0)) { error.value = "El largo de la raqueta debe ser mayor que 0."; return; }
        guardando.value = true; error.value = "";
        const { rutaId, cableId, raqueta } = sel.value;
        const cuerpo = { posicion_m: Number(form.posicion_m), largo_m: Number(form.largo_m), nota: form.nota };
        try {
            if (raqueta.id) await window.axios.put(`${BASE}/cables/${cableId}/raquetas/${raqueta.id}`, cuerpo);
            else await window.axios.post(`${BASE}/cables/${cableId}/raquetas`, cuerpo);
            sel.value = null;
            notify({ type: "positive", message: "Raqueta guardada" });
            await recargarTrasCambio(rutaId);
        } catch (e) { error.value = mensaje(e); } finally { guardando.value = false; }
    };

    const eliminar = async () => {
        if (!sel.value) return;
        const { rutaId, cableId, raqueta } = sel.value;
        if (!raqueta.id) return cerrar();
        const copia = { posicion_m: Number(raqueta.posicion_m), largo_m: Number(raqueta.largo_m), nota: raqueta.nota ?? null };
        try {
            await window.axios.delete(`${BASE}/cables/${cableId}/raquetas/${raqueta.id}`);
            sel.value = null;
            await recargarTrasCambio(rutaId);
            notify({ type: "info", message: "Raqueta eliminada", timeout: 6000, actions: [{ label: "Deshacer", color: "white", handler: async () => {
                try { await window.axios.post(`${BASE}/cables/${cableId}/raquetas`, copia); await recargarTrasCambio(rutaId); } catch (e) { notify({ type: "negative", message: mensaje(e) }); }
            } }] });
        } catch (e) { error.value = mensaje(e); }
    };

    const recargarTrasCambio = async (rutaId) => {
        await cargar();
        // Las distancias de las cajas se recalculan sin recargar el mapa: las pantallas de caja abiertas se refrescan.
        window.dispatchEvent(new CustomEvent("mapared:raquetas-cambiaron", { detail: { rutaId } }));
    };

    return { sel, posArrastre, guardando, error, cargar, pintar, agregar, centrar, mover, guardar, eliminar, cerrar };
};
