// #2058 — lógica PURA de la pestaña Derivación: dibuja la caja con el modelo existente (layers/configuration) y le suma
// lo de las tablas nuevas (GET cajas/{id}/completa). Sin Vue: la corre tests/Unit/js/derivacionCaja.harness.mjs.

export const MENSAJE_QUITAR_DROP = "¿Seguro que deseas eliminar este cliente de la salida drop?";

const idsSplitterNuevos = (completa) => new Set((completa?.splitters ?? []).map((s) => s.splitter_id));

/** Hay algo en las tablas nuevas: solo entonces se dibuja su bloque. */
export const hayDatosNuevos = (completa) =>
    ["entradas", "splitters", "empalmes"].some((k) => (completa?.[k] ?? []).length > 0);

/**
 * Splitters y clientes que van en el lienzo: en Derivación TODOS los de la caja; en una charola, los suyos.
 * Un splitter que solo vive en las tablas nuevas (sin puertos viejos) se dibuja en el bloque nuevo, no dos veces.
 */
export const equiposDelLienzo = (devices, { derivacion = false, charolaId = null, completa = null } = {}) => {
    const nuevos = idsSplitterNuevos(completa);
    return (devices ?? []).filter((d) => {
        if (d.type !== "splitter" && d.type !== "client") return false;
        if (d.type === "client" && !d.ports?.length) return false;
        if (!derivacion) return charolaId != null && d.parent_id === charolaId;
        return !(d.type === "splitter" && !d.ports?.length && nuevos.has(d.id));
    });
};

export const cajaVacia = ({ routes = [], devices = [], completa = null } = {}) =>
    !routes.length && !equiposDelLienzo(devices, { derivacion: true }).length &&
    !dropsOcupados(devices.find((d) => d.type === "drop")).length && !hayDatosNuevos(completa);

/** La tira de drops solo lleva los ocupados (con cliente). */
export const dropsOcupados = (drop) => (drop?.ports ?? []).filter((p) => p.client);

/** Medición real de la ONU o «sin dato»: nunca se inventa un valor (#2028 pendiente). */
export const textoPotencia = (potencia) =>
    potencia?.actual_dbm != null ? `${potencia.actual_dbm.toFixed(1)} dBm` : "sin dato";

const esHilo = (tipo) => /MapaRedFiber$/.test(tipo ?? "");

const extremo = (c, lado) => ({ tipo: c[`${lado}_type`], id: c[`${lado}_id`], input: c[`${lado}_input`] });

const nombrePuerto = (device, port) => {
    if (device.type === "client") {
        const cliente = port.client?.client_id;
        return cliente != null ? `Cliente ${cliente}` : "Cliente";
    }
    const punta = port.type === "in" ? "IN" : `salida ${port.name ?? ""}`.trim();
    return `${device.type === "splitter" ? "Splitter" : "Equipo"} ${device.name ?? ""} · ${punta}`.replace(/\s+/g, " ");
};

const describirDestino = (destino, hilo, routes, devices) => {
    if (esHilo(destino.tipo)) {
        const mismo = (f) => f.id === destino.id && f.current_input === destino.input;
        const entrada = routes.find((r) => (r.fibers ?? []).some(mismo));
        const otro = entrada?.fibers.find(mismo);
        if (!otro) return "Fusionado con otro hilo";
        if (destino.id === hilo.id) return `Pasa de largo a E${otro.current_input}`;
        return `Fusionado con E${otro.current_input} · hilo B${otro.buffer}-${otro.number}`;
    }
    for (const d of devices) {
        const port = (d.ports ?? []).find((p) => p.id === destino.id);
        if (port) return `Fusionado a ${nombrePuerto(d, port)}`;
    }
    return "Fusionado a un puerto de otro equipo";
};

