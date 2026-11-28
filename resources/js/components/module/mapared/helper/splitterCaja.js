// #1700 (Caja de servicio · S5) — splitters y clientes en la charola. Helper PURO (sin Vue ni Leaflet):
// lo corre también el arnés de Node tests/Unit/js/splitterCaja.harness.mjs. Se apoya en el contrato de
// vista de docs/mapared/caja-servicio.md y en helper/cajaServicio.js (nomenclatura única, no se duplica).
import { nomenclatura } from "./cajaServicio.js";

// Permisos por acción (tabla de docs/mapared/caja-servicio.md; los crea S1). Solo muestran/ocultan botones.
export const PERMISOS_SALIDA = {
    cliente: "mapa_red.caja.cliente.crear",
    cliente_editar: "mapa_red.caja.cliente.editar",
    fusionar: "mapa_red.caja.salida.editar",
    cascada: "mapa_red.caja.cascada.crear",
    reservar: "mapa_red.caja.reserva.crear",
    liberar: "mapa_red.caja.salida.eliminar",
    quitar_reserva: "mapa_red.caja.reserva.eliminar",
    ocultar_cable: "mapa_red.caja.cable.editar",
};

// Llamadas al servidor: UNA función por acción (una URL por acción). Si S1 ajusta el contrato, solo se cambia aquí.
const base = (layerId) => `/mapa-red/api/cajas/${layerId}`;
export const urlsSalida = {
    declararCliente: (layerId, salidaId) => `${base(layerId)}/salidas/${salidaId}/cliente`,
    fusionar: (layerId, salidaId) => `${base(layerId)}/salidas/${salidaId}/fusionar`,
    cascada: (layerId, salidaId) => `${base(layerId)}/salidas/${salidaId}/cascada`,
    reservar: (layerId, salidaId) => `${base(layerId)}/salidas/${salidaId}/reservar`,
    liberar: (layerId, salidaId) => `${base(layerId)}/salidas/${salidaId}/liberar`,
    ocultarCable: (layerId, salidaId) => `${base(layerId)}/salidas/${salidaId}/cable`,
};

// Cantidad de salidas de una relación «1:8» → 8; sin relación válida → 0.
export const salidasDeRelacion = (relacion) => {
    const m = /^\s*\d+\s*:\s*(\d+)\s*$/.exec(String(relacion ?? ""));
    return m ? Number(m[1]) : 0;
};

// Cadena de salidas desde la raíz hasta este splitter (cascada). Protegida contra ciclos.
export const cadenaDeSalidas = (vista, splitterId) => {
    const cadena = [];
    const visto = new Set();
    let actual = (vista.splitters ?? []).find((s) => s.id === splitterId);
    while (actual && actual.padre_id != null && !visto.has(actual.id)) {
        visto.add(actual.id);
        const padre = (vista.salidas ?? []).find((o) => o.splitter_hijo_id === actual.id);
        if (!padre) break;
        cadena.unshift(padre.salida);
        actual = (vista.splitters ?? []).find((s) => s.id === actual.padre_id);
    }
    return cadena;
};

// Pérdida acumulada hasta la salida del splitter: suma las pérdidas de toda la cascada (decisión 3).
export const perdidaAcumulada = (vista, splitterId) => {
    let total = 0;
    const visto = new Set();
    let s = (vista.splitters ?? []).find((x) => x.id === splitterId);
    while (s && !visto.has(s.id)) {
        visto.add(s.id);
        total += Number(s.perdida_db ?? 0);
        s = s.padre_id == null ? null : (vista.splitters ?? []).find((x) => x.id === s.padre_id);
    }
    return Math.round(total * 100) / 100;
};

// Potencia a la salida = potencia de entrada de la caja − pérdida acumulada. Sin dato no inventa.
export const potenciaSalida = (vista, splitterId) => {
    const entrada = vista.caja?.potencia_entrada_dbm;
    if (entrada === null || entrada === undefined || Number.isNaN(Number(entrada))) return null;
    return Math.round((Number(entrada) - perdidaAcumulada(vista, splitterId)) * 10) / 10;
};

// Estado de la salida: ocupada por cliente, reservada, cascada (con splitter hijo) o libre.
export const estadoSalida = (salida) => {
    if (salida?.splitter_hijo_id != null) return "cascada";
    if (salida?.cliente_id != null) return "cliente";
    if (salida?.reservada) return "reservada";
    return "libre";
};

