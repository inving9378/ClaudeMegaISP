// #2338 — contador de marcas del árbol y «Desmarcar todo». Lógica pura (sin Vue) para probarla en Node.

/** Desde cuántas marcas se pide confirmación antes de quitarlas. */
export const MARCAS_PARA_CONFIRMAR = 5;

export const textoMarcados = (n) => `${n} ${n === 1 ? "marcado" : "marcados"}`;

export const pideConfirmacion = (n) => n >= MARCAS_PARA_CONFIRMAR;

/**
 * Estado del árbol sin ninguna marca: se olvidan también las que puso una ruta y lo que agregó cada
 * «Encender toda la rama». Las rutas encendidas no se tocan.
 */
export const sinMarcas = () => ({ marcados: [], porRuta: [], ramas: {} });
