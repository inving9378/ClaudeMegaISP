// Funciones puras del Dashboard de llamadas y de KPIs de VoIP (#4188, punto 2 de #3945).
// Salieron tal cual de VoipDashboard.vue y VoipKpis.vue para poder probarlas; el comportamiento no cambia.
// Prueba: node --test tests/js/formatoLlamadas.test.mjs

export function isoLocal(fecha) {
    const d = new Date(fecha.getTime() - fecha.getTimezoneOffset() * 60000);
    return d.toISOString().slice(0, 10);
}

/** Segundos → m:ss, o h:mm:ss desde una hora; «—» si no hay dato. */
export function duracion(seg) {
    if (seg === null || seg === undefined) return '—';
    const s = Math.round(seg);
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const ss = String(s % 60).padStart(2, '0');
    return h ? `${h}:${String(m).padStart(2, '0')}:${ss}` : `${m}:${ss}`;
}

/** Segundos → m:ss (los KPIs no pasan a horas); «—» si no hay dato. */
export function duracionMinutos(segundos) {
    if (segundos === null || segundos === undefined) return '—';
    const s = Math.round(segundos);
    const mm = Math.floor(s / 60);
    const ss = String(s % 60).padStart(2, '0');
    return `${mm}:${ss}`;
}

export function fechaCorta(iso) {
    if (! iso) return '';
    const [, m, d] = iso.slice(0, 10).split('-');
    return `${d}/${m}`;
}

export function fechaHora(iso) {
    if (! iso) return '';
    const [f, h] = iso.split(' ');
    const [a, m, d] = f.split('-');
    return `${d}/${m}/${a} ${(h || '').slice(0, 5)}`;
}

export function soloFecha(iso) {
    if (! iso) return '';
    const [a, m, d] = iso.slice(0, 10).split('-');
    return `${d}/${m}/${a}`;
}

export function soloHora(iso) {
    return iso ? iso.slice(11, 16) : '';
}

export function formatoNumero(n) {
    const d = String(n || '').replace(/\D/g, '');
    if (d.length === 10) return `${d.slice(0, 2)} ${d.slice(2, 6)} ${d.slice(6)}`;
    return n || '—';
}

export function iconoDireccion(d) {
    return { entrante: 'fa-arrow-down', saliente: 'fa-arrow-up', interna: 'fa-exchange-alt', campana: 'fa-bullhorn' }[d] || 'fa-phone';
}

export function nombreDireccion(d) {
    return { entrante: 'Entrante', saliente: 'Saliente', interna: 'Interna', campana: 'Campaña' }[d] || d;
}

export function iconoEstado(e) {
    return { contestada: 'fa-check', asistente: 'fa-robot', no_atendida: 'fa-phone-slash', sin_respuesta: 'fa-minus' }[e] || 'fa-minus';
}

export function nombreEstado(e) {
    return {
        contestada: 'Contestada', asistente: 'Asistente', no_atendida: 'No atendida', sin_respuesta: 'Sin respuesta',
    }[e] || e;
}

/** El backend manda «Nombre Apellido (1001)»: el nombre sin la extensión. */
export function nombreTrabajador(l) {
    return String(l.trabajador || '').replace(/\s*\([^)]*\)\s*$/, '');
}

export function iniciales(nombre) {
    const partes = String(nombre || '').trim().split(/\s+/).filter(Boolean);
    return ((partes[0]?.[0] || '') + (partes[1]?.[0] || '')).toUpperCase() || '?';
}
