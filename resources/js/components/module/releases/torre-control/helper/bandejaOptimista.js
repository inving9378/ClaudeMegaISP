// #3952 — al decidir un item, la tarjeta sale de la bandeja en el momento y vuelve a su lugar si el servidor falla.
export function quitarTarjeta(lista, id) {
    const i = lista.findIndex((x) => x.id === id);
    if (i < 0) return { lista, restaurar: (l) => l };
    const tarjeta = lista[i];
    return {
        lista: lista.filter((x) => x.id !== id),
        restaurar: (actual) => (actual.some((x) => x.id === id) ? actual : [...actual.slice(0, i), tarjeta, ...actual.slice(i)]),
    };
}

// Muestra «Cargando…» solo la primera vez: con datos previos los paneles se conservan mientras llega lo nuevo.
export function mostrarCargando(loading, yaHayDatos) {
    return !!loading && !yaHayDatos;
}
