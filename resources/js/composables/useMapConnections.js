import { computed, ref, toRaw } from "vue";
import { sincronizeRoutes } from "./useNodeMap";
import { colorPorNumero, resolverColor } from "../helpers/coloresFibra";
import { rutearOrtogonal, rutearPorPasillos } from "./ruteoOrtogonal";
import { medidaPestana, puntoDeBorde, puntoDeLlegada, trazoPestana } from "../components/module/mapared/helper/numeroPuerto.js";
import { AVISO_FUERA, GAP, GAP_TARJETA } from "../components/module/mapared/helper/placaRack.js";
import { conexionEnCara } from "../components/module/mapared/helper/caraPuerto.js";
import { conservarDataEquipos } from "./conservarDataEquipos";

// #1431 — escala del lienzo del site (barra de zoom): las medidas en pantalla se dividen entre ella.
export const escalaLienzo = ref(1);
export const devices = ref([]);
export const connections = ref([]);
/** #1442 — contador barato: sube una vez por cada cambio de `visible`, para que el ojo de cada equipo
 *  vigile este número y no recorra a fondo toda la lista de conexiones. */
export const versionVisibilidad = ref(0);
export const routes = ref([]);
export const inputs = ref(0);
// #2177 — capacidad de entradas de la caja (solo avisa); null = sin aviso.
export const capacidadEntradas = ref(null);
export const enableMultiConnections = ref(false);

export const hideAllMenu = ref(false);
export const avaiablesSizes = [
    { name: "xs", value: 0 },
    { name: "sm", value: 1 },
    { name: "md", value: 2 },
];
export const fromSelected = ref(null);
/** #1607: conexión recién creada que se resalta unos segundos para ver por dónde va (id o null). */
export const conexionNueva = ref(null);
export const fromSelected1 = ref(null);
export const toSelected = ref(null);

// #1461 — las escrituras de conexiones devuelven solo lo cambiado (`delta: true`):
// se parcha el estado en memoria en vez de reemplazar la capa completa.
export const aplicarCambioConexiones = (delta) => {
    const quitadas = new Set(delta.removed ?? []);
    const nuevas = delta.connections ?? [];
    const extremos = new Set();
    nuevas.forEach((n) => {
        extremos.add(`${n.from_type}|${n.from_id}|${n.from_input}`);
        extremos.add(`${n.to_type}|${n.to_id}|${n.to_input}`);
    });
    // Para comparar la copia provisional: entrada normalizada (un puerto llega con 0 o null según el camino).
    const llave = (t, id, inp) => `${t}|${id}|${Number(inp) || 0}`;
    const extremosN = new Set();
    nuevas.forEach((n) => {
        extremosN.add(llave(n.from_type, n.from_id, n.from_input));
        extremosN.add(llave(n.to_type, n.to_id, n.to_input));
    });
    connections.value = connections.value.filter((c) => {
        // #1607: la copia provisional del latiguillo (#1469) se va cuando llega la guardada con sus extremos;
        // antes se quedaba duplicada y, si se intentaba borrar, el servidor no la conocía (id «tmp-N»).
        if (c._optimista) {
            return !(extremosN.has(llave(c.from_type, c.from_id, c.from_input)) || extremosN.has(llave(c.to_type, c.to_id, c.to_input)));
        }
        if (c.id) return !quitadas.has(c.id);
        // conexión implícita fibra-a-fibra: la reemplaza la real que toca esos extremos
        return !(
            extremos.has(`${c.from_type}|${c.from_id}|${c.from_input}`) ||
            extremos.has(`${c.to_type}|${c.to_id}|${c.to_input}`)
        );
    });
    (delta.cuts ?? []).forEach((cut) => {
        routes.value.forEach((r) => {
            (r.fibers ?? []).forEach((f) => {
                if (f.id === cut.fiber_id && f.current_input === cut.current_input) {
                    f.current_cut = cut;
                }
            });
        });
    });
    const ponerZona = (lista) => {
        (lista ?? []).forEach((d) => {
            (d.ports ?? []).forEach((p) => {
                const cambio = (delta.ports ?? []).find((x) => x.id === p.id);
                if (cambio) p.zone = cambio.zone;
            });
            ponerZona(d.devices);
        });
    };
    if ((delta.ports ?? []).length) ponerZona(devices.value);
    nuevas.forEach((n) => {
        const i = connections.value.findIndex((c) => c.id === n.id);
        if (i >= 0) connections.value[i] = n;
        else connections.value.push(n);
    });
    setContinuosConnections();
    sincronizeRoutes();
};

export const setDefaultConnections = (data = null) => {
    if (data?.delta) {
        aplicarCambioConexiones(data);
        return;
    }
    devices.value = conservarDataEquipos(devices.value, data?.devices);
    routes.value = data?.routes ?? [];
    // #1338 — el site llega en carga ligera: sin las conexiones completas, solo `conexiones_ligeras`
    // (lo que pinta el color del puerto y dice si está libre). Sus extremos se arman aquí con los
    // puertos e hilos que ya vinieron; la conexión completa llega al encender el ojo.
    connections.value =
        data?.connections ??
        (data?.conexiones_ligeras ? armarLigeras(data.conexiones_ligeras) : []);
    conteoConexiones.value = data?.conteo_conexiones ?? null;
    inputs.value = data?.inputs ?? 0;
    capacidadEntradas.value = data?.capacidad_entradas ?? null;
    setContinuosConnections();
    sincronizeRoutes();
};

