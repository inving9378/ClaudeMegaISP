// Una sola pestaña tiene el teléfono web (18-dic, decisión del usuario).
//
// Cada extensión acepta un solo registro en Asterisk (max_contacts=1, remove_existing=yes): con dos pestañas
// abiertas, cada una le quitaba el registro a la otra, y al cerrar la que quedó registrada la extensión se
// quedaba sin teléfono hasta que la otra renovara (hasta unos 10 min), sin que le entraran llamadas.
//
// Ahora las pestañas se turnan el teléfono con un candado del navegador (Web Locks), uno por extensión:
//   · solo la que lo tiene se registra; las demás esperan en fila;
//   · si se cierra o recarga, el navegador suelta el candado y la siguiente lo toma sola en un momento;
//   · no se mueve solo (decisión del usuario, 18-dic): «Usar el teléfono aquí» se lo quita a la que lo tiene
//     (no mientras tenga una llamada). Moverlo solo al abrir una pestaña lo mandaba a una pestaña olvidada al
//     cerrarla, y si la otra tardaba en contestar podía cortarle una llamada;
//   · la que lo tiene avisa a las demás (BroadcastChannel) si está conectada y si tiene una llamada;
//   · una pestaña que el navegador congela (ahorro de energía) sale de la fila y vuelve al despertar.
// Sin Web Locks (navegador viejo) se comporta como antes: cada pestaña se registra.

export function nombreCandado(numero) {
    return `megavoz-telefono-${numero}`;
}

/**
 * @param {object} o
 * @param {string} o.numero         extensión del teléfono web
 * @param {Function} o.alTomar      esta pestaña tiene el teléfono: registrarlo
 * @param {Function} o.alPerder     ya no lo tiene: soltarlo (ua.stop)
 * @param {Function} [o.alCambiarOtra]  ({registro, fase, remoto}) lo que avisa la pestaña que lo tiene
 */
export function turnoTelefono({ numero, alTomar, alPerder, alCambiarOtra = () => {},
    locks = globalThis.navigator?.locks, Canal = globalThis.BroadcastChannel, documento = globalThis.document,
    reintentoMs = 30000 }) {
    if (! locks) {
        alTomar();
        return { conCandado: false, tiene: () => true, pasarAqui() {}, avisarLlamada() {}, avisarConexion() {}, soltar() { alPerder(); } };
    }

    const nombre = nombreCandado(numero);
    const canal = Canal ? new Canal(nombre) : null;
    let tengo = false;
    let cerrado = false;
    let pidiendo = false;       // «Usar aquí» en camino: no se pide dos veces
    let soltarActual = null;
    let espera = null;          // AbortController de la petición en fila
    let propio = { registro: null, fase: null, remoto: '' };   // lo de esta pestaña mientras lo tiene

    const avisar = (mensaje) => { try { canal?.postMessage(mensaje); } catch (e) { /* canal cerrado */ } };
    const avisarEstado = () => avisar({ tipo: 'estado', ...propio });

    const perder = () => {
        if (! tengo) return;
        tengo = false;
        soltarActual = null;
        propio = { registro: null, fase: null, remoto: '' };
        alPerder();
    };

    const pedir = (opciones, control) => {
        let mia = false;     // esta petición es la que tiene el teléfono
        let robada = false;  // se la quitaron antes de que le llegara el turno
        const usar = () => new Promise((soltar, fallar) => {
            // En el navegador el turno llega un momento después de pedirlo: si en ese rato se lo quitaron, o
            // ya lo tiene por otra petición de esta misma pestaña, no se arranca un segundo teléfono.
            if (robada) { soltar(); return; }
            if (cerrado || tengo) { pidiendo = false; soltar(); return; }
            mia = true;
            tengo = true;
            pidiendo = false;
            espera = null;    // ya no espera en la fila
            soltarActual = soltar;
            propio = { registro: null, fase: null, remoto: '' };
            avisarEstado();   // quien lo tenía ya no tiene llamada (aunque se haya cerrado de golpe sin avisar)
            try {
                alTomar();
            } catch (e) {
                fallar(e);
            }
        });

        locks.request(nombre, opciones, usar)
            .then(() => { if (mia) perder(); })        // lo soltamos nosotros (al salir)
            .catch((e) => {
                if (! mia) robada = true;
                if (control && espera === control) espera = null;   // ya no espera en la fila: que pueda volver
                // Cancelamos nuestra espera (para pedirlo con «Usar aquí», al congelarse o al salir): nada que hacer.
                if (! mia && control?.pasando) return;
                pidiendo = false;
                if (mia) perder();
                if (e?.name === 'AbortError') {
                    esperarTurno();      // otra pestaña se lo quitó (o le ganó el «Usar aquí»): de vuelta a la fila
                } else {
                    setTimeout(esperarTurno, reintentoMs);   // el teléfono no pudo arrancar: en un rato, sin bucle
                }
            });
    };

    const esperarTurno = () => {
        if (cerrado || tengo || espera) return;
        const control = new AbortController();
        espera = control;
        pedir({ signal: control.signal }, control);
        control.signal.addEventListener('abort', () => { if (espera === control) espera = null; });
    };

    const salirDeLaFila = () => {
        if (! espera) return;
        espera.pasando = true;
        espera.abort();
        espera = null;
    };

    const pasarAqui = () => {
        if (tengo || cerrado || pidiendo) return;
        pidiendo = true;
        salirDeLaFila();
        pedir({ steal: true }, null);
    };

    if (canal) {
        canal.onmessage = ({ data }) => {
            if (! data || cerrado) return;
            if (data.tipo === 'hola' && tengo) avisarEstado();
            if (data.tipo === 'estado' && ! tengo) {
                alCambiarOtra({ registro: data.registro ?? null, fase: data.fase ?? null, remoto: data.remoto || '' });
            }
        };
    }

    // Congelada por el navegador no puede registrarse: que no detenga la fila.
    const alCongelar = () => { if (! tengo) salirDeLaFila(); };
    const alDespertar = () => esperarTurno();
    documento?.addEventListener?.('freeze', alCongelar);
    documento?.addEventListener?.('resume', alDespertar);

    esperarTurno();
    avisar({ tipo: 'hola' });

    return {
        conCandado: true,
        tiene: () => tengo,
        /** Quitarle el teléfono a la pestaña que lo tiene (la pantalla no lo ofrece si esa tiene una llamada). */
        pasarAqui,
        /** La pestaña que tiene el teléfono avisa a las demás cómo va su llamada (fase null = sin llamada). */
        avisarLlamada(fase, remoto = '') {
            if (! tengo) return;
            propio = { ...propio, fase: fase || null, remoto: fase ? remoto : '' };
            avisarEstado();
        },
        /** …y si está conectada (inactivo | registrando | registrado | error). */
        avisarConexion(registro) {
            if (! tengo) return;
            propio = { ...propio, registro };
            avisarEstado();
        },
        /** Al salir: suelta el teléfono para que lo tome otra pestaña. */
        soltar() {
            if (cerrado) return;
            cerrado = true;
            salirDeLaFila();
            documento?.removeEventListener?.('freeze', alCongelar);
            documento?.removeEventListener?.('resume', alDespertar);
            if (tengo) avisar({ tipo: 'estado', registro: null, fase: null, remoto: '' });
            const s = soltarActual;
            perder();
            s?.();
            try { canal?.close(); } catch (e) { /* ya cerrado */ }
        },
    };
}
