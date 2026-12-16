// #1331 (Fase A de #1330) — reglas de la disposición de equipos dentro del rack, en U contadas
// desde arriba (rack_u = 3 y alto_u = 2 ocupa la 3 y la 4). Gemelo de
// app/Modules/Addons/MapaRed/Support/DisposicionRack.php: las dos copias deben dar lo mismo
// (tests/Unit/DisposicionRackTest.php y tests/Unit/MapaRedDisposicionJsTest.php usan los mismos casos).
// Sin imports a propósito: se prueba tal cual con Node.

/** Orden en que la pantalla apilaba los equipos antes de #1331 (rack sin disposición guardada). */
export const ORDEN_TIPOS = ["router", "switch", "organizer", "olt", "splitter"];

export const CONFIG_POR_DEFECTO = {
    capacidad_rack_u: 42,
    canal_px: 8,
    alto_u_por_tipo: { router: 1, switch: 1, splitter: 1, olt: 2 },
    puertos_por_u_organizador: 24,
};

/**
 * #1657 — ODF con la cuadrícula exacta que pidió el usuario (data.cuadricula): sus U salen de las FILAS,
 * no de 1U cada N puertos. Mismos valores que helper/placaRack.js: cabecera 20 + relleno 2 × 3 px,
 * separación 5 px, puerto mínimo de 30 px de alto (26 en ODF de 73 puertos o más) y 1U de al menos 56 px.
 */
export const CUADRICULA = { alto_u_px: 56, fijo_px: 26, gap_px: 5, alto_min_px: 30, alto_min_denso_px: 26, denso_desde: 73, encabezado_fibra_px: 11 };

/**
 * U que necesita una cuadrícula de `filas` × `columnas` con el puerto mínimo ratificado. #1663: en modo buffer de 12
 * se suman los dos encabezados de colores de fibra (arriba y, salvo que se apague con data.fibras_abajo, también abajo del equipo; 10 px + 1 px de separación cada uno).
 * #1672: `fibrasAbajo` (por defecto true) cuenta 1 o 2 encabezados.
 */
export const uParaCuadricula = (filas, columnas, buffer = false, fibrasAbajo = true) => {
    const f = Math.max(1, Math.floor(Number(filas) || 1));
    const c = Math.max(1, Math.floor(Number(columnas) || 1));
    const n = f * c;
    const min = n >= CUADRICULA.denso_desde ? CUADRICULA.alto_min_denso_px : CUADRICULA.alto_min_px;
    const encabezados = buffer && c === 12 ? (fibrasAbajo ? 2 : 1) * CUADRICULA.encabezado_fibra_px : 0;
    const alto = CUADRICULA.fijo_px + encabezados + f * min + (f - 1) * CUADRICULA.gap_px;
    return Math.max(1, Math.ceil(alto / CUADRICULA.alto_u_px));
};

// ── #1663: motor ÚNICO de disposición de puertos (router, switch y tarjeta de OLT; el sentido de #1614 es su origen) ──
// Parámetros por equipo (data.disposicion): filas 1 o 2; origen = dónde está el puerto 1 («izq» o «der»); con 2 filas,
// el orden: «impares_arriba», «pares_arriba» o «por_filas» (primera mitad arriba). El NÚMERO de cada puerto nunca cambia:
// solo dónde se dibuja. Los grupos extra (SFP, SFP+…) son números que siguen al final del camino de numeración.
export const ORDENES_DISPOSICION = ["impares_arriba", "pares_arriba", "por_filas"];
export const DISPOSICION_POR_DEFECTO = { filas: 1, origen: "izq", orden: "impares_arriba" };

export const normalizarDisposicion = (d) => ({
    filas: Number(d?.filas) === 2 ? 2 : 1,
    origen: d?.origen === "der" ? "der" : "izq",
    orden: ORDENES_DISPOSICION.includes(d?.orden) ? d.orden : "impares_arriba",
});

/** Fila y columna (desde 1; la columna se cuenta desde la izquierda) de cada número 1..total. */
export const posicionesPuertos = (total, disposicion) => {
    const d = normalizarDisposicion(disposicion);
    const n = Math.max(0, Math.floor(Number(total) || 0));
    const columnas = d.filas === 2 ? Math.ceil(n / 2) : n;
    const posiciones = [];
    for (let k = 1; k <= n; k++) {
        let fila = 1;
        let paso = k;
        if (d.filas === 2 && d.orden === "por_filas") {
            fila = k <= columnas ? 1 : 2;
            paso = k <= columnas ? k : k - columnas;
        } else if (d.filas === 2) {
            paso = Math.ceil(k / 2);
            fila = (d.orden === "impares_arriba") === (k % 2 === 1) ? 1 : 2;
        }
        posiciones.push({ numero: k, fila, columna: d.origen === "der" ? columnas - paso + 1 : paso });
    }
    return { filas: n ? d.filas : 0, columnas, posiciones };
};