// ---------------------------------------------------------------------------------------------
// #1338 — conexiones bajo demanda (solo el site). Las demás pantallas reciben todo como antes y
// nada de esto se activa: sin conexiones ligeras no hay nada que pedir.
// ---------------------------------------------------------------------------------------------

/** Cuántas conexiones toca cada equipo y cada entrada: { equipos: {id: n}, entradas: {id: n} }. */
export const conteoConexiones = ref(null);

let cargador = null;
/** El site registra aquí cómo pedir conexiones completas: ({ equipos, entradas }) => [conexiones]. */
export const usarCargadorConexiones = (fn) => {
    cargador = fn;
};

const claveExtremo = (tipo, id, input = null) =>
    FIBER_MODELS.includes(tipo) ? `${tipo}|${id}|${input}` : `${tipo}|${id}`;

const armarLigeras = (ligeras) => {
    const indice = new Map();
    devices.value.forEach((d) =>
        (d.ports ?? []).forEach((p) => indice.set(claveExtremo(p.model_type, p.id), p))
    );
    routes.value.forEach((r) =>
        (r.fibers ?? []).forEach((f) =>
            indice.set(claveExtremo(f.model_type, f.id, f.current_input), f)
        )
    );
    // Copias: la conexión no debe cambiar el puerto que se ve en pantalla.
    const extremo = (tipo, id, input) => {
        const p = indice.get(claveExtremo(tipo, id, input));
        return p ? { ...p } : null;
    };
    return ligeras.map((c) => ({
        ...c,
        from: extremo(c.from_type, c.from_id, c.from_input),
        to: extremo(c.to_type, c.to_id, c.to_input),
        _ligera: true,
    }));
};

const entradaDeHilo = (c, port) =>
    c.from_id === port.id && c.from_type === port.model_type ? c.from_route_id : c.to_route_id;

/** Equipos y entradas que hay que pedir para las conexiones de unos puertos (con `soloLigeras`, las incompletas). */
const loteDePuertos = (ports, soloLigeras) => {
    const equipos = new Set();
    const entradas = new Set();
    ports.forEach((p) => {
        const c = getConnectionByPort(p);
        if (!c || (soloLigeras && !c._ligera)) return;
        if (isFiber(p)) {
            const e = entradaDeHilo(c, p);
            if (e) entradas.add(e);
        } else if (p.device_id) {
            equipos.add(p.device_id);
        }
    });
    return { equipos: [...equipos], entradas: [...entradas] };
};

const puertosDelSite = () => [
    ...devices.value.flatMap((d) => d.ports ?? []),
    ...routes.value.flatMap((r) => r.fibers ?? []),
];

/** #2065 — el lote de TODO el site (lo que se guarda en la caché del navegador). */
export const loteDelSite = () => loteDePuertos(puertosDelSite(), false);

/**
 * Cambia en su lugar (conservan `visible`) las conexiones que lleguen completas; solo las que ya existen en el
 * lienzo, así que lo guardado nunca agrega una línea que ya no está. Una sola asignación reactiva.
 */
export const aplicarConexiones = (completas, { soloLigeras = false } = {}) => {
    const porId = new Map(completas.map((c) => [c.id, c]));
    let cambio = false;
    const lista = connections.value.map((vieja) => {
        const nueva = porId.get(vieja.id);
        if (!nueva || (soloLigeras && !vieja._ligera)) return vieja;
        cambio = true;
        return { ...nueva, visible: vieja.visible, porRuta: vieja.porRuta };
    });
    if (cambio) connections.value = lista;
};

/**
 * Antes de mostrar las conexiones de unos puertos: pide en UN solo envío las completas de los
 * equipos y entradas que aún las tienen ligeras y las cambia en su lugar.
 * Sirve igual para un ojo que para «Mostrar todos» (todos los puertos del site).
 */
export const asegurarConexiones = async (ports) => {
    if (!cargador) return;
    const lote = loteDePuertos(ports, true);
    if (!lote.equipos.length && !lote.entradas.length) return;
    const completas = await cargador(lote);
    if (Array.isArray(completas)) aplicarConexiones(completas);
};

/** «Mostrar todos»: todos los puertos e hilos del site, un solo envío. */
export const mostrarTodasLasConexiones = async () => {
    await asegurarConexiones(puertosDelSite());
    asignarVisibleEnLote(true);
    versionVisibilidad.value++;
};

/**
 * #1516: cambia `visible` de TODAS las conexiones con UNA sola asignación reactiva (un arreglo
 * nuevo) en vez de una por conexión: con miles de cables, cada asignación individual avisaba a
 * los observadores por separado.
 */
export const asignarVisibleEnLote = (visible) => {
    connections.value = connections.value.map((c) =>
        c.visible === visible ? c : { ...c, visible }
    );
};

