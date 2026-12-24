// #3143 (pieza 1 de #3057) — estado de cada lado (A/B) de un puerto dual para pintarlo en la placa.
// Lógica PURA (sin Vue ni DOM), solo por ids: tests/js/mapaRedPuertoDualLados.test.mjs.
import { esOrganizador } from "./caraPuerto.js";
import { colorRuta } from "./trazoSite.js";

export const LADOS_DUAL = ["A", "B"];

/** Lado mínimo de cada cuadrito A/B a escala 1, en px (para tocarlo con ratón o dedo). */
export const TAMANO_MIN_CUADRITO = 14;

export const esPuertoDual = (tipoEquipo, puerto) => !esOrganizador(tipoEquipo) && puerto?.transceiver_modo === "dual";

const esEste = (tipo, id, puertoId) => Boolean(tipo?.endsWith("MapaRedDevicePort")) && Number(id) === puertoId;

/** Pulido del conector («SC/UPC») del otro extremo, el del ODF; sin dato, colorRuta da el neutro. */
const colorDelPulido = (conexion, puertoEsFrom) =>
    colorRuta(/(apc|upc)$/i.exec(conexion[puertoEsFrom ? "conector_b" : "conector_a"] ?? "")?.[1].toLowerCase());

/** `{ A: {ocupado, color, conexionId}, B: {...} }`; el lado libre lleva color y conexionId en null. */
export const estadoLadosDual = (puerto, conexiones) => {
    const libre = () => ({ ocupado: false, color: null, conexionId: null });
    const estado = { A: libre(), B: libre() };
    const puertoId = Number(puerto?.id);
    (conexiones ?? []).forEach((c) => {
        const lado = c?.data?.dual?.lado;
        if (!LADOS_DUAL.includes(lado)) return;
        const esFrom = esEste(c.from_type, c.from_id, puertoId);
        if (!esFrom && !esEste(c.to_type, c.to_id, puertoId)) return;
        estado[lado] = { ocupado: true, color: c.color || colorDelPulido(c, esFrom), conexionId: Number(c.id) };
    });
    return estado;
};