/**
 * #2944: lugar de cada puerto del frente. Si el puerto trae `fila` y `columna` guardadas (#2892) se respeta; los que no
 * las traen toman, en el orden de hoy, la primera celda de la fórmula que nadie ocupa. Sin ninguna guardada = la fórmula.
 * @param {Array<{fila?:number|null, columna?:number|null, etiqueta?:string|null}>} puertos en el orden del camino
 * @param {Array<{fila:number, columna:number}>} formula posicionesPuertos(...).posiciones (mismo orden)
 * @returns {{lugares: Array<{fila:number, columna:number, etiqueta:string|null}>, filas:number, columnas:number}}
 */
export const lugaresGuardados = (puertos, formula) => {
    const entero = (v) => (v !== null && v !== undefined && v !== "" && Number.isInteger(Number(v)) && Number(v) >= 1 ? Number(v) : null);
    const guardado = puertos.map((p) => {
        const fila = entero(p?.fila);
        const columna = entero(p?.columna);
        return fila && columna ? { fila, columna } : null;
    });
    const ocupadas = new Set();
    const lugares = guardado.map((g) => {
        if (!g) return null;
        const k = `${g.fila}:${g.columna}`;
        if (ocupadas.has(k)) return null; // dos puertos en la misma celda: el segundo cae a la fórmula
        ocupadas.add(k);
        return g;
    });
    const libres = formula.filter((f) => !ocupadas.has(`${f.fila}:${f.columna}`));
    let i = 0;
    const final = puertos.map((p, idx) => {
        const l = lugares[idx] ?? libres[i++] ?? formula[idx] ?? { fila: 1, columna: idx + 1 };
        const et = typeof p?.etiqueta === "string" && p.etiqueta.trim() !== "" ? p.etiqueta.trim() : null;
        return { fila: l.fila, columna: l.columna, etiqueta: et };
    });
    return { lugares: final, filas: Math.max(0, ...final.map((l) => l.fila)), columnas: Math.max(0, ...final.map((l) => l.columna)) };
};

/** La regla a la vista: «1 → 24», «24 ← 1» o «2 filas · impares arriba». */
export const etiquetaRegla = (disposicion, primero = 1, ultimo = 1) => {
    const d = normalizarDisposicion(disposicion);
    if (d.filas === 2) return `2 filas · ${{ impares_arriba: "impares arriba", pares_arriba: "pares arriba", por_filas: "por filas" }[d.orden]}`;
    return d.origen === "der" ? `${ultimo} ← ${primero}` : `${primero} → ${ultimo}`;
};

/** U mínimas de un equipo por su disposición: 2 filas no caben en 1U con el puerto mínimo ratificado. */
export const uMinimasDisposicion = (disposicion) => (disposicion && normalizarDisposicion(disposicion).filas === 2 ? 2 : 1);

/** Alto por defecto, en U, según el tipo (organizador: 1U por cada N puertos por lado; con cuadrícula pedida, por filas). */
export const altoPorDefecto = (tipo, data, cfg = CONFIG_POR_DEFECTO) => {
    if (tipo === "organizer" && data?.cuadricula && Number(data?.rows) > 0 && Number(data?.columns) > 0) {
        return uParaCuadricula(data.rows, data.columns, !!data.buffer12, data.fibras_abajo !== false);
    }
    if ((tipo === "router" || tipo === "switch") && data?.disposicion) {
        return Math.max(uMinimasDisposicion(data.disposicion), Number(cfg.alto_u_por_tipo?.[tipo]) || 1);
    }
    if (tipo === "organizer") {
        const porLado = (Number(data?.rows) || 0) * (Number(data?.columns) || 0);
        return Math.max(1, Math.ceil(porLado / Math.max(1, cfg.puertos_por_u_organizador)));
    }
    return Math.max(1, Number(cfg.alto_u_por_tipo?.[tipo]) || 1);
};

export const altoDe = (equipo, cfg = CONFIG_POR_DEFECTO) =>
    Number(equipo?.alto_u) || altoPorDefecto(equipo?.type, equipo?.data, cfg);

export const capacidadDe = (rack, cfg = CONFIG_POR_DEFECTO) =>
    Number(rack?.capacidad_u) || cfg.capacidad_rack_u;

/**
 * Revisa la disposición de UN rack.
 * @param {Array<{id:number, nombre?:string, rack_u:number, alto_u:number}>} equipos
 * @returns {Array<{id:number, motivo:string}>} vacío = válida
 */
