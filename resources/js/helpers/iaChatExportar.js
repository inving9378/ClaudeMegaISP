// Lógica pura del chat de JARVIS: texto de una respuesta y conversación completa en texto plano.
// Sin adjuntos: solo se nombran los archivos que viajaron con cada mensaje.

const hora = (d) => {
    if (!d) return '';
    const f = new Date(d);
    if (isNaN(f.getTime())) return '';
    const p = (n) => String(n).padStart(2, '0');
    return `${f.getFullYear()}-${p(f.getMonth() + 1)}-${p(f.getDate())} ${p(f.getHours())}:${p(f.getMinutes())}`;
};

export function textoMensaje(msg) {
    return String((msg && msg.content) || '').trim();
}

export function conversacionATexto(messages, ahora = new Date()) {
    const lista = (messages || []).filter((m) => textoMensaje(m) || (m.adjuntos && m.adjuntos.length));
    const partes = [`Conversación con JARVIS — ${hora(ahora)}`, ''];
    for (const m of lista) {
        const quien = m.role === 'user' ? 'Tú' : 'JARVIS';
        const h = hora(m.timestamp);
        partes.push(`${quien}${h ? ' (' + h + ')' : ''}:`);
        if (m.adjuntos && m.adjuntos.length) {
            partes.push('[Archivos: ' + m.adjuntos.map((a) => a.nombre || a.name || 'archivo').join(', ') + ']');
        }
        const t = textoMensaje(m);
        if (t) partes.push(t);
        partes.push('');
    }
    return partes.join('\n');
}

export function nombreArchivoConversacion(ahora = new Date()) {
    return `conversacion-jarvis-${hora(ahora).replace(' ', '_').replace(':', '')}.txt`;
}
