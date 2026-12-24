// #2063 — «Configurar caja de empalme»: modelo puro del diagrama de fusiones (sin Vue ni DOM).
// Lo usa CharolaFusiones.vue y lo corre MapaRedFusionesCajaJsTest. Un «cable» es una entrada de la caja
// ({route_id, current_input, text_node, fibers}); las fusiones son las conexiones hilo↔hilo ya guardadas.
// El diagrama es una lista de filas: cada fila lleva la barra de la izquierda, la de la derecha y su línea
// horizontal entre ambas, así las líneas son rectas, paralelas y no se pueden cruzar.
import { buffersDe } from "./cascadaEntradas.js";

/** El lado guardado (#2177); sin él, impares a la izquierda y pares a la derecha (como los paneles de entradas). */
export const ladoDeCable = (c) => (c?.lado === "izq" || c?.lado === "der" ? c.lado : Number(c?.current_input) % 2 === 0 ? "der" : "izq");

/** Orden dentro de la columna: el guardado (#2177) o, sin él, el número de la entrada. */
export const enOrden = (a, b) =>
    (a.orden ?? a.current_input ?? 0) - (b.orden ?? b.current_input ?? 0) || (a.current_input ?? 0) - (b.current_input ?? 0);

const claveHilo = (routeId, fiberId) => `${routeId}:${fiberId}`;

/** Índice de cables y de cada uno de sus hilos (con su buffer corrido, 1…n). */
export const indiceCables = (routes) => {
    const cables = [...(routes ?? [])].sort(enOrden);
    const hilos = new Map();
    const detalle = cables.map((c) => {
        const buffers = buffersDe(c);
        const porNumero = new Map((c.fibers ?? []).map((f) => [`${f.parent_buffer ?? ""}-${f.buffer}:${f.number}`, f]));
        buffers.forEach((b) => {
            b.fibras = b.hilos.map((h) => porNumero.get(`${b.clave}:${h.n}`));
            b.fibras.forEach((f) => f && hilos.set(claveHilo(c.route_id, f.id), { cable: c, buffer: b, fibra: f }));
        });
        return { cable: c, route_id: c.route_id, input: c.current_input, lado: ladoDeCable(c), total: (c.fibers ?? []).length, buffers };
    });
    return { cables: detalle, hilos };
};

/** Extremo de una conexión → su hilo en el índice (la entrada se toma de `from_route_id`/`to_route_id`). */
const extremoDe = (indice, con, lado) => indice.hilos.get(claveHilo(con[`${lado}_route_id`], con[`${lado}_id`])) ?? null;

/**
 * Uniones hilo↔hilo con los dos extremos en la caja, ya orientadas (`a` a la izquierda). `paso` = el cable sigue
 * sin cortarse (conexión implícita, sin id). Las ocultas con el ojo salen con `visible: false`.
 */
export const unionesDe = (indice, connections) => {
    const salida = [];
    for (const c of connections ?? []) {
        if (c.connection_type !== "fiber-to-fiber") continue;
        let a = extremoDe(indice, c, "from");
        let b = extremoDe(indice, c, "to");
        if (!a || !b) continue;
        const peso = (e) => (ladoDeCable(e.cable) === "izq" ? 0 : 1) * 1000 + Number(e.cable.current_input ?? 0);
        if (peso(b) < peso(a)) [a, b] = [b, a];
        salida.push({ a, b, id: c.modeloCaja ? null : c.id ?? null, modeloCaja: !!c.modeloCaja, paso: c.id === null || c.id === undefined, visible: c.visible !== false, data: c.data ?? null, conexion: c });
    }
    return salida;
};

/** Hilos conectados a un equipo (splitter, cliente…): no están fusionados, pero tampoco libres. */
export const hilosAEquipo = (indice, connections) => {
    const usados = new Set();
    for (const c of connections ?? []) {
        if (c.connection_type === "fiber-to-fiber") continue;
        ["from", "to"].forEach((lado) => {
            const e = extremoDe(indice, c, lado);
            if (e) usados.add(claveHilo(e.cable.route_id, e.fibra.id));
        });
    }
    return usados;
};

/**
 * Empalmes hilo↔hilo del modelo de la caja (#2011/#2013, lectura `completa`) como conexiones para el diagrama.
 * Van marcados `modeloCaja` (se ven aquí; se editan donde se capturan).
 */
