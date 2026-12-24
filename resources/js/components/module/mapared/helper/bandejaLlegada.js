// #2164 — cálculo de la «bandeja de llegada» de la vista Atrás: buffers e hilos de un cable que llega a un
// organizador y qué pasa al tocar un puerto. Entradas: `buffers` de GET cables/{id}/hilos y `conexiones`/`traseros`
// de `ducto-lineas` (no pide nada más). Lógica PURA, sin DOM ni red: se prueba con Node
// (tests/Unit/js/bandejaLlegada.harness.mjs). No escribe: colocar usa `conexion-trasera` y quitar `desasignar`.

export const tituloHilos = (tubo) => `Hilos · Buffer ${tubo}`;

export const textoPuerto = (nombre) => `puerto ${String(nombre).padStart(2, "0")}`;

const estadoDe = (conexion) => {
    if (!conexion) return "libre";
    return conexion.puerto_id ? `colocado · ${textoPuerto(conexion.puerto)}` : "colocado, sin puerto registrado";
};

/**
 * Buffers del cable con sus hilos, en orden. `color(n)` da el color de norma de la posición n.
 * `quitable` = colocado desde el lienzo (las conexiones del mapa viejo no se borran desde aquí).
 */
export const buffersDeBandeja = (buffers = {}, conexiones = [], color = () => "#1e88e5") => {
    const puestos = new Map((conexiones ?? []).map((c) => [`${c.tubo}:${c.hilo}`, c]));
    return Object.values(buffers ?? {})
        .flat()
        .sort((a, b) => a.buffer - b.buffer || a.numero - b.numero)
        .reduce((lista, h) => {
            let b = lista[lista.length - 1];
            if (b?.tubo !== h.buffer) lista.push((b = { tubo: h.buffer, hex: color(h.buffer), colocados: 0, hilos: [] }));
            const c = puestos.get(`${h.buffer}:${h.numero}`);
            if (c) b.colocados += 1;
            b.hilos.push({
                hilo_id: h.id, tubo: h.buffer, numero: h.numero, hex: color(h.numero),
                colocado: !!c, puerto_id: c?.puerto_id ?? null, estado: estadoDe(c),
                quitable: c?.origen === "lienzo",
                // #2178: fusión del pigtail (la manda el servidor solo si el hilo está bien colocado en un puerto trasero).
                fusion_db: c?.fusion_db ?? null, estimada: !!c?.fusion_estimada,
            });
            return lista;
        }, []);
};

/**
 * Qué pasa al tocar un puerto trasero con un hilo elegido. Si no se puede, `aviso` y no se hace nada.
 * `traseros` = [{id, ocupado}] de `ducto-lineas`.
 * @returns {{cuerpo: object}|{aviso: string}}
 */
export const colocarEnPuerto = ({ hilo, puertoId, traseros = [], cableId, entradaId = null, equipoId }) => {
    if (!hilo) return { aviso: "Elige primero un hilo en la bandeja." };
    if (hilo.colocado) return { aviso: `Ese hilo ya está colocado (${hilo.estado}). Deshazlo antes de moverlo.` };
    const puerto = (traseros ?? []).find((p) => p.id === puertoId);
    if (!puerto) return { aviso: "Ese no es un puerto trasero: los cables del ducto solo se conectan por atrás." };
    if (puerto.ocupado) return { aviso: "Ese puerto ya está ocupado." };
    return { cuerpo: { cable_id: cableId, entrada_id: entradaId, equipo_id: equipoId, puerto_inicial_id: puertoId, hilo_id: hilo.hilo_id } };
};

export const FUSION_MAX_DB = 5;

/**
 * #2178: lo escrito en el campo de fusión → dB con dos decimales. Vacío = null (vuelve a «estimada»). Acepta coma
 * decimal. @returns {{db: number|null}|{aviso: string}}
 */
