// #2151 — corre el helper REAL de «qué se despliega» con dos cables sintéticos. Uso: node … <raíz>
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
registerHooks({
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".js")) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});
const B = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/banderasCaja.js")).href);

// Cable de 24 hilos (dos buffers de 12) por entrada.
const cable = (routeId, input, base) => ({
    route_id: routeId, current_input: input, text_node: `Cable ${input}`,
    fibers: Array.from({ length: 24 }, (_, i) => ({ id: base + i, number: (i % 12) + 1, buffer: Math.floor(i / 12) + 1, parent_buffer: null, current_input: input, current_cut: i === 23 ? { id: 1 } : null })),
});
const routes = [cable(10, 1, 100), cable(20, 2, 200), cable(30, 3, 300)];
const union = (id, a, ra, b, rb, tipo = "fiber-to-fiber") => ({ id, connection_type: tipo, from_id: a, from_route_id: ra, to_id: b, to_route_id: rb });
const connections = [
    union(1, 100, 10, 200, 20),
    { ...union(2, 101, 10, 201, 20), visible: false },
    union(null, 102, 10, 302, 30),
    union(3, 103, 10, 999, null, "fiber-to-port"),
];

const cerrado = B.banderas(routes, connections);
let abiertas = B.alternarCable([], 10);
const soloCable = B.banderas(routes, connections, abiertas).izq[0];
abiertas = B.alternarBuffer(abiertas, 10, "-1");
abiertas = B.alternarCable(abiertas, 20);
abiertas = B.alternarBuffer(abiertas, 20, "-1");
const dos = B.banderas(routes, connections, abiertas);
const trasCerrar = B.alternarCable(abiertas, 10);
const viejas = B.banderas(routes, connections, ["10", "10|-9", "77", "77|-1"]);

const conDb = (c, db) => ({ ...c, data: { type: "fusion", loss_insertion_db: db } });
const medidas = [conDb(union(1, 100, 10, 200, 20), 0.05), conDb(union(2, 101, 10, 201, 20), 0.2), { ...union(3, 102, 10, 202, 20), visible: false }, union(null, 103, 10, 300, 30)];
const resumirLineas = (abiertas, umbrales) => B.lineas(routes, medidas, abiertas, umbrales).map((l) => [l.a.clave, l.b.clave, l.nivel, l.ids, l.calidad, l.texto]);

