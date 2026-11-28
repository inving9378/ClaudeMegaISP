// #1952 — estado puro de la bandera de un cable del site: Troncal › Buffers › Hilos.
// Sin Vue ni DOM: lo usa CascadaEntradas.vue y lo corre MapaRedCascadaEntradasJsTest.
// Una «troncal» es una entrada del site ({route_id, fibers:[{number, buffer, parent_buffer, connected}]}).

/** Agrupa los hilos de una troncal por buffer, en el orden en que aparecen. */
export const buffersDe = (troncal) => {
    const mapa = new Map();
    (troncal?.fibers ?? []).forEach((f) => {
        const clave = `${f.parent_buffer ?? ""}-${f.buffer}`;
        if (!mapa.has(clave)) {
            mapa.set(clave, { clave, nombre: f.parent_buffer ? `${f.parent_buffer}.${f.buffer}` : `${f.buffer}`, numero: mapa.size + 1, hilos: [] });
        }
        mapa.get(clave).hilos.push({ n: f.number, conectado: !!f.connected, ...(f.id ? { id: f.id } : {}), ...(f.destino ? { destino: f.destino } : {}), ...(f.puerto_odf != null ? { puerto: f.puerto_odf } : {}) });
    });
    return [...mapa.values()];
};

export const estadoInicial = () => ({ troncal: null, buffer: null });

/** Tocar una troncal la abre (con su primer buffer por defecto) o, si ya estaba abierta, la cierra. */
export const alternarTroncal = (estado, troncal) => {
    if (!troncal || estado.troncal === troncal.route_id) return estadoInicial();
    const primero = buffersDe(troncal)[0];
    return { troncal: troncal.route_id, buffer: primero ? primero.clave : null };
};

/**
 * Lo que lleva cada punta: los hilos LIBRES (no conectados) de su alcance, como {buffer, n}
 * (el número de hilo se repite en cada buffer, así que va con su buffer).
 * nivel 'troncal' → todos; 'buffer' (clave) → los de ese buffer; 'hilo' (clave de buffer + n) → solo ese.
 */
export const llevaPunta = (troncal, nivel, clave = null, n = null) => {
    const alcance = buffersDe(troncal).filter((b) => nivel === "troncal" || b.clave === clave);
    const hilos = alcance.flatMap((b) =>
        b.hilos.filter((h) => !h.conectado && (nivel !== "hilo" || h.n === n)).map((h) => ({ buffer: b.clave, n: h.n }))
    );
    // #2020: si la troncal viene del ducto (tabla puente #1976) lleva su cable y entrada: ese es el cable a conectar, no uno buscado por nombre o route_id.
    return { nivel, route_id: troncal?.route_id ?? null, cable_id: troncal?.cable_id ?? null, entrada_id: troncal?.entrada_id ?? null, buffer: nivel === "troncal" ? null : clave, hilos };
};

/** Estado de un hilo en pantalla: atenuado si ya está conectado. */
export const hiloAtenuado = (hilo) => !!hilo.conectado;

/** #2154 — texto de estado del renglón: puerto del ODF; «conectado» si está asignado sin puerto ni organizador conocido. */
export const estadoHilo = (hilo) => {
    if (hilo.puerto != null) return `ODF ${hilo.puerto}`;
    return hilo.conectado && !hilo.destino ? "conectado" : "sin puerto";
};

/** #1953 — id numérico del puerto desde el id del DOM (`odf-port-in-123` → 123); null si no es un puerto. */
export const idPuertoDeDom = (domId) => {
    const m = /-port-[^-]+-(\d+)$/.exec(String(domId ?? ""));
    return m ? Number(m[1]) : null;
};

/** Número de tubo (buffer) de la clave de buffer de la cascada (`<padre>-<buffer>`). */
export const tuboDeClave = (clave) => {
    const n = Number(String(clave ?? "").split("-").pop());
    return Number.isFinite(n) && n > 0 ? n : null;
};

/** Cuerpo base de la API de conexión trasera según lo que lleva la punta; el hilo suelto se resuelve aparte. */
export const alcanceDeLleva = (lleva) => ({
    tubo: lleva.nivel === "troncal" ? null : tuboDeClave(lleva.buffer),
    numero: lleva.nivel === "hilo" ? (lleva.hilos[0]?.n ?? null) : null,
});