export const leerFusion = (texto) => {
    const t = String(texto ?? "").trim().replace(",", ".");
    if (t === "") return { db: null };
    const v = Number(t);
    if (!Number.isFinite(v) || v < 0 || v > FUSION_MAX_DB) return { aviso: `La pérdida de una fusión va de 0 a ${FUSION_MAX_DB} dB.` };
    return { db: Math.round(v * 100) / 100 };
};

/**
 * #2179: la respuesta de `ducto-lineas` con la fusión recién capturada de un hilo, para pintar campo y puerto sin
 * esperar al servidor. No modifica la original (sirve para volver atrás si el guardado falla).
 */
export const conFusion = (ducto, hiloId, db) => ({
    ...ducto,
    cables: (ducto?.cables ?? []).map((c) =>
        (c.conexiones ?? []).some((k) => k.hilo_id === hiloId)
            ? { ...c, conexiones: c.conexiones.map((k) => (k.hilo_id === hiloId ? { ...k, fusion_db: db, fusion_estimada: false } : k)) }
            : c
    ),
});

/** #2178: suma de las fusiones de todos los hilos colocados del cable y cuántas siguen estimadas. */
export const sumaFusiones = (buffers = []) => {
    const con = (buffers ?? []).flatMap((b) => b.hilos).filter((h) => h.fusion_db !== null);
    const db = con.reduce((t, h) => t + Math.round(h.fusion_db * 100), 0) / 100;
    return { db, fusiones: con.length, estimadas: con.filter((h) => h.estimada).length };
};

export const textoSumaFusiones = ({ db, fusiones, estimadas }) =>
    !fusiones ? "Fusiones de este cable: sin hilos colocados." : `Fusiones de este cable: ${db.toFixed(2)} dB${estimadas ? ` (${estimadas} de ${fusiones} estimadas)` : ""}`;

export const HILOS_POR_FILA = 12;

/** #2175: filas de doce de los puertos traseros de un organizador, en el orden del equipo (por id, como el servidor). */
export const filasDeTraseros = (ids = []) => {
    const orden = [...ids].sort((a, b) => a - b);
    return Array.from({ length: Math.ceil(orden.length / HILOS_POR_FILA) }, (_, i) => ({
        n: i + 1,
        puertoIds: orden.slice(i * HILOS_POR_FILA, (i + 1) * HILOS_POR_FILA),
    }));
};

/**
 * #2175: qué pasa al tocar «fila N» con un buffer elegido: sus hilos caen en orden desde el primer puerto de la fila.
 * Nunca a medias: si no se puede, `aviso`. `fila_completa` hace que el servidor lo vuelva a exigir bajo su candado.
 * @returns {{cuerpo: object}|{aviso: string}}
 */
export const colocarEnFila = ({ buffer, fila, traseros = [], cableId, entradaId = null, equipoId }) => {
    if (!buffer) return { aviso: "Elige primero un buffer en la bandeja." };
    if (buffer.colocados) return { aviso: `El buffer ${buffer.tubo} ya tiene hilos colocados (${buffer.colocados}). Deshazlos antes de colocar la fila.` };
    if (buffer.hilos.length > HILOS_POR_FILA) return { aviso: `El buffer ${buffer.tubo} tiene ${buffer.hilos.length} hilos: no cabe en una fila de doce.` };
    const ids = fila?.puertoIds ?? [];
    const libres = new Set((traseros ?? []).filter((p) => !p.ocupado).map((p) => p.id));
    const n = ids.filter((id) => libres.has(id)).length;
    if (n < HILOS_POR_FILA) return { aviso: `La fila ${fila?.n} no tiene doce puertos libres (${n} libres). No se colocó nada.` };
    return { cuerpo: { cable_id: cableId, entrada_id: entradaId, equipo_id: equipoId, puerto_inicial_id: ids[0], tubo: buffer.tubo, fila_completa: true } };
};

