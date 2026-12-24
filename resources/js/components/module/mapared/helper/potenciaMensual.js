// #3074 — arma las series de la gráfica mensual desde GET …/potencia-historial-mensual. No calcula potencia: solo presenta.
export const urlHistorialMensual = (layerId) => `/mapa-red/api/service-box/${layerId}/potencia-historial-mensual`;

export const TODOS = 0;

const punto = (mes, y) => ({ x: new Date(`${mes}-01T00:00:00`).getTime(), y });

export const opcionesCliente = (resp) => [
    { value: TODOS, label: "Toda la caja (promedio, mínima y máxima)" },
    ...(resp?.clientes ?? []).map((c) => ({ value: c.client_id, label: `Cliente ${c.numero ?? "sin número"}` })),
];

export function seriesMensuales(resp, clienteId = TODOS) {
    if (clienteId !== TODOS) {
        const c = (resp?.clientes ?? []).find((x) => x.client_id === clienteId);
        return c ? [{ name: "Promedio del mes (dBm)", data: c.meses.map((m) => punto(m.mes, m.promedio)) }] : [];
    }
    const meses = resp?.meses ?? [];
    if (!meses.length) return [];
    return [
        { name: "Promedio", data: meses.map((m) => punto(m.mes, m.promedio)) },
        { name: "Mínima", data: meses.map((m) => punto(m.mes, m.minima)) },
        { name: "Máxima", data: meses.map((m) => punto(m.mes, m.maxima)) },
    ];
}