// ---------------------------------------------------------------------------------------------
// #1469 (M-S9 F2a) — latiguillo rápido: la lista local de conexiones se actualiza al instante y se
// revierte si el guardado falla. Solo la capa de estado: no sabe de red ni de avisos.
// ---------------------------------------------------------------------------------------------

let contadorTemporal = 0;

/**
 * Agrega a la lista local la conexión que se está guardando (`attrs` = getAttributesConnection) y
 * marca sus puertos como conectados. Devuelve la entrada para confirmarla o revertirla.
 */
export const agregarConexionOptimista = (attrs, from, to) => {
    const entrada = {
        id: `tmp-${++contadorTemporal}`,
        type: "default",
        color: null,
        width: 4,
        animate: "default",
        ...attrs,
        from,
        to,
        visible: true,
        _optimista: true,
    };
    connections.value.push(entrada);
    changePortState(from, true);
    changePortState(to, true);
    return entrada;
};

/** Quita la conexión optimista (el guardado falló) y libera sus puertos. */
export const revertirConexionOptimista = (entrada) => {
    const i = connections.value.findIndex((c) => c.id === entrada.id);
    if (i >= 0) connections.value.splice(i, 1);
    changePortState(entrada.from, false);
    changePortState(entrada.to, false);
};

/** Cambia la entrada optimista por la guardada (con su id real), sin tocar su `visible`. */
export const confirmarConexionOptimista = (entrada, guardada) => {
    const i = connections.value.findIndex((c) => c.id === entrada.id);
    if (i < 0 || !guardada) return;
    connections.value.splice(i, 1, { ...entrada, ...guardada, from: entrada.from, to: entrada.to, _optimista: false });
};

/**
 * Quita de la lista local la conexión `id` (la línea desaparece al instante). Devuelve lo necesario
 * para `restaurarConexion` si el servidor la rechaza.
 */
export const quitarConexionOptimista = (id) => {
    const i = connections.value.findIndex((c) => c.id === id);
    if (i < 0) return null;
    const [entrada] = connections.value.splice(i, 1);
    if (entrada.from) changePortState(entrada.from, false);
    if (entrada.to) changePortState(entrada.to, false);
    return { entrada, indice: i };
};

/** Vuelve a poner la conexión que se quitó de forma optimista. */
export const restaurarConexion = (quitada) => {
    if (!quitada) return;
    connections.value.splice(Math.min(quitada.indice, connections.value.length), 0, quitada.entrada);
    if (quitada.entrada.from) changePortState(quitada.entrada.from, true);
    if (quitada.entrada.to) changePortState(quitada.entrada.to, true);
};

export const racks = computed(() => {
    return devices.value.filter((d) => d.type === "rack");
});

export const addDevice = (device) => {
    if (device) {
        devices.value.push(device);
    }
};

export const getAttributesConnection = (
    port1,
    port2,
    layer_id = null,
    data = null
) => {
    let inPort = null,
        outPort = null;
    if (port1.type === "in") {
        inPort = port1;
        outPort = port2;
    } else {
        inPort = port2;
        outPort = port1;
    }
    const connection_type = getConnectionType(port1, port2);
    const isFromFiber = isFiber(outPort);
    const isToFiber = isFiber(inPort);
    return {
        from_id: outPort.id,
        from_type: outPort.model_type,
        from_element: outPort.element_id,
        to_id: inPort.id,
        to_type: inPort.model_type,
        to_element: inPort.element_id,
        connection_type,
        from_route_id: isFromFiber ? outPort.element_id.split("-")[3] : null,
        to_route_id: isToFiber ? inPort.element_id.split("-")[3] : null,
        from_input: isFromFiber ? outPort.current_input : 0,
        to_input: isToFiber ? inPort.current_input : 0,
        layer_id,
        data: data,
    };
};

export const getDeviceFromPort = (port) => {
    let isFiberPort = isFiber(port);
    if (isFiberPort) {
        return routes.value.find(
            (d) => d.id === port.fiber_id && d.route_id === port.route_id
        );
    }
    return devices.value.find((d) => d.id === port.device_id);
};

export const getPortsFromDevice = (device) => {
    if (device.type === "polyline") {
        return device.fibers;
    }
    return device.ports;
};

export const getAvaiablesConnectionsPerRange = (
    layer_id = null,
    data = null
) => {
    let connections = [],
        fromPorts = [],
        toPorts = [];
    let device = getDeviceFromPort(fromSelected.value);
    let ports = getPortsFromDevice(device);
    let f = ports.findIndex((p) => p.id === fromSelected.value.id);
    let t = ports.findIndex((p) => p.id === fromSelected1.value.id);
    if (f > t) {
        let temp = t;
        t = f;
        f = temp;
    }
    for (let i = f; i <= t; i++) {
        fromPorts.push(ports[i]);
    }
    device = getDeviceFromPort(toSelected.value);
    ports = getPortsFromDevice(device);
    f = ports.findIndex((p) => p.id === toSelected.value.id);
    for (let i = f; i < f + fromPorts.length; i++) {
        toPorts.push(ports[i]);
    }
    for (let i = 0; i < fromPorts.length; i++) {
        connections.push(
            getAttributesConnection(fromPorts[i], toPorts[i], layer_id, data)
        );
    }
    return connections;
};

