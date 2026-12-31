// #1947 — «Rutas encendidas» en el mapa principal: la ruta completa (arriba hasta la OLT, abajo hasta la última caja)
// de cada puerto encendido en «Dispositivos y conexiones» (#1898) sigue visible al cerrar el modal.
// Lógica pura (sin Vue) en la primera mitad, para poder probarla en Node; la capa Leaflet va debajo.
import { TOPE_RUTAS_FIJAS, AVISO_TOPE, refDeRuta, urlDeRuta, puertosDeRuta } from "./rutasFijas";
import { clavesDeRuta, puntosDeRuta, clientesDeRuta, rutaFiltraClientes } from "./permitidoMapa";
import { OPCIONES_ETIQUETA_CAJA, ajusteDentro } from "./etiquetasMapa";
import { resumenRutas, contarRutas, leerApagadas, guardarApagadas, MENSAJES_RUTAS } from "./listaRutasPanel";
import { cargarColoresTamano, tamanoDeCable, paralela, SEPARACION_PX } from "./colorTamano";

export const PALETA_RUTAS = ["#f59e0b", "#06b6d4", "#a855f7", "#22c55e", "#ec4899", "#3b82f6", "#84cc16", "#14b8a6", "#f97316", "#8b5cf6", "#0ea5e9", "#d946ef"];
// #2882 — lamparita (Material Icons, SVG en línea: sin emoji). Apagada: gris y tachada.
const SVG = (d, extra = "") => `<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" focusable="false"><path d="${d}"/>${extra}</svg>`;
const D_LAMPARA = "M9 21c0 .55.45 1 1 1h4c.55 0 1-.45 1-1v-1H9v1zm3-19C8.14 2 5 5.14 5 9c0 2.38 1.19 4.47 3 5.74V17c0 .55.45 1 1 1h6c.55 0 1-.45 1-1v-2.26c1.81-1.27 3-3.36 3-5.74 0-3.86-3.14-7-7-7z";
export const ICONO_LAMPARA = SVG(D_LAMPARA);
export const ICONO_LAMPARA_APAGADA = SVG(D_LAMPARA, '<path d="M3 3l18 18" stroke="currentColor" stroke-width="2" fill="none"/>');
export const PANE_RUTAS = "mapared-rutas";
export const PREFIJO_CLAVE = "mapared-rutas-fijas:";

// #2366 — UNA sola bandera, apagada por defecto: clave MAPARED_RUTAS_DOS_COLORES (config mapared.rutas_dos_colores),
// que llega en <meta name="mapared-rutas-dos-colores">. Apagada, cada ruta se dibuja de un solo color (el de la paleta).
export const rutasDosColores = () =>
    typeof document !== "undefined" && document.querySelector('meta[name="mapared-rutas-dos-colores"]')?.content === "1";
export const COLOR_SIN_DATO = "#9e9e9e";

/**
 * #2366 — colores de un tramo (cable entre dos cajas): el del buffer (por el número de tubo, misma secuencia que el
 * servidor) y el del hilo (el color guardado en el hilo). Se leen del dato real del tramo, nunca se fijan.
 * `cf` = {colorPorNumero, resolverColor} de helpers/coloresFibra (se inyecta: ese módulo importa un JSON).
 * Devuelve {tipo:"dos", buffer, hilo} | {tipo:"sin_dato"} | {tipo:"unico"} (sin información del servidor o hilos mezclados).
 */
export const coloresDeTramo = (t, cf) => {
    if (!cf || !t || !("hilo" in t) || t.mixto) return { tipo: "unico" };
    const { colorPorNumero, resolverColor } = cf;
    const tubo = Number(t.hilo?.tubo);
    const hilo = t.hilo?.color ? resolverColor(t.hilo.color) : null;
    if (!Number.isFinite(tubo) || tubo < 1 || !hilo) return { tipo: "sin_dato" };
    return { tipo: "dos", buffer: colorPorNumero(tubo).hex, hilo: hilo.hex };
};

