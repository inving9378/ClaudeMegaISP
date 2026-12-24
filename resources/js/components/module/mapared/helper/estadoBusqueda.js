// #3210 — reglas de «buscar y limpiar» del Mapa de red (sin Vue ni Leaflet, para probarlas en Node).

export const ESPERA_MAXIMA_BUSQUEDA_MS = 20000;
/** El geocodificador de direcciones es externo y, si falla, puede no contestar nunca. */
export const ESPERA_MAXIMA_DIRECCION_MS = 8000;
export const TARDO_DEMASIADO = "La búsqueda tardó demasiado.";

/** Resuelve siempre: con lo que dé la promesa o, pasado el tope (o si falla), con `porDefecto`. */
export const conTope = (promesa, ms, porDefecto = null) =>
    new Promise((resolve) => {
        const reloj = setTimeout(() => resolve(porDefecto), ms);
        const listo = (v) => {
            clearTimeout(reloj);
            resolve(v);
        };
        Promise.resolve(promesa).then(listo, () => listo(porDefecto));
    });

/**
 * Lo que la búsqueda dejó puesto en el mapa, para poder quitarlo. `turno()` se toma al elegir; si se limpió
 * mientras el mapa todavía cargaba, `anotar` devuelve false y quien llamó deshace lo que acaba de poner.
 */
export const crearMarcaBusqueda = () => {
    let turno = 0;
    const claves = new Set();
    return {
        turno: () => turno,
        anotar(mio, nuevas = []) {
            if (mio !== turno) return false;
            nuevas.forEach((k) => claves.add(k));
            return true;
        },
        vaciar() {
            turno++;
            const salida = [...claves];
            claves.clear();
            return salida;
        },
    };
};

/** Ruta que hay que apagar al limpiar: la que encendió este buscador, salvo que el usuario la tenga fija. */
export const rutaAQuitar = (id, fijas = []) => (id && !fijas.includes(id) ? id : null);