// Tipo del equipo dueño del puerto. El Mapa de Red manda solo device_type; el módulo
// Mapas manda además el objeto device.
const deviceTypeOf = (port) => port?.device_type ?? port?.device?.type;

export const isOlt = (port) => {
    return deviceTypeOf(port) === "olt";
};

export const isOutPort = (port) => {
    return port.type === "out";
};

// Este composable lo usan el módulo Mapas (modelos Map*) y el Mapa de Red (modelos
// MapaRed*): cada tipo acepta las dos clases para que ambas pantallas conecten igual.
const FIBER_MODELS = [
    "App\\Models\\MapFiber",
    "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedFiber",
];
const PORT_MODELS = [
    "App\\Models\\MapDevicePort",
    "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort",
];
const LAYER_MODELS = [
    "App\\Models\\MapLayer",
    "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedLayer",
];

export const isFiber = (port) => {
    return FIBER_MODELS.includes(port?.model_type);
};

export const isDevicePort = (port) => {
    return PORT_MODELS.includes(port?.model_type);
};

// Troncal completa (polyline) seleccionada, no un hilo/puerto suelto.
export const isLayerModel = (obj) => {
    return LAYER_MODELS.includes(obj?.model_type);
};

export const getColorFromPort = (port) => {
    const conn = getConnectionByPort(port);
    if (conn) {
        if (conn.connection_type === "fiber-to-port") {
            const fiber = isFiber(conn.from) ? conn.from : conn.to;
            const bufferColor = colorPorNumero(fiber.buffer);
            return {
                color: resolverColor(fiber.color)?.token ?? fiber.color,
                textColor:
                    resolverColor(fiber.color)?.texto ?? "white",
                border: `border: 4px solid ${bufferColor.hex} !important; margin-top: 1px !important; padding: 2px !important`,
            };
        }
        return {
            color: "primary",
            textColor: "white",
            border: null,
        };
    }
    return {
        color: "grey-1",
        textColor: "black",
        border: null,
    };
};

// #1432: color del cable = color del tubo (helper único de #1337) si lleva fibra; si no, el del tipo de conexión.
export const colorDeConexion = (c) => {
    const fibra = isFiber(c.from) ? c.from : isFiber(c.to) ? c.to : null;
    if (fibra?.buffer) return colorPorNumero(fibra.buffer).hex;
    return c.connection_type === "port-to-port" ? "#2b7de9" : "#7e8bd6";
};

export const getConnectionByPort = (port) => {
    const conn = isFiber(port)
        ? connections.value.find(
              (c) =>
                  (c.from_id === port.id &&
                      c.from_type === port.model_type &&
                      c.from_input === port.current_input) ||
                  (c.to_id === port.id &&
                      c.to_type === port.model_type &&
                      c.to_input === port.current_input)
          )
        : connections.value.find(
              (c) =>
                  (c.from_id === port.id && c.from_type === port.model_type) ||
                  (c.to_id === port.id && c.to_type === port.model_type)
          );
    return conn ?? null;
};

/** #1514 — índice único de conexiones (una pasada con toRaw, sin proxy reactivo). Se recalcula solo cuando
 *  cambia la lista o sube `versionVisibilidad`; cada ojo (ChangeConnectionsState) solo consulta su puerto. */
export const indiceConexiones = computed(() => {
    // dependencias explícitas del computed
    void versionVisibilidad.value;
    void connections.value.length;
    const lista = toRaw(connections.value);
    const conexion = new Set(); // tipo|id (cualquier entrada)
    const conexionEntrada = new Set(); // tipo|id|entrada
    const visible = new Set(); // tipo|id con conexión visible (cualquier entrada)
    let hayVisibles = false;
    for (let i = 0; i < lista.length; i++) {
        const c = lista[i];
        const ka = `${c.from_type}|${c.from_id}`;
        const kb = `${c.to_type}|${c.to_id}`;
        conexion.add(ka);
        conexion.add(kb);
        conexionEntrada.add(`${ka}|${c.from_input}`);
        conexionEntrada.add(`${kb}|${c.to_input}`);
        if (c.visible) {
            hayVisibles = true;
            visible.add(ka);
            visible.add(kb);
        }
    }
    return { conexion, conexionEntrada, visible, hayVisibles };
});

/** #1514 — {tiene, visibles, total} de los puertos de un equipo, leyendo del índice único. */
export const estadoOjoPuertos = (ports) => {
    const { conexion, conexionEntrada, visible, hayVisibles } = indiceConexiones.value;
    let total = 0;
    let visibles = 0;
    for (let i = 0; i < ports.length; i++) {
        const p = ports[i];
        const k = `${p.model_type}|${p.id}`;
        const tiene = isFiber(p)
            ? conexionEntrada.has(`${k}|${p.current_input}`)
            : conexion.has(k);
        if (tiene) total++;
        if (visible.has(k)) visibles++;
    }
    return { total, visibles, hayVisibles };
};

export const isAvaiableConnection = (port) => {
    return getConnectionByPort(port) === null;
};

