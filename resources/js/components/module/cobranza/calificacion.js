// Campaña «Calificación de atención» (25-dic, pedido de Romelio): lo mismo que CalificacionAtencion.php, para el
// formulario y la lista. Puras: probadas en tests/js/calificacionCampanas.test.mjs.

export const TIPO = 'calificacion';

/** Lo que se propone al crear una. */
export const CALIFICACION = { horas: 2, dias_sin_repetir: 7, segundos_minimos: 10 };

export const esCalificacion = c => !!c && c.tipo === TIPO;

/** Lo guardado (o lo del formulario) completo: lo que falta o se dejó vacío toma lo de siempre. */
export function copiaCalificacion(c) {
    const r = {};
    for (const [campo, omision] of Object.entries(CALIFICACION)) {
        const v = c ? c[campo] : null;
        r[campo] = v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? omision : Math.round(Number(v));
    }
    return r;
}

/** «2 horas»; corto, «2 h» (la lista de campañas) */
export function horasTexto(c, corto = false) {
    const h = copiaCalificacion(c && c.calificacion).horas;
    if (corto) return `${h} h`;
    return `${h} ${h === 1 ? 'hora' : 'horas'}`;
}

/** «2 horas después de hablar con Mostrador · una vez cada 7 días por cliente» */
export function textoCalificacion(c) {
    const d = copiaCalificacion(c && c.calificacion).dias_sin_repetir;
    const repetir = d > 0 ? `una vez cada ${d === 1 ? 'día' : `${d} días`} por cliente` : 'por cada llamada';
    return `${horasTexto(c)} después de hablar con Mostrador · ${repetir}`;
}

const VARIABLES = ['atendio', 'cuando', 'nombre'];
const plano = t => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

/** Qué le falta o le sobra al mensaje, o '' si está bien. */
export function problemaDelMensaje(texto) {
    const t = String(texto || '');
    if (!t.trim()) return 'Escribe el mensaje: es lo que escucha el cliente antes de calificar.';
    const usadas = [...t.matchAll(/\{\s*([\p{L}_]{2,30})\s*\}/gu)];
    const raras = [...new Set(usadas.filter(m => !VARIABLES.includes(plano(m[1]))).map(m => m[0]))];
    if (raras.length) return `No conozco ${raras.join(', ')}: se leería tal cual. Las que puedes usar aquí son {atendio}, {cuando} y {nombre}.`;
    if (!usadas.some(m => plano(m[1]) === 'atendio')) return 'Falta {atendio}: ahí se dice el nombre y apellido de quien atendió al cliente.';
    return '';
}
