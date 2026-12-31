// Formatos y etiquetas comunes de las pantallas de OLTs (#2074).
// Sin dependencias: se prueban con node (tests/js/oltsFormato.test.mjs).

export const ESTADOS_ONU = {
    en_linea: { texto: "En línea", tono: "verde", icono: "check_circle" },
    corte: { texto: "Corte (LOS)", tono: "rojo", icono: "link_off" },
    sin_energia: { texto: "Sin energía", tono: "ambar", icono: "power_off" },
    fuera_de_linea: { texto: "Fuera de línea", tono: "gris", icono: "cloud_off" },
    deshabilitada: { texto: "Deshabilitada", tono: "gris", icono: "block" },
    desconocido: { texto: "Sin dato", tono: "gris", icono: "help_outline" },
};

export const SENALES = {
    buena: { texto: "Buena", tono: "verde" },
    advertencia: { texto: "Advertencia", tono: "ambar" },
    critica: { texto: "Crítica", tono: "rojo" },
    sin_dato: { texto: "Sin dato", tono: "gris" },
};

const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;

/** «31 d 12 h», «5 h 3 min», «4 min». */
export function duracion(segundos) {
    if (!Number.isFinite(segundos) || segundos < 0) return "—";
    const d = Math.floor(segundos / 86400);
    const h = Math.floor((segundos % 86400) / 3600);
    const m = Math.floor((segundos % 3600) / 60);
    if (d > 0) return `${d} d ${h} h`;
    if (h > 0) return `${h} h ${m} min`;
    return m > 0 ? `${m} min` : "menos de 1 min";
}

export function segundosDesde(iso, ahora = Date.now()) {
    const t = iso ? Date.parse(iso) : NaN;
    return Number.isNaN(t) ? NaN : Math.max(0, Math.floor((ahora - t) / 1000));
}

/** «actualizado hace dos minutos» en texto: «hace 2 minutos». */
export function haceCuanto(iso, ahora = Date.now()) {
    const s = segundosDesde(iso, ahora);
    if (Number.isNaN(s)) return "sin sincronizar";
    if (s < 60) return "hace un momento";
    if (s < 3600) return `hace ${plural(Math.floor(s / 60), "minuto", "minutos")}`;
    if (s < 86400) return `hace ${plural(Math.floor(s / 3600), "hora", "horas")}`;
    return `hace ${plural(Math.floor(s / 86400), "día", "días")}`;
}

export function fechaCorta(iso) {
    const t = iso ? new Date(iso) : null;
    if (!t || Number.isNaN(t.getTime())) return "—";
    return t.toLocaleString("es-MX", { dateStyle: "short", timeStyle: "short" });
}

/** Más de 24 h sin sincronizar: la pantalla avisa que lo que muestra es viejo. */
export const HORAS_DATOS_VIEJOS = 24;

export function avisoDatosViejos(iso, origen, ahora = Date.now()) {
    const s = segundosDesde(iso, ahora);
    if (!(s > HORAS_DATOS_VIEJOS * 3600)) return null;
    const dias = Math.floor(s / 86400);
    return `Datos de hace ${plural(dias, "día", "días")}: la copia local no se sincroniza con ${origen || "el origen"} desde ${fechaCorta(iso)}`;
}

/** Color de la temperatura de una OLT: hasta 40 °C normal, hasta 65 °C advertencia, más es alta. */
export function tonoTemperatura(grados) {
    if (!Number.isFinite(grados)) return "gris";
    if (grados <= 40) return "verde";
    return grados <= 65 ? "ambar" : "rojo";
}