/** Luminancia relativa (0 negro … 1 blanco) de un «#rrggbb». */
export const luminancia = (hex) =>
    [1, 3, 5]
        .map((i) => parseInt(String(hex).slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
        .reduce((s, c, i) => s + c * [0.2126, 0.7152, 0.0722][i], 0);

/**
 * #3265 — color de las rayas animadas de un par {buffer, hilo}: el del buffer; si es igual al del hilo serían
 * invisibles, así que van en blanco, u oscuras si el hilo es claro (blanco, amarillo, gris).
 */
export const colorDeRayas = ({ buffer, hilo }) => {
    if (String(buffer).toLowerCase() !== String(hilo).toLowerCase()) return buffer;
    return luminancia(hilo) > 0.45 ? "#212121" : "#ffffff";
};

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
/** #2477 — dónde se detiene la ruta: «Caja X (hilo N): motivo». Vacío si no hay detalle. */
export const detalleCortes = (datos) =>
    (datos?.avisos ?? []).flatMap((a) => (a.detalle ?? []).map((d) => `${d.caja ?? "caja sin identificar"}${d.hilo_id ? ` (hilo #${d.hilo_id})` : ""}: ${a.motivo}`));
/** #2477 — «N cajas tocadas · M clientes alcanzados» de una ruta ya calculada. */
export const resumenDeRuta = (datos) => {
    const c = datos?.resumen?.cajas ?? datos?.cajas?.length ?? 0;
    const n = datos?.resumen?.clientes ?? datos?.total_clientes ?? 0;
    // #2685 — lo que no es seguro o no se ve se dice: cajas por fusión en caja sin corte y cajas sin posición.
    const inf = datos?.resumen?.cajas_inferidas ?? 0;
    const sinPos = datos?.resumen?.cajas_sin_posicion ?? 0;
    const extra = [
        inf ? `${inf} por fusión sin corte registrado` : null,
        sinPos ? `${sinPos} sin ubicación en el mapa (no se dibuja${sinPos === 1 ? "" : "n"})` : null,
    ].filter(Boolean);
    return `${c} ${c === 1 ? "caja tocada" : "cajas tocadas"}${extra.length ? ` (${extra.join(", ")})` : ""} · ${n} ${n === 1 ? "cliente alcanzado" : "clientes alcanzados"}`;
};
/**
 * #2653 — lo que contesta `encender` a quien la pidió (la barra «Ruta de un cliente»): si quedó dibujada o por qué no,
 * y hasta qué caja llegó. `r` = la ruta de la capa; `ya` = ya estaba encendida.
 */
export const resultadoDeRuta = (r, { ya = false } = {}) => {
    if (!r) return { estado: "apagada", motivo: "La ruta se apagó antes de terminar." };
    if (r.cargando) return { estado: "cargando", motivo: "La ruta todavía se está trazando." };
    const cajas = r.datos?.cajas ?? [];
    const ultimo = (cajas.find((c) => c.ultima) ?? cajas[cajas.length - 1])?.etiqueta ?? null;
    if (r.error) return { estado: "sin_camino", motivo: r.motivo, ultimoSalto: ultimo, ya };
    return { estado: "dibujada", ya, centrada: !!r.bounds, ultimoSalto: ultimo, cortes: detalleCortes(r.datos), resumen: resumenDeRuta(r.datos) };
};
/** #2771 — de las ramas cortadas, las que no tienen caja dibujada en el mapa: «(X sin geometría visible)». */
export const sinGeometria = (datos) => {
    const n = datos?.cortes?.sin_geometria ?? 0;
    return n > 0 ? ` (${n} sin geometría visible)` : "";
};
/** `sinDetalle` (#2509): el panel ya lista los cortes caja por caja, así que la nota no repite «— caja (+N más)». */
export const notaDeRuta = (datos, { sinDetalle = false } = {}) => {
    const total = datos?.total_clientes ?? 0;
    const ramas = ramasSinDato(datos);
    if (ramas) {
        const det = sinDetalle ? [] : detalleCortes(datos);
        const corte = `${ramas} ${ramas === 1 ? "rama cortada" : "ramas cortadas"} por falta de datos${sinGeometria(datos)}${det.length ? ` — ${det[0]}${det.length > 1 ? ` (+${det.length - 1} más)` : ""}` : ""}`;
        return total ? `${textoClientes(total)}${notaEnMapa(datos)} y puede haber más: ${corte}` : `No se sabe cuántos clientes: ${corte}`;
    }
    const sinLigar = datos?.cajas?.some((c) => c.ultima && c.sin_clientes_motivo);
    return textoClientes(total, sinLigar ? "sin enlaces ni nomenclatura ligados" : null) + notaEnMapa(datos);
};

// #2509 — cortes de una ruta: un icono chico por caja en el mapa (sin texto fijo) y la lista corta en el panel.
export const TOPE_CORTES_VISIBLES = 5;
/** #2511 — texto corto de los motivos sin «:» (SegmentosHilo::SIN_ORDEN y SIN_CAJA_CORTE), que si no saldrían enteros. */
const MOTIVOS_CORTOS = [
    [/^No se puede saber a qué tramo/i, "no se sabe a qué tramo del hilo va la unión"],
    [/^La unión está a medio segmento/i, "unión a medio tramo, sin corte del hilo"],
];
/** «Unión sin corte registrado: el cable pasa…» → «unión sin corte registrado» (lo de antes de los dos puntos). */
export const motivoCorto = (m) => {
    const s = String(m ?? "");
    const fijo = MOTIVOS_CORTOS.find(([re]) => re.test(s));
    if (fijo) return fijo[1];
    const t = s.split(":")[0].trim().replace(/\.$/, "") || "motivo sin registrar";
    return t.charAt(0).toLowerCase() + t.slice(1);
};
/** Cajas donde la ruta se detiene (las marca RutaEncendidaService con `corte_motivo`): [{id, caja, motivo, corto, pos}]. */
export const cortesDeRuta = (datos) =>
    (datos?.cajas ?? []).filter((c) => c.corte_motivo).map((c) => ({
        id: c.id, caja: c.etiqueta || `Caja ${c.id}`, motivo: c.corte_motivo, corto: motivoCorto(c.corte_motivo),
        pos: c.posicion ? [c.posicion.lat, c.posicion.lng] : null,
    }));
export const textoCortes = (n) => `${n} ${n === 1 ? "corte" : "cortes"}`;
/** Texto del letrero (y del texto alternativo) de un corte. */
export const textoCorte = (corte, ruta) => `Ruta cortada en esta caja: ${corte.corto} · ${corte.caja} · ${ruta}`;
/** HTML del letrero al pasar el cursor o al hacer clic sobre el icono. */
export const letreroCorte = (corte, ruta) =>
    `<b>Ruta cortada en esta caja</b><br>${esc(corte.corto)}<br>${esc(corte.caja)} · <small>${esc(ruta)}</small>`;
/** HTML del bloque de cortes bajo la fila de una ruta: total y hasta 5 renglones («ver todos» abre el resto). */
export function bloqueCortes(elementId, cortes, todos) {
    if (!cortes?.length) return "";
    const ver = todos ? cortes : cortes.slice(0, TOPE_CORTES_VISIBLES);
    let h = `<div class="mapared-rutas-enc__cortes"><b>${textoCortes(cortes.length)}</b>`;
    if (cortes.length > TOPE_CORTES_VISIBLES) {
        h += ` <a href="#" data-cortes="${esc(elementId)}">${todos ? "ver menos" : `ver todos (+${cortes.length - TOPE_CORTES_VISIBLES} más)`}</a>`;
    }
    h += '</div><ul class="mapared-rutas-enc__lista mapared-rutas-enc__lista--cortes">' +
        ver.map((c) => `<li><a href="#" data-ir-corte="${esc(elementId)}" data-caja="${esc(c.id)}" title="Centrar el mapa en esta caja">` +
            `<b>${esc(c.caja)}</b><small>${esc(c.corto)}</small></a></li>`).join("") + "</ul>";
    return h;
}

/** #2152 — si no todos los clientes contados se pueden pintar (sin ubicación o sin identificar), se dice cuántos sí. */
export function notaEnMapa(datos) {
    const total = datos?.total_clientes ?? 0;
    const pintables = datos?.clientes_mapa?.length;
    return total > 0 && pintables !== undefined && pintables < total ? ` · ${pintables} con ubicación en el mapa` : "";
}

// #3036 (E5) — chips por estado de cliente en el panel. Los colores vienen de la fuente única del servidor
// (App\Support\EstadoCliente, en <meta name="mapared-estados-cliente">); aquí no se fija ninguno.
export const catalogoEstados = () => {
    try {
        return typeof document !== "undefined" ? JSON.parse(document.querySelector('meta[name="mapared-estados-cliente"]')?.content || "[]") : [];
    } catch (e) {
        return [];
    }
};
/** Cuántos clientes pintables hay por estado en las rutas dadas (`datos` de cada una). */
export const contarEstados = (listaDatos) => {
    const n = {};
    listaDatos.forEach((d) => (d?.clientes_mapa ?? []).forEach((c) => { n[c.estado] = (n[c.estado] ?? 0) + 1; }));
    return n;
};
/** HTML de la fila de chips; vacío si no hay clientes pintables. Un chip apagado (en `ocultos`) esconde ese estado. */
export function bloqueChipsEstado(catalogo, conteo, ocultos) {
    const chips = (catalogo ?? []).filter((e) => conteo[e.estado]).map((e) => {
        const off = ocultos.has(e.estado);
        return `<a href="#" role="button" data-estado="${esc(e.estado)}" aria-pressed="${off ? "false" : "true"}" class="mapared-rutas-enc__chip${off ? " mapared-rutas-enc__chip--off" : ""}" ` +
            `style="background:${esc(e.color)};color:${esc(e.letra)}" title="${off ? "Mostrar" : "Ocultar"} clientes ${esc(e.estado)}">${esc(e.estado)} ${conteo[e.estado]}</a>`;
    });
    return chips.length ? `<div class="mapared-rutas-enc__chips">${chips.join("")}</div>` : "";
}

// #2186 — clientes sin ubicación de cada ruta (solo con permiso propio: la lista lleva nombres).

// #3051 (E5/E6) — drops caja→cliente de una ruta: de cada caja ligada a cada cliente con ubicación, solo con datos que
// la ruta ya trae (`cajas[].cliente_ids` + `clientes_mapa`). Sin consulta nueva. Son estimados (no el trazo real del
// drop): por postes si el servidor armó el camino (`drops_ruta`, #3274) y, si no, línea recta. Por lotes: se dibuja hasta TOPE_DROPS y el resto se informa, no se pinta.
export const TOPE_DROPS = 300;
export function dropsDeRuta(datos, tope = TOPE_DROPS) {
    const pos = new Map((datos?.clientes_mapa ?? []).map((c) => [c.id, [c.lat, c.lng]]));
    const porPostes = new Map((datos?.drops_ruta ?? []).map((d) => [`${d.caja}:${d.cliente}`, d.coords]));
    const out = [];
    let total = 0;
    for (const caja of datos?.cajas ?? []) {
        const origen = caja?.posicion ? [caja.posicion.lat, caja.posicion.lng] : null;
        if (!origen) continue;
        for (const id of caja.cliente_ids ?? []) {
            const fin = pos.get(id);
            if (!fin) continue;
            total++;
            // #4366 — sin camino por postes: línea recta marcada `sin_poste` (el mapa la pinta distinta)
            const porPoste = porPostes.get(`${caja.id}:${id}`);
            if (out.length < tope) out.push({ caja: caja.id, cliente: id, coords: porPoste ?? [origen, fin], estimado: true, sin_poste: !porPoste });
        }
    }
    return { drops: out, total, omitidos: total - out.length };
}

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
            sin.clientes.map((c) => `<li><b>${esc(c.numero)}</b> ${esc(c.nombre)}<small>${esc(c.caja)}${c.pon ? ` · ${esc(c.pon)}` : ""}</small></li>`).join("") + "</ul>";
    }
    return h;
}

/** #2366 — leyenda pequeña bajo la lista de rutas (colores de ejemplo: los de cada tramo salen de sus datos). */
export const LEYENDA_DOS_COLORES = '<div class="mapared-rutas-enc__leyenda"><span><i class="mapared-rutas-enc__rayas"></i>buffer + hilo</span>' +
    `<span><i class="mapared-rutas-enc__gris" style="border-color:${COLOR_SIN_DATO}"></i>sin dato</span></div>`;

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
    let tablaTamanos = null; // #3069: promesa de la tabla color-tamaño (una por montaje del mapa)
    let coloresTamano = [];
    let mensaje = ""; // #2882: aviso breve bajo la lista tras cada acción
    const almacenLocal = () => { try { return window.localStorage; } catch (e) { return null; } };
    const usuarioId = () => document.querySelector('meta[name="user-id"]')?.content || null;
    const persistirApagadas = () => guardarApagadas(almacenLocal(), usuarioId(), [...rutas.values()].filter((r) => r.apagada).map((r) => r.id));
    const encendidasN = () => [...rutas.values()].filter((r) => !r.apagada).length;

    const grupo = L.layerGroup().addTo(map);
    const grupoCajas = L.layerGroup().addTo(map);

    const pintarPanel = () => {
        if (!cont) return;
        const ocultar = rutas.size === 0 && !mensaje;
        cont.style.display = ocultar ? "none" : "block";
        if (ocultar) { cont.innerHTML = ""; return; }
        const oscuroOn = !!oscuro?.();
        // Sin reasignar className: se perdería «leaflet-control» y el minimapa taparía «Apagar».
        cont.classList.add("mapared-rutas-enc");
        cont.classList.toggle("mapared-rutas-enc--oscuro", oscuroOn);
        let h = `<div class="mapared-rutas-enc__titulo">Rutas encendidas <small>${esc(resumenRutas([...rutas.values()]))}</small></div>`;
        if (!rutas.size) h += `<div class="mapared-rutas-enc__vacia">${esc(MENSAJES_RUTAS.vacia)}</div>`;
        rutas.forEach((r) => {
            const d = r.datos;
            const cortes = r.cargando || r.error || r.apagada ? [] : cortesDeRuta(d);
            const nota = r.apagada ? "Apagada" : r.cargando ? "calculando…" : r.error ? r.motivo || "sin ruta" : notaDeRuta(d, { sinDetalle: cortes.length > 0 });
            const detalle = ` title="${esc([resumenDeRuta(d), ...(ramasSinDato(d) ? [detalleCortes(d).join(" · ") || d.avisos.map((a) => a.motivo).join(" ")] : [])].join(" — "))}"`;
            h += `<div class="mapared-rutas-enc__fila${r.apagada ? " mapared-rutas-enc__fila--apagada" : ""}"><span class="mapared-rutas-enc__lamp" aria-hidden="true"${r.apagada ? "" : ` style="color:${r.color}"`}>${r.apagada ? ICONO_LAMPARA_APAGADA : ICONO_LAMPARA}</span>` +
                `<a href="#" data-centrar="${esc(r.id)}" class="mapared-rutas-enc__nombre" title="Centrar el mapa en esta ruta">${esc(r.etiqueta)}<small${detalle}>${esc(nota)}</small></a>` +
                `<a href="#" role="button" data-alternar="${esc(r.id)}" class="mapared-rutas-enc__apagar" title="${r.apagada ? "Encender esta ruta" : "Apagar esta ruta"}">${r.apagada ? "Encender" : "Apagar"}</a>` +
                `<a href="#" role="button" data-quitar="${esc(r.id)}" class="mapared-rutas-enc__quitar" title="Quitar de la lista" aria-label="Quitar de la lista">&times;</a></div>`;
            if (r.apagada) return;
            h += bloqueCortes(r.id, cortes, r.cortesTodos);
            if (opciones.puedeSinUbicacion?.()) h += bloqueSinUbicacion(r.id, r.sin, r.listaAbierta);
        });
        h += bloqueChipsEstado(catalogoEstados(), contarEstados([...rutas.values()].filter((r) => !r.apagada).map((r) => r.datos)), estadosOcultos);
        if (rutasDosColores()) h += LEYENDA_DOS_COLORES;
        if (rutas.size > 1) h += '<a href="#" data-apagar-todas="1" class="mapared-rutas-enc__todas">Quitar todas</a>';
        if (mensaje) h += `<div class="mapared-rutas-enc__msg" role="status" aria-live="polite">${esc(mensaje)}</div>`;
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
                    if (a.dataset.estado !== undefined) alternarEstado(a.dataset.estado);
                    else if (a.dataset.apagarTodas) apagarTodas();
                    else if (a.dataset.alternar !== undefined) alternar(a.dataset.alternar);
                    else if (a.dataset.quitar !== undefined) quitar(a.dataset.quitar);
                    else if (a.dataset.centrar !== undefined) centrar(a.dataset.centrar);
                    else if (a.dataset.lista !== undefined) alternarLista(a.dataset.lista);
                    else if (a.dataset.cortes !== undefined) alternarCortes(a.dataset.cortes);
                    else if (a.dataset.irCorte !== undefined) irACorte(a.dataset.irCorte, a.dataset.caja);
                });
                return cont;
            },
        });
        control = new Ctl();
        control.addTo(map);
    };

    // #3036 — todos los estados encendidos por defecto; apagar un chip esconde esos clientes de la capa Clientes.
    const estadosOcultos = new Set();
    const alternarEstado = (estado) => {
        if (!estadosOcultos.delete(estado)) estadosOcultos.add(estado);
        pintarPanel();
        avisarElementos();
    };
    const alternarLista = (elementId) => {
        const r = rutas.get(elementId);
        if (!r) return;
        r.listaAbierta = !r.listaAbierta;
        pintarPanel();
    };

    const alternarCortes = (elementId) => {
        const r = rutas.get(elementId);
        if (!r) return;
        r.cortesTodos = !r.cortesTodos;
        pintarPanel();
    };
    /** #2509 — centra el mapa en la caja del corte y abre su letrero. */
    const irACorte = (elementId, cajaId) => {
        const r = rutas.get(elementId);
        const c = r ? cortesDeRuta(r.datos).find((x) => String(x.id) === String(cajaId)) : null;
        if (!c?.pos) return;
        map.setView(c.pos, Math.max(map.getZoom(), 18));
        const m = (r.marcas ?? []).find((x) => x._corteCaja === c.id);
        if (m) setTimeout(() => { if (map.hasLayer(m)) m.openPopup(); }, 300);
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
        const todas = [...rutas.values()].filter((r) => !r.apagada); // #2882: las apagadas no cuentan ni filtran
        opciones.alCambiarElementos?.({
            apagadas: contarRutas([...rutas.values()]).apagadas,
            claves: [...new Set(todas.flatMap((r) => clavesDeRuta(r.datos)))],
            puntos: Object.assign({}, ...todas.map((r) => puntosDeRuta(r.datos))),
            cargando: todas.some((r) => r.cargando),
            clientes: Object.assign({}, ...todas.map((r) => clientesDeRuta(r.datos, estadosOcultos))),
            hayRutas: todas.some(rutaFiltraClientes),
            total: todas.length, // #2499: las rutas encendidas (lo que cuenta el panel), no los elementos que tocan
            puertos: new Set(todas.flatMap((r) => puertosDeRuta(r))),
        });
    };

    // Solo se dibuja lo que cruza la vista: fuera de ella la línea no está en el DOM y su animación no corre.
    const refrescarVisibles = () => {
        const v = map.getBounds().pad(0.25);
        const vista = [[v.getSouth(), v.getWest()], [v.getNorth(), v.getEast()]];
        rutas.forEach((r) => {
            (r.lineas ?? []).forEach((t) => {
                const debe = tramoVisible(t.bounds, vista);
                if (debe) acomodarFija(t);
                if (debe && !t.puesta) { t.linea.addTo(grupo); t.fija?.addTo(grupo); t.puesta = true; }
                else if (!debe && t.puesta) { grupo.removeLayer(t.linea); if (t.fija) grupo.removeLayer(t.fija); t.puesta = false; }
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
        (r.lineas ?? []).forEach((t) => { if (t.puesta) { grupo.removeLayer(t.linea); if (t.fija) grupo.removeLayer(t.fija); } });
        (r.marcas ?? []).forEach((m) => grupoCajas.removeLayer(m));
        r.lineas = []; r.marcas = [];
    };

    // #2366 — borde blanco debajo (se ven hilos blanco/natural y el negro en modo oscuro); el hilo va continuo y el buffer
    // encima en rayas que avanzan, así se alternan los dos colores con UNA sola animación por tramo (igual que antes).
    const lineaDeTramo = (r, t) => {
        const c = rutasDosColores() ? coloresDeTramo(t, opciones.coloresFibra) : { tipo: "unico" };
        const base = { renderer, interactive: false };
        if (c.tipo === "unico") {
            return L.polyline(t.coords, { ...base, color: r.color, weight: 5, opacity: 0.95, className: "enlace-fibra ruta-encendida" });
        }
        const borde = L.polyline(t.coords, { ...base, color: "#ffffff", weight: 9, opacity: 0.95, className: "ruta-encendida-borde" });
        if (c.tipo === "sin_dato") {
            const gris = L.polyline(t.coords, { ...base, color: COLOR_SIN_DATO, weight: 4, opacity: 1, dashArray: "2 8", lineCap: "round", className: "ruta-encendida-sin-dato" });
            return L.layerGroup([borde, gris]);
        }
        const hilo = L.polyline(t.coords, { ...base, color: c.hilo, weight: 5.5, opacity: 1, lineCap: "butt", className: "ruta-encendida-hilo" });
        const buffer = L.polyline(t.coords, { ...base, color: colorDeRayas(c), weight: 5.5, opacity: 1, lineCap: "butt", className: "ruta-encendida-buffer" });
        return L.layerGroup([borde, hilo, buffer]);
    };

    // #3069 — la paralela se calcula en píxeles, así que se rehace al cambiar el zoom (solo de lo visible).
    const acomodarFija = (t) => {
        if (!t.fija || t.zoomFija === map.getZoom()) return;
        t.zoomFija = map.getZoom();
        const coords = paralela(t.coords.map((c) => map.latLngToLayerPoint(c)), SEPARACION_PX).map((p) => map.layerPointToLatLng(L.point(p.x, p.y)));
        t.fija.eachLayer((l) => l.setLatLngs(coords));
    };
    // Borde blanco (se ve el negro sobre satélite y modo oscuro), color del tamaño y una franja invisible más ancha
    // que recibe el cursor y el toque para el letrero.
    const fijaDeTramo = (t) => {
        const tam = tamanoDeCable(t.numero_hilos, coloresTamano);
        const borde = L.polyline(t.coords, { renderer, interactive: false, color: "#ffffff", weight: 5, opacity: 0.9, className: "ruta-fija-borde" });
        const linea = L.polyline(t.coords, { renderer, interactive: false, color: tam.color, weight: 3, opacity: 1, className: "ruta-fija-tamano" });
        const toque = L.polyline(t.coords, { renderer, interactive: true, color: tam.color, weight: 10, opacity: 0, className: "ruta-fija-toque" });
        toque.bindTooltip(esc(tam.texto), { sticky: true, direction: "top" });
        return { capa: L.layerGroup([borde, linea, toque]), tam };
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
        const rotulados = new Set(); // #3069: un rótulo fijo por cada tamaño sin color, no uno por tramo
        r.lineas = (d.tramos ?? []).filter((t) => (t.coords ?? []).length >= 2).map((t) => {
            const fija = fijaDeTramo(t);
            if (fija.tam.sinColor && !rotulados.has(fija.tam.texto)) {
                rotulados.add(fija.tam.texto);
                const rotulo = L.tooltip({ permanent: true, direction: "center", className: "mapared-tamano-sin-color" });
                fija.capa.getLayers()[1].bindTooltip(rotulo.setContent(esc(fija.tam.texto.split(",")[0])));
            }
            return { linea: lineaDeTramo(r, t), fija: fija.capa, coords: t.coords, zoomFija: null, bounds: limitesDe(t.coords), puesta: false };
        });
        r.marcas = [];
        const todos = (d.tramos ?? []).flatMap((t) => t.coords);
        (d.cajas ?? []).forEach((c) => {
            const pos = [c.posicion.lat, c.posicion.lng];
            todos.push(pos);
            if (c.ultima) {
                const txt = !c.clientes && ramasSinDato(d) ? "ruta cortada por falta de datos"
                    : textoClientes(c.clientes, c.sin_clientes_motivo ? "sin enlaces de servicio ni nomenclatura ligados" : null);
                const halo = L.circleMarker(pos, { radius: 14, color: r.color, weight: 3, fillColor: r.color, fillOpacity: 0.3, className: "mapared-ultima-caja" });
                const corte = c.corte_motivo ? ` · Ruta cortada: ${esc(c.corte_motivo)}` : "";
                halo.bindTooltip(`${esc(c.etiqueta)} · ${esc(txt)}${corte}`, { ...OPCIONES_ETIQUETA_CAJA });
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
                // #2685 — caja alcanzada por fusión en caja sin corte registrado: borde punteado (falta confirmarla)
                const m = L.circleMarker(pos, { radius: 5, color: r.color, weight: 2, fillColor: "#fff", fillOpacity: 1, interactive: false, ...(c.inferida ? { dashArray: "2 2" } : {}) });
                m.addTo(grupoCajas); r.marcas.push(m);
            }
        });
        // #3051 — drops caja→cliente con hormigas (estimados: punteada, borde blanco debajo).
        const dd = dropsDeRuta(d);
        dd.drops.forEach((x) => {
            const base = { renderer, interactive: false };
            const g = L.layerGroup([
                L.polyline(x.coords, { ...base, color: "#ffffff", weight: 5, opacity: 0.9, className: "ruta-encendida-borde" }),
                L.polyline(x.coords, { ...base, color: r.color, weight: 3, opacity: 1, lineCap: "butt", className: x.sin_poste ? "ruta-encendida-drop ruta-encendida-drop--sin-poste" : "ruta-encendida-drop", ...(x.sin_poste ? { dashArray: "2 8" } : {}) }),
            ]);
            g.addTo(grupoCajas); r.marcas.push(g);
            todos.push(x.coords[x.coords.length - 1]);
        });
        // #2509 — cada corte es un icono chico (pin rojo con marca de corte, borde del color de su ruta), sin texto fijo:
        // el letrero sale al pasar el cursor o enfocarlo con Tab, y con clic / Enter / toque se queda abierto como popup.
        const etiquetaRuta = r.etiqueta;
        cortesDeRuta(d).forEach((c) => {
            if (!c.pos) return;
            const alt = textoCorte(c, etiquetaRuta);
            const icon = L.divIcon({
                className: "mapared-corte-icono",
                html: `<span class="mapared-corte-icono__pin" style="border-color:${r.color}"><i></i></span>`,
                iconSize: [18, 18], iconAnchor: [9, 9],
            });
            const m = L.marker(c.pos, { icon, keyboard: true, riseOnHover: true });
            const html = letreroCorte(c, etiquetaRuta);
            m.bindTooltip(html, { direction: "top", offset: [0, -10], className: "mapared-corte-caja" });
            m.bindPopup(html, { className: "mapared-corte-caja__fijo", offset: [0, -6], closeButton: true, autoPan: true });
            m.on("popupopen", () => m.closeTooltip());
            m.on("add", () => {
                const el = m.getElement();
                if (el) { el.setAttribute("role", "button"); el.setAttribute("aria-label", alt); }
            });
            m._corteCaja = c.id;
            m.addTo(grupoCajas); r.marcas.push(m);
        });
        r.bounds = todos.length ? L.latLngBounds(todos) : null;
        refrescarVisibles();
    };

    const encender = async (elementId, { centrarAlTerminar = false } = {}) => {
        const id = String(elementId);
        if (rutas.has(id)) {
            const ya = rutas.get(id);
            if (ya.apagada) return reactivar(ya, { centrarAlTerminar }); // #2882: vuelve a encenderse desde la lista
            // #2653 — ya encendida: se centra (si se pidió) y se dice, en vez de no hacer nada.
            if (centrarAlTerminar && !ya.cargando) centrar(id);
            return resultadoDeRuta(ya, { ya: true });
        }
        const url = urlDeRuta(id);
        if (!url) return { estado: "sin_url", motivo: "Este elemento no tiene ruta que encender." };
        if (encendidasN() >= TOPE_RUTAS_FIJAS) { aviso?.(AVISO_TOPE); return { estado: "tope", motivo: AVISO_TOPE }; }
        montarPanel();
        const r = { id, etiqueta: etiquetaDeElemento(id), color: PALETA_RUTAS[usados++ % PALETA_RUTAS.length], cargando: true, lineas: [], marcas: [] };
        rutas.set(id, r);
        mensaje = "";
        pintarPanel();
        avisarElementos();
        return cargarRuta(r, url, centrarAlTerminar);
    };

    /** Pide los datos de la ruta (una sola vez), la dibuja y la deja lista en el panel. */
    const cargarRuta = async (r, url, centrarAlTerminar) => {
        const id = r.id;
        try {
            tablaTamanos ??= cargarColoresTamano(axios).then((t) => (coloresTamano = t));
            const [resp] = await Promise.all([axios.get(url), tablaTamanos]);
            r.datos = resp.data;
            r.etiqueta = etiquetaConDatos(id, r.datos);
        } catch (e) {
            r.error = true;
            r.motivo = "No se pudo consultar la ruta.";
        }
        r.cargando = false;
        if (!rutas.has(id)) return resultadoDeRuta(null); // la quitaron mientras cargaba
        if (r.apagada) { pintarPanel(); avisarElementos(); return resultadoDeRuta(r); } // la apagaron mientras cargaba: queda en la lista sin dibujarse
        if (r.datos && ((r.datos.tramos ?? []).length || (r.datos.cajas ?? []).length)) dibujar(r);
        else if (r.datos) { r.error = true; r.motivo = r.datos.motivo || "No hay camino dibujado para esta ruta."; aviso?.(r.motivo); }
        pintarPanel();
        avisarElementos();
        cargarSinUbicacion(r);
        if (centrarAlTerminar) centrar(id);
        return resultadoDeRuta(r);
    };

    /** Quita la ruta por completo (de la lista, del mapa y de lo guardado). */
    const apagar = (elementId) => {
        const r = rutas.get(String(elementId));
        if (!r) return;
        quitarDibujo(r);
        rutas.delete(r.id);
        persistirApagadas();
        pintarPanel();
        avisarElementos();
        opciones.alApagar?.(r.id);
    };
    // #2882 — apagar sin quitar: deja de dibujarse y de contar, pero conserva su fila y sus datos para volver a encenderla.
    const apagarSuave = (r) => {
        quitarDibujo(r);
        r.apagada = true;
        persistirApagadas();
        opciones.alApagar?.(r.id); // sale de las listas guardadas de encendidas (insignia del site, filtros)
    };
    const reactivar = (r, { centrarAlTerminar = false } = {}) => {
        r.apagada = false;
        persistirApagadas();
        const url = urlDeRuta(r.id);
        if (!r.datos && url) { r.cargando = true; r.error = false; pintarPanel(); avisarElementos(); return cargarRuta(r, url, centrarAlTerminar); }
        if (r.datos && ((r.datos.tramos ?? []).length || (r.datos.cajas ?? []).length)) dibujar(r);
        pintarPanel();
        avisarElementos();
        if (centrarAlTerminar) centrar(r.id);
        return Promise.resolve(resultadoDeRuta(r));
    };
    const alternar = (elementId) => {
        const r = rutas.get(String(elementId));
        if (!r) return;
        if (r.apagada) {
            if (encendidasN() >= TOPE_RUTAS_FIJAS) { aviso?.(AVISO_TOPE); return; }
            mensaje = MENSAJES_RUTAS.encendida;
            opciones.alEncenderDesdePanel?.(r.id);
            reactivar(r);
        } else {
            mensaje = MENSAJES_RUTAS.apagada;
            apagarSuave(r);
            pintarPanel();
            avisarElementos();
        }
    };
    const quitar = (elementId) => {
        mensaje = MENSAJES_RUTAS.quitada;
        apagar(elementId);
        // Con la lista vacía el aviso se queda unos segundos y luego el panel se oculta solo.
        if (!rutas.size) setTimeout(() => { if (!rutas.size && control) { mensaje = ""; pintarPanel(); } }, 4000);
    };
    /** Al montar: las rutas que el usuario dejó apagadas siguen en la lista (sin pedir su detalle hasta encenderlas). */
    const restaurarApagadas = (ids) => {
        ids.forEach((id) => {
            id = String(id);
            if (rutas.has(id) || !urlDeRuta(id)) return;
            montarPanel();
            rutas.set(id, { id, etiqueta: etiquetaDeElemento(id), color: PALETA_RUTAS[usados++ % PALETA_RUTAS.length], apagada: true, cargando: false, lineas: [], marcas: [] });
        });
        pintarPanel();
        avisarElementos();
    };
    const apagarTodas = () => { mensaje = MENSAJES_RUTAS.quitada; [...rutas.keys()].forEach(apagar); usados = 0; if (control) setTimeout(() => { if (!rutas.size && control) { mensaje = ""; pintarPanel(); } }, 4000); };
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
    /** #2412 — ids de las rutas encendidas que pasan por un puerto (se hayan encendido desde la OLT o desde el cliente). */
    const duenasDelPuerto = (n) => [...rutas.values()].filter((r) => puertosDeRuta(r).includes(Number(n))).map((r) => r.id);
    return { duenasDelPuerto, encender, apagar, apagarTodas, alternar, quitar, restaurarApagadas, apagadasGuardadas: () => leerApagadas(almacenLocal(), usuarioId()), centrar, sincronizar, destruir, tiene: (i) => rutas.has(String(i)), total: () => encendidasN(), repintarPanel: pintarPanel, revisarSinUbicacion };
}