export const empalmesComoConexiones = (completa, routes) => {
    const hilos = new Map();
    (completa?.entradas ?? []).forEach((en) =>
        (en.buffers ?? []).forEach((b) =>
            (b.hilos ?? []).forEach((h) => {
                const c = (routes ?? []).find((r) => r.id === en.ruta_id && (r.fibers ?? []).some((f) => f.id === h.fiber_id));
                if (c) hilos.set(h.id, { route_id: c.route_id, id: h.fiber_id });
            })
        )
    );
    return (completa?.empalmes ?? []).flatMap((e) => {
        const [a, b] = (e.extremos ?? []).map((x) => hilos.get(x.caja_hilo_id));
        if (!a || !b) return [];
        return [{ id: `caja-${e.id}`, modeloCaja: true, connection_type: "fiber-to-fiber", from_id: a.id, from_route_id: a.route_id, to_id: b.id, to_route_id: b.route_id, data: { type: e.tipo, loss_insertion_db: e.perdida_db } }];
    });
};

const orden = (e) => [Number(e.cable.current_input ?? 0), e.buffer.numero, Number(e.fibra.number)];
const comparar = (x, y) => {
    const p = [...orden(x.a), ...orden(x.b)];
    const q = [...orden(y.a), ...orden(y.b)];
    const i = p.findIndex((v, k) => v !== q[k]);
    return i < 0 ? 0 : p[i] - q[i];
};

/** El buffer entero de `a` va, hilo con el mismo número, a UN buffer entero del otro cable. */
const bufferCompleto = (uniones) => {
    const { a, b } = uniones[0];
    return (
        uniones.length === a.buffer.fibras.length &&
        uniones.length === b.buffer.fibras.length &&
        uniones.every(
            (u) => u.b.cable.route_id === b.cable.route_id && u.b.buffer.clave === b.buffer.clave && u.paso === uniones[0].paso && u.modeloCaja === uniones[0].modeloCaja && Number(u.a.fibra.number) === Number(u.b.fibra.number)
        )
    );
};

const barra = (e, nivel) => ({
    route_id: e.cable.route_id,
    input: e.cable.current_input,
    nivel,
    buffer: e.buffer.clave,
    bufferNombre: e.buffer.nombre,
    bufferNumero: e.buffer.numero,
    n: nivel === "hilo" ? e.fibra.number : null,
    fibras: nivel === "hilo" ? [e.fibra] : e.buffer.fibras,
});

const fila = (nivel, uniones, izq, der) => ({
    clave: `${nivel}|${izq?.route_id ?? ""}.${izq?.buffer ?? ""}.${izq?.n ?? ""}|${der?.route_id ?? ""}.${der?.buffer ?? ""}.${der?.n ?? ""}`,
    nivel,
    paso: uniones.length ? uniones.every((u) => u.paso) : false,
    visible: uniones.length ? uniones.some((u) => u.visible) : true,
    ids: uniones.map((u) => u.id).filter((id) => id !== null),
    uniones,
    izq,
    der,
});

/**
 * Filas del diagrama. `abiertos`: claves «routeId|claveBuffer» que se ven hilo por hilo.
 * Niveles: 'cable' (el más grueso), 'buffer' (grueso), 'hilo' (delgado), 'equipo' (hilo conectado a un splitter
 * o cliente) y 'libre' (punteada «sin fusionar»).
 */
