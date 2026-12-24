// #2174 (etapa 3 de #2150) — splitters en la vista «Banderas» de la caja de empalme: cálculo puro (sin Vue ni DOM).
// Lo usan CharolaBanderas.vue y AccionesFusion.vue; lo corre MapaRedBanderasCajaJsTest. Un splitter es un equipo
// `type: 'splitter'` con un puerto 'in' (IN) y sus salidas; sus uniones son las conexiones ya guardadas de la caja.
import { indiceCables, textoEmpalme } from "./fusionesCaja.js";
import { calidadEmpalme, claveBuffer, claveCable, UMBRALES_DB } from "./banderasCaja.js";
import { dropsOcupados, fusionDeCliente } from "./derivacionCaja.js";

export const anclaPuerto = (portId) => `p:${portId}`;
export const anclaCliente = (portId) => `c:${portId}`;

/** #2231 — cola blanca (splitter «blanco», el caso por defecto). */
export const COLA_BLANCA = { numero: null, nombre: "blanco" };

/** #2231 — color de la cola de una salida: blanca, o en «pintado» el TIA-598 guardado o el de su número. */
export const colaDePuerto = (device, port) => {
    if (device?.color_splitter !== "pintado") return COLA_BLANCA;
    const numero = Number(port?.color_cola) || ((Math.max(Number(port?.name) || 1, 1) - 1) % 12) + 1;
    return { numero, nombre: null };
};

/**
 * #2231 — pérdida de una fusión tal como se ve junto a un puerto del splitter (y en la bandera IN): calidad para el
 * código de color y texto «0.05 dB», o «— dB» si no se ha medido. Es el mismo dato que el rombo de esa fusión.
 */
export const dbDeFusion = (fusion, umbrales = UMBRALES_DB) => {
    const db = fusion?.data?.loss_insertion_db;
    const calidad = calidadEmpalme(db, umbrales);
    const est = fusion?.data?.estimado === true && calidad !== "sin-dato"; // #3064: estimada, no medida
    return { calidad, estimado: est, texto: calidad === "sin-dato" ? "— dB" : `${est ? "~" : ""}${Number(db).toFixed(2)} dB${est ? " est." : ""}` };
};

/** #2320 — color de la potencia óptica del cliente: mismos cortes que la caja de servicio (-24 y -27 dBm). */
export const nivelPotencia = (dbm) => {
    if (dbm === null || dbm === undefined || dbm === "" || !Number.isFinite(Number(dbm))) return "gris";
    return Number(dbm) <= -27 ? "rojo" : Number(dbm) <= -24 ? "ambar" : "verde";
};
export const HEX_POTENCIA = { verde: "#2e7d32", ambar: "#f59f00", rojo: "#d32f2f", gris: "#78909c" };

/** #2320 — franja de la bandera según el estado del servicio. */
export const franjaEstado = (estado) => ({ Activo: "verde", Bloqueado: "rojo", Cancelado: "gris" })[estado] ?? "ambar";

/** #2320 — puerto de cada cliente puesto en la caja → su equipo y su puerto. */
const indiceClientes = (devices) =>
    new Map((devices ?? []).filter((d) => d.type === "client" && d.ports?.[0]).map((d) => [d.ports[0].id, { device: d, port: d.ports[0] }]));

const textoCliente = ({ port }) => `Cliente ${port.client?.client_id ?? "sin ficha"}`;

/**
 * #2324 — clientes de la bandeja inferior que se pueden ligar a un puerto: con tarjeta en la charola que se ve (el
 * mismo criterio que «Equipos y puertos», donde solo se une lo que está en pantalla) y todavía sin unión.
 */
export const clientesPorLigar = (devices, connections, charolaId) =>
    dropsOcupados((devices ?? []).find((d) => d.type === "drop")).flatMap((drop) => {
        const { port, texto } = fusionDeCliente(drop.client_id, { connections, devices });
        if (!port || texto) return [];
        const equipo = devices.find((d) => d.type === "client" && d.ports?.[0] === port);
        if ((equipo?.parent_id ?? null) !== (charolaId ?? null)) return [];
        return [{
            clienteId: drop.client_id,
            port,
            numero: drop.client.client_id ?? "Sin ficha",
            nombre: drop.client.client_name_with_fathers_names || port.name || "",
        }];
    });