/** #2175: del lote de una fila, los hilos que siguen en el puerto donde ese lote los puso (los que su «Deshacer» quita). */
export const pendientesDeLote = (lote, buffers = []) => {
    const donde = new Map((buffers ?? []).flatMap((b) => b.hilos).map((h) => [h.hilo_id, h.puerto_id]));
    return lote.pares.filter((p) => donde.get(p.hilo_id) === p.puerto_id).map((p) => p.hilo_id);
};

export const ETIQUETA_FILA = { ancho: 42, alto: 20, separacion: 4 };

/**
 * #2175: dónde va cada «fila N» (px de pantalla). `filas` = [{n, cajas}] con la caja de cada puerto dibujado (null si no
 * se ve). Solo hay etiqueta si el primer puerto se ve, la fila ocupa un solo renglón y empieza ese renglón (a su
 * izquierda no hay puertos de otra fila). Si los renglones van más juntos que la etiqueta, las pares se recorren a la
 * izquierda para que cada una conserve sus 20 px de zona activa.
 */
export const lugaresDeFilas = (filas = []) => {
    const medio = (c) => (c.top + c.bottom) / 2;
    const mismo = (a, b) => Math.abs(medio(a) - medio(b)) < (a.bottom - a.top) / 2;
    const todas = filas.flatMap((f) => f.cajas.filter(Boolean).map((c) => ({ ...c, n: f.n })));
    const lista = filas.reduce((salida, f) => {
        const cajas = f.cajas.filter(Boolean);
        if (!f.cajas[0] || !cajas.every((c) => mismo(f.cajas[0], c))) return salida;
        const izq = Math.min(...cajas.map((c) => c.left));
        if (todas.some((c) => c.n !== f.n && c.left < izq && mismo(f.cajas[0], c))) return salida;
        return [...salida, { n: f.n, izq, y: medio(f.cajas[0]) }];
    }, []);
    const { ancho, alto, separacion } = ETIQUETA_FILA;
    // Cuántas columnas escalonadas hacen falta para que dos etiquetas de la misma columna disten al menos su alto.
    const paso = Math.min(alto, ...lista.slice(1).map((f, i) => Math.abs(f.y - lista[i].y) / (f.n - lista[i].n)));
    const columnas = Math.ceil(alto / Math.max(paso, 1));
    return lista.map((f) => ({
        n: f.n,
        left: Math.round(f.izq - separacion - ancho - ((f.n - 1) % columnas) * (ancho + 2)),
        top: Math.round(f.y - alto / 2),
    }));
};

export const ANCHO_BANDEJA = 250;

/** Lugar fijo (px de pantalla) de la bandeja: a la derecha del organizador y, si no cabe, a su izquierda o pegada al borde. */
export const posicionBandeja = (equipo, ventana, separacion = 8, ancho = ANCHO_BANDEJA) => {
    const tope = Math.max(4, ventana.ancho - ancho - 4);
    if (!equipo) return { left: tope, top: 120 };
    // #2503: columna angosta pegada a la IZQUIERDA del ODF; si no cabe, a la derecha.
    let left = equipo.left - separacion - ancho;
    if (left < 4) left = Math.min(equipo.right + separacion, tope);
    // Siempre deja a la vista un alto útil de la bandeja.
    const top = Math.max(60, Math.min(equipo.top, ventana.alto - 360));
    return { left: Math.round(left), top: Math.round(top) };
};

/** #2218: cable que muestra la bandeja fija: el elegido; si no, el que ya llega a ese equipo; si no, el primero. */
export const cableDeBandeja = (cables = [], elegido = null, equipoId = null) =>
    (cables ?? []).find((c) => c.cable_id === elegido)
    ?? (cables ?? []).find((c) => (c.conexiones ?? []).some((k) => k.equipo_id === equipoId))
    ?? cables?.[0]
    ?? null;

/**
 * #3205: una bandeja por ODF. `equipos` = los que tienen puertos traseros; `principal` = el último tocado o el primero.
 * @returns [{id, principal}]
 */
