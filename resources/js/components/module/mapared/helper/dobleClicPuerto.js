// #3042 — doble clic en cualquier parte del puerto enciende/apaga su ruta (ya no hay botoncito en la orilla).
// Intervalo que separa «doble clic» de «dos clics con pausa»: DOBLE_CLIC_MS entre un clic y el siguiente, con el
// puntero a no más de DOBLE_CLIC_PX del primero. Con más pausa o más movimiento es otro clic normal
// (selecciona el puerto / arma el latiguillo, como antes). Se mide aquí y no con el `dblclick` nativo, que
// depende del ajuste de cada sistema (0.5 s en Windows, distinto en táctil).
export const DOBLE_CLIC_MS = 350;
export const DOBLE_CLIC_PX = 6;

/** Detector por contenedor. `alClic(ev)` devuelve true si ese clic completa un doble clic. */
export const crearDetectorDobleClic = (ahora = () => Date.now()) => {
    let ultimo = null;
    return (ev, clave) => {
        const t = ahora();
        const x = ev.clientX ?? 0;
        const y = ev.clientY ?? 0;
        const doble = !!ultimo && ultimo.clave === clave && t - ultimo.t <= DOBLE_CLIC_MS && Math.hypot(x - ultimo.x, y - ultimo.y) <= DOBLE_CLIC_PX;
        ultimo = doble ? null : { clave, t, x, y };
        return doble;
    };
};

export const AVISO_DOBLE_CLIC = "Doble clic para encender o apagar el puerto";
const LLAVE_AVISO = "mapared:aviso-doble-clic";
/** Letrero de la primera vez: true una sola vez por navegador. */
export const tocaAvisar = (almacen) => {
    try {
        if (almacen?.getItem(LLAVE_AVISO)) return false;
        almacen?.setItem(LLAVE_AVISO, "1");
        return true;
    } catch (e) {
        return false;
    }
};