// #2174 — splitter 1:4 en la charola 7: IN en el hilo 2 del buffer 2 de la entrada 1, salida 1 al hilo 3 de la entrada 2.
const S = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/splitterBanderas.js")).href);
const P = "Puerto";
const puerto = (id, name, type) => ({ id, name, type, model_type: P });
const equipo = (id, name, parent_id, base) => ({ id, name, type: "splitter", parent_id, orientation: "right", data: { ports: 4 }, ports: [puerto(base, "IN", "in"), ...[1, 2, 3, 4].map((n) => puerto(base + n, `0${n}`, "out"))] });
const equipos = [equipo(1, "S1", 7, 500), equipo(2, "S2", 7, 600), equipo(3, "S3", 8, 700)];
const aPuerto = (id, fiber, route, port, db) => ({ id, connection_type: "fiber-to-port", from_type: "Fibra", from_id: fiber, from_route_id: route, to_type: P, to_id: port, data: db === undefined ? null : { type: "fusion", loss_insertion_db: db } });
const conSplitter = [
    aPuerto(11, 113, 10, 500, 0.5),
    { id: 12, connection_type: "fiber-to-port", from_type: P, from_id: 501, to_type: "Fibra", to_id: 202, to_route_id: 20 },
    { id: 13, connection_type: "port-to-port", from_type: P, from_id: 502, to_type: P, to_id: 600 },
];
const tarjetas = S.tarjetasSplitter(equipos, routes, conSplitter, 7, { "1:4": 7.2 });
const libre = (x) => !conSplitter.some((c) => [["from", c], ["to", c]].some(([l]) => c[`${l}_id`] === x.id && c[`${l}_type`] === (x.model_type ?? "Fibra")));
const plan = (o, d, modo = "hilo") => {
    const r = S.planPuerto(routes, equipos, o, d, modo, libre);
    return r.error ? "error" : [r.pares[0].a.id, r.pares[0].b.id];
};
const hiloLibre = { route_id: 10, buffer: "-1", n: 5 };
const splitter = {
    tarjetas: tarjetas.map((t) => [t.nombre, t.relacion, t.perdida, t.tipica, t.entrada.libre, t.entrada.hilo, t.salidas.map((p) => p.etiqueta).join()]),
    salidas: tarjetas[0].salidas.slice(0, 3).map((p) => [p.hilo?.numero ?? null, p.con]),
    perdidaPropia: S.perdidaSplitter({ data: { ports: 4, perdida_db: 6.9 } }, { "1:4": 7.2 }),
    sinPerdida: S.perdidaSplitter({ data: { ports: 6 } }, { "1:4": 7.2 }),
    hilos: [...S.hilosASplitter(equipos, routes, conSplitter)],
    lineas: S.lineasSplitter(tarjetas, routes, conSplitter, ["10", "10|-2"]).map((l) => [l.a.clave, l.b.clave, l.ids, l.calidad]),
    ocultas: S.lineasSplitter(tarjetas, routes, conSplitter.map((c) => ({ ...c, visible: false })), []).length,
    // #2231: [conexión, ¿es la línea del cable al IN?] y la fusión que pinta cada bandera IN.
    alIn: S.lineasSplitter(tarjetas, routes, conSplitter, []).map((l) => [l.ids[0], l.entrada]),
    // Color de la cola: blanco por defecto; pintado = el guardado o el del número.
    colas: [S.colaDePuerto({}, { name: "03" }).numero, S.colaDePuerto({ color_splitter: "pintado" }, { name: "03" }).numero, S.colaDePuerto({ color_splitter: "pintado" }, { name: "14" }).numero, S.colaDePuerto({ color_splitter: "pintado" }, { name: "03", color_cola: 9 }).numero],
    deSalida: S.lineasSplitter(tarjetas, routes, conSplitter, []).map((l) => (l.salida ? [l.ids[0], l.salida.extremo, l.salida.hilo] : null)),
    // #2231: la salida es cola recta hasta el rombo pegado al splitter y curva hasta el hilo; el lienzo llega a lo más
    // bajo + margen; el splitter no sube del borde ni baja más que su tope.
    salida: await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/curvaBanderas.js")).href).then((C) => {
        const g = C.salidaDeSplitter({ fuera: 100, y: 50, dir: 1 }, { fuera: 400, y: 80, dir: -1 });
        return { rombo: g.rombo, cola: [g.cola[0], g.cola[3]], hilo: [g.hilo[0], g.hilo[3]], fondo: C.fondoDibujo([10, 640, 1614], 90), topes: [C.topeVertical(974, 10, 450), C.topeVertical(-300, 10, 450), C.topeVertical(65, 10, 450)] };
    }),
    fusionIn: tarjetas.map((t) => t.entrada.fusion?.id ?? null),
    // #2231: la pérdida junto a cada puerto (y en la bandera IN): el mismo dato de la fusión, con su código de color.
    dbs: [null, { data: {} }, { data: { loss_insertion_db: 0.05 } }, { data: { loss_insertion_db: "0.2" } }, { data: { loss_insertion_db: 0.45 } }].map((f) => S.dbDeFusion(f)).map((d) => [d.calidad, d.texto]),
    planes: [
        plan(hiloLibre, { puerto: 700 }),
        plan({ puerto: 700 }, hiloLibre, "buffer"),
        plan({ puerto: 503 }, hiloLibre),
        plan({ puerto: 700 }, { puerto: 503 }),
        plan({ puerto: 503 }, { puerto: 700 }),
        plan(hiloLibre, { puerto: 700 }, "buffer"),
        plan({ puerto: 503 }, { puerto: 504 }),
        plan(hiloLibre, { puerto: 500 }),
        plan({ puerto: 700 }, { route_id: 10, buffer: "-1", n: null }),
    ],
};

// #2176 — sentido de la luz: el servidor manda «de → a» por punta; sin pasos (sin OLT) todo va fijo.
const lineasLuz = B.lineas(routes, medidas, ["10", "10|-1"]);
const sentidos = (pasos, ls = lineasLuz) => B.conLuz(ls, routes, pasos).map((l) => l.luz);
const conFibra = conSplitter.map((c) => ({ ...c, from_type: c.from_type === "Fibra" ? "X\\MapaRedFiber" : c.from_type, to_type: c.to_type === "Fibra" ? "X\\MapaRedFiber" : c.to_type }));
const luz = {
    sinOlt: sentidos([]),
    // [hilo 1: de la entrada 1 a la 2, hilo 2: al revés, paso: fijo aunque venga en los pasos]
    porHilo: sentidos([{ de: "F100@1", a: "F200@2" }, { de: "F201@2", a: "F101@1" }, { de: "F102@1", a: "F302@3" }]),
    // Agrupadas por cable: mismo sentido anima; sentidos opuestos, fija.
    grupo: [
        sentidos([{ de: "F200@2", a: "F100@1" }], B.lineas(routes, medidas, []))[0],
        sentidos([{ de: "F100@1", a: "F200@2" }, { de: "F201@2", a: "F101@1" }], B.lineas(routes, medidas, []))[0],
    ],
    otraEntrada: sentidos([{ de: "F100@2", a: "F200@2" }]),
    splitter: sentidos([{ de: "F113@1", a: "P500" }, { de: "P501", a: "F202@2" }, { de: "P600", a: "P502" }], S.lineasSplitter(tarjetas, routes, conFibra, [])),
};