export const bandejasDeSite = (equipos = [], principal = null, esOdf = () => true) =>
    (equipos ?? [])
        .filter((e) => esOdf(e) || e.id === principal)
        .map((e) => ({ id: e.id, principal: e.id === principal }));

/**
 * #3205: cable de la bandeja de UN ODF: el soltado sobre él, o el que ya tiene hilos en él. Solo el principal ofrece
 * además un cable todavía sin ningún hilo colocado (para empezar). Sin ninguno → null («Sin cable de llegada»).
 */
export const cableDeOdf = (cables = [], elegido = null, equipoId = null, principal = false) =>
    (cables ?? []).find((c) => c.cable_id === elegido)
    ?? (cables ?? []).find((c) => (c.conexiones ?? []).some((k) => k.equipo_id === equipoId))
    ?? (principal ? (cables ?? []).find((c) => !(c.conexiones ?? []).length) : null)
    ?? null;

/** #2218: filas de doce con los doce puertos libres (las que ofrece «Colocar buffer»). */
export const filasLibres = (filas = [], traseros = []) => {
    const libres = new Set((traseros ?? []).filter((p) => !p.ocupado).map((p) => p.id));
    return filas.filter((f) => f.puertoIds.filter((id) => libres.has(id)).length >= HILOS_POR_FILA).map((f) => f.n);
};

/**
 * #2218: líneas «renglón de la bandeja → puerto» (px de pantalla). El buffer elegido lleva una por hilo; los demás se
 * agrupan en una sola por buffer. Cada trazo sale del renglón, baja o sube junto al equipo y corre por el hueco bajo la
 * fila del puerto: termina en su borde inferior, sin taparlo.
 * `renglones` = {hilo_id: caja}, `cabeceras` = {tubo: caja}, `puertos` = {puerto_id: caja}; `cuerpo` recorta la altura.
 */
export const lineasDeBandeja = ({ buffers = [], tubo = null, renglones = {}, cabeceras = {}, puertos = {}, cuerpo = null, equipo = null }) => {
    const r1 = (v) => Math.round(v * 10) / 10;
    const salida = (caja, puerto) => {
        const medio = (caja.top + caja.bottom) / 2;
        const y = cuerpo ? Math.min(cuerpo.bottom, Math.max(cuerpo.top, medio)) : medio;
        const aDerecha = (caja.left + caja.right) / 2 >= (puerto.left + puerto.right) / 2;
        const x = aDerecha ? caja.left : caja.right;
        const guia = equipo ? (aDerecha ? Math.min(x - 4, equipo.right + 4) : Math.max(x + 4, equipo.left - 4)) : x + (aDerecha ? -12 : 12);
        return `M${r1(x)} ${r1(y)}H${r1(guia)}V${r1(puerto.bottom + 3)}H${r1((puerto.left + puerto.right) / 2)}V${r1(puerto.bottom)}`;
    };
    const lineas = [];
    for (const b of buffers ?? []) {
        const puestos = b.hilos.filter((h) => h.puerto_id && puertos[h.puerto_id]);
        if (b.tubo === tubo) {
            for (const h of puestos) {
                if (!renglones[h.hilo_id]) continue;
                lineas.push({ clave: `h${h.hilo_id}`, d: salida(renglones[h.hilo_id], puertos[h.puerto_id]), hex: h.hex, puertos: [h.puerto_id], agrupada: false });
            }
        } else if (puestos.length && cabeceras[b.tubo]) {
            lineas.push({ clave: `b${b.tubo}`, d: puestos.map((h) => salida(cabeceras[b.tubo], puertos[h.puerto_id])).join(""), hex: b.hex, puertos: puestos.map((h) => h.puerto_id), agrupada: true });
        }
    }
    return lineas;
};