// Filas de puertos de un splitter: una por salida 1..n, aun las sin registro (libres).
export const filasSplitter = (vista, splitter) => {
    const n = salidasDeRelacion(splitter.relacion);
    const prefijo = cadenaDeSalidas(vista, splitter.id);
    const filas = [];
    for (let i = 1; i <= n; i++) {
        const salida = (vista.salidas ?? []).find((o) => o.splitter_id === splitter.id && o.salida === i) ?? null;
        const cliente = salida?.cliente_id != null ? (vista.clientes ?? []).find((c) => c.id === salida.cliente_id) ?? null : null;
        filas.push({
            numero: i,
            salida,
            cliente,
            estado: estadoSalida(salida),
            visible: salida?.cable_oculto ? false : true,
            etiqueta: salida?.etiqueta ?? "",
            codigo: nomenclatura({ distrito: vista.caja.distrito, zona: vista.caja.zona, caja: vista.caja.caja, salidas: [...prefijo, i] }),
        });
    }
    return filas;
};

// Estado visual del cliente: verde = activo y conectado; ámbar = alerta o desconectado; gris = inactivo.
export const estadoCliente = (cliente) => {
    if (!cliente) return { clave: "gris", color: "grey-6", texto: "Sin cliente" };
    if (cliente.servicio === "activo" && cliente.onu === "online") return { clave: "verde", color: "positive", texto: "Activo y conectado" };
    if (cliente.servicio === "activo") return { clave: "ambar", color: "warning", texto: cliente.onu === "sin_onu" ? "Activo sin ONU" : "Activo desconectado" };
    if (cliente.servicio === "suspendido") return { clave: "ambar", color: "warning", texto: "Servicio suspendido" };
    return { clave: "gris", color: "grey-6", texto: cliente.servicio === "cortado" ? "Servicio cortado" : "Inactivo" };
};

export const textoOnu = (onu) => ({ online: "ONU en línea", offline: "ONU fuera de línea", sin_onu: "Sin ONU" })[onu] ?? "ONU sin dato";

// Rx medida contra la esperada: margen = medida − esperada (positivo = sobra señal). Sin dato → null.
export const comparaRx = (medida, esperada) => {
    const ok = (v) => v !== null && v !== undefined && !Number.isNaN(Number(v));
    if (!ok(medida)) return { texto: "Rx sin lectura", margen: null, bajo: false };
    const m = Number(medida).toFixed(1);
    if (!ok(esperada)) return { texto: `Rx ${m} dBm`, margen: null, bajo: false };
    const margen = Math.round((Number(medida) - Number(esperada)) * 10) / 10;
    return { texto: `Rx ${m} dBm · esperada ${Number(esperada).toFixed(1)} dBm`, margen, bajo: margen < -3 };
};

// Hora de la última lectura del cliente (lecturas[].leida_at); si hay varias toma la más reciente.
export const ultimaLectura = (vista, clienteId) =>
    (vista.lecturas ?? [])
        .filter((l) => l.cliente_id === clienteId && l.leida_at)
        .sort((a, b) => new Date(b.leida_at) - new Date(a.leida_at))[0] ?? null;

export const textoHoraLectura = (lectura) => {
    if (!lectura?.leida_at) return "Sin lectura";
    const f = new Date(lectura.leida_at);
    if (Number.isNaN(f.getTime())) return "Sin lectura";
    const p = (n) => String(n).padStart(2, "0");
    return `Leída ${p(f.getDate())}/${p(f.getMonth() + 1)}/${f.getFullYear()} ${p(f.getHours())}:${p(f.getMinutes())}`;
};

// El cliente viene del módulo Clientes; sin cliente_id registrado, lo capturado a mano se marca «manual».
export const origenCliente = (cliente) => (cliente && (cliente.manual || cliente.id == null) ? "manual" : "clientes");

// Menú por salida según su estado y los permisos del usuario (can: (permiso) => boolean).
export const accionesSalida = (estado, can = () => true) => {
    const todas = {
        libre: [
            ["cliente", "Declarar cliente / drop"],
            ["fusionar", "Fusionar a hilo de otra troncal"],
            ["cascada", "Cascada (crear splitter hijo)"],
            ["reservar", "Reservar"],
        ],
        reservada: [
            ["cliente", "Declarar cliente / drop"],
            ["quitar_reserva", "Quitar reserva"],
        ],
        cliente: [
            ["cliente_editar", "Editar cliente / drop"],
            ["liberar", "Liberar salida"],
        ],
        cascada: [["liberar", "Liberar salida"]],
    }[estado] ?? [];
    const lista = [...todas, ["ocultar_cable", "Ocultar / mostrar cable"]];
    return lista.filter(([clave]) => can(PERMISOS_SALIDA[clave])).map(([clave, texto]) => ({ clave, texto, permiso: PERMISOS_SALIDA[clave] }));
};
