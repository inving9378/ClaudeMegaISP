/**
 * Marketing IA — lógica pura de insignias y línea de actividad (sin Vue, probable con node).
 */

/** Puntuación del lead (0–100) → número válido; no numérico → 0. */
export function valorScore(score) {
    return Number.isFinite(Number(score)) ? Number(score) : 0;
}

/** ≥61 alto, 31–60 medio, ≤30 bajo. */
export function nivelScore(score) {
    const v = valorScore(score);
    if (v >= 61) return "alto";
    if (v >= 31) return "medio";
    return "bajo";
}

/** Nivel → tono del chip de estado del sistema. */
export function tonoScore(score) {
    return { alto: "activo", medio: "inactivo", bajo: "bloqueado" }[nivelScore(score)];
}

export const ICONOS_ACTIVIDAD = Object.freeze({
    created: "person_add",
    message_sent: "send",
    message_received: "inbox",
    score_updated: "auto_awesome",
    stage_changed: "swap_horiz",
    assigned: "assignment_ind",
    note: "sticky_note_2",
    call: "call",
    meeting: "event",
    conversion: "check_circle",
    lost: "cancel",
    custom: "label",
});

export const TONOS_ACTIVIDAD = Object.freeze({
    created: "exito", conversion: "exito", assigned: "info", score_updated: "primario", stage_changed: "info", lost: "peligro",
});

export const iconoActividad = (t) => ICONOS_ACTIVIDAD[t] || "circle";
export const tonoActividad = (t) => TONOS_ACTIVIDAD[t] || "neutro";