/** Splitters de la charola que se ve (mismo criterio que «Equipos y puertos»). */
export const splittersDeCharola = (devices, charolaId) =>
    (devices ?? []).filter((d) => d.type === "splitter" && (d.parent_id ?? null) === (charolaId ?? null));

/** Pérdida del splitter: la guardada en el equipo o la típica de su relación (config del servidor); si no, null. */
export const perdidaSplitter = (device, tipicas = {}) => {
    const propia = device?.data?.perdida_db;
    if (propia !== null && propia !== undefined && propia !== "") return { db: Number(propia), tipica: false };
    const t = tipicas?.[relacionSplitter(device)];
    return { db: t === undefined ? null : Number(t), tipica: t !== undefined };
};

export const relacionSplitter = (device) => `1:${Number(device?.data?.ports) || (device?.ports ?? []).filter((p) => p.type !== "in").length}`;

const esDe = (c, lado, port) => c[`${lado}_type`] === port.model_type && c[`${lado}_id`] === port.id;

/** Para cada puerto de todos los splitters: su equipo y el número que se ve. */
const indicePuertos = (devices) => {
    const mapa = new Map();
    (devices ?? []).filter((d) => d.type === "splitter").forEach((d) =>
        (d.ports ?? []).forEach((p) => mapa.set(p.id, { device: d, port: p, etiqueta: p.type === "in" ? "IN" : `${Number(p.name) || p.name}` }))
    );
    return mapa;
};

/** El otro extremo de la conexión de un puerto: hilo, puerto de otro splitter u otro equipo. */
const otroExtremo = (c, port, indice, puertos, clientes = new Map()) => {
    const otro = esDe(c, "from", port) ? "to" : "from";
    const hilo = indice.hilos.get(`${c[`${otro}_route_id`]}:${c[`${otro}_id`]}`);
    if (hilo && c[`${otro}_type`] !== port.model_type) return { hilo };
    if (c[`${otro}_type`] === port.model_type && puertos.has(c[`${otro}_id`])) return { puerto: puertos.get(c[`${otro}_id`]) };
    if (c[`${otro}_type`] === port.model_type && clientes.has(c[`${otro}_id`])) return { cliente: clientes.get(c[`${otro}_id`]) };
    return {};
};

const conexionDe = (connections, port) => (connections ?? []).find((c) => esDe(c, "from", port) || esDe(c, "to", port)) ?? null;

/**
 * Tarjetas de los splitters de la charola. Cada puerto lleva `hilo` ({numero, buffer}) cuando está unido a un hilo:
 * de ahí toma su color (REGLA: el IN toma el color de su hilo). `con` describe a qué está unido.
 */
export const tarjetasSplitter = (devices, routes, connections, charolaId, tipicas = {}) => {
    const indice = indiceCables(routes);
    const puertos = indicePuertos(devices);
    const clientes = indiceClientes(devices);
    return splittersDeCharola(devices, charolaId).map((d) => {
        const vista = (port) => {
            const c = conexionDe(connections, port);
            const o = c ? otroExtremo(c, port, indice, puertos, clientes) : null;
            return {
                port,
                clave: anclaPuerto(port.id),
                cola: port.type === "in" ? null : colaDePuerto(d, port),
                etiqueta: puertos.get(port.id).etiqueta,
                libre: !c,
                // #2231: la fusión del puerto (la de entrada se ve y se edita en la bandera IN).
                fusion: c ? { id: c.id ?? null, data: c.data ?? null, conexion: c } : null,
                hilo: o?.hilo ? { numero: Number(o.hilo.fibra.number), buffer: Number(o.hilo.fibra.buffer ?? o.hilo.buffer.numero) } : null,
                // #2320: el cliente conectado a este puerto (su bandera va al lado).
                cliente: o?.cliente ?? null,
                con: !c
                    ? null
                    : o.hilo
                      ? `E${o.hilo.cable.current_input} · buffer ${o.hilo.buffer.nombre} · hilo ${o.hilo.fibra.number}`
                      : o.puerto
                        ? `${o.puerto.device.name} · ${o.puerto.etiqueta}`
                        : o.cliente
                          ? textoCliente(o.cliente)
                          : "otro equipo",
            };
        };
        const lista = d.ports ?? [];
        const entrada = lista.find((p) => p.type === "in");
        const perdida = perdidaSplitter(d, tipicas);
        return {
            id: d.id,
            nombre: d.name,
            relacion: relacionSplitter(d),
            perdida: perdida.db,
            tipica: perdida.tipica,
            // #2231: desplazamiento guardado desde su lugar de siempre.
            dx: Number(d.banderas_dx) || 0,
            dy: Number(d.banderas_dy) || 0,
            orientacion: d.orientation === "left" ? "left" : "right",
            puertos: lista,
            entrada: entrada ? vista(entrada) : null,
            salidas: lista.filter((p) => p.type !== "in").sort((a, b) => a.id - b.id).map(vista),
        };
    });
};