// #2176 — recordar lo desplegado por usuario y caja; basura o almacén roto no truenan.
const memoria = new Map();
// #2320 — cliente en un puerto de splitter: tarjeta, línea a su bandera, color por potencia y estado.
const cliente = (id, portId, dbm) => ({ id, name: "Cliente", type: "client", parent_id: 7, ports: [{ id: portId, name: "1", model_type: P, client: { client_id: 1000 + id, estado: "Activo" }, potencia: dbm === null ? [] : { actual_dbm: dbm } }] });
const conClientes = [...equipos, cliente(40, 900, -22.4), cliente(41, 901, null)];
const aCliente = [
    { id: 21, connection_type: "port-to-port", from_type: P, from_id: 501, to_type: P, to_id: 900, data: { loss_insertion_db: 0.05 } },
    { id: 22, connection_type: "port-to-port", from_type: P, from_id: 901, to_type: P, to_id: 502 },
];
const tarjetasCli = S.tarjetasSplitter(conClientes, routes, aCliente, 7);
const clientes = {
    salidas: tarjetasCli[0].salidas.map((p) => [p.libre, p.cliente?.device.id ?? null, p.con]),
    lineas: S.lineasSplitter(tarjetasCli, routes, aCliente, []).map((l) => [l.a.clave, l.b.clave, l.salida.extremo, l.salida.cliente.nivel, l.salida.hilo]),
    // #2665 — con la lista del encabezado (por port_id) manda ella; sin fila, respaldo a la del puerto.
    deLista: [
        [{ port_id: 900, actual_dbm: -25.5 }, { port_id: 901, actual_dbm: -20 }],
        [{ port_id: 900, actual_dbm: null }],
        [],
    ].map((lista) => {
        const porPuerto = new Map(lista.map((c) => [c.port_id, c]));
        return S.lineasSplitter(tarjetasCli, routes, aCliente, [], undefined, (port) => porPuerto.get(port?.id) ?? port?.potencia ?? null).map((l) => l.salida.cliente.nivel);
    }),
    sinClientes: S.tarjetasSplitter(equipos, routes, [], 7)[0].salidas.filter((p) => p.libre && !p.cliente).length,
    niveles: [-18, -23.99, -24, -26.99, -27, -31, null, "", undefined].map((v) => S.nivelPotencia(v)),
    franjas: ["Activo", "Bloqueado", "Inactivo", "Nuevo", "Cancelado", null].map((e) => S.franjaEstado(e)),
};

// #2324 — clientes de la bandeja inferior que se pueden ligar: con tarjeta en la charola y sin unión.
const drop = { id: 90, type: "drop", ports: [800, 801, 802, 803].map((clienteId) => ({ id: clienteId + 100, client_id: clienteId, client: { client_id: clienteId + 1000, client_name_with_fathers_names: `Prueba ${clienteId}` } })) };
const enBandeja = (id, clienteId, parent_id) => ({ id, name: "Cliente", type: "client", parent_id, ports: [{ id: clienteId + 200, name: "1", type: "in", model_type: P, client_id: clienteId }] });
// 800 sin ligar · 801 ligado · 802 en otra charola · 803 sin tarjeta.
const conBandeja = [drop, enBandeja(60, 800, 7), enBandeja(61, 801, 7), enBandeja(62, 802, 8)];
const unionBandeja = [{ id: 31, from_type: P, from_id: 501, to_type: P, to_id: 1001 }];
const porLigar = [
    S.clientesPorLigar(conBandeja, unionBandeja, 7).map((c) => [c.clienteId, c.port.id, c.numero, c.nombre]),
    S.clientesPorLigar(conBandeja, [], 7).map((c) => c.clienteId),
    S.clientesPorLigar(conBandeja, [], 8).map((c) => c.clienteId),
    S.clientesPorLigar(equipos, [], 7),
];

