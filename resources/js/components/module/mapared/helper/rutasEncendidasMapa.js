// #1947 — «Rutas encendidas» en el mapa principal: la ruta completa (arriba hasta la OLT, abajo hasta la última caja)
// de cada puerto encendido en «Dispositivos y conexiones» (#1898) sigue visible al cerrar el modal.
// Lógica pura (sin Vue) en la primera mitad, para poder probarla en Node; la capa Leaflet va debajo.
import { TOPE_RUTAS_FIJAS, AVISO_TOPE, refDeRuta, urlDeRuta } from "./rutasFijas";
import { clavesDeRuta, puntosDeRuta, clientesDeRuta, rutaFiltraClientes } from "./permitidoMapa";
import { OPCIONES_ETIQUETA_CAJA, ajusteDentro } from "./etiquetasMapa";

export const PALETA_RUTAS = ["#f59e0b", "#06b6d4", "#a855f7", "#22c55e", "#ec4899", "#3b82f6", "#84cc16", "#14b8a6", "#f97316", "#8b5cf6", "#0ea5e9", "#d946ef"];
export const PANE_RUTAS = "mapared-rutas";
export const PREFIJO_CLAVE = "mapared-rutas-fijas:";

/** «splitter-port-in-123» → «Splitter · puerto in #123». */
export const etiquetaDeElemento = (elementId) => {
    const r = refDeRuta(elementId);
    if (r?.tipo === "caja") return `Caja #${r.ref}`;
    if (r?.tipo === "hilo") return `Hilo #${r.ref}`;
    if (r?.tipo === "hilos") return `Buffer · ${r.ref.split(",").length} hilos`;
    if (r?.tipo === "zona") return `Zona PON · puerto #${r.ref}`;
    const m = /^([a-z_]+)-port-([a-z]+)-(\d+)$/i.exec(String(elementId ?? ""));
    if (!m) return `Puerto ${r?.ref ?? "?"}`;
    const tipo = m[1].charAt(0).toUpperCase() + m[1].slice(1).replace(/_/g, " ");
    return `${tipo} · puerto ${m[2]} #${m[3]}`;
};

export const textoClientes = (n, motivo) => (n > 0 ? `${n} ${n === 1 ? "cliente" : "clientes"}` : `0 clientes ligados${motivo ? ` (${motivo})` : ""}`);

/** Con la respuesta del servidor el nombre mejora: la zona se llama por su código, y se dice de qué OLT sale. */
export const etiquetaConDatos = (elementId, datos) => {
    const base = refDeRuta(elementId)?.tipo === "zona" && datos?.zona ? `Zona ${datos.zona}` : etiquetaDeElemento(elementId);
    const o = datos?.origen;
    return o?.olt ? `${base} · ${o.olt}${o.puerto != null ? ` PON ${o.puerto}` : ""}` : base;
};
/**
 * #2090 — lo que dice el cuadro de una ruta. Si la ruta se corta por datos incompletos (`avisos`), «0 clientes» sería
 * falso: no se sabe a cuántos llega.
 */
export const ramasSinDato = (datos) => (datos?.avisos ?? []).reduce((s, a) => s + (a.ramas ?? 0), 0);
export const notaDeRuta = (datos) => {
    const total = datos?.total_clientes ?? 0;
    const ramas = ramasSinDato(datos);
    if (ramas) {
        const corte = `${ramas} ${ramas === 1 ? "rama cortada" : "ramas cortadas"} por falta de datos`;
        return total ? `${textoClientes(total)}${notaEnMapa(datos)} y puede haber más: ${corte}` : `No se sabe cuántos clientes: ${corte}`;
    }
    const sinLigar = datos?.cajas?.some((c) => c.ultima && c.sin_clientes_motivo);
    return textoClientes(total, sinLigar ? "sin enlaces ni nomenclatura ligados" : null) + notaEnMapa(datos);
};

/** #2152 — si no todos los clientes contados se pueden pintar (sin ubicación o sin identificar), se dice cuántos sí. */
export function notaEnMapa(datos) {
    const total = datos?.total_clientes ?? 0;
    const pintables = datos?.clientes_mapa?.length;
    return total > 0 && pintables !== undefined && pintables < total ? ` · ${pintables} con ubicación en el mapa` : "";
}