/**
 * #3040: trazo del cable que baja del ducto hasta la bandeja de llegada (vista Atrás). `caja` = caja en pantalla de la
 * línea del cable en el ducto; `panel` = caja de la cabecera de la bandeja. Parte del extremo de la línea más cercano a
 * la bandeja y llega a su borde más próximo en trazo ortogonal. Devuelve {d} o null si falta alguna caja.
 */
export const trazoCableABandeja = (caja, panel) => {
    if (!caja || !panel || !panel.width) return null;
    const r1 = (v) => Math.round(v * 10) / 10;
    const py = panel.top + Math.min(14, panel.height / 2);
    const aIzq = (caja.left + caja.right) / 2 <= (panel.left + panel.right) / 2;
    const px = aIzq ? panel.left : panel.right;
    const esquinas = [[caja.left, caja.top], [caja.right, caja.top], [caja.left, caja.bottom], [caja.right, caja.bottom]];
    const [ex, ey] = esquinas.reduce((m, c) => (Math.hypot(c[0] - px, c[1] - py) < Math.hypot(m[0] - px, m[1] - py) ? c : m));
    const mx = r1((ex + px) / 2);
    return { d: `M${r1(ex)} ${r1(ey)}H${mx}V${r1(py)}H${r1(px)}` };
};

/** #2768: id de puerto desde el id del elemento del lienzo (`...-<id>`), o null. */
export const puertoIdDeElemento = (elId) => {
    const m = /-(\d+)$/.exec(String(elId ?? ""));
    return m ? Number(m[1]) : null;
};

/**
 * #2768: la fila de doce que contiene `puertoId`. `ids` = ids de los puertos traseros del equipo (el servidor los
 * parte en filas de doce por id ascendente). Devuelve {inicio, ids} o null si el puerto no está en una fila completa.
 */
export const filaDePuerto = (ids = [], puertoId) => {
    const orden = [...new Set(ids)].sort((a, b) => a - b);
    const i = orden.indexOf(puertoId);
    if (i < 0) return null;
    const fila = orden.slice(i - (i % HILOS_POR_FILA), i - (i % HILOS_POR_FILA) + HILOS_POR_FILA);
    return fila.length === HILOS_POR_FILA ? { inicio: fila[0], ids: fila } : null;
};

/** #2768: «Hilo 3 del buffer 2 (Cable X)» de lo que ocupa cada puerto, para los avisos. */
export const ocupantesDePuertos = (cables = []) => {
    const mapa = new Map();
    for (const c of cables ?? []) for (const k of c.conexiones ?? []) if (k.puerto_id) mapa.set(k.puerto_id, `hilo ${k.hilo} del buffer ${k.tubo} (${c.nombre})`);
    return mapa;
};

/**
 * #2768: marcas por puerto. Un buffer con todos sus hilos colocados es «fila» (fondo verde); lo demás es «hilo único»
 * (borde ámbar; «sin medir» si nadie capturó su pérdida). Devuelve Map puerto_id → {tipo, hex, db, sinMedir, texto}.
 */
export const marcasDePuertos = (buffers = [], conexiones = []) => {
    const porHilo = new Map((conexiones ?? []).map((c) => [`${c.tubo}:${c.hilo}`, c]));
    const marcas = new Map();
    for (const b of buffers) {
        const completo = b.hilos.length > 0 && b.colocados === b.hilos.length;
        for (const h of b.hilos) {
            const c = porHilo.get(`${h.tubo}:${h.numero}`);
            if (!h.puerto_id || !c) continue;
            const db = c.fusion_db ?? null;
            marcas.set(h.puerto_id, {
                tipo: completo ? "fila" : "unico", hex: h.hex, db, sinMedir: !!c.fusion_estimada || db === null, hiloId: h.hilo_id,
                texto: `Hilo ${h.numero} · Buffer ${h.tubo} · ${db === null ? "sin medir" : `${db} dB${c.fusion_estimada ? " (estimada)" : ""}`}`,
            });
        }
    }
    return marcas;
};