const caja = { getItem: (k) => memoria.get(k) ?? null, setItem: (k, v) => memoria.set(k, v), removeItem: (k) => memoria.delete(k) };
const roto = { getItem: () => { throw new Error("no"); }, setItem: () => { throw new Error("no"); } };
const k1 = B.claveAbiertas("5", 9);
B.guardarAbiertas(caja, k1, ["10", "10|-1", "999"]);
const leidas = B.leerAbiertas(caja, k1);
const recuerdo = {
    claves: [k1, B.claveAbiertas(null, 9)],
    leidas,
    otraCaja: B.leerAbiertas(caja, B.claveAbiertas("5", 10)),
    restaurado: B.banderas(routes, connections, leidas).izq.map((e) => e.abierto),
    basura: ["no-json", '{"a":1}', '[1,"10",null,"10"]'].map((v) => (memoria.set(k1, v), B.leerAbiertas(caja, k1))),
    roto: [B.leerAbiertas(roto, k1), B.guardarAbiertas(roto, k1, ["10"]) ?? null, B.leerAbiertas(null, k1)],
    alCerrarTodo: (B.guardarAbiertas(caja, k1, []), memoria.has(k1)),
};

// #2177 — lado y orden de las entradas.
const C = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/colocacionEntradas.js")).href);
const base = C.columnas(routes);
const movida = C.mover(base, 30, "der", 0);
const aplicar = (cols) => routes.map((r) => {
    const lado = cols.izq.includes(r.route_id) ? "izq" : "der";
    return { ...r, lado, orden: cols[lado].indexOf(r.route_id) + 1 };
});
const despues = B.banderas(aplicar(movida), connections, ["10", "10|-1"]);
const colocacion = {
    base,
    subir: C.paso(base, 30, -1),
    orilla: [C.paso(base, 10, -1), C.paso(base, 30, 1), C.mover(base, 20, "der", 0)],
    movida,
    vista: [despues.izq.map((e) => e.input), despues.der.map((e) => e.input)],
    sigueAbierta: despues.izq[0].buffers[0].hilos[0].con,
    lineas: B.lineas(aplicar(movida), connections, []).map((l) => l.ids),
    siguiente: [C.siguienteEntrada(routes, 6), C.siguienteEntrada(routes, 3), C.siguienteEntrada([routes[1]], 6), C.siguienteEntrada([], 0)],
};

// #2333 — confirmación al eliminar un splitter.
const puertoAviso = (libre, cliente = null) => ({ libre, cliente });
const avisos = [
    S.avisoEliminarSplitter({ nombre: "S1", relacion: "1:4", entrada: puertoAviso(false), salidas: [puertoAviso(false, {}), puertoAviso(false, {}), puertoAviso(true)] }),
    S.avisoEliminarSplitter({ nombre: "S2", relacion: "1:2", entrada: puertoAviso(true), salidas: [puertoAviso(false, {}), puertoAviso(true)] }),
    S.avisoEliminarSplitter({ nombre: "S3", relacion: "1:2", entrada: null, salidas: [puertoAviso(true)] }),
];

console.log(JSON.stringify({
    avisos,
    colocacion,
    luz,
    recuerdo,
    splitter,
    clientes,
    porLigar,
    calidades: [0, 0.1, 0.11, 0.3, 0.31, null, ""].map((v) => B.calidadEmpalme(v)),
    lineasCerradas: resumirLineas([]),
    lineasUnBuffer: resumirLineas(["10", "10|-1"]),
    umbralPropio: resumirLineas([], { buena_max: 0.25, regular_max: 0.5 })[0][4],
    lados: [cerrado.izq.map((e) => e.input), cerrado.der.map((e) => e.input)],
    tarjeta: [cerrado.izq[0].nombre, cerrado.izq[0].total],
    nadaDesplegado: [...cerrado.izq, ...cerrado.der].every((e) => !e.abierto && e.buffers === null),
    soloCable: soloCable.buffers.map((b) => [b.nombre, b.color, b.total, b.fusionados, b.hilos]),
    estados: dos.izq[0].buffers[0].hilos.slice(0, 5).map((h) => h.estado),
    conOtro: [dos.izq[0].buffers[0].hilos[0].con, dos.der[0].buffers[0].hilos[0].con],
    soloLoAbierto: [dos.izq[0].buffers[1].hilos, dos.izq[1].buffers, dos.der[0].buffers[0].hilos.length],
    trasCerrar,
    cerrarBuffer: B.alternarBuffer(["10", "10|-1", "10|-2"], 10, "-1"),
    elegir: [B.elegirBuffer(["10", "10|-1", "20|-1"], 10, "-2"), B.elegirBuffer(["10", "10|-2"], 10, "-2")],
    viejas: [viejas.izq[0].abierto, viejas.izq[0].buffers.map((b) => b.abierto)],
    cortado: B.banderas(routes, connections, ["10", "10|-2"]).izq[0].buffers[1].hilos.map((h) => h.cortado).filter(Boolean).length,
}));