export const validar = (equipos, capacidad) => {
    const errores = [];
    const enRango = [];
    for (const e of equipos) {
        const u = Number(e.rack_u);
        const alto = Number(e.alto_u);
        const fin = u + alto - 1;
        if (!(alto >= 1)) {
            errores.push({ id: e.id, motivo: "La altura debe ser de al menos 1U." });
        } else if (!(u >= 1)) {
            errores.push({ id: e.id, motivo: "La U inicial debe ser 1 o mayor." });
        } else if (fin > capacidad) {
            errores.push({ id: e.id, motivo: `No cabe: ocuparía de la U ${u} a la U ${fin} y el rack tiene ${capacidad}U.` });
        } else {
            enRango.push({ ...e, rack_u: u, alto_u: alto });
        }
    }
    enRango.sort((a, b) => a.rack_u - b.rack_u || a.id - b.id);
    for (let i = 0; i < enRango.length; i++) {
        const b = enRango[i];
        const bFin = b.rack_u + b.alto_u - 1;
        for (let j = 0; j < i; j++) {
            const a = enRango[j];
            const aFin = a.rack_u + a.alto_u - 1;
            if (a.rack_u <= bFin && b.rack_u <= aFin) {
                const nombre = a.nombre ?? `equipo #${a.id}`;
                errores.push({ id: b.id, motivo: `Se encima con «${nombre}» (U ${a.rack_u} a ${aFin}).` });
                break;
            }
        }
    }
    return errores;
};

/** Primera U libre (desde arriba) donde cabe un equipo de `alto` U, o null. `ocupados`: [[u, alto], ...] */
export const primerHuecoLibre = (ocupados, alto, capacidad) => {
    alto = Math.max(1, alto);
    for (let u = 1; u + alto - 1 <= capacidad; u++) {
        let choca = null;
        for (const [ini, h] of ocupados) {
            if (u <= ini + h - 1 && ini <= u + alto - 1) {
                choca = ini + h - 1;
                break;
            }
        }
        if (choca === null) return u;
        u = choca; // el for suma 1: sigue justo debajo del equipo con el que chocó
    }
    return null;
};

/**
 * Dónde va cada equipo de un rack, guardado o no.
 *  - Sin nada guardado: apilados sin huecos en el orden de siempre (tipo, luego id).
 *  - Con algo guardado: lo guardado se respeta; lo demás va, por id, a la primera U libre donde
 *    quepa, o debajo del último si ya no cabe (cabe = false).
 * @param {Array<{id:number, type:string, rack_u:?number, alto_u:number}>} equipos alto_u ya resuelto
 * @returns {Object<number, {rack_u:number, alto_u:number, guardado:boolean, cabe:boolean}>}
 */
export const layoutEfectivo = (equipos, capacidad) => {
    const res = {};
    const orden = (t) => (ORDEN_TIPOS.includes(t) ? ORDEN_TIPOS.indexOf(t) : 99);
    const guardados = equipos.filter((e) => e.rack_u !== null && e.rack_u !== undefined);
    const sinLugar = equipos.filter((e) => e.rack_u === null || e.rack_u === undefined);

    if (guardados.length === 0) {
        sinLugar.sort((a, b) => orden(a.type) - orden(b.type) || a.id - b.id);
        let u = 1;
        for (const e of sinLugar) {
            res[e.id] = { rack_u: u, alto_u: e.alto_u, guardado: false, cabe: u + e.alto_u - 1 <= capacidad };
            u += e.alto_u;
        }
        return res;
    }

    const ocupados = [];
    let finMax = 0;
    for (const e of guardados) {
        const u = Number(e.rack_u);
        res[e.id] = { rack_u: u, alto_u: e.alto_u, guardado: true, cabe: u + e.alto_u - 1 <= capacidad };
        ocupados.push([u, e.alto_u]);
        finMax = Math.max(finMax, u + e.alto_u - 1);
    }
    sinLugar.sort((a, b) => a.id - b.id);
    for (const e of sinLugar) {
        let u = primerHuecoLibre(ocupados, e.alto_u, capacidad);
        const cabe = u !== null;
        if (u === null) u = finMax + 1;
        res[e.id] = { rack_u: u, alto_u: e.alto_u, guardado: false, cabe };
        ocupados.push([u, e.alto_u]);
        finMax = Math.max(finMax, u + e.alto_u - 1);
    }
    return res;
};

/** Equipos de un rack ordenados por su U efectiva (lo que pinta la vista normal). */
export const ordenarPorU = (equiposDelRack, rack, cfg = CONFIG_POR_DEFECTO) => {
    const layout = layoutEfectivo(
        equiposDelRack.map((e) => ({ id: e.id, type: e.type, rack_u: e.rack_u ?? null, alto_u: altoDe(e, cfg) })),
        capacidadDe(rack, cfg)
    );
    return [...equiposDelRack].sort((a, b) => layout[a.id].rack_u - layout[b.id].rack_u || a.id - b.id);
};
