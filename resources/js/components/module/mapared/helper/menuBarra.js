// #2642 — un solo menú abierto a la vez en la barra nueva del mapa.
// Cada pieza de la barra (menús propios, «Ruta de un cliente», «Zonas», proyecto, «Capas», rutas) avisa al abrir
// con su id; las demás se cierran solas. `null` = cerrar todos (Esc o clic fuera de la barra).
export const EVENTO_MENU_BARRA = "mapared:barra-menu";

export const avisarMenu = (id) => {
    if (typeof window === "undefined") return;
    window.dispatchEvent(new CustomEvent(EVENTO_MENU_BARRA, { detail: { id: id ?? null } }));
};

export const cerrarMenus = () => avisarMenu(null);

/** Escucha la apertura de otros menús. `cerrar(id)` se llama cuando se abre otro (o con `null`). Devuelve el «quitar». */
export const alAbrirOtroMenu = (propio, cerrar) => {
    if (typeof window === "undefined") return () => {};
    // #2730: `null` (Esc / clic fuera) cierra a todos, también a quien escucha con `propio = null` (la barra):
    // antes `null !== null` era falso y los menús propios de la barra no se cerraban ni con Esc ni con clic en el mapa.
    const h = (e) => { const id = e.detail?.id ?? null; if (id === null || id !== propio) cerrar(id); };
    window.addEventListener(EVENTO_MENU_BARRA, h);
    return () => window.removeEventListener(EVENTO_MENU_BARRA, h);
};
