// Llamadas de Base de conocimiento y Chats de las IAs (2026-12-03).
const token = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
const conf = (extra = {}) => ({ ...extra, headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest', ...(extra.headers || {}) } });

export const api = {
    get: (url, params = {}) => window.axios.get(url, conf({ params })).then(r => r.data),
    post: (url, datos = {}, extra = {}) => window.axios.post(url, datos, conf(extra)).then(r => r.data),
    borrar: (url) => window.axios.delete(url, conf()).then(r => r.data),
};

/** El mensaje que el servidor manda para la persona; si no, el de validación; si no, el genérico. */
export const errorDe = (e, porOmision) => {
    const r = e?.response;
    const validacion = r?.data?.errors ? Object.values(r.data.errors)[0]?.[0] : '';
    return r?.data?.error || validacion || (r && r.status < 500 ? r.data?.message : '') || porOmision;
};

export const NIVELES = [
    { clave: 'publico', etiqueta: 'Público', ayuda: 'Lo puede saber cualquiera: planes, cobertura, cómo contratar.' },
    { clave: 'clientes', etiqueta: 'Clientes', ayuda: 'Lo que se le explica a un cliente: pagos, fallas, trámites.' },
    { clave: 'interno', etiqueta: 'Interno', ayuda: 'Cómo trabaja el equipo; no se le dice a un cliente.' },
    { clave: 'confidencial', etiqueta: 'Confidencial', ayuda: 'Información sensible: costos, comisiones, acuerdos.' },
];
export const nivelIndice = (clave) => Math.max(0, NIVELES.findIndex(n => n.clave === clave));
export const nivelEtiqueta = (clave) => NIVELES.find(n => n.clave === clave)?.etiqueta ?? clave;

const fmtFecha = new Intl.DateTimeFormat('es-MX', { day: 'numeric', month: 'short', year: 'numeric' });
const fmtHora = new Intl.DateTimeFormat('es-MX', { hour: 'numeric', minute: '2-digit' });
const fmtDia = new Intl.DateTimeFormat('es-MX', { weekday: 'long', day: 'numeric', month: 'long' });

export const fecha = (iso) => (iso ? fmtFecha.format(new Date(iso)) : '');
export const hora = (iso) => (iso ? fmtHora.format(new Date(iso)) : '');
export const dia = (iso) => (iso ? fmtDia.format(new Date(iso)) : '');

/** «hace 5 min», «ayer 4:10 p. m.», «12 nov 2026». */
export const cuando = (iso) => {
    if (!iso) return '';
    const d = new Date(iso);
    const seg = (Date.now() - d.getTime()) / 1000;
    if (seg < 60) return 'hace un momento';
    if (seg < 3600) return `hace ${Math.floor(seg / 60)} min`;
    const hoy = new Date();
    const ayer = new Date(); ayer.setDate(hoy.getDate() - 1);
    if (d.toDateString() === hoy.toDateString()) return `hoy ${hora(iso)}`;
    if (d.toDateString() === ayer.toDateString()) return `ayer ${hora(iso)}`;
    return fecha(iso);
};

export const plural = (n, uno, varios) => `${Number(n).toLocaleString('es-MX')} ${n === 1 ? uno : varios}`;
