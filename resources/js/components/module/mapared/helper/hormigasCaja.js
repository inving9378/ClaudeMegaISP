// #2520 — hormigas de la ruta encendida DENTRO de la caja de empalme (vista Banderas): en vez de ámbar con negro,
// el color del buffer y el del hilo, igual que en el mapa de afuera (#2366). Lógica pura (sin Vue ni DOM) para
// probarla en Node (tests/js/hormigasCaja.test.mjs). El par de colores lo da la MISMA función del mapa: coloresDeTramo.
import { coloresDeTramo } from "./rutasEncendidasMapa";

const UNICO = { tipo: "unico" };

/** Luminancia relativa (0 negro … 1 blanco) de un «#rrggbb». */
const luminancia = (hex) =>
    [1, 3, 5]
        .map((i) => parseInt(String(hex).slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
        .reduce((s, c, i) => s + c * [0.2126, 0.7152, 0.0722][i], 0);

/** Hilo o buffer blanco/natural o negro: lleva un borde fino para que se vea sobre cualquier fondo. */
export const necesitaBorde = (hex) => {
    const l = luminancia(hex);
    return Number.isFinite(l) && (l > 0.8 || l < 0.02);
};

/**
 * Par de colores de un extremo de la unión ({cable, buffer, fibra} de fusionesCaja): tubo = `fibra.buffer`, hilo =
 * el color guardado en la fibra (si no tiene, el de su número, como lo pinta la bandera). `cf` = {colorPorNumero,
 * resolverColor} de helpers/coloresFibra (se inyecta como en el mapa: ese módulo importa un JSON).
 * Devuelve {tipo:"dos", buffer, hilo, borde} o {tipo:"unico"} (sin dato: se queda el ámbar de siempre).
 */
export const parDeHilo = (extremo, cf) => {
    const f = extremo?.fibra;
    if (!f || !cf) return UNICO;
    const color = f.color || (Number(f.number) > 0 ? cf.colorPorNumero(Number(f.number)).nombre : null);
    const c = coloresDeTramo({ hilo: { tubo: f.buffer, color } }, cf);
    if (c.tipo !== "dos") return UNICO;
    return { ...c, borde: necesitaBorde(c.buffer) || necesitaBorde(c.hilo) };
};

/** Un lado (`a` o `b`) de una línea: si todas sus uniones dan el mismo par, ese par; si se mezclan, ámbar. */
export const parDeLado = (uniones, lado, cf) => {
    const pares = (uniones ?? []).map((u) => parDeHilo(u?.[lado], cf));
    if (!pares.length || pares.some((p) => p.tipo !== "dos")) return UNICO;
    const [p] = pares;
    return pares.every((q) => q.buffer === p.buffer && q.hilo === p.hilo) ? p : UNICO;
};

/**
 * Colores de las hormigas de una línea con luz (`luz` ±1): {a, b}, uno por mitad de la curva (la mitad que toca
 * cada entrada lleva los colores de SU hilo). null = sin luz, cable de paso o algún lado sin dato (ámbar de siempre).
 */
export const hormigasDeLinea = (l, cf) => {
    if (!l?.luz || l.paso) return null;
    const a = parDeLado(l.uniones, "a", cf);
    const b = parDeLado(l.uniones, "b", cf);
    return a.tipo === "dos" && b.tipo === "dos" ? { a, b } : null;
};

/**
 * Parte la curva cúbica a→b por la mitad (de Casteljau). Cada mitad va en el sentido de la luz (`luz` < 0 = de b a a),
 * así las hormigas siguen corriendo hacia donde va la corriente. Devuelve {a, b}: el `d` de la mitad de cada extremo.
 */
export const mitadesDeCurva = ([p0, p1, p2, p3], luz) => {
    const m = (p, q) => [(p[0] + q[0]) / 2, (p[1] + q[1]) / 2];
    const p01 = m(p0, p1);
    const p12 = m(p1, p2);
    const p23 = m(p2, p3);
    const p012 = m(p01, p12);
    const p123 = m(p12, p23);
    const mid = m(p012, p123);
    const d = (pts) => {
        const [s, c1, c2, e] = luz < 0 ? [...pts].reverse() : pts;
        return `M${s[0]} ${s[1]}C${c1[0]} ${c1[1]} ${c2[0]} ${c2[1]} ${e[0]} ${e[1]}`;
    };
    return { a: d([p0, p01, p012, mid]), b: d([mid, p123, p23, p3]) };
};
