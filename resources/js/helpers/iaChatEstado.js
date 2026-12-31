// Lógica pura del widget JARVIS (IaChatFloat.vue): sin Vue, sin DOM, para poder probarla con node --test.

export const TIPOS = {
    imagen: ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'heic', 'heif'],
    pdf: ['pdf'],
    hoja: ['xlsx', 'xlsm', 'xls', 'ods', 'csv', 'tsv'],
    documento: ['docx', 'odt', 'rtf', 'txt', 'md', 'json', 'xml', 'html', 'htm', 'log', 'sql', 'yaml', 'yml', 'ini', 'vcf', 'eml'],
    video: ['mp4', 'mov', 'm4v', 'webm', 'mkv', 'avi', '3gp', 'mpeg', 'mpg', 'wmv'],
    audio: ['mp3', 'wav', 'ogg', 'oga', 'opus', 'm4a', 'aac', 'flac', 'amr', 'weba'],
};
export const extension = (nombre) => (String(nombre).split('.').pop() || '').toLowerCase();
export const tipoDe = (nombre) => Object.keys(TIPOS).find((t) => TIPOS[t].includes(extension(nombre))) || null;

export const escapeHtml = (t) => String(t)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');

/** Enlaces internos [texto](/ruta). Los archivos del chat abren en otra pestaña y la navegación SPA no los toma. */
export const enlace = (texto, ruta) => {
    if (/^\/ia\/asistente\/adjuntos\/\d+\/descargar/.test(ruta)) {
        return `<a class="ia-download" href="${ruta}" download data-spa-skip><i class="fas fa-download"></i> ${texto}</a>`;
    }
    if (/^\/ia\/asistente\/adjuntos\//.test(ruta)) {
        return `<a class="ia-link" href="${ruta}" target="_blank" rel="noopener" data-spa-skip>${texto}</a>`;
    }
    return `<a class="ia-link" href="${ruta}">${texto}</a>`;
};