export const filasDiagrama = (routes, connections, abiertos = new Set()) => {
    const indice = indiceCables(routes);
    const uniones = unionesDe(indice, connections).sort(comparar);
    const abierto = (e) => abiertos.has(`${e.cable.route_id}|${e.buffer.clave}`);

    // Hilos usados por cada extremo (una unión cuenta en sus dos cables).
    const usados = new Set();
    uniones.forEach((u) => [u.a, u.b].forEach((e) => usados.add(claveHilo(e.cable.route_id, e.fibra.id))));
    const equipos = hilosAEquipo(indice, connections);

    // 1) Agrupar por buffer de origen y reconocer los buffers completos.
    const porBuffer = new Map();
    uniones.forEach((u) => {
        const k = `${u.a.cable.route_id}|${u.a.buffer.clave}`;
        if (!porBuffer.has(k)) porBuffer.set(k, []);
        porBuffer.get(k).push(u);
    });
    let filas = [];
    for (const grupo of porBuffer.values()) {
        const { a, b } = grupo[0];
        if (bufferCompleto(grupo) && !abierto(a) && !abierto(b)) {
            filas.push(fila("buffer", grupo, barra(a, "buffer"), barra(b, "buffer")));
        } else {
            grupo.forEach((u) => filas.push(fila("hilo", [u], barra(u.a, "hilo"), barra(u.b, "hilo"))));
        }
    }

    // 2) Cable completo: todos los buffers de A van completos a todos los de B, en el mismo orden.
    const info = new Map(indice.cables.map((c) => [c.route_id, c]));
    const porPar = new Map();
    filas.forEach((f) => {
        const k = `${f.izq.route_id}|${f.der.route_id}`;
        if (!porPar.has(k)) porPar.set(k, []);
        porPar.get(k).push(f);
    });
    for (const grupo of porPar.values()) {
        const A = info.get(grupo[0].izq.route_id);
        const B = info.get(grupo[0].der.route_id);
        const entero =
            A.buffers.length > 1 &&
            A.total === B.total &&
            grupo.length === A.buffers.length &&
            grupo.every((f) => f.nivel === "buffer" && f.izq.bufferNumero === f.der.bufferNumero && f.paso === grupo[0].paso);
        if (!entero) continue;
        const punta = (c) => ({ route_id: c.route_id, input: c.input, nivel: "cable", buffer: null, bufferNombre: null, bufferNumero: null, n: null, fibras: c.cable.fibers });
        const unica = fila("cable", grupo.flatMap((f) => f.uniones), punta(A), punta(B));
        filas = filas.filter((f) => !grupo.includes(f));
        filas.push(unica);
    }
    const pos = (f) => [f.izq.input, f.izq.bufferNumero ?? 0, Number(f.izq.n ?? 0), f.der.input, f.der.bufferNumero ?? 0, Number(f.der.n ?? 0)];
    filas.sort((x, y) => {
        const p = pos(x);
        const q = pos(y);
        const i = p.findIndex((v, k) => v !== q[k]);
        return i < 0 ? 0 : p[i] - q[i];
    });

    // 3) Lo que no está fusionado: buffers sin ninguna unión (o sus hilos, si están abiertos) y, en un buffer
    //    abierto a medias, sus hilos libres. Se emparejan izquierda y derecha en la misma fila.
    const libres = { izq: [], der: [] };
    const conEquipo = { izq: [], der: [] };
    indice.cables.forEach((c) => {
        c.buffers.forEach((b) => {
            const sueltos = b.fibras.filter((f) => !usados.has(claveHilo(c.route_id, f.id)) && !equipos.has(claveHilo(c.route_id, f.id)));
            const e = (fibra) => ({ cable: c.cable, buffer: b, fibra });
            b.fibras.filter((f) => equipos.has(claveHilo(c.route_id, f.id))).forEach((f) => conEquipo[c.lado].push(barra(e(f), "hilo")));
            if (abiertos.has(`${c.route_id}|${b.clave}`)) sueltos.forEach((f) => libres[c.lado].push(barra(e(f), "hilo")));
            else if (sueltos.length === b.fibras.length && sueltos.length) libres[c.lado].push(barra(e(sueltos[0]), "buffer"));
        });
    });
    for (const [nivel, listas] of [["equipo", conEquipo], ["libre", libres]]) {
        for (let i = 0; i < Math.max(listas.izq.length, listas.der.length); i++) {
            filas.push(fila(nivel, [], listas.izq[i] ?? null, listas.der[i] ?? null));
        }
    }
    return filas;
};

/** Resumen de cada cable para su tarjeta: hilos libres y, por buffer, cuántos quedan sin fusionar. */
export const resumenCables = (routes, connections) => {
    const indice = indiceCables(routes);
    const usados = new Set();
    unionesDe(indice, connections).forEach((u) => [u.a, u.b].forEach((e) => usados.add(claveHilo(e.cable.route_id, e.fibra.id))));
    hilosAEquipo(indice, connections).forEach((k) => usados.add(k));
    return new Map(
        indice.cables.map((c) => {
            const buffers = new Map(c.buffers.map((b) => [b.clave, { nombre: b.nombre, total: b.fibras.length, libres: b.fibras.filter((f) => !usados.has(claveHilo(c.route_id, f.id))).length, fibras: b.fibras }]));
            return [c.route_id, { ...c, buffers, libres: [...buffers.values()].reduce((s, b) => s + b.libres, 0) }];
        })
    );
};

/**
 * Qué se fusiona al jalar la punta de `origen` sobre `destino` ({route_id, buffer, n}) en el modo
 * 'cable' | 'buffer' | 'hilo'. `libre(fibra)` dice si un hilo se puede usar. Empareja por número de hilo (y, en el
 * cable completo, por posición del buffer). Devuelve {pares, porBuffer, omitidos} o {error}.
 */
