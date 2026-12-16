// Reparte una lista de marcadores en lotes para pintarlos sin congelar el mapa.
export const TAM_LOTE = 300;

export function marcadoresPorLotes(marcadores, tam = TAM_LOTE) {
    const lista = Array.isArray(marcadores) ? marcadores : [];
    const n = Number.isInteger(tam) && tam > 0 ? tam : TAM_LOTE;
    const lotes = [];
    for (let i = 0; i < lista.length; i += n) lotes.push(lista.slice(i, i + n));
    return lotes;
}

// #2917: separa los marcadores dentro del encuadre (+ margen) de los demás.
// `limites` = {sur, oeste, norte, este}; `margen` = fracción del alto/ancho (0.5 = media pantalla por lado).
// Lo que no es marcador, o no tiene un punto válido, va siempre en `visibles` (no se difiere).
export function separarPorEncuadre(nodos, limites, margen = 0.5, puntoDe = (n) => n?.coords) {
    const lista = Array.isArray(nodos) ? nodos : [];
    if (!limites) return { visibles: lista, resto: [] };
    const dLat = (limites.norte - limites.sur) * margen;
    const dLng = (limites.este - limites.oeste) * margen;
    const visibles = [];
    const resto = [];
    for (const n of lista) {
        const p = n?.type === "marker" ? puntoDe(n.coords) : null;
        if (!p) { visibles.push(n); continue; }
        const dentro = p[0] >= limites.sur - dLat && p[0] <= limites.norte + dLat
            && p[1] >= limites.oeste - dLng && p[1] <= limites.este + dLng;
        (dentro ? visibles : resto).push(n);
    }
    return { visibles, resto };
}
