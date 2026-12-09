// #2455 — «Ir al otro extremo»: seguir un cable de caja en caja con UNA sola caja abierta y una ruta para volver.
// Cálculo puro + el estado compartido que crea el mapa (provide «rutaCajas»). Sin DOM: lo prueba tests/js/rutaCajas.test.mjs.
import { reactive } from "vue";

export const SENTIDO = { antes: "hacia atrás", despues: "hacia adelante" };

/** Lo mínimo de una caja para la ruta (sirve el destino del servidor o el nodo del mapa). */
export const cajaDeRuta = (c) => ({
    id: Number(c.id),
    nombre: c.nombre ?? c.name ?? `Caja ${c.id}`,
    tipo: c.tipo ?? c.classification ?? null,
    dialog: c.dialog ?? null,
});

/** Agrega la caja al final; si ya estaba en la ruta, la ruta se corta ahí (volver no duplica). */
export const agregarCaja = (ruta, caja) => {
    const i = ruta.findIndex((c) => c.id === caja.id);
    return i >= 0 ? ruta.slice(0, i + 1) : [...ruta, caja];
};

/** «Caja 3 ‹ Caja 2 ‹ Caja 1»: la actual primero. */
export const pasosRuta = (ruta) => [...ruta].reverse();
export const textoRuta = (ruta) => pasosRuta(ruta).map((c) => c.nombre).join(" ‹ ");

/** Destinos de una entrada: null = aún sin leer; [] = el cable no tiene registrado su otro extremo. */
export const destinosDeEntrada = (extremos, routeId) => (extremos ? extremos[routeId]?.destinos ?? [] : null);

/** Letra chica bajo el botón. */
export const leyendaDestinos = (destinos) => {
    if (destinos === null) return "…";
    if (!destinos.length) return "sin dato";
    return destinos.map((d) => d.nombre).join(" · ");
};

export const textoDestino = (d) =>
    [d.sentido ? SENTIDO[d.sentido] : null, d.metros != null ? `${d.metros} m` : null, d.es_caja ? null : d.abrible ? "no es caja" : "sin configuración"]
        .filter(Boolean)
        .join(" · ");

/**
 * Estado compartido del mapa. `cerrar()` cierra la configuración abierta; cuando su diálogo termina de ocultarse, el
 * mapa llama `alCerrar()`, que abre la caja pendiente con `abrir(caja)` (o limpia la ruta si el usuario solo cerró).
 * `confirmar(ancla)` resuelve "seguir" o "cancelar" (cambios sin guardar).
 */
export const crearRutaCajas = ({ cerrar, abrir, confirmar = async () => "seguir" }) => {
    const estado = reactive({ ruta: [], resaltar: null, pendiente: null });
    const saltar = async (destino, { desde = null, cableId = null, ancla = null } = {}) => {
        if (!destino?.abrible || estado.pendiente) return false;
        if ((await confirmar(ancla)) !== "seguir") return false;
        const aqui = desde ? cajaDeRuta(desde) : null;
        const ultima = estado.ruta[estado.ruta.length - 1];
        const base = aqui && ultima?.id !== aqui.id ? agregarCaja(estado.ruta.length ? estado.ruta : [], aqui) : estado.ruta;
        const caja = cajaDeRuta(destino);
        estado.ruta = agregarCaja(base, caja);
        estado.resaltar = cableId ? { layerId: caja.id, cableId: Number(cableId) } : null;
        estado.pendiente = caja;
        cerrar();
        return true;
    };
    const volverA = (caja, opciones = {}) => saltar({ ...caja, abrible: true }, { ...opciones, cableId: null });
    const alCerrar = () => {
        const p = estado.pendiente;
        estado.pendiente = null;
        if (p) {
            abrir(p);
            return true;
        }
        estado.ruta = [];
        estado.resaltar = null;
        return false;
    };
    return { estado, saltar, volverA, alCerrar };
};
