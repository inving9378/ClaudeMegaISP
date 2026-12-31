// #2151 — vista «Banderas» de la caja de empalme: cálculo puro de qué se despliega (sin Vue ni DOM).
// Lo usa CharolaBanderas.vue y lo corre MapaRedBanderasCajaJsTest. Aquí se LEE el estado de cada hilo y de cada unión.
// `abiertas` es la lista de claves desplegadas: cable «routeId», buffer «routeId|claveBuffer». Lo que ya no
// exista en la caja se ignora sin error.
import { indiceCables, unionesDe, hilosAEquipo, textoEmpalme } from "./fusionesCaja.js";

export const claveCable = (routeId) => `${routeId}`;
export const claveBuffer = (routeId, buffer) => `${routeId}|${buffer}`;

/** Abre o cierra el cable; al cerrarlo se cierran también sus buffers. */
export const alternarCable = (abiertas, routeId) => {
    const k = claveCable(routeId);
    return abiertas.includes(k) ? abiertas.filter((x) => x !== k && !x.startsWith(`${k}|`)) : [...abiertas, k];
};

/** Abre o cierra un buffer sin tocar lo demás que esté abierto. */
export const alternarBuffer = (abiertas, routeId, buffer) => {
    const k = claveBuffer(routeId, buffer);
    return abiertas.includes(k) ? abiertas.filter((x) => x !== k) : [...abiertas, k];
};

/** La bandera del cable (#2154) enseña los hilos de un solo buffer: elegirlo cierra los demás de ESE cable; repetir lo cierra. */
export const elegirBuffer = (abiertas, routeId, buffer) => {
    const k = claveBuffer(routeId, buffer);
    const resto = abiertas.filter((x) => !x.startsWith(`${routeId}|`));
    return abiertas.includes(k) ? resto : [...resto, k];
};

/**
 * #2404 — con al menos un buffer abierto, qué pasa con los buffers cerrados (franja de luz y línea):
 * 'ocultar' (no se dibujan) o 'atenuar' (al 20 % de opacidad). Una sola bandera para toda la vista.
 */
export const ESTILO_BUFFERS_CERRADOS = "atenuar";
export const OPACIDAD_ATENUADO = 0.2;
export const AZUL_BUFFER_ABIERTO = "#1E88E5";

export const hayBufferAbierto = (abiertas = []) => abiertas.some((k) => String(k).includes("|"));

/** Líneas de buffers cerrados (un extremo en nivel «buffer»): se quitan o se marcan `atenuada` según la bandera. */
export const estiloBuffersCerrados = (trazos, abiertas = [], estilo = ESTILO_BUFFERS_CERRADOS) => {
    if (!hayBufferAbierto(abiertas)) return trazos;
    const cerrada = (l) => l.a?.nivel === "buffer" || l.b?.nivel === "buffer";
    return estilo === "ocultar" ? trazos.filter((l) => !cerrada(l)) : trazos.map((l) => (cerrada(l) ? { ...l, atenuada: true } : l));
};

/** Umbrales por defecto; el servidor manda los suyos (config mapared.calidad_empalme_db). */
export const UMBRALES_DB = { buena_max: 0.1, regular_max: 0.3 };

/** 'buena' | 'regular' | 'mala' | 'sin-dato' para una pérdida en dB. */
export const calidadEmpalme = (db, umbrales = UMBRALES_DB) => {
    if (db === null || db === undefined || db === "" || !Number.isFinite(Number(db))) return "sin-dato";
    if (Number(db) <= umbrales.buena_max) return "buena";
    return Number(db) <= umbrales.regular_max ? "regular" : "mala";
};

/**
 * Líneas del diagrama: una por cada par de «anclas» visibles (la parte más honda desplegada de cada extremo: hilo,
 * buffer o cable). Agrupa las uniones que caen en el mismo par y toma la PEOR pérdida para el color. Las ocultas
 * con el ojo no se dibujan; `paso` = el cable sigue sin cortarse (sin rombo).
 */
