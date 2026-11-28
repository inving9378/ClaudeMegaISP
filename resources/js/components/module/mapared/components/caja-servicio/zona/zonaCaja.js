// #1702 (S7) — llamadas y textos de «Zona y clientes». Una función por acción (una URL por acción);
// si S1 ajusta el contrato, solo se cambia aquí. Rutas: docs/mapared/caja-servicio.md (sección S7).
import axios from "axios";

export const urlZona = (layerId) => `/mapa-red/api/cajas/${layerId}/zona`;
export const urlEncender = (layerId) => `/mapa-red/api/cajas/${layerId}/zona/encender`;
export const urlCajasDeCliente = (clienteId) => `/mapa-red/api/clientes/${clienteId}/cajas`;

export const cargarZona = async (layerId) => (await axios.get(urlZona(layerId))).data;
export const encenderCliente = async (layerId, clienteId) => (await axios.post(urlEncender(layerId), { cliente_id: clienteId })).data;
export const cajasDeCliente = async (clienteId) => (await axios.get(urlCajasDeCliente(clienteId))).data.cajas ?? [];

/** Color y texto del aviso de caída (nunca se declara caída sin lectura completa). */
export const avisoCaida = (caida) => {
    if (!caida) return { color: "grey", texto: "Sin lectura de la OLT" };
    if (caida.estado === "completa") return { color: "negative", texto: caida.mensaje };
    if (caida.estado === "parcial") return { color: "positive", texto: caida.mensaje };
    return { color: "warning", texto: caida.mensaje };
};

export const horaLectura = (iso) => {
    if (!iso) return "sin lectura";
    const d = new Date(iso);
    return Number.isNaN(d.getTime()) ? "sin lectura" : d.toLocaleString("es-MX");
};

export const tarjetas = (r = {}) => [
    { clave: "clientes", titulo: "Clientes en la zona", valor: r.clientes ?? 0 },
    { clave: "activos", titulo: "Activos", valor: r.activos ?? 0 },
    { clave: "inactivos", titulo: "Inactivos", valor: r.inactivos ?? 0 },
    { clave: "en_linea", titulo: "En línea", valor: r.en_linea ?? 0 },
    { clave: "fuera_de_linea", titulo: "Fuera de línea", valor: r.fuera_de_linea ?? 0 },
    { clave: "con_alerta", titulo: "Con alerta", valor: r.con_alerta ?? 0 },
    { clave: "potencia", titulo: "Potencia mín / prom / máx (dBm)", valor: [r.potencia_min, r.potencia_prom, r.potencia_max].map((v) => (v ?? "—")).join(" / ") },
];