export const planFusion = (routes, origen, destino, modo, libre) => {
    const indice = indiceCables(routes);
    const A = indice.cables.find((c) => c.route_id === origen?.route_id);
    const B = indice.cables.find((c) => c.route_id === destino?.route_id);
    if (!A || !B) return { error: "Suelta la punta sobre un cable de la caja." };
    if (A.route_id === B.route_id) return { error: "Elige el otro cable: no se fusiona una entrada consigo misma." };
    const buffer = (c, clave) => c.buffers.find((b) => b.clave === clave);

    let grupos;
    if (modo === "cable") {
        grupos = A.buffers.map((b, i) => ({ a: b, b: B.buffers[i] ?? null }));
    } else {
        const ba = buffer(A, origen.buffer);
        const bb = destino.buffer === null || destino.buffer === undefined ? B.buffers.find((x) => x.numero === ba?.numero) : buffer(B, destino.buffer);
        if (!ba) return { error: modo === "hilo" ? "Jala un hilo: abre su buffer." : "Jala un buffer." };
        if (!bb) return { error: "Suelta la punta sobre un buffer del otro cable." };
        grupos = [{ a: ba, b: bb }];
    }

    const pares = [];
    const porBuffer = [];
    let omitidos = 0;
    for (const g of grupos) {
        let origenes = g.a.fibras;
        if (modo === "hilo") origenes = origenes.filter((f) => f.number === origen.n);
        const suyos = [];
        for (const f of origenes) {
            // Un hilo suelto cae en el hilo señalado; si se soltó sobre el buffer, en el del mismo número.
            const numero = modo === "hilo" ? destino.n ?? f.number : f.number;
            const t = g.b?.fibras.find((x) => x.number === numero);
            if (!libre(f)) continue;
            if (!t || !libre(t)) {
                omitidos++;
                continue;
            }
            suyos.push({ a: f, b: t });
        }
        pares.push(...suyos);
        if (suyos.length) {
            porBuffer.push({
                origen: g.a.nombre,
                destino: g.b.nombre,
                hilos: suyos.map((p) => p.a.number),
                completo: suyos.length === g.a.fibras.length && suyos.length === g.b.fibras.length,
            });
        }
    }
    if (!pares.length) return { error: "No hay hilos libres que coincidan en el destino." };
    return { pares, porBuffer, omitidos };
};

/** Solo los pares de los buffers que entran completos (opción «solo buffers completos»). */
export const soloCompletos = (plan) => {
    const completos = new Set(plan.porBuffer.filter((b) => b.completo).map((b) => b.origen));
    const dentro = new Set();
    let i = 0;
    plan.porBuffer.forEach((b) => {
        const tramo = plan.pares.slice(i, i + b.hilos.length);
        i += b.hilos.length;
        if (completos.has(b.origen)) tramo.forEach((p) => dentro.add(p));
    });
    return plan.pares.filter((p) => dentro.has(p));
};

/** Los tres modos de fusionar por arrastre (los comparten «Fusiones» y «Banderas»). */
export const MODOS = [
    { label: "Cable completo", value: "cable" },
    { label: "Un buffer", value: "buffer" },
    { label: "Un hilo", value: "hilo" },
];
export const AYUDA_MODO = {
    cable: "Jala la punta de un cable y suéltala sobre el otro.",
    buffer: "Jala la punta de un buffer y suéltala sobre un buffer del otro cable.",
    hilo: "Abre un buffer, jala la punta de un hilo y suéltala sobre un hilo del otro cable.",
};

export const TIPOS = { fusion: "Fusión", conectorizado: "Conectorizado", mecanico: "Mecánico", linea: "Línea" };

/** Texto del empalme junto al rombo: tipo y pérdida; con varios hilos, la suma no se inventa: se dice el rango. */
export const textoEmpalme = (f) => {
    if (f.paso) return "pasa sin cortar";
    if (f.nivel === "libre") return "sin fusionar";
    if (f.nivel === "equipo") return "conectado a un equipo";
    const tipos = [...new Set(f.uniones.map((u) => TIPOS[u.data?.type]).filter(Boolean))];
    const perdidas = f.uniones.map((u) => u.data?.loss_insertion_db).filter((v) => v !== null && v !== undefined && v !== "").map(Number);
    const min = Math.min(...perdidas);
    const max = Math.max(...perdidas);
    const est = f.uniones.some((u) => u.data?.estimado === true); // #3064: estimada, no medida
    return [
        tipos.length === 1 ? tipos[0] : tipos.length > 1 ? "Varios tipos" : null,
        perdidas.length ? `${est ? "~" : ""}${min === max ? `${min} dB` : `${min}–${max} dB`}${est ? " est." : ""}` : null,
    ].filter(Boolean).join(" · ");
};