export const lineas = (routes, connections, abiertas = [], umbrales = UMBRALES_DB) => {
    const abierta = new Set(abiertas);
    const ancla = (e) => {
        const id = e.cable.route_id;
        if (!abierta.has(claveCable(id))) return { clave: claveCable(id), nivel: "cable" };
        if (!abierta.has(claveBuffer(id, e.buffer.clave))) return { clave: claveBuffer(id, e.buffer.clave), nivel: "buffer" };
        return { clave: `${claveBuffer(id, e.buffer.clave)}|${e.fibra.number}`, nivel: "hilo" };
    };
    const grupos = new Map();
    for (const u of unionesDe(indiceCables(routes), connections)) {
        if (!u.visible) continue;
        const a = ancla(u.a);
        const b = ancla(u.b);
        const k = `${a.clave}>${b.clave}>${u.paso ? "p" : "f"}`;
        if (!grupos.has(k)) grupos.set(k, { clave: k, a, b, paso: u.paso, uniones: [] });
        grupos.get(k).uniones.push(u);
    }
    return [...grupos.values()].map((g) => {
        const perdidas = g.uniones.map((u) => u.data?.loss_insertion_db).filter((v) => calidadEmpalme(v, umbrales) !== "sin-dato").map(Number);
        const hex = [g.a.nivel, g.b.nivel];
        return {
            ...g,
            // La línea es tan gruesa como su extremo más fino.
            nivel: hex.includes("hilo") ? "hilo" : hex.includes("buffer") ? "buffer" : "cable",
            ids: g.uniones.map((u) => u.id).filter((id) => id !== null),
            calidad: g.paso ? null : calidadEmpalme(perdidas.length ? Math.max(...perdidas) : null, umbrales),
            texto: textoEmpalme({ ...g, nivel: "hilo" }),
        };
    });
};

/**
 * Estado de cada hilo con unión: 'fusionado' (empalme guardado, aunque su línea esté oculta), 'paso' (sigue sin
 * cortarse) o 'equipo' (va a un splitter o cliente). Sin entrada en el mapa = libre.
 */
const estadosDeHilos = (indice, connections) => {
    const estados = new Map();
    hilosAEquipo(indice, connections).forEach((k) => estados.set(k, { estado: "equipo", con: null }));
    for (const u of unionesDe(indice, connections)) {
        for (const [propio, otro] of [[u.a, u.b], [u.b, u.a]]) {
            const k = `${propio.cable.route_id}:${propio.fibra.id}`;
            if (u.paso && estados.has(k)) continue;
            estados.set(k, {
                estado: u.paso ? "paso" : "fusionado",
                con: `E${otro.cable.current_input} · buffer ${otro.buffer.nombre} · hilo ${otro.fibra.number}`,
            });
        }
    }
    return estados;
};

/**
 * Las entradas con cable, por lado y en el orden de su columna (#2177). Solo se materializa lo desplegado:
 * `buffers` es null con el cable cerrado y `hilos` es null con el buffer cerrado.
 * `color` es el número de norma (el del buffer dentro de su grupo, y el del hilo dentro de su buffer).
 */
export const banderas = (routes, connections, abiertas = []) => {
    const indice = indiceCables(routes);
    const abierta = new Set(abiertas);
    const estados = indice.cables.some((c) => abierta.has(claveCable(c.route_id))) ? estadosDeHilos(indice, connections) : new Map();
    const salida = { izq: [], der: [] };
    for (const c of indice.cables) {
        const cableAbierto = abierta.has(claveCable(c.route_id));
        salida[c.lado].push({
            route_id: c.route_id,
            input: c.input,
            lado: c.lado,
            nombre: c.cable.text_node || "cable",
            total: c.total,
            cable: c.cable,
            abierto: cableAbierto,
            buffers: !cableAbierto
                ? null
                : c.buffers.map((b) => {
                      const fibras = b.fibras.filter(Boolean);
                      const estado = (f) => estados.get(`${c.route_id}:${f.id}`);
                      const bufferAbierto = abierta.has(claveBuffer(c.route_id, b.clave));
                      return {
                          clave: b.clave,
                          nombre: b.nombre,
                          color: Number(fibras[0]?.buffer ?? b.numero),
                          total: fibras.length,
                          fusionados: fibras.filter((f) => estado(f)?.estado === "fusionado").length,
                          fibras,
                          abierto: bufferAbierto,
                          hilos: !bufferAbierto
                              ? null
                              : fibras.map((f) => ({
                                    n: f.number,
                                    fibra: f,
                                    estado: estado(f)?.estado ?? "libre",
                                    con: estado(f)?.con ?? null,
                                    cortado: !!f.current_cut,
                                })),
                      };
                  }),
        });
    }
    return salida;
};

