// Código de colores de fibra: misma fuente que el servidor (FiberColorScheme.php).
// Fibra = ((n-1) mod 12)+1; tubo = techo(n/12) con la misma secuencia.
import datos from "../../data/colores-fibra.json";

export const coloresFibra = datos.colores;

/** Forma histórica {css, hex, text} que usan los componentes de troncales. */
export const colors = coloresFibra.map((c) => ({
    css: c.token,
    hex: c.hex,
    text: c.texto,
}));

export const colorPorNumero = (n) =>
    coloresFibra[(Math.max(n, 1) - 1) % coloresFibra.length];

/** {n, fibra, tubo, ciclo} por POSICIÓN del hilo. */
export const posicionFibra = (n) => {
    n = Math.max(Number(n) || 1, 1);
    const total = coloresFibra.length;
    const tubo = Math.floor((n - 1) / total) + 1;
    return {
        n,
        fibra: colorPorNumero(n),
        tubo: colorPorNumero(tubo),
        ciclo: Math.floor((tubo - 1) / total) + 1,
    };
};

/** Resuelve nombre, token o alias heredado (indigo-11 → Aqua) al color canónico. */
export const resolverColor = (valor) => {
    if (valor == null) return null;
    const v = String(valor).trim().toLowerCase();
    return (
        coloresFibra.find((c) =>
            [c.nombre, c.token, ...c.alias].some((x) => x.toLowerCase() === v)
        ) || null
    );
};