// #2186 — clientes sin ubicación de cada ruta (solo con permiso propio: la lista lleva nombres).
export const PERMISO_SIN_UBICACION = "mapa_red.clientes_sin_ubicacion.ver";
export const urlSinUbicacion = (elementId) => urlDeRuta(elementId)?.replace("/rutas-encendidas/", "/rutas-sin-ubicacion/") ?? null;
const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (m) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[m]));

/** HTML del bloque bajo la fila de una ruta. `sin` = respuesta del servidor, `false` si falló; vacío si no hay clientes. */
export function bloqueSinUbicacion(elementId, sin, abierta) {
    if (sin === false) return '<div class="mapared-rutas-enc__sin">No se pudo consultar los clientes sin ubicación.</div>';
    if (!sin?.total_clientes) return "";
    const n = sin.sin_ubicacion;
    const aparte = sin.sin_identificar ? ` · ${sin.sin_identificar} sin ficha identificada` : "";
    let h = `<div class="mapared-rutas-enc__sin"><span>${n} sin ubicación${aparte}</span>`;
    if (n) {
        h += `<a href="#" data-lista="${esc(elementId)}">${abierta ? "Ocultar" : "Ver lista"}</a>` +
            `<a href="${esc(urlSinUbicacion(elementId))}?formato=csv" data-csv="1" data-spa-skip download>CSV</a>`;
    }
    h += "</div>";
    if (n && abierta) {
        h += '<ul class="mapared-rutas-enc__lista">' +
            sin.clientes.map((c) => `<li><b>${esc(c.numero)}</b> ${esc(c.nombre)}<small>${esc(c.caja)}</small></li>`).join("") + "</ul>";
    }
    return h;
}

export const textoConteo = (n) => `${n} ${n === 1 ? "encendida" : "encendidas"} (máx. ${TOPE_RUTAS_FIJAS})`;

/** Todas las listas guardadas del usuario (una por site): [{clave, ids}]. */
export const leerListasDelUsuario = (almacen, usuarioId) => {
    const pref = `${PREFIJO_CLAVE}${usuarioId ?? "anon"}:`;
    const out = [];
    try {
        for (let i = 0; i < (almacen?.length ?? 0); i++) {
            const k = almacen.key(i);
            if (!k || !k.startsWith(pref)) continue;
            const v = JSON.parse(almacen.getItem(k) ?? "[]");
            if (Array.isArray(v)) out.push({ clave: k, ids: v.filter((x) => typeof x === "string" && x) });
        }
    } catch (e) {
        /* sin almacenamiento: no hay persistencia, solo sesión */
    }
    return out;
};

/** Quita un id de todas las listas del usuario. Devuelve cuántas listas cambió. */
export const quitarDeListas = (almacen, usuarioId, elementId) => {
    let n = 0;
    for (const { clave, ids } of leerListasDelUsuario(almacen, usuarioId)) {
        if (!ids.includes(elementId)) continue;
        try {
            almacen.setItem(clave, JSON.stringify(ids.filter((x) => x !== elementId)));
            n++;
        } catch (e) {
            /* ignora */
        }
    }
    return n;
};

/** Qué tramos conviene tener dibujados: los que cruzan la vista (con margen). bounds = [[s,w],[n,e]]. */
export const tramoVisible = (b, vista) => !!b && !(b[1][0] < vista[0][0] || b[0][0] > vista[1][0] || b[1][1] < vista[0][1] || b[0][1] > vista[1][1]);
export const limitesDe = (coords) => {
    let s = 90, w = 180, n = -90, e = -180;
    for (const [la, ln] of coords) { if (la < s) s = la; if (la > n) n = la; if (ln < w) w = ln; if (ln > e) e = ln; }
    return [[s, w], [n, e]];
};