/**
 * #2318 — lo que queda sin fusionar en un cable (entrada de `resumenCables`), para verlo con la caja cerrada: total de
 * hilos libres y los buffers que tienen alguno. `medias` = el buffer ya tiene hilos usados y también libres.
 */
export const pendientesDeCable = (cable) => ({
    libres: cable?.libres ?? 0,
    buffers: [...(cable?.buffers ?? [])]
        .filter(([, b]) => b.libres)
        .map(([clave, b]) => ({ clave, nombre: b.nombre, libres: b.libres, total: b.total, medias: b.libres < b.total })),
});

// ── #2176 — hormigas de luz ──────────────────────────────────────────────────
/** Punta de una unión con la forma del servidor (`/rutas-encendidas/caja/{id}/pasos`): «F<hilo>@<entrada>» o «P<puerto>». */
const puntaDe = (union, lado, routes) => {
    const hilo = union[lado === "from" ? "a" : "b"];
    if (hilo) return `F${hilo.fibra.id}@${hilo.cable.current_input}`;
    const c = union.conexion;
    if (!/MapaRedFiber$/.test(c[`${lado}_type`] ?? "")) return `P${c[`${lado}_id`]}`;
    const ruta = (routes ?? []).find((r) => r.route_id === c[`${lado}_route_id`]);
    return `F${c[`${lado}_id`]}@${ruta?.current_input}`;
};

/**
 * A cada línea le pone `luz`: 1 corre de su extremo `a` al `b`, -1 al revés y 0 va fija (sin OLT, cable de paso o
 * un grupo con hilos en sentidos opuestos). `unionesLuz` = las uniones de la línea que llevan luz (para el color). El sentido lo calcula el servidor con el trazo del site; aquí solo se cruza.
 */
export const conLuz = (lineasVista, routes, pasos) => {
    const sentidos = new Set((pasos ?? []).map((p) => `${p.de}>${p.a}`));
    return lineasVista.map((l) => {
        let ida = false;
        let vuelta = false;
        const unionesLuz = [];
        for (const u of l.paso || !sentidos.size ? [] : l.uniones) {
            const a = puntaDe(u, "from", routes);
            const b = puntaDe(u, "to", routes);
            const enIda = sentidos.has(`${a}>${b}`);
            const enVuelta = sentidos.has(`${b}>${a}`);
            ida = ida || enIda;
            vuelta = vuelta || enVuelta;
            if (enIda || enVuelta) unionesLuz.push(u);
        }
        return { ...l, luz: ida === vuelta ? 0 : ida ? 1 : -1, unionesLuz };
    });
};

// ── #2176 — recordar lo desplegado, por usuario y por caja (localStorage) ────
export const claveAbiertas = (usuarioId, cajaId) => `mapared-banderas:${usuarioId ?? "anon"}:${cajaId}`;

/** Lo que no se pueda leer se ignora; las claves de un cable o buffer que ya no existe no pintan nada. */
export const leerAbiertas = (almacen, clave) => {
    try {
        const v = JSON.parse(almacen?.getItem(clave) ?? "[]");
        return Array.isArray(v) ? [...new Set(v.filter((x) => typeof x === "string" && x))] : [];
    } catch (e) {
        return [];
    }
};

export const guardarAbiertas = (almacen, clave, lista) => {
    try {
        if (lista.length) almacen?.setItem(clave, JSON.stringify(lista));
        else almacen?.removeItem(clave);
    } catch (e) {
        /* almacén lleno o bloqueado: solo no se recuerda */
    }
};
