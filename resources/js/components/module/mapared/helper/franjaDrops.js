// #2423 — franja de drops de la caja de empalme (vista «Banderas»): cálculo puro, sin Vue ni DOM.
// Una banderita por cable drop: lo que existe físicamente en la caja (conectado a un puerto de splitter o suelto).
import { colorPorNumero } from "../../../../helpers/coloresFibra.js";
import { fusionDeCliente } from "./derivacionCaja.js";
import { tarjetasSplitter } from "./splitterBanderas.js";

export const GRIS_HILO = "#9e9e9e";
export const MAX_DOMICILIO = 22;

export const recortar = (texto, max = MAX_DOMICILIO) => {
    const t = String(texto ?? "").trim();
    return t.length > max ? `${t.slice(0, max - 1)}…` : t;
};

/** Domicilio que conserva el cable: el guardado al quitarlo/moverlo (data.old_address) o el del cliente. */
export const domicilioDelDrop = (port) => (port?.data?.reason === "Cambio de domicilio" ? port.data.old_address : null) || port?.data?.old_address || port?.client?.address || "";

/** Indice puerto-de-cliente → { splitter, salida } sobre los splitters de TODAS las charolas. */
const indiceSalidas = (devices, routes, connections, tipicas) => {
    const padres = new Set((devices ?? []).filter((d) => d.type === "splitter").map((d) => d.parent_id ?? null));
    const mapa = new Map();
    padres.forEach((p) =>
        tarjetasSplitter(devices, routes, connections, p, tipicas).forEach((s) =>
            s.salidas.forEach((sal) => sal.cliente && mapa.set(sal.cliente.port.id, { splitter: s, salida: sal }))
        )
    );
    return mapa;
};

/**
 * Banderitas de los drops. estado: 'activo' | 'inactivo' | 'sin-puerto' | 'libre'.
 * `conectado` = unido a un puerto de splitter; `salida` es la salida de la tarjeta (para desconectar).
 */
export const banderitasDrop = (devices, routes, connections, tipicas = {}) => {
    const drop = (devices ?? []).find((d) => d.type === "drop");
    if (!drop) return [];
    const salidas = indiceSalidas(devices, routes, connections, tipicas);
    return (drop.ports ?? []).map((port) => {
        const cliente = port.client ?? null;
        const domicilio = domicilioDelDrop(port);
        // #2453 — estado del cliente (valor guardado en client_main_information.estado): pinta la banderita con el
        // código único del sistema (helpers/clientStatus.js), el mismo del listado y la ficha de clientes.
        const estadoCliente = cliente?.estado ?? null;
        const base = { port, clienteId: port.client_id ?? null, numero: cliente?.client_id ?? null, domicilio, hilo: GRIS_HILO, puerto: null, db: null, estadoCliente };
        if (!cliente && !domicilio) return { ...base, estado: "libre", texto: "Libre", etiqueta: "Sin puerto", clave: port.id };
        const fus = cliente ? fusionDeCliente(port.client_id, { connections, devices }) : { port: null, texto: null };
        const hit = fus.port ? salidas.get(fus.port.id) : null;
        const activo = cliente?.estado === "Activo";
        if (!hit) {
            return { ...base, estado: "sin-puerto", clave: port.id, etiqueta: "Sin puerto", texto: domicilio ? recortar(domicilio) : cliente ? `ID ${cliente.client_id}` : "Libre", conectado: false };
        }
        const n = hit.splitter.entrada?.hilo?.numero;
        return {
            ...base,
            clave: port.id,
            estado: activo ? "activo" : "inactivo",
            conectado: true,
            etiqueta: `Puerto ${hit.salida.etiqueta}`,
            puerto: hit.salida.etiqueta,
            splitter: hit.splitter.nombre,
            salida: hit.salida,
            hilo: n ? colorPorNumero(n).hex : GRIS_HILO,
            texto: `ID ${cliente.client_id}${activo ? "" : ` ${String(estadoCliente ?? "inactivo").toLowerCase()}`}`,
            potencia: hit.salida.cliente?.port?.potencia?.actual_dbm ?? null,
        };
    });
};

/** Texto del tooltip: cliente, splitter y puerto, potencia y domicilio. */
export const tooltipBanderita = (b) =>
    [
        b.numero != null ? `Cliente ${b.numero}${b.estadoCliente ? ` · ${b.estadoCliente}` : ""}` : "Sin cliente",
        b.conectado ? `Splitter ${b.splitter} · puerto ${b.puerto}` : "Sin puerto de splitter",
        `${b.potencia != null ? Number(b.potencia).toFixed(1) : "—"} dB`,
        `Domicilio: ${b.domicilio || "sin dato"}`,
    ].join("\n");

/** «N activos · N inactivos · N libres» de las salidas de un splitter (tarjeta de tarjetasSplitter). */
export const resumenSalidas = (splitter) => {
    const out = { activos: 0, inactivos: 0, libres: 0 };
    (splitter?.salidas ?? []).forEach((s) => {
        if (s.libre || !s.cliente) out.libres++;
        else if (s.cliente.port?.client?.estado === "Activo") out.activos++;
        else out.inactivos++;
    });
    return { ...out, texto: `${out.activos} activos · ${out.inactivos} inactivos · ${out.libres} libres` };
};