// #1992 — cascada anclada al ducto en el lienzo (tramo B de #1988). Pantalla fija: no escala con el zoom.
// #2154 — es la bandera de tres columnas; bajo `ANCHO_ESCRITORIO` las columnas se apilan (misma regla que su CSS).
export const ANCHO_BANDERA = 640;
export const ANCHO_APILADA = 320;
export const ALTO_BANDERA = 390;
export const ANCHO_ESCRITORIO = 1366;
export const SEPARACION = 6;

/** Hacia dónde abre la cascada: siempre al INTERIOR del cuarto (ducto derecho → izquierda; izquierdo → derecha). */
export const aperturaDeDucto = (lado) => (lado === "derecha" ? "izquierda" : "derecha");

/**
 * Estilo fijo (px de pantalla) de la bandera pegada al ancla (extremo interior del tubo, ya en coordenadas de ventana),
 * acotado para que quepa completa en la ventana. Apilada (pantalla chica) arranca arriba para aprovechar el alto.
 */
export const posicionAnclada = (ancla, hacia, ventana) => {
    const apilada = ventana.ancho < ANCHO_ESCRITORIO;
    const ancho = Math.min(apilada ? ANCHO_APILADA : ANCHO_BANDERA, ventana.ancho - 8);
    const top = apilada ? 48 : Math.max(48, Math.min(Math.round(ancla.y), ventana.alto - ALTO_BANDERA - 8));
    const lado = hacia === "izquierda" ? "right" : "left";
    const desde = hacia === "izquierda" ? ventana.ancho - ancla.x : ancla.x;
    return { [lado]: `${Math.max(4, Math.min(Math.round(desde + SEPARACION), ventana.ancho - ancho - 4))}px`, top: `${top}px` };
};

/** Texto de la etiqueta que sigue al cursor al arrastrar sobre un equipo (resultado de la previsualización). */
export const pistaDeDestino = (r) => {
    if (!r || r.error) return null;
    if (r.cabe) {
        const p = (r.puertos ?? []).find((x) => x.estado === "libre");
        return { ok: true, texto: `Suelta aquí · cabe en puerto trasero${p?.nombre ? ` ${p.nombre}` : ""}` };
    }
    return { ok: false, texto: r.mensaje ?? "No cabe aquí." };
};

/** Un arrastre corto (menos de `umbral` px) es un toque, no un jalón. */
export const esJalon = (a, b, umbral = 6) => Math.hypot(b.x - a.x, b.y - a.y) >= umbral;

/** #2020 — cable y entrada a conectar para una punta: los de la propia punta (ducto) o, si no, los de la troncal del lienzo. */
export const cableDeLleva = (lleva, troncalM2) => {
    if (lleva?.cable_id && lleva?.entrada_id) return { cableId: lleva.cable_id, entradaId: lleva.entrada_id };
    return troncalM2?.cable_id ? { cableId: troncalM2.cable_id, entradaId: troncalM2.id } : null;
};

/** #2020 — color de la línea punteada al jalar desde el ducto (rojo, como el diseño de #1988). */
export const COLOR_LINEA_DUCTO = "#c62828";

// #2021 — la API de hilos agrupa por tubo: {cable_id, total, por_estado, buffers: {"1": [hilo…], …}}.
/** Hilo `numero` del tubo `buffer` en esa respuesta (acepta objeto por tubo o lista de hilos plana). */
export const hiloDeRespuesta = (resp, buffer, numero) => {
    const b = resp?.buffers;
    const todos = Array.isArray(resp?.hilos) ? resp.hilos : Object.values(b ?? {}).flat();
    const delTubo = b && !Array.isArray(b) && b[buffer] ? b[buffer] : todos;
    return delTubo.find((h) => Number(h.buffer) === Number(buffer) && Number(h.numero) === Number(numero)) ?? null;
};

/** Caché de una sola carga por cable (comparte la promesa en vuelo); `limpiar()` al terminar el arrastre. */
export const cacheHilos = (cargar) => {
    const m = new Map();
    return {
        get: (cableId) => {
            if (!m.has(cableId)) m.set(cableId, cargar(cableId));
            return m.get(cableId);
        },
        limpiar: () => m.clear(),
    };
};