/**
 * #2333 — texto de la confirmación al eliminar un splitter: cuántos clientes ligados vuelven a la bandeja y cuántas
 * conexiones se quitan. El servidor no guarda nada para regresarlo (igual que en «Equipos y puertos»).
 */
export const avisoEliminarSplitter = (tarjeta) => {
    const usados = [tarjeta.entrada, ...tarjeta.salidas].filter((p) => p && !p.libre);
    const clientes = usados.filter((p) => p.cliente).length;
    return [
        `¿Eliminar el splitter «${tarjeta.nombre}» (${tarjeta.relacion})?`,
        clientes ? `Tiene ${clientes === 1 ? "1 cliente ligado, que vuelve" : `${clientes} clientes ligados, que vuelven`} a la bandeja.` : null,
        usados.length ? `Se ${usados.length === 1 ? "quita 1 conexión" : `quitan ${usados.length} conexiones`} del splitter.` : null,
        "No se puede deshacer.",
    ].filter(Boolean).join(" ");
};

/** «routeId:fiberId» → texto «Splitter · IN» de cada hilo unido a un puerto de splitter. */
export const hilosASplitter = (devices, routes, connections) => {
    const indice = indiceCables(routes);
    const puertos = indicePuertos(devices);
    const mapa = new Map();
    for (const { port, device, etiqueta } of puertos.values()) {
        for (const c of connections ?? []) {
            if (!esDe(c, "from", port) && !esDe(c, "to", port)) continue;
            const { hilo } = otroExtremo(c, port, indice, puertos);
            if (hilo) mapa.set(`${hilo.cable.route_id}:${hilo.fibra.id}`, `${device.name} · ${etiqueta}`);
        }
    }
    return mapa;
};

/**
 * Líneas de los puertos de las tarjetas visibles, con la misma forma que `lineas` de banderasCaja (rombo con calidad,
 * editar y eliminar). El extremo del cable cae en lo más hondo desplegado. Las ocultas con el ojo no se dibujan.
 * #2665: `potenciaDe(port)` da la lectura del cliente (la misma lista del encabezado); sin ella, la del puerto.
 */
