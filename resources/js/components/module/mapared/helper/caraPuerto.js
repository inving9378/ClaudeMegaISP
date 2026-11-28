// #2067 — gemelo JS de app/Modules/Addons/MapaRed/Support/CaraPuerto.php (regla única de la cara de un puerto).
// Sin imports ni DOM: se prueba con Node (tests/Unit/js/lineasDucto.harness.mjs).

export const ORGANIZADORES = ["odf", "organizer"];
/** Lado trasero de un organizador cuyos puertos no tienen `vista`: donde el mapa viejo conecta los cables. */
export const LADO_TRASERO = "out";

export const esOrganizador = (tipo) => ORGANIZADORES.includes(tipo);

export const esTrasero = (tipoEquipo, puerto) =>
    esOrganizador(tipoEquipo) && (puerto?.vista === "atras" || (!puerto?.vista && puerto?.type === LADO_TRASERO));

/**
 * Puertos que se dibujan en la cara elegida. En un organizador sin `vista`, `lado` (in/out) es el que se ve de
 * frente y la vista trasera muestra el otro.
 */
export const puertosDeCara = (device, cara) => {
    const atras = cara === "atras";
    const vista = atras ? "atras" : "frente";
    return (device?.ports ?? []).filter((p) => {
        if (p.vista && p.vista !== vista) return false;
        if (device.type !== "organizer") return true;
        const lado = device.active ?? "in";
        if (!atras || p.vista) return p.type === lado;
        return p.type === (lado === "in" ? "out" : "in");
    });
};

/**
 * #2161: ¿la línea de una conexión se dibuja en esta vista? Atrás solo muestra conexiones traseras (un extremo en un
 * organizador, que atrás solo pinta su lado trasero, o en un puerto con vista «atras»): un latiguillo entre equipos sin
 * lado se ve en las dos caras, pero es de Frente. De Frente, nunca un puerto declarado «atras». Sin vista (otras
 * pantallas) no se filtra. `extremos`: [{ tipo: tipo del equipo, puerto }].
 */
export const conexionEnCara = (cara, extremos) => {
    if (cara === "atras") return extremos.some((e) => esOrganizador(e.tipo) || e.puerto?.vista === "atras");
    if (cara === "frente") return !extremos.some((e) => e.puerto?.vista === "atras");
    return true;
};

/** #2161: regla de campo — un cable de entrada se conecta a un organizador solo por la vista trasera. */
export const AVISO_SOLO_ATRAS = "Los cables de entrada se conectan por Atrás";
export const entradaBloqueada = (cara, tipoEquipo) => cara !== "atras" && esOrganizador(tipoEquipo);