export const getAvaiablesConnections = (layer_id = null, data = null) => {
    let connections = [];
    fromSelected.value.fibers.forEach((f) => {
        if (isAvaiableConnection(f)) {
            const to = toSelected.value.fibers.find(
                (t) =>
                    t.parent_buffer === f.parent_buffer &&
                    t.buffer === f.buffer &&
                    t.number === f.number
            );
            if (to && isAvaiableConnection(to)) {
                connections.push({
                    ...getAttributesConnection(f, to, layer_id, data),
                });
            }
        }
    });
    return connections;
};

export const validateConnection = (from, to) => {
    const fromId = from.element_id;
    const fromModel = from.model_type;
    //const fromType = from.type;
    const toId = to.element_id;
    const toModel = to.model_type;
    //const toType = to.type;
    if (fromId === toId && fromModel === toModel) {
        return {
            valid: false,
            msg: null,
        };
    }
    if (
        !isFiber(from) &&
        !isFiber(to) &&
        from.device_type === to.device_type &&
        from.device_type === "organizer" &&
        from.device_id === to.device_id
    ) {
        return {
            valid: false,
            msg: "No se pueden conectar dos puertos del mismo organizador",
        };
    }
    return {
        valid: true,
        msg: "ok",
    };
};

export const getConnectionType = (from, to) => {
    if (isFiber(from) && isFiber(to)) {
        return "fiber-to-fiber";
    }
    if (isDevicePort(from) && isDevicePort(to)) {
        return "port-to-port";
    }
    return "fiber-to-port";
};

/** #1515 — índices id→equipo / id→ruta sobre datos crudos (sin proxies reactivos): se arman una vez por
 *  redibujado y evitan un `find` lineal reactivo por cada conexión. */
const indexarGeometria = () => {
    const porId = (lista, clave) => {
        const m = new Map();
        for (const x of toRaw(lista) ?? []) {
            if (!m.has(x[clave])) m.set(x[clave], x);
        }
        return m;
    };
    return { dev: porId(devices.value, "id"), rut: porId(routes.value, "id") };
};

/** #1521 — medidas de layout de UN redibujado: se leen una sola vez por elemento (los puertos y filas se
 *  comparten entre conexiones) y el rect del contenedor una sola vez. Se vacía al terminar el redibujado. */
let medidas = null;
const rectDe = (el) => {
    if (!medidas) return el.getBoundingClientRect();
    let r = medidas.get(el);
    if (!r) {
        r = el.getBoundingClientRect();
        medidas.set(el, r);
    }
    return r;
};

/** #1521 — varios redibujados pedidos en el mismo cuadro se funden en uno (un solo dibujo por rAF).
 *  Todos los que esperan reciben la misma promesa. Respaldo con timeout si el rAF no corre (pestaña oculta). */
let pendiente = null;
export const redrawConnections = (container) => {
    if (pendiente && pendiente.container === container) return pendiente.promesa;
    let corrido = false;
    let resolver;
    const promesa = new Promise((r) => (resolver = r));
    const correr = () => {
        if (corrido) return;
        corrido = true;
        if (pendiente && pendiente.promesa === promesa) pendiente = null;
        try {
            dibujarConexiones(container);
        } finally {
            resolver();
        }
    };
    pendiente = { container, promesa };
    requestAnimationFrame(correr);
    setTimeout(correr, 100);
    return promesa;
};

const dibujarConexiones = (container, filtro = null) => {
    // #2050: el lienzo del site se monta al entrar a su pestaña; sin él no hay nada que dibujar.
    if (container?.value === null) return;
    medidas = new Map();
    try {
        dibujarConexionesInterno(container, filtro);
    } finally {
        medidas = null;
    }
};

/**
 * #1596 — mientras se arrastra un rack (o un equipo dentro de él) solo se recalculan las líneas que
 * tocan esa caja, incluidas las que llegan desde otra; una vez por cuadro. `clave` = data-mr-caja.
 */
let pendienteCaja = null;
export const redibujarCaja = (container, clave) => {
    if (pendienteCaja) {
        pendienteCaja.claves.add(clave);
        return;
    }
    pendienteCaja = { claves: new Set([clave]) };
    requestAnimationFrame(() => {
        const { claves } = pendienteCaja;
        pendienteCaja = null;
        dibujarConexiones(container, (c) => !!c._bajo && (claves.has(c._bajo.rackA) || claves.has(c._bajo.rackB)));
    });
};

/** #3142 — `porRuta`: oculta que se dibuja por ser parte de una ruta encendida. Solo vive en memoria, nunca se guarda. */
const seDibuja = (c) => !!(c.visible || c.porRuta);

