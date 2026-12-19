// Quién tiene teléfono conectado, al día, en Extensiones y Grupos de timbrado (18-dic).
//
// Antes cada pantalla consultaba cada 30 s, y al cargar la página la primera consulta salía antes de que el
// teléfono web de esa misma pestaña terminara de registrarse: la extensión se veía sin teléfono un buen rato
// aunque estuviera conectada. Ahora:
//   · consulta cada 10 s (y no gasta mientras la pestaña está oculta);
//   · vuelve a consultar en cuanto el teléfono web de esta pestaña se registra o se cae (avisarRegistro);
//   · y al volver a la pestaña.
// Una sola consulta a la vez (revisión): si llega un aviso con otra en vuelo, se repite al terminar. Así la
// respuesta de antes del registro no pisa a la de después, y con la central lenta no se apilan.

export const CADA_MS = 10000;
export const EVENTO_REGISTRO = 'megavoz:registro';

/** Empieza a consultar con cargar(); devuelve la función que lo detiene (para beforeUnmount). */
export function vigilarEstados(cargar, { ventana = globalThis.window, documento = globalThis.document, cadaMs = CADA_MS } = {}) {
    const visible = () => documento.visibilityState !== 'hidden';
    let enVuelo = false;
    let otraVez = false;
    let parada = false;
    const consultar = async () => {
        if (parada) return;
        if (enVuelo) { otraVez = true; return; }
        enVuelo = true;
        try {
            await cargar();
        } catch (e) {
            // cargar() avisa en su pantalla; aquí solo se sigue.
        } finally {
            enVuelo = false;
            if (otraVez) { otraVez = false; consultar(); }
        }
    };
    const alRegistro = () => consultar();
    const alVolver = () => { if (visible()) consultar(); };
    const intervalo = setInterval(() => { if (visible()) consultar(); }, cadaMs);

    ventana.addEventListener(EVENTO_REGISTRO, alRegistro);
    documento.addEventListener('visibilitychange', alVolver);
    consultar();

    return () => {
        parada = true;
        clearInterval(intervalo);
        ventana.removeEventListener(EVENTO_REGISTRO, alRegistro);
        documento.removeEventListener('visibilitychange', alVolver);
    };
}

/** Lo llama el teléfono web cuando su registro cambia, para que las pantallas abiertas lo vean ya. */
export function avisarRegistro(numero, registrado, ventana = globalThis.window) {
    ventana.dispatchEvent(new CustomEvent(EVENTO_REGISTRO, { detail: { numero: String(numero), registrado: !! registrado } }));
}
