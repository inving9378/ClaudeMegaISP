// #3228 — estado de los desplegables de «Apariencia en el mapa». #3229: el catálogo de modelos de caja
// llega de la API (helper/modelosCajaStore.js lo deja aquí). Sin Vue ni red (se prueba con Node).
let catalogo = [];

export const ponerModelos = (lista) => (catalogo = Array.isArray(lista) ? lista : []);

export const modeloPorId = (id, lista = catalogo) => lista.find((m) => m.id === Number(id)) ?? null;

/** Icono del modelo de una caja; null = sin modelo (o catálogo sin cargar): el pin queda como siempre. */
export const iconoDeModelo = (id) => (id ? modeloPorId(id)?.icono ?? null : null);

/** Lo que ofrece el selector: los activos y, si la caja ya usa uno desactivado, también ese. */
export const modelosElegibles = (lista, elegidoId) => lista.filter((m) => m.activo || m.id === Number(elegidoId));

/** Ids en el nuevo orden al subir (-1) o bajar (+1) el de la posición `i`; null si no se mueve. */
export const moverEnOrden = (ids, i, paso) => {
    const j = i + paso;
    if (i < 0 || i >= ids.length || j < 0 || j >= ids.length) return null;
    const nuevo = [...ids];
    [nuevo[i], nuevo[j]] = [nuevo[j], nuevo[i]];
    return nuevo;
};

// Solo un desplegable abierto a la vez: `abierto` es su clave ("fondo" | "icono" | "modelo") o null.
export const alCambiarDesplegable = (abierto, clave, visible) => {
    if (visible) return clave;
    // El cierre de uno que ya no es el abierto no debe cerrar el nuevo.
    return abierto === clave ? null : abierto;
};

export const nombreDeColor = (muestras, hex) => {
    if (!hex) return "Sin elegir";
    const m = muestras.find((c) => c.hex.toLowerCase() === String(hex).toLowerCase());
    return m ? m.nombre : "Personalizado";
};