const dibujarConexionesInterno = (container, filtro = null) => {
    const idx = indexarGeometria();
    // Con filtro (#1596, arrastre) solo se recalculan esas conexiones; las demás conservan su trazo.
    const lista = filtro ? connections.value.filter(filtro) : connections.value;
    lista.forEach((c) => {
        if (!Object.keys(c).includes("visible")) {
            c["visible"] = true;
        }
        c["path"] = getPathFromConnection(c, container, idx);
    });
    // Variante ortogonal por canaletas (la usan Site y Rack; solo dibujo)
    const puntos = lista
        .filter((c) => c._pts && seDibuja(c))
        .map((c) => ({ id: c._k, ...c._pts }));
    const orto = rutearOrtogonal(puntos);
    // #1432: trazo del diseño. Se leen TODOS los rects antes de escribir nada (una sola pasada de layout).
    const cont = container.value ? rectDe(container.value) : null;
    const racksEl = cont ? [...container.value.querySelectorAll("[data-mr-caja]")] : [];
    const racksGeo = racksEl
        .map((el) => {
            const r = rectDe(el);
            const esc = escalaLienzo.value || 1;
            return { id: el.getAttribute("data-mr-caja"), left: (r.left - cont.left) / esc, right: (r.right - cont.left) / esc, top: (r.top - cont.top) / esc };
        })
        .sort((a, b) => a.left - b.left);
    const indiceRack = new Map(racksGeo.map((r, i) => [r.id, i]));
    const visibles = lista.filter((c) => c._bajo && seDibuja(c));
    const pasillos = rutearPorPasillos(
        visibles.map((c) => ({
            id: c._k,
            ax: c._bajo.ax, ay: c._bajo.ay, bx: c._bajo.bx, by: c._bajo.by, sa: c._bajo.sa, sb: c._bajo.sb,
            va: c._bajo.salidaA, vb: c._bajo.salidaB,
            bajadaA: c._bajo.bajadaA, bajadaB: c._bajo.bajadaB,
            ra: indiceRack.get(c._bajo.rackA) ?? -1,
            rb: indiceRack.get(c._bajo.rackB) ?? -1,
        })),
        racksGeo
    );
    lista.forEach((c) => {
        c["pathGrid"] = c._pts && seDibuja(c) ? orto[c._k] ?? null : null;
        const t = c._bajo && seDibuja(c) ? pasillos[c._k] : null;
        c["pathPasillo"] = t ? t.d : null;
        c["largoPasilloPx"] = t ? Math.round(t.largo * 100) / 100 : null; // #2044
        c["colorTubo"] = t ? colorDeConexion(c) : null;
        // #2054: el trazo termina en el borde inferior del puerto; el punto queda debajo, dentro de la pestaña.
        const llegada = (p, fin) => (t ? (p ? puntoDeLlegada(p) : fin) : null);
        c["finPasillo"] = llegada(c._bajo?.pestanaB, t?.pts[t.pts.length - 1]);
        c["iniPasillo"] = llegada(c._bajo?.pestanaA, t?.pts[0]);
        c["pestanasPasillo"] = t ? [c._bajo.pestanaA, c._bajo.pestanaB].filter(Boolean).map(trazoPestana).join("") : "";
    });
};

/**
 * #1596 — punto de anclaje de un puerto en coordenadas del lienzo (px de layout, sin el zoom).
 *  - x, y: centro del puerto; medioAncho/medioAlto: para terminar el hilo en su borde (#2054, nunca en el
 *    centro); pestana: la que cuelga bajo un puerto a la vista (null en otros elementos);
 *    fondo: nivel por el que el cable sale hacia el pasillo; rack: data-mr-caja.
 *  - Placa del rack (#1595): si el puerto está oculto o fuera de la zona visible (recortado), se ancla al
 *    borde inferior del cuerpo de su equipo; si el equipo está plegado, al borde de su cabecera. El que no cabe a
 *    lo ancho (#2079, mr-puerto--fuera) llega al aviso del costado.
 *  - Otros puertos (entradas, pantallas viejas): si no se ve (tamaño 0), null → no se dibuja.
 */