export const lineasSplitter = (tarjetas, routes, connections, abiertas = [], umbrales = UMBRALES_DB, potenciaDe = (port) => port?.potencia ?? null) => {
    const indice = indiceCables(routes);
    const abierta = new Set(abiertas);
    const enPantalla = new Map();
    tarjetas.forEach((t) => [t.entrada, ...t.salidas].forEach((p) => p && enPantalla.set(p.port.id, { ...p, sale: (p.port.type === "in") === (t.orientacion === "right") ? "izq" : "der" })));
    const modelo = enPantalla.values().next().value?.port.model_type;
    // #2320: solo los clientes unidos a una salida que se ve tienen bandera (y ancla) en pantalla.
    const clientes = new Map(tarjetas.flatMap((t) => t.salidas).filter((p) => p.cliente).map((p) => [p.cliente.port.id, p.cliente]));
    const extremo = (c, lado) => {
        if (c[`${lado}_type`] === modelo) {
            const p = enPantalla.get(c[`${lado}_id`]);
            if (p) return { clave: p.clave, nivel: "hilo" };
            return clientes.has(c[`${lado}_id`]) ? { clave: anclaCliente(c[`${lado}_id`]), nivel: "hilo" } : null;
        }
        const h = indice.hilos.get(`${c[`${lado}_route_id`]}:${c[`${lado}_id`]}`);
        if (!h) return null;
        const id = h.cable.route_id;
        if (!abierta.has(claveCable(id))) return { clave: claveCable(id), nivel: "cable" };
        if (!abierta.has(claveBuffer(id, h.buffer.clave))) return { clave: claveBuffer(id, h.buffer.clave), nivel: "buffer" };
        return { clave: `${claveBuffer(id, h.buffer.clave)}|${h.fibra.number}`, nivel: "hilo" };
    };
    return (connections ?? []).flatMap((c) => {
        if (c.visible === false || (c.from_type !== modelo && c.to_type !== modelo)) return [];
        const a = extremo(c, "from");
        const b = extremo(c, "to");
        if (!a || !b) return [];
        const union = { id: c.id ?? null, data: c.data ?? null, conexion: c };
        // #2231: la línea del cable al IN va sin rombo; su fusión vive en la bandera IN.
        const alIn = [["from", "to"], ["to", "from"]].some(([l, otro]) => c[`${l}_type`] === modelo && c[`${otro}_type`] !== modelo && enPantalla.get(c[`${l}_id`])?.port.type === "in");
        // #2231: línea de salida = cola del splitter hasta el rombo y, de ahí, el color del hilo del cable.
        const lado = ["from", "to"].find((l) => c[`${l}_type`] === modelo && enPantalla.get(c[`${l}_id`])?.port.type !== "in" && enPantalla.has(c[`${l}_id`]));
        let salida = null;
        if (!alIn && lado) {
            const otro = lado === "from" ? "to" : "from";
            const h = c[`${otro}_type`] === modelo ? null : indice.hilos.get(`${c[`${otro}_route_id`]}:${c[`${otro}_id`]}`);
            salida = { extremo: lado === "from" ? "a" : "b", cola: enPantalla.get(c[`${lado}_id`]).cola, hilo: h ? Number(h.fibra.number) : null };
            const cliente = c[`${otro}_type`] === modelo ? clientes.get(c[`${otro}_id`]) : null;
            if (cliente) salida.cliente = { nivel: nivelPotencia(potenciaDe(cliente.port)?.actual_dbm) };
        }
        return [{
            clave: `p>${c.id}`,
            entrada: alIn,
            salida,
            a,
            b,
            paso: false,
            uniones: [union],
            nivel: "hilo",
            ids: union.id === null ? [] : [union.id],
            calidad: calidadEmpalme(c.data?.loss_insertion_db, umbrales),
            texto: textoEmpalme({ uniones: [union], nivel: "hilo" }),
        }];
    });
};

/**
 * Qué se une al jalar sobre un puerto o desde él. `origen`/`destino` = {puerto: id} o {route_id, buffer, n}. Un
 * extremo es siempre un puerto de splitter; el otro, un hilo o un puerto de OTRO splitter. Devuelve lo mismo que
 * planFusion ({pares, porBuffer, omitidos}) más `detalle`, o {error}. `libre(puertoOHilo)` dice si se puede usar.
 */
export const planPuerto = (routes, devices, origen, destino, modo, libre) => {
    const indice = indiceCables(routes);
    const puertos = indicePuertos(devices);
    const resolver = (x) => {
        if (x?.puerto) {
            const p = puertos.get(x.puerto);
            return p ? { obj: p.port, device: p.device.id, texto: `${p.device.name} · ${p.etiqueta}` } : null;
        }
        const cable = indice.cables.find((c) => c.route_id === x?.route_id);
        const buffer = cable?.buffers.find((b) => b.clave === x.buffer);
        const fibra = x?.n === null || x?.n === undefined ? null : buffer?.fibras.find((f) => f?.number === x.n);
        return fibra ? { obj: fibra, texto: `E${cable.input} · buffer ${buffer.nombre} · hilo ${fibra.number}` } : null;
    };
    if (!origen?.puerto && modo !== "hilo") return { error: "A un splitter se conecta un hilo a la vez: elige el modo «Un hilo»." };
    const a = resolver(origen);
    const b = resolver(destino);
    if (!a || !b) return { error: "Suelta la punta sobre un hilo (abre su buffer) o sobre un puerto de splitter." };
    if (a.device && a.device === b.device) return { error: "No se conecta un splitter consigo mismo." };
    if (!libre(a.obj) || !libre(b.obj)) return { error: "Ese hilo o puerto ya está ocupado." };
    // El puerto va primero y, entre dos puertos, la entrada: así `getAttributesConnection` guarda salida → entrada.
    const par = !a.device || (b.device && b.obj.type === "in") ? { a: b.obj, b: a.obj } : { a: a.obj, b: b.obj };
    return { pares: [par], porBuffer: [], omitidos: 0, detalle: `${a.texto} → ${b.texto}` };
};