// ---------------------------------------------------------------------------------------------
// Capa Leaflet + panel flotante.
// opciones: { axios, almacen, usuarioId, aviso(texto), alCambiar(ids) , oscuro() }
export function crearCapaRutasEncendidas(L, map, opciones) {
    const { axios, aviso, oscuro } = opciones;
    const rutas = new Map(); // elementId -> {id, etiqueta, color, datos, lineas:[{linea,bounds,puesta}], cajas, bounds}
    let usados = 0;
    let control = null;
    let cont = null;
    let renderer = null;

    const grupo = L.layerGroup().addTo(map);
    const grupoCajas = L.layerGroup().addTo(map);

    const pintarPanel = () => {
        if (!cont) return;
        const ocultar = rutas.size === 0;
        cont.style.display = ocultar ? "none" : "block";
        if (ocultar) { cont.innerHTML = ""; return; }
        const oscuroOn = !!oscuro?.();
        // Sin reasignar className: se perdería «leaflet-control» y el minimapa taparía «Apagar».
        cont.classList.add("mapared-rutas-enc");
        cont.classList.toggle("mapared-rutas-enc--oscuro", oscuroOn);
        let h = `<div class="mapared-rutas-enc__titulo">💡 Rutas encendidas <small>${textoConteo(rutas.size)}</small></div>`;
        rutas.forEach((r) => {
            const d = r.datos;
            const nota = r.cargando ? "calculando…" : r.error ? r.motivo || "sin ruta" : notaDeRuta(d);
            const detalle = ramasSinDato(d) ? ` title="${esc(d.avisos.map((a) => a.motivo).join(" "))}"` : "";
            h += `<div class="mapared-rutas-enc__fila"><span class="mapared-rutas-enc__color" style="background:${r.color}"></span>` +
                `<a href="#" data-centrar="${esc(r.id)}" class="mapared-rutas-enc__nombre" title="Centrar el mapa en esta ruta">${esc(r.etiqueta)}<small${detalle}>${esc(nota)}</small></a>` +
                `<a href="#" data-apagar="${esc(r.id)}" class="mapared-rutas-enc__apagar" title="Apagar esta ruta">Apagar</a></div>`;
            if (opciones.puedeSinUbicacion?.()) h += bloqueSinUbicacion(r.id, r.sin, r.listaAbierta);
        });
        if (rutas.size > 1) h += '<a href="#" data-apagar-todas="1" class="mapared-rutas-enc__todas">Apagar todas</a>';
        cont.innerHTML = h;
    };

    const montarPanel = () => {
        if (control) return;
        const Ctl = L.Control.extend({
            // #2186 — abajo a la izquierda crece hacia arriba; arriba a la derecha quedaba cortado bajo «Capas».
            options: { position: "bottomleft" },
            onAdd() {
                cont = L.DomUtil.create("div", "mapared-rutas-enc");
                cont.style.display = "none";
                L.DomEvent.disableClickPropagation(cont);
                L.DomEvent.disableScrollPropagation(cont);
                cont.addEventListener("click", (e) => {
                    const a = e.target.closest("a");
                    if (!a || a.dataset.csv) return; // el CSV lo descarga el navegador
                    e.preventDefault();
                    if (a.dataset.apagarTodas) apagarTodas();
                    else if (a.dataset.apagar !== undefined) apagar(a.dataset.apagar);
                    else if (a.dataset.centrar !== undefined) centrar(a.dataset.centrar);
                    else if (a.dataset.lista !== undefined) alternarLista(a.dataset.lista);
                });
                return cont;
            },
        });
        control = new Ctl();
        control.addTo(map);
    };

    const alternarLista = (elementId) => {
        const r = rutas.get(elementId);
        if (!r) return;
        r.listaAbierta = !r.listaAbierta;
        pintarPanel();
    };

    // #2186 — se pide una vez por ruta, ya calculada y solo con permiso.
    const cargarSinUbicacion = async (r) => {
        if (r.sin !== undefined || !r.datos?.total_clientes || !opciones.puedeSinUbicacion?.()) return;
        r.sin = null;
        try {
            r.sin = (await axios.get(urlSinUbicacion(r.id))).data;
        } catch (e) {
            r.sin = false;
        }
        if (rutas.get(r.id) === r) pintarPanel();
    };
    /** Los permisos llegan después de montar el mapa: al tenerlos se completa lo ya encendido. */
    const revisarSinUbicacion = () => { pintarPanel(); rutas.forEach(cargarSinUbicacion); };

    // #2048 — qué elementos del árbol tocan las rutas encendidas y si alguna sigue sin respuesta.
    const avisarElementos = () => {
        const todas = [...rutas.values()];
        opciones.alCambiarElementos?.({
            claves: [...new Set(todas.flatMap((r) => clavesDeRuta(r.datos)))],
            puntos: Object.assign({}, ...todas.map((r) => puntosDeRuta(r.datos))),
            cargando: todas.some((r) => r.cargando),
            clientes: Object.assign({}, ...todas.map((r) => clientesDeRuta(r.datos))),
            hayRutas: todas.some(rutaFiltraClientes),
        });
    };

    // Solo se dibuja lo que cruza la vista: fuera de ella la línea no está en el DOM y su animación no corre.
    const refrescarVisibles = () => {
        const v = map.getBounds().pad(0.25);
        const vista = [[v.getSouth(), v.getWest()], [v.getNorth(), v.getEast()]];
        rutas.forEach((r) => {
            (r.lineas ?? []).forEach((t) => {
                const debe = tramoVisible(t.bounds, vista);
                if (debe && !t.puesta) { t.linea.addTo(grupo); t.puesta = true; }
                else if (!debe && t.puesta) { grupo.removeLayer(t.linea); t.puesta = false; }
            });
        });
    };

    // #2048 — la etiqueta abierta (cursor o caja seleccionada) se corre lo necesario para quedar dentro del mapa.
    const meterDentro = (halo) => {
        const el = halo.getTooltip()?.isOpen() ? halo.getTooltip().getElement() : null;
        if (!control || !el) return; // la capa ya se destruyó o la etiqueta ya se cerró
        el.style.marginLeft = ""; el.style.marginTop = "";
        const { dx, dy } = ajusteDentro(el.getBoundingClientRect(), map.getContainer().getBoundingClientRect());
        const base = window.getComputedStyle(el);
        if (dx) el.style.marginLeft = `${parseFloat(base.marginLeft || 0) + dx}px`;
        if (dy) el.style.marginTop = `${parseFloat(base.marginTop || 0) + dy}px`;
    };

    const quitarDibujo = (r) => {
        (r.lineas ?? []).forEach((t) => { if (t.puesta) grupo.removeLayer(t.linea); });
        (r.marcas ?? []).forEach((m) => grupoCajas.removeLayer(m));
        r.lineas = []; r.marcas = [];
    };

    const dibujar = (r) => {
        const d = r.datos;
        if (!renderer) {
            // #2061 — pane propio: las hormigas quedan encima de los cables del mapa base, sin atrapar sus clics.
            let pane = map.getPane?.(PANE_RUTAS);
            if (!pane && map.createPane) {
                pane = map.createPane(PANE_RUTAS);
                pane.style.zIndex = 410;
                pane.style.pointerEvents = "none";
            }
            renderer = L.svg({ padding: 0.4, ...(pane ? { pane: PANE_RUTAS } : {}) }).addTo(map);
        }
        r.lineas = (d.tramos ?? []).filter((t) => (t.coords ?? []).length >= 2).map((t) => ({
            linea: L.polyline(t.coords, { renderer, color: r.color, weight: 5, opacity: 0.95, interactive: false, className: "enlace-fibra ruta-encendida" }),
            bounds: limitesDe(t.coords), puesta: false,
        }));
        r.marcas = [];
        const todos = (d.tramos ?? []).flatMap((t) => t.coords);
        (d.cajas ?? []).forEach((c) => {
            const pos = [c.posicion.lat, c.posicion.lng];
            todos.push(pos);
            if (c.ultima) {
                const txt = !c.clientes && ramasSinDato(d) ? "ruta cortada por falta de datos"
                    : textoClientes(c.clientes, c.sin_clientes_motivo ? "sin enlaces de servicio ni nomenclatura ligados" : null);
                const halo = L.circleMarker(pos, { radius: 14, color: r.color, weight: 3, fillColor: r.color, fillOpacity: 0.3, className: "mapared-ultima-caja" });
                halo.bindTooltip(`${esc(c.etiqueta)} · ${esc(txt)}`, { ...OPCIONES_ETIQUETA_CAJA });
                // Se acomoda ya puesta en el mapa.
                halo.on("tooltipopen", () => setTimeout(() => meterDentro(halo), 0));
                // un punto por cliente iluminado (hasta 12 alrededor de la caja)
                const n = Math.min(c.clientes, 12);
                for (let i = 0; i < n; i++) {
                    const ang = (2 * Math.PI * i) / n;
                    const p = map.latLngToLayerPoint(pos);
                    const q = map.layerPointToLatLng(L.point(p.x + Math.cos(ang) * 22, p.y + Math.sin(ang) * 22));
                    const pt = L.circleMarker(q, { radius: 3, color: "#fff", weight: 1, fillColor: r.color, fillOpacity: 1, interactive: false });
                    pt.addTo(grupoCajas); r.marcas.push(pt);
                }
                halo.addTo(grupoCajas); r.marcas.push(halo);
            } else {
                const m = L.circleMarker(pos, { radius: 5, color: r.color, weight: 2, fillColor: "#fff", fillOpacity: 1, interactive: false });
                m.addTo(grupoCajas); r.marcas.push(m);
            }
        });
        r.bounds = todos.length ? L.latLngBounds(todos) : null;
        refrescarVisibles();
    };

    const encender = async (elementId, { centrarAlTerminar = false } = {}) => {
        const id = String(elementId);
        if (rutas.has(id)) return;
        const url = urlDeRuta(id);
        if (!url) return;
        if (rutas.size >= TOPE_RUTAS_FIJAS) { aviso?.(AVISO_TOPE); return; }
        montarPanel();
        const r = { id, etiqueta: etiquetaDeElemento(id), color: PALETA_RUTAS[usados++ % PALETA_RUTAS.length], cargando: true, lineas: [], marcas: [] };
        rutas.set(id, r);
        pintarPanel();
        avisarElementos();
        try {
            r.datos = (await axios.get(url)).data;
            r.etiqueta = etiquetaConDatos(id, r.datos);
        } catch (e) {
            r.error = true;
            r.motivo = "No se pudo consultar la ruta.";
        }
        r.cargando = false;
        if (!rutas.has(id)) return; // la apagaron mientras cargaba
        if (r.datos && ((r.datos.tramos ?? []).length || (r.datos.cajas ?? []).length)) dibujar(r);
        else if (r.datos) { r.error = true; r.motivo = r.datos.motivo || "No hay camino dibujado para esta ruta."; aviso?.(r.motivo); }
        pintarPanel();
        avisarElementos();
        cargarSinUbicacion(r);
        if (centrarAlTerminar) centrar(id);
    };

    const apagar = (elementId) => {
        const r = rutas.get(String(elementId));
        if (!r) return;
        quitarDibujo(r);
        rutas.delete(r.id);
        pintarPanel();
        avisarElementos();
        opciones.alApagar?.(r.id);
    };
    const apagarTodas = () => { [...rutas.keys()].forEach(apagar); usados = 0; };
    const centrar = (elementId) => {
        const r = rutas.get(String(elementId));
        if (r?.bounds) map.fitBounds(r.bounds, { padding: [60, 60], maxZoom: 18 });
        else if (r) aviso?.("Esta ruta no tiene geometría para centrar el mapa.");
    };
    /** Deja encendidas exactamente `ids` entre las que ya conoce la capa (sin tocar las demás). */
    const sincronizar = (ids, { agregadas = [], quitadas = [] } = {}) => { quitadas.forEach(apagar); agregadas.forEach((i) => encender(i)); };

    map.on("moveend zoomend", refrescarVisibles);
    const destruir = () => {
        map.off("moveend zoomend", refrescarVisibles);
        [...rutas.values()].forEach(quitarDibujo);
        rutas.clear();
        map.removeLayer(grupo); map.removeLayer(grupoCajas);
        if (renderer) map.removeLayer(renderer);
        if (control) map.removeControl(control);
        control = cont = renderer = null;
    };
    return { encender, apagar, apagarTodas, centrar, sincronizar, destruir, tiene: (i) => rutas.has(String(i)), total: () => rutas.size, repintarPanel: pintarPanel, revisarSinUbicacion };
}
