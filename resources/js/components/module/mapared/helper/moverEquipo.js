// #2182 — mover un equipo a otro rack (o a otra U del mismo): reglas puras de destino. Nunca se empuja a
// los demás: o cabe en el lugar pedido o no se mueve. Sin imports a propósito: se prueba tal cual con Node.

/** Gemela de DisposicionRack::motivoNoCabe (PHP): null = cabe. `otros`: [{nombre, rack_u, alto_u}]. */
export const motivoNoCabe = (otros, u, alto, capacidad) => {
    const fin = u + alto - 1;
    if (u < 1) return "No cabe: quedaría arriba de la U 1.";
    if (fin > capacidad) return `No cabe: ocuparía de la U ${u} a la U ${fin} y el rack tiene ${capacidad}U.`;
    for (const o of otros) {
        const finOtro = o.rack_u + o.alto_u - 1;
        if (u <= finOtro && o.rack_u <= fin) return `No cabe: se encima con «${o.nombre}» (U ${o.rack_u} a ${finOtro}).`;
    }
    return null;
};

/**
 * #4298 — gemela de CascadaRack::calcular (PHP, #2971): al poner un equipo de `alto` U en la U `u`, los que se
 * encimen bajan en cascada y, si abajo no caben, suben. `otros`: [{id, nombre, rack_u, alto_u}].
 * Devuelve {ok, motivo, empujados: [{id, nombre, rack_u_antes, rack_u}]}. Solo es la vista previa: manda el servidor.
 */
export const cascadaRack = (otros, u, alto, capacidad) => {
    alto = Math.max(1, alto);
    const fin = u + alto - 1;
    const no = (motivo) => ({ ok: false, motivo, empujados: [] });
    if (u < 1) return no("No cabe: quedaría arriba de la U 1.");
    if (fin > capacidad) return no(`No cabe: ocuparía de la U ${u} a la U ${fin} y el rack tiene ${capacidad}U.`);
    const lista = [...otros].sort((a, b) => a.rack_u - b.rack_u || a.id - b.id);
    const fila = (o, nuevo) => ({ id: o.id, nombre: o.nombre ?? `equipo #${o.id}`, rack_u_antes: o.rack_u, rack_u: nuevo });

    const abajo = (() => {
        let piso = fin + 1;
        const res = [];
        for (const o of lista) {
            if (o.rack_u + o.alto_u - 1 < u) continue;
            const nuevo = Math.max(o.rack_u, piso);
            if (nuevo + o.alto_u - 1 > capacidad) return null;
            if (nuevo !== o.rack_u) res.push(fila(o, nuevo));
            piso = nuevo + o.alto_u;
        }
        return res;
    })();
    if (abajo) return { ok: true, motivo: null, empujados: abajo };

    const arriba = (() => {
        let techo = u - 1;
        const res = [];
        for (const o of [...lista].reverse()) {
            if (o.rack_u > fin) continue;
            const nuevo = Math.min(o.rack_u + o.alto_u - 1, techo) - o.alto_u + 1;
            if (nuevo < 1) return null;
            if (nuevo !== o.rack_u) res.push(fila(o, nuevo));
            techo = nuevo - 1;
        }
        return res;
    })();
    if (arriba) return { ok: true, motivo: null, empujados: arriba };
    return no(`No cabe: al empujar a los demás equipos el rack de ${capacidad}U no alcanza.`);
};

/** Texto de la sombra/aviso: «U5–U6 · empuja a «X» a U7». */
export const textoEmpuje = (empujados) =>
    empujados.length ? ` · empuja a ${empujados.map((e) => `«${e.nombre}» a U${e.rack_u}`).join(", ")}` : "";

export const textoRango = (u, alto) => (alto > 1 ? `U${u}–${u + alto - 1}` : `U${u}`);

/**
 * Lugares del rack donde SÍ cabe un equipo de `alto` U, con su vecino («debajo de X», «arriba de Y»).
 * Es la lista del diálogo «Mover a otro rack».
 */
