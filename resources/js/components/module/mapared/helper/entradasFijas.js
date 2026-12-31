// #3277 (F3 de #3250) — las entradas son de la CAJA: 1..N en todas las charolas y en qué estado se ve cada una en la
// charola abierta. Puro (sin Vue ni DOM); lo usa CharolaBanderas.vue y lo corre MapaRedEntradasFijasJsTest.

export const AZUL_ENTRADA = "#1E88E5";

/**
 * #3311 — la vista de entradas fijas es solo para charolas nuevas; las que ya existían llevan `sin_entradas_fijas` y se
 * ven como antes. Una charola recién creada todavía no trae el dato: es nueva.
 */
export const usaEntradasFijas = (devices, charolaId) => !(devices ?? []).find((d) => d.id === charolaId)?.sin_entradas_fijas;

/** Números de la caja que no tienen cable. */
export const entradasLibres = (routes, total = 0) => {
    const usadas = new Set((routes ?? []).map((r) => Number(r.current_input)));
    return Array.from({ length: Number(total) || 0 }, (_, i) => i + 1).filter((n) => !usadas.has(n));
};

/** Sin cable no hay lado guardado: nones a la izquierda y pares a la derecha. */
export const ladoLibre = (n) => (n % 2 === 0 ? "der" : "izq");

/**
 * Una columna con sus cables (ya en su orden, #2177) y los huecos libres de ese lado: cada libre va antes del primer
 * cable cuyo lugar (orden guardado o número) sea mayor.
 */
export const columnaConLibres = (cables, libres, lado) => {
    const salida = (cables ?? []).map((e) => ({ clave: `r${e.route_id}`, lugar: Number(e.cable?.orden ?? e.input), cable: e }));
    for (const n of libres.filter((x) => ladoLibre(x) === lado)) {
        const i = salida.findIndex((x) => x.lugar > n);
        salida.splice(i < 0 ? salida.length : i, 0, { clave: `libre-${n}`, lugar: n, libre: n });
    }
    return salida;
};

/**
 * Dónde se usa cada entrada: `route_id` → [{charola, buffer}]. La charola sale del empalme capturado en la caja o del
 * equipo (splitter, cliente) al que llega el hilo; `charola: null` = fusión sin charola registrada (se ve en todas).
 */
export const usoPorEntrada = (routes, connections, devices, completa) => {
    const charolaDeEmpalme = new Map((completa?.empalmes ?? []).map((e) => [`caja-${e.id}`, e.charola_id ?? null]));
    const charolaDePuerto = new Map((devices ?? []).flatMap((d) => (d.ports ?? []).map((p) => [p.id, d.parent_id ?? null])));
    const fibras = new Map((routes ?? []).map((r) => [r.route_id, new Map((r.fibers ?? []).map((f) => [f.id, f]))]));
    const uso = new Map();
    for (const c of connections ?? []) {
        // Un cable que pasa sin cortarse no es una fusión de la charola.
        if (c.id === null || c.id === undefined) continue;
        const puntas = ["from", "to"].map((lado) => ({ lado, fibra: fibras.get(c[`${lado}_route_id`])?.get(c[`${lado}_id`]) }));
        const equipo = puntas.find((p) => !p.fibra);
        const charola = charolaDeEmpalme.get(c.id) ?? (c.connection_type !== "fiber-to-fiber" && equipo ? charolaDePuerto.get(c[`${equipo.lado}_id`]) ?? null : null);
        for (const p of puntas) {
            if (!p.fibra) continue;
            const id = c[`${p.lado}_route_id`];
            if (!uso.has(id)) uso.set(id, []);
            uso.get(id).push({ charola, buffer: Number(p.fibra.buffer) });
        }
    }
    return uso;
};

const unir = (textos) => (textos.length > 1 ? `${textos.slice(0, -1).join(", ")} y ${textos[textos.length - 1]}` : textos[0] ?? "");

/**
 * Estado de una entrada con cable en la charola abierta. `charolas` = ids en el orden de las pestañas.
 * {tipo: "aqui", subtitulo, color} u {tipo: "otra", subtitulo: "hilos en charola N", color: null}.
 */
export const estadoEntrada = (usos, charolaId, charolas, colorPorNumero) => {
    const todos = usos ?? [];
    const aqui = todos.filter((u) => u.charola === null || charolaId === null || u.charola === charolaId);
    if (todos.length && !aqui.length) {
        const nums = [...new Set(todos.map((u) => (charolas ?? []).indexOf(u.charola) + 1).filter((n) => n > 0))].sort((a, b) => a - b);
        const texto = !nums.length ? "hilos en otra charola" : `hilos en charola${nums.length > 1 ? "s" : ""} ${unir(nums.map(String))}`;
        return { tipo: "otra", subtitulo: texto, color: null };
    }
    const colores = [...new Set(aqui.map((u) => u.buffer))].sort((a, b) => a - b).map((n) => colorPorNumero(n));
    const nombres = colores.map((c) => c.nombre.toLowerCase());
    return {
        tipo: "aqui",
        subtitulo: !nombres.length ? "sin fusionar" : nombres.length === 1 ? `buffer ${nombres[0]}` : unir(nombres),
        color: colores.length === 1 ? colores[0].hex : AZUL_ENTRADA,
    };
};

/** Quita las fusiones capturadas en OTRA charola: su línea no se dibuja en esta. */
export const fusionesDeCharola = (connections, completa, charolaId) => {
    if (charolaId === null) return connections ?? [];
    const otras = new Set((completa?.empalmes ?? []).filter((e) => e.charola_id && e.charola_id !== charolaId).map((e) => `caja-${e.id}`));
    return (connections ?? []).filter((c) => !otras.has(c.id));
};

/** Color de cada extremo de una línea: el de su buffer; null si junta buffers distintos. */
export const coloresDeLinea = (uniones, colorPorNumero) =>
    Object.fromEntries(
        ["a", "b"].map((lado) => {
            const numeros = [...new Set((uniones ?? []).map((u) => Number(u?.[lado]?.fibra?.buffer)))];
            return [lado, numeros.length === 1 && numeros[0] > 0 ? colorPorNumero(numeros[0]).hex : null];
        })
    );