export const anclaDePuerto = (el, contRect, esc = escalaLienzo.value || 1) => {
    const r = rectDe(el);
    const visible = r.width > 0 && r.height > 0;
    let x = r.left + r.width / 2;
    let y = r.top + r.height / 2;
    let fondo;
    let bajada = 0;
    let borde = false;
    let salida = null;
    const cuerpo = el.closest?.(".mr-placa-equipo__cuerpo");
    if (cuerpo) {
        const cb = rectDe(cuerpo);
        if (!(cb.width > 0 && cb.height > 0)) {
            const eq = el.closest(".mr-placa-equipo");
            const eb = eq ? rectDe(eq) : null;
            if (!eb || !(eb.width > 0)) return null;
            x = eb.left + eb.width / 2;
            y = eb.bottom;
            fondo = eb.bottom - 2 * esc;
            borde = true;
        } else if (el.classList?.contains("mr-puerto--fuera") && y < cb.bottom) {
            // #2079: puerto que no cabe a lo ancho → su cable corre por el hueco bajo su fila y llega al aviso
            // del costado del equipo, nunca encima de otro número.
            const centro = (AVISO_FUERA / 2) * esc;
            x = el.closest(".mr-puertos--ancla-der") ? cb.left + centro : cb.right - centro;
            y = r.bottom;
            borde = true;
            salida = { y: (r.bottom + 2.5 * esc - contRect.top) / esc, x: (x - contRect.left) / esc };
            fondo = cb.bottom - 12 * esc;
        } else {
            if (!visible || x < cb.left || x > cb.right || y < cb.top || y > cb.bottom) {
                x = Math.min(Math.max(x, cb.left + 4 * esc), cb.right - 4 * esc);
                y = cb.bottom - 2 * esc;
                borde = true;
            } else {
                // Del centro baja solo hasta el borde del puerto, se va al hueco entre columnas (a su derecha)
                // y baja por ahí: así el cable no pasa por encima de los otros puertos.
                const hueco = 2.5 * esc;
                salida = { y: (r.bottom + hueco - contRect.top) / esc, x: (r.right + hueco - contRect.left) / esc };
            }
            // Sale por el fondo del cuerpo del equipo (dentro de él, sin tocar la cabecera del siguiente).
            fondo = cb.bottom - 12 * esc;
        }
    } else {
        if (!visible) return null;
        // #1580: puerto con canal propio por fila (PuertosSvg): sale por debajo de SU puerto.
        bajada = Number(el.getAttribute("data-mr-bajada")) || 0;
        const fila = el.closest?.(".mr-fila-puertos");
        fondo = bajada ? r.bottom : fila ? rectDe(fila).bottom : r.bottom;
    }
    const rack = el.closest?.("[data-mr-caja]");
    // #2054: anclado al borde de su equipo (borde) ya no hay puerto que respetar: medidas en cero.
    const medioAncho = borde ? 0 : r.width / 2 / esc;
    const medioAlto = borde ? 0 : r.height / 2 / esc;
    let pestana = null;
    if (cuerpo && !borde) {
        const m = medidaPestana(2 * medioAlto, el.closest(".mr-puertos--tarjetas") ? GAP_TARJETA : GAP);
        pestana = { x: (x - contRect.left) / esc, y: (y - contRect.top) / esc + medioAlto, ...m };
    }
    return {
        x: (x - contRect.left) / esc,
        y: (y - contRect.top) / esc,
        medioAncho,
        medioAlto,
        pestana,
        fondo: (fondo - contRect.top) / esc,
        bajada,
        borde,
        salida,
        rack: rack ? rack.getAttribute("data-mr-caja") : null,
    };
};

/** #2161: vista que pinta el lienzo («frente» / «atras»); null = la pantalla no tiene vistas. La fija y la quita su dueño. */
let caraLienzo = null;
export const fijarCaraLienzo = (cara) => (caraLienzo = cara);

export const getPathFromConnection = (connection, container, idx = null) => {
    // #2161: la geometría del trazo anterior (otra vista, puerto que ya no está) nunca se reutiliza.
    if (connection._pts) delete connection._pts;
    if (connection._bajo) delete connection._bajo;
    if (seDibuja(connection)) {
        const fromPort = connection.from;
        const toPort = connection.to;

        if (!fromPort || !toPort) return "";

        const fromDevice = idx
            ? idx.dev.get(fromPort.device_id) ?? idx.rut.get(fromPort.fiber_id)
            : devices.value.find((s) => s.id === fromPort.device_id) ??
              routes.value.find((s) => s.id === fromPort.fiber_id);
        const toDevice = idx
            ? idx.dev.get(toPort.device_id) ?? idx.rut.get(toPort.fiber_id)
            : devices.value.find((s) => s.id === toPort.device_id) ??
              routes.value.find((s) => s.id === toPort.fiber_id);

        const extremos = [
            { tipo: fromDevice?.type, puerto: fromPort },
            { tipo: toDevice?.type, puerto: toPort },
        ];
        if (!conexionEnCara(caraLienzo, extremos)) return null;

        const fromDirection =
            fromDevice.type === "polyline" ? "direction" : "orientation";
        const toDirection =
            toDevice.type === "polyline" ? "direction" : "orientation";

        // #1596/#2054: cada extremo se ancla a su puerto (al BORDE, nunca sobre el número), en coordenadas del
        // lienzo (ya divididas entre el zoom: la capa SVG vive dentro del lienzo escalado). Puerto oculto, recortado o de
        // equipo plegado → se ancla al borde de su equipo; si ni eso se ve, la línea no se dibuja.
        const fromEl = document.getElementById(connection.from_element);
        const toEl = document.getElementById(connection.to_element);
        const containerRect = fromEl && toEl ? rectDe(container.value) : null;
        const a = containerRect ? anclaDePuerto(fromEl, containerRect) : null;
        const b = containerRect ? anclaDePuerto(toEl, containerRect) : null;

        if (a && b) {
            let startX = a.x;
            let startY = a.y;
            let endX = b.x;
            let endY = b.y;

            // #2054: en las filas de puertos de un equipo el hilo termina en el borde lateral, no sobre el número.
            const margen = (el, ancla) => (el.closest?.(".mr-fila-puertos") ? Math.max(10, ancla.medioAncho) : 10);
            const sentido = startX < endX ? 1 : -1;
            startX += sentido * margen(fromEl, a);
            endX -= sentido * margen(toEl, b);

            let ctrlX1 = startX + (endX - startX) / 2;
            let ctrlY1 = startY;
            let ctrlX2 = startX + (endX - startX) / 2;
            let ctrlY2 = endY;

            connection._k = connection.id ?? `${connection.from_element}>${connection.to_element}`;
            connection._pts = { startX, startY, endX, endY };
            // #1432: para el trazo por pasillos: borde inferior del puerto (sa/sb, #2054), nivel por donde sale (ay/by) y su rack.
            connection._bajo = {
                ax: a.x,
                sa: puntoDeBorde(a).y,
                pestanaA: a.pestana,
                ay: a.fondo,
                bx: b.x,
                sb: puntoDeBorde(b).y,
                pestanaB: b.pestana,
                by: b.fondo,
                rackA: a.rack,
                rackB: b.rack,
                bajadaA: a.bajada,
                bajadaB: b.bajada,
                bordeA: a.borde,
                bordeB: b.borde,
                salidaA: a.salida,
                salidaB: b.salida,
            };

            return `M${startX}, ${startY} C${ctrlX1},${ctrlY1} ${ctrlX2},${ctrlY2} ${endX},${endY}`;
        } else {
            return null;
        }
    }
    return null;
};