export const posicionesDestino = (otros, alto, capacidad) => {
    const lugares = [];
    for (let u = 1; u + alto - 1 <= capacidad; u++) {
        if (motivoNoCabe(otros, u, alto, capacidad) !== null) continue;
        const arriba = otros.find((o) => o.rack_u + o.alto_u === u);
        const abajo = otros.find((o) => o.rack_u === u + alto);
        const junto = [arriba && `debajo de «${arriba.nombre}»`, abajo && `arriba de «${abajo.nombre}»`].filter(Boolean).join(" y ");
        lugares.push({ u, etiqueta: `${textoRango(u, alto)}${junto ? ` · ${junto}` : ""}` });
    }
    return lugares;
};

/**
 * U que pide el arrastre dentro de un rack. `segmentos`: lo que se ve del rack de arriba abajo, en px del
 * lienzo: {y, h, u, n, equipo} (otro equipo, o U libres; el hueco del propio equipo arrastrado cuenta como
 * libre) que empieza en la U `u` y mide `n` U. `caja` = {y, h} del equipo arrastrado; `alto` en U.
 *  - Centro sobre otro equipo: mitad de arriba = arriba de él; mitad de abajo = debajo de él.
 *  - Centro sobre U libres: la U donde cae la orilla de arriba, sin salirse de ese hueco si el equipo cabe.
 * Devuelve la U pedida (puede no caber: lo dice motivoNoCabe).
 */
export const uDeArrastre = (segmentos, caja, alto) => {
    const celdas = segmentos.flatMap((s) =>
        Array.from({ length: s.n }, (_, i) => ({ s, u: s.u + i, y: s.y + (s.h / s.n) * i, h: s.h / s.n }))
    );
    if (!celdas.length) return 1;
    const bajo = (y) => {
        const i = celdas.findIndex((c) => y < c.y + c.h);
        return i === -1 ? celdas.length - 1 : i;
    };
    const centro = caja.y + caja.h / 2;
    const c = bajo(centro);
    const { s } = celdas[c];
    if (s.equipo) return centro < s.y + s.h / 2 ? s.u - alto : s.u + s.n;
    let a = c;
    let b = c;
    while (a > 0 && !celdas[a - 1].s.equipo) a--;
    while (b < celdas.length - 1 && !celdas[b + 1].s.equipo) b++;
    const orilla = celdas[bajo(caja.y)];
    const u = orilla.u + (caja.y > orilla.y + orilla.h / 2 ? 1 : 0);
    return Math.min(Math.max(u, celdas[a].u), Math.max(celdas[a].u, celdas[b].u - alto + 1));
};

/** Franja vertical {y, h} (px del lienzo) que ocupan las U `u`…`u + alto - 1` según lo que se ve del rack. */
export const franjaDeU = (segmentos, u, alto) => {
    const yDe = (borde) => {
        // borde: 0 = orilla de arriba de la U 1.
        const s = segmentos.find((x) => borde < x.u - 1 + x.n) ?? segmentos[segmentos.length - 1];
        if (!s) return 0;
        const dentro = Math.min(Math.max(borde - (s.u - 1), 0), s.n);
        return s.y + (s.h / s.n) * dentro;
    };
    const y = yDe(Math.max(0, u - 1));
    return { y, h: Math.max(14, yDe(Math.max(0, u - 1 + alto)) - y) };
};

/** Rack bajo el equipo arrastrado (por su centro), o null. `racks`: [{id, x, y, w, h}] */
export const rackBajo = (racks, caja) => {
    const cx = caja.x + caja.w / 2;
    const cy = caja.y + caja.h / 2;
    const margen = caja.h / 2;
    return racks.find((r) => cx >= r.x && cx <= r.x + r.w && cy >= r.y - margen && cy <= r.y + r.h + margen) ?? null;
};

/** ¿Los equipos del rack están apilados desde la U 1 sin huecos? `posiciones`: [{rack_u, alto_u}] */
export const apiladoSinHuecos = (posiciones) => {
    let u = 1;
    for (const p of [...posiciones].sort((a, b) => a.rack_u - b.rack_u)) {
        if (p.rack_u !== u) return false;
        u += p.alto_u;
    }
    return true;
};