/** Qué hace cada hilo de una entrada: con quién se fusiona, pasa de largo, cortado o libre. */
export const destinosDeHilos = (route, { connections = [], routes = [], devices = [] } = {}) =>
    (route?.fibers ?? []).map((hilo) => {
        const es = (e) => e.id === hilo.id && esHilo(e.tipo) && e.input === hilo.current_input;
        const c = connections.find((x) => es(extremo(x, "from")) || es(extremo(x, "to")));
        const destino = c
            ? describirDestino(extremo(c, es(extremo(c, "from")) ? "to" : "from"), hilo, routes, devices)
            : null;
        let texto = destino ?? "Libre (sin fusión)";
        if (hilo.current_cut) texto = destino ? `Cortado · ${destino}` : "Cortado";
        return {
            id: hilo.id,
            hilo: `B${hilo.buffer}-${hilo.number}`,
            texto,
            libre: !destino && !hilo.current_cut,
            cortado: !!hilo.current_cut,
        };
    });

/** Salida o puerto con el que está fusionado el puerto del cliente de un drop (null = cliente sin conectar). */
export const fusionDeCliente = (clienteId, { connections = [], devices = [] } = {}) => {
    const equipo = devices.find((d) => d.type === "client" && d.ports?.[0]?.client_id === clienteId);
    const port = equipo?.ports[0] ?? null;
    if (!port) return { port: null, texto: null };
    const es = (e) => e.id === port.id && !esHilo(e.tipo);
    const c = connections.find((x) => es(extremo(x, "from")) || es(extremo(x, "to")));
    if (!c) return { port, texto: null };
    const destino = extremo(c, es(extremo(c, "from")) ? "to" : "from");
    if (esHilo(destino.tipo)) return { port, texto: "Fusionado a un hilo" };
    for (const d of devices) {
        const otro = (d.ports ?? []).find((p) => p.id === destino.id);
        if (otro) return { port, texto: `Fusionado a ${nombrePuerto(d, otro)}` };
    }
    return { port, texto: "Fusionado" };
};

/** #2064 — bajo este ancho de ventana la Derivación abre con las columnas de entradas recogidas (se abren con su botón). */
export const ANCHO_CON_COLUMNAS = 1600;

const encimadas = (a, b) => a.x < b.x + b.ancho && b.x < a.x + a.ancho && a.y < b.y + b.alto && b.y < a.y + a.alto;

/** #2064 — equipos que nunca se acomodaron (siguen en la esquina) y quedan encima de otra caja. */
export const sinAcomodar = (cajas, esquina = 20) => {
    const out = [];
    const libres = [...cajas];
    // De atrás hacia adelante: de dos en la misma esquina se mueve la última y la primera se queda.
    for (let i = cajas.length - 1; i >= 0; i--) {
        const c = cajas[i];
        if (c.tipo !== "dispositivo" || c.x > esquina || c.y > esquina) continue;
        if (libres.some((o) => o !== c && encimadas(c, o))) {
            out.unshift(c.clave);
            libres.splice(libres.indexOf(c), 1);
        }
    }
    return out;
};

/** #2064 — alto que ocupa el dibujo, para que lo que va debajo se alcance sin recorrer un lienzo vacío. */
export const altoDelLienzo = (cajas, { margen = 60, minimo = 360 } = {}) =>
    Math.max(minimo, cajas.reduce((m, c) => Math.max(m, c.y + c.alto), 0) + margen);

/**
 * #2910 — ¿el cliente del drop no está unido a una salida de splitter? Misma regla de «ocupada» que la charola:
 * su tarjeta en la caja debe estar unida (conexión) a un puerto `out` de un equipo `splitter`. Solo señala.
 */
export const sinPuertoDeSplitter = (clienteId, { connections = [], devices = [] } = {}) => {
    const { port, texto } = fusionDeCliente(clienteId, { connections, devices });
    if (!port || !texto) return true;
    const es = (e) => e.id === port.id && !esHilo(e.tipo);
    const c = connections.find((x) => es(extremo(x, "from")) || es(extremo(x, "to")));
    const destino = extremo(c, es(extremo(c, "from")) ? "to" : "from");
    if (esHilo(destino.tipo)) return true;
    return !devices.some((d) => d.type === "splitter" && (d.ports ?? []).some((p) => p.id === destino.id && p.type === "out"));
};
