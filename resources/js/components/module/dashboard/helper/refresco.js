// Refresco periódico del bloque «servidor» del Dashboard (#3674).
// Antes, una respuesta 500 cortaba el refresco para siempre y a las 500 vueltas se recargaba toda la página.
// Ahora: si falla se reintenta tras 3 s y 10 s; si siguen fallando se conserva el último dato y el ciclo sigue;
// al llegar a las 500 vueltas solo se reinicia el contador.
export const VUELTAS_MAX = 500;
export const ESPERAS_REINTENTO = [3000, 10000];

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * @param {object} o
 * @param {() => Promise<any>} o.pedir        pide los datos al servidor
 * @param {(datos:any) => void} o.aplicar     guarda los datos recibidos
 * @param {() => number} o.leerContador
 * @param {(n:number) => void} o.fijarContador
 * @param {(ms:number) => Promise<void>} [o.esperar]
 */
export function crearRefrescoServidor({ pedir, aplicar, leerContador, fijarContador, esperar = dormir }) {
    return async function refrescar() {
        let ok = false;
        for (let i = 0; i <= ESPERAS_REINTENTO.length && !ok; i++) {
            try {
                aplicar(await pedir());
                ok = true;
            } catch (e) {
                if (i < ESPERAS_REINTENTO.length) await esperar(ESPERAS_REINTENTO[i]);
            }
        }
        // El contador dispara la siguiente vuelta (watch del componente), haya salido bien o no.
        const siguiente = leerContador() + 1;
        fijarContador(siguiente >= VUELTAS_MAX ? 0 : siguiente);
        return ok;
    };
}