export const disableConnections = (ports, state) => {
    ports.forEach((p) => {
        const conn = getConnectionByPort(p);
        if (conn) {
            conn.visible = state;
        }
    });
    versionVisibilidad.value++;
};

/**
 * Marca el puerto (o hilo) del equipo/ruta en memoria como conectado o libre y le quita la selección.
 * #1596: #1443 la quitó por «sin uso» (13-nov 23:22) y #1469 la empezó a usar 39 min después (dibujo
 * optimista del latiguillo): desde entonces crear, quitar o restaurar una conexión en el site tronaba con
 * «changePortState is not defined» — la línea aparecía sin guardarse y los puertos quedaban parpadeando.
 */
export const changePortState = (port, connected) => {
    if (!port) return;
    const p =
        devices.value.find((d) => d.id === port.device_id) ??
        routes.value.find((d) => d.id === port.fiber_id);
    const actual = p?.ports?.find((pp) => pp.id === port.id) ?? p?.fibers?.find((pp) => pp.id === port.id) ?? null;
    for (const x of [actual, port]) {
        if (!x) continue;
        x.connected = connected;
        if (x.selected) x.selected = false;
    }
};

export const setNullablePorts = () => {
    if (toSelected.value) {
        toSelected.value["selected"] = false;
    }
    if (fromSelected.value) {
        fromSelected.value["selected"] = false;
    }
    if (fromSelected1.value) {
        fromSelected1.value["selected"] = false;
    }
    toSelected.value = null;
    fromSelected.value = null;
    fromSelected1.value = null;
};

export const unselectAllPort = () => {
    setNullablePorts();
    // #1596: solo se tocan los marcados (asignar false a miles de puertos re-renderizaba todas las placas).
    routes.value.forEach((d) => {
        (d.fibers ?? []).forEach((p) => {
            if (p.selected) p.selected = false;
        });
    });
    devices.value.forEach((d) => {
        (d.ports ?? []).forEach((p) => {
            if (p.selected) p.selected = false;
        });
    });
};

const setContinuosConnections = () => {
    routes.value.forEach((r) => {
        if (!r["checked"]) {
            r["checked"] = true;
            const counterpart = getCounterpart(r);
            if (counterpart && !counterpart["checked"]) {
                counterpart["checked"] = true;
                r.fibers.forEach((f, index) => {
                    const from = f;
                    const to = counterpart.fibers[index];
                    if (!from.current_cut && !to.current_cut) {
                        const con1 = getConnectionByPort(from);
                        const con2 = getConnectionByPort(to);
                        if (!con1 && !con2) {
                            connections.value.push({
                                id: null,
                                from_type: from.model_type,
                                from_id: from.id,
                                from_input: from.current_input,
                                to_type: to.model_type,
                                to_id: to.id,
                                to_input: to.current_input,
                                from_element: `polyline-port-${from.id}-${r.route_id}`,
                                to_element: `polyline-port-${to.id}-${counterpart.route_id}`,
                                from_route_id: r.route_id,
                                to_route_id: counterpart.route_id,
                                connection_type: "fiber-to-fiber",
                                type: "default",
                                color: null,
                                width: 4,
                                animate: "default",
                                from: f,
                                to: counterpart.fibers[index],
                            });
                        }
                    }
                });
            }
        }
    });
};

export const acceptedFiberConnection = (route, fiber) => {
    if (fiber.current_cut?.state === "open") {
        return true;
    } else {
        const con = getConnectionByPort(fiber);
        if (con) {
            return false;
        }
        return true;
    }
};

export const getCounterpart = (route) => {
    const found = routes.value.find(
        (r) => r.id === route.id && r.current_input !== route.current_input
    );
    return found ?? null;
};

export const getDataFromType = (type, index) => {
    let s = null;
    switch (type) {
        case "devices":
            s = devices.value[index];
            break;
        case "routes":
            s = routes.value[index];
            break;
        case "racks":
            s = racks.value[index];
            break;
        default:
            s = null;
            break;
    }
    return s;
};

export function useMapConnections() {
    return {
        devices,
        connections,
        routes,
        racks,
        setDefaultConnections,
        getDataFromType,
    };
}