const inline = (t) => t
    .replace(/\[([^\]]+)\]\((\/[^)\s]*)\)/g, (m, texto, ruta) => enlace(texto, ruta))
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    .replace(/`([^`]+)`/g, '<code>$1</code>')
    .replace(/(^|[\s(])_([^_\n]+?)_(?=$|[\s).,;:])/g, '$1<em>$2</em>');

const ES_TABLA = /^\s*\|.*\|\s*$/;
const SEPARADOR = /^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/;
const VINETA = /^\s*[-*•]\s+/;
const NUMERADA = /^\s*\d+[.)]\s+/;
const TITULO = /^\s*#{1,4}\s+/;
const celdas = (l) => l.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map((c) => c.trim());
const esNumero = (c) => /^[-+]?\$?\s?[\d,]+(\.\d+)?\s?%?$/.test(c.replace(/<[^>]+>/g, ''));

/**
 * Texto de JARVIS → HTML seguro: primero se escapa TODO (ningún HTML de la IA o del usuario se
 * ejecuta) y luego se arman párrafos, listas, tablas, negritas, `código` y enlaces internos.
 * Un enlace que no empiece con "/" se queda como texto.
 */
export const fmt = (t) => {
    if (!t) return '';
    const lineas = escapeHtml(t).split('\n');
    const n = lineas.length;
    const bloque = (i) => ES_TABLA.test(lineas[i]) || VINETA.test(lineas[i]) || NUMERADA.test(lineas[i]) || TITULO.test(lineas[i]);
    const out = [];
    let i = 0;
    while (i < n) {
        const l = lineas[i];
        if (ES_TABLA.test(l) && i + 1 < n && SEPARADOR.test(lineas[i + 1])) {
            const cab = celdas(l);
            const filas = [];
            i += 2;
            while (i < n && ES_TABLA.test(lineas[i])) filas.push(celdas(lineas[i++]));
            // Una columna es numérica si todas sus celdas con dato lo son: título y celdas a la derecha.
            const numerica = cab.map((_, k) => {
                const llenas = filas.map((f) => (f[k] || '').trim()).filter((c) => c !== '' && !/^[—–-]$/.test(c));
                return llenas.length > 0 && llenas.every(esNumero);
            });
            const cls = (k) => (numerica[k] ? ' class="is-num"' : '');
            const th = cab.map((c, k) => `<th${cls(k)}>${inline(c)}</th>`).join('');
            const tb = filas.map((f) => '<tr>' + f.map((c, k) => `<td${cls(k)}>${inline(c)}</td>`).join('') + '</tr>').join('');
            out.push(`<div class="ia-table-wrap"><table class="ia-table"><thead><tr>${th}</tr></thead><tbody>${tb}</tbody></table></div>`);
            continue;
        }
        if (VINETA.test(l) || NUMERADA.test(l)) {
            const re = VINETA.test(l) ? VINETA : NUMERADA;
            const tag = re === VINETA ? 'ul' : 'ol';
            const items = [];
            while (i < n && re.test(lineas[i])) items.push(`<li>${inline(lineas[i++].replace(re, ''))}</li>`);
            out.push(`<${tag}>${items.join('')}</${tag}>`);
            continue;
        }
        if (TITULO.test(l)) {
            out.push(`<p class="ia-h">${inline(l.replace(TITULO, ''))}</p>`);
            i++;
            continue;
        }
        if (l.trim() === '') {
            i++;
            continue;
        }
        const parrafo = [];
        while (i < n && lineas[i].trim() !== '' && !bloque(i)) parrafo.push(inline(lineas[i++]));
        out.push(`<p>${parrafo.join('<br>')}</p>`);
    }
    return out.join('');
};

export const peso = (b) => {
    if (!b && b !== 0) return '';
    if (b < 1024) return `${b} B`;
    if (b < 1048576) return `${Math.round(b / 1024)} KB`;
    return `${(b / 1048576).toFixed(b < 10485760 ? 1 : 0)} MB`;
};

export const icono = (tipo, nombre) => {
    if (tipo === 'hoja') return extension(nombre) === 'csv' ? 'fa-file-csv' : 'fa-file-excel';
    if (tipo === 'documento') return ['docx', 'odt', 'rtf'].includes(extension(nombre)) ? 'fa-file-word' : 'fa-file-alt';
    return { imagen: 'fa-file-image', pdf: 'fa-file-pdf', video: 'fa-file-video', audio: 'fa-file-audio' }[tipo] || 'fa-file-alt';
};

/** Revisa un archivo antes de subirlo; devuelve el mensaje de error o null si se puede subir. */
export const errorDeArchivo = (f, limites) => {
    const tipo = tipoDe(f.name);
    const maximo = (tipo === 'hoja' ? limites.max_mb_hoja : limites.max_mb) * 1048576;
    if (!tipo) return 'Este tipo de archivo no lo puedo leer';
    if (f.size === 0) return 'El archivo está vacío';
    if (f.size > maximo) return `Pesa más de ${maximo / 1048576} MB`;
    return null;
};

/** Recorta la lista al tope por mensaje: `aceptados` entran, `sobran` se quedan fuera. */
export const recortarAdjuntos = (lista, yaPendientes, maximo) => {
    const lugar = Math.max(0, maximo - yaPendientes);
    return { aceptados: lista.slice(0, lugar), sobran: lista.length > lugar ? lista.length - lugar : 0 };
};

/** Ruta que se manda como contexto: la búsqueda de un listado no se comparte (#9990815). */
export const contextoDe = (pathname, search) => {
    const query = new URLSearchParams(search || '');
    query.delete('search');
    return pathname + (query.toString() ? `?${query}` : '');
};

/** Mensaje del usuario con sus adjuntos ya listos. */
export const armarMensajeUsuario = (texto, adjuntos, ahora = new Date()) => ({ role: 'user', content: texto, adjuntos, timestamp: ahora });

/** Mensaje que deja en la plática el botón de la tarjeta «esperando confirmación». */
export const mensajeDeAccion = (que, ahora = new Date()) => ({ role: 'user', content: que === 'confirmar' ? 'Sí, hazlo' : 'Cancelar', timestamp: ahora });

/** Estado «esperando confirmación»: la acción pendiente que manda el servidor, o null. */
export const accionPendiente = (data) => (data && data.accion_pendiente) || null;

export const ESTADOS_SUBIENDO = ['en_cola', 'subiendo', 'leyendo'];
export const estaSubiendo = (pendientes) => pendientes.some((p) => ESTADOS_SUBIENDO.includes(p.estado));

export const textoCabecera = (escribiendo, subiendo) => (escribiendo ? 'Pensando…' : subiendo ? 'Recibiendo archivos…' : 'En línea');

/**
 * Decisión de tecla del panel de JARVIS (solo dentro del panel, sin atajos globales).
 * Esc cierra; Enter solo envía; Shift+Enter (o Ctrl/Alt/Meta+Enter) deja el salto de línea;
 * durante una composición (IME) Enter no envía.
 */
export const decidirTecla = (e) => {
    if (!e) return 'nada';
    if (e.key === 'Escape') return 'cerrar';
    if (e.key === 'Enter') {
        if (e.isComposing || e.keyCode === 229) return 'nada';
        if (e.shiftKey || e.ctrlKey || e.altKey || e.metaKey) return 'salto';
        return 'enviar';
    }
    return 'nada';
};
