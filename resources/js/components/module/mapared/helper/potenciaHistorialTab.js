// #2875 (F4 de #2861) — arma tarjetas, alerta, bandas y filas de la pestaña «Potencia» desde
// GET /mapa-red/api/service-box/{id}/potencia-historial-trimestral. No calcula potencia: solo presenta.
// Los umbrales llegan del servidor (CatalogoOptico); los de respaldo solo cubren una respuesta vieja.
export const urlHistorialTrimestral = (layerId) => `/mapa-red/api/service-box/${layerId}/potencia-historial-trimestral`;

// #3257 — cómo nace una medición: solo el comando mapared:potencia-historial-capturar (cron trimestral en Kernel.php).
export const AYUDA_MEDICIONES =
    "Estas mediciones no se capturan a mano. El sistema las guarda el 1 de enero, abril, julio y octubre (la primera vez y después una por trimestre), " +
    "con la lectura de señal de las ONU de los clientes de la caja. Si ninguna tiene lectura guardada, la caja se salta.";

export const dbm = (v) => (v === null || v === undefined || Number.isNaN(Number(v)) ? "—" : `${Number(v).toFixed(1)} dBm`);
export const db = (v) => (v === null || v === undefined ? "—" : `${v > 0 ? "+" : ""}${Number(v).toFixed(1)} dB`);

const redondear = (n) => Math.round(n * 10) / 10;

export const semaforoCambio = (cambio, tol) => {
    if (cambio === null || cambio >= 0) return "verde";
    const baja = Math.abs(cambio);
    return baja <= tol.verde ? "verde" : baja <= tol.ambar ? "ambar" : "rojo";
};

export function resumenHistorial(resp) {
    const tol = resp?.tolerancias_db ?? { verde: 1, ambar: 2 };
    const puntos = (resp?.puntos ?? []).filter((p) => p.rx_mejor_dbm !== null && p.rx_mejor_dbm !== undefined);
    if (!puntos.length) return { vacio: true, aviso: "Aún no hay mediciones guardadas", tolerancias: tol, filas: [], tarjetas: null, alerta: null, bandas: null };

    const primera = puntos[0];
    const ultima = puntos[puntos.length - 1];
    const cambio = puntos.length > 1 ? redondear(ultima.rx_mejor_dbm - primera.rx_mejor_dbm) : 0;
    const semaforo = semaforoCambio(cambio, tol);
    const alerta = cambio < 0 && semaforo !== "verde"
        ? { nivel: semaforo, texto: `La potencia real bajó ${Math.abs(cambio).toFixed(1)} dB desde la primera medición. Conviene revisar empalmes y conectores de la ruta.` }
        : null;
    const base = primera.rx_mejor_dbm;
    const filas = [...puntos].reverse().map((p) => {
        const c = redondear(p.rx_mejor_dbm - base);
        return {
            fecha: p.fecha,
            tipo: p.tipo === "primera" ? "Primera medición" : "Trimestral",
            potencia: dbm(p.rx_mejor_dbm),
            contraPrimera: p === primera ? "—" : db(c),
            semaforo: p === primera ? "verde" : semaforoCambio(c, tol),
        };
    });
    return {
        vacio: false, aviso: null, tolerancias: tol, alerta, filas,
        tarjetas: {
            primera: { fecha: primera.fecha, valor: dbm(primera.rx_mejor_dbm) },
            ultima: { fecha: ultima.fecha, valor: dbm(ultima.rx_mejor_dbm) },
            cambio: { valor: db(cambio), semaforo },
        },
        bandas: bandasFondo(base, tol),
    };
}

// Bandas de fondo: verde hasta `verde` dB abajo de la primera, ámbar hasta `ambar`, roja más abajo.
export function bandasFondo(base, tol) {
    const piso = base - tol.ambar - 10;
    return [
        { color: "#43A047", desde: redondear(base - tol.verde), hasta: redondear(base + 10), etiqueta: "Verde" },
        { color: "#FFB300", desde: redondear(base - tol.ambar), hasta: redondear(base - tol.verde), etiqueta: "Ámbar" },
        { color: "#E53935", desde: redondear(piso), hasta: redondear(base - tol.ambar), etiqueta: "Roja" },
    ];
}