/**
 * #2037 — «conectado» de cada hilo de una troncal: asignaciones del modelo nuevo (`tubos` de entradas-detalle) o
 * conexión a un organizador (`org`: fila de `troncales_organizador`, mapa viejo o mismo nombre). El buffer de ambas
 * fuentes es el corrido del cable: con buffers padre, 1.1…1.8, 2.1… son 1…8, 9…
 */
export const marcarHilos = (fibers, tubos = [], org = null) => {
    const orden = [...new Set((fibers ?? []).map((f) => `${f.parent_buffer ?? 0}:${f.buffer}`))]
        .map((k) => k.split(":").map(Number))
        .sort((a, b) => a[0] - b[0] || a[1] - b[1])
        .map((p) => p.join(":"));
    const nombres = new Map((org?.organizadores ?? []).map((o) => [o.id, o.nombre]));
    const deOrg = new Map((org?.hilos ?? []).map((h) => [`${h.buffer}:${h.numero}`, h]));
    return (fibers ?? []).map((f) => {
        const buffer = orden.indexOf(`${Number(f.parent_buffer ?? 0)}:${Number(f.buffer)}`) + 1;
        const o = deOrg.get(`${buffer}:${Number(f.number)}`);
        const asignado = tubos.some((t) => t.tubo === buffer && (t.hilos_asignados ?? []).includes(Number(f.number)));
        const destino = o ? `Conectado a ${nombres.get(o.equipo_id) ?? "organizador"} · ${o.puerto_id ? `puerto ${o.puerto}` : "puerto sin registrar"}` : null;
        return { ...f, connected: asignado || !!o, destino, puerto_odf: o?.puerto_id ? o.puerto : null };
    });
};

/** #2037 — rótulo de una troncal conectada a un organizador (fila de cable de entradas-cables); null si no lo está. */
export const rotuloOrganizador = (cable) =>
    cable?.organizador
        ? {
              titulo: `Conectada a ${cable.organizador}`,
              conteo: `${cable.con_puerto} con puerto · ${cable.sin_puerto} sin puerto · ${cable.libres} libres`,
              corto: `Conectada a ${cable.organizador} · ${cable.con_puerto}/${cable.sin_puerto}/${cable.libres}`,
          }
        : null;

/**
 * #2036 — resumen del cable entero. Con hilos en la troncal se cuenta de ellos; sin ellos (cable sin trazo en el lienzo)
 * salen los totales del puente (`datos`: {total, usados, libres}) y no hay número de buffers.
 */
export const resumenCable = (troncal, datos = null) => {
    const buffers = buffersDe(troncal);
    const hilos = buffers.flatMap((b) => b.hilos);
    const total = hilos.length || Number(datos?.total ?? 0);
    const libres = hilos.length ? hilos.filter((h) => !h.conectado).length : Number(datos?.libres ?? total - Number(datos?.usados ?? 0));
    return { buffers: hilos.length ? buffers.length : null, libres, conectados: total - libres };
};

export const textoResumenCable = (nombre, r) =>
    [
        /^cable\b/i.test(nombre ?? "") ? nombre : `Cable ${nombre ?? ""}`.trim(),
        ...(r.buffers === null ? [] : [`${r.buffers} buffer${r.buffers === 1 ? "" : "s"}`]),
        `${r.libres} hilos libres (${r.conectados} ya conectados)`,
    ].join(" · ");

const rango = (a, b) => (a === b ? `${a}` : `${a}–${b}`);

/** #2036 — una línea por buffer de la previsualización: qué hilos van a qué puertos traseros. */
export const lineasPrevia = (r) =>
    (r?.buffers ?? []).map((b) => `Buffer ${b.buffer} · hilo${b.hilos === 1 ? "" : "s"} ${rango(b.hilo_desde, b.hilo_hasta)} → ${rango(b.puerto_desde, b.puerto_hasta)}`);

/** #2036 — ¿se ofrece «solo buffers completos»? Solo si no cabe todo y al menos un buffer entra entero. */
export const ofreceCompletos = (r) => !!r && !r.cabe && (r.completos?.buffers ?? 0) > 0;
