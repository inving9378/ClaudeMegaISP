// #1692 — «Reconfigurar disposición»: traduce los cambios que propone el servidor (claves técnicas de
// mapared_devices.data) a frases de usuario. Helper puro, sin imports: se prueba tal cual con Node
// (tests/Unit/MapaRedReconfigurarTextoJsTest.php). Cada frase dice cómo QUEDARÍA el equipo, no la clave.

const ORDEN = { impares_arriba: "impares arriba", pares_arriba: "pares arriba", por_filas: "por filas" };

const num = (v) => (Number.isFinite(Number(v)) && Number(v) > 0 ? Number(v) : null);

/** Texto de una disposición de puertos de router/switch: «Puertos en 2 filas · impares arriba», «Puerto 1 a la derecha». */
export const textoDisposicion = (d) => {
    if (!d || typeof d !== "object") return "Disposición de puertos estándar";
    const lado = d.origen === "der" ? "Puerto 1 a la derecha" : "Puerto 1 a la izquierda";
    if (Number(d.filas) === 2) return `Puertos en 2 filas · ${ORDEN[d.orden] || "impares arriba"} · ${lado}`;
    return `Puertos en 1 fila · ${lado}`;
};

/**
 * @param {Object} cambios  {clave: {antes, despues}} tal cual lo manda el servidor
 * @returns {string[]} frases en el orden de lectura; las claves que no conoce se ignoran (no se muestran nombres técnicos)
 */
export const frasesDeCambios = (cambios) => {
    const c = cambios || {};
    const nuevo = (k) => c[k]?.despues;
    const frases = [];

    if ("cuadricula" in c || "columns" in c || "rows" in c) {
        const cols = num(nuevo("columns")), filas = num(nuevo("rows"));
        if (nuevo("cuadricula") === false) frases.push("Dibujar con la distribución automática");
        else if (cols && filas) frases.push(`Dibujar con la cuadrícula ${cols} × ${filas}`);
        else if ("cuadricula" in c) frases.push("Dibujar con la cuadrícula pedida");
        else if (cols) frases.push(`Usar ${cols} columnas`);
        else if (filas) frases.push(`Usar ${filas} filas`);
    }
    if ("buffer12" in c) frases.push(nuevo("buffer12") ? "Un buffer por fila (12 fibras)" : "Sin agrupar las fibras en buffers de 12");
    if ("colores_hilo" in c) {
        const v = nuevo("colores_hilo");
        frases.push(v === "tia598_12" ? "Colores de hilo TIA-598" : v === "ninguno" || !v ? "Sin colores de hilo" : "Colores de hilo cambiados");
    }
    if ("fibras_abajo" in c) frases.push(nuevo("fibras_abajo") ? "Repetir los colores de fibra abajo" : "Colores de fibra solo arriba");
    if ("disposicion" in c) frases.push(textoDisposicion(nuevo("disposicion")));
    if ("disposicion_supuesta" in c && nuevo("disposicion_supuesta")) frases.push("Disposición marcada como supuesta (falta confirmarla en sitio)");
    // La primera tarjeta puede ser la 0, así que aquí no sirve num() (descarta el 0).
    if ([0, 1].includes(nuevo("primera_tarjeta"))) frases.push(`La primera tarjeta de la OLT será la ${nuevo("primera_tarjeta")}`);
    if ("primera_tarjeta_supuesta" in c && nuevo("primera_tarjeta_supuesta")) frases.push("Primera tarjeta marcada como supuesta (falta confirmarla en sitio)");
    return frases;
};
