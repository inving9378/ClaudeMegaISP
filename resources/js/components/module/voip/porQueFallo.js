// Por qué no salió algo, en palabras de quien usa la pantalla. `r` es la respuesta de fetch (null si no hubo)
// y `body` lo que contestó el servidor ({} si no se pudo leer).
export function porQueFallo(r, body = {}) {
    if (!r) return 'No hay conexión con el servidor. Revisa tu internet e intenta de nuevo.';
    if (r.status === 403) return 'No tienes permiso para hacer esto.';
    if (r.status === 419) return 'Tu sesión venció: recarga la página (F5) e intenta de nuevo.';
    return body?.error || `El servidor falló (código ${r.status}). Intenta de nuevo.`;
}
