// Ruteo ortogonal por canaletas (solo presentación). Función pura, sin DOM.
// Cada conexión sale horizontal de su puerto, sube/baja por una canaleta
// vertical y entra horizontal al puerto destino. Las que caen en la misma
// canaleta se reparten en carriles paralelos.
export const PASO_CANALETA = 24;
export const PASO_CARRIL = 6;

export const rutearOrtogonal = (items) => {
    // items: [{ id, startX, startY, endX, endY }] → { id: "M… H… V… H…" }
    const porCanaleta = new Map();
    items.forEach((it) => {
        const medio = (it.startX + it.endX) / 2;
        const canaleta = Math.round(medio / PASO_CANALETA) * PASO_CANALETA;
        if (!porCanaleta.has(canaleta)) porCanaleta.set(canaleta, []);
        porCanaleta.get(canaleta).push(it);
    });
    const paths = {};
    porCanaleta.forEach((grupo, canaleta) => {
        grupo.sort((a, b) => a.startY + a.endY - (b.startY + b.endY));
        const n = grupo.length;
        grupo.forEach((it, i) => {
            const x = canaleta + (i - (n - 1) / 2) * PASO_CARRIL;
            paths[it.id] = `M${it.startX},${it.startY} H${x} V${it.endY} H${it.endX}`;
        });
    });
    return paths;
};

// ── #1432 — trazo del diseño (solo Site): el cable sale por DEBAJO del puerto, corre por la franja de
// canal de su fila hasta el pasillo entre racks, sube/baja por el pasillo y entra por debajo del puerto
// destino. Solo ángulos rectos. Función pura, sin DOM.
export const PASILLO_MIN = 24;
export const ARRIBA_RACKS = 14;

/**
 * items: [{ id, ax, ay, bx, by, ra, rb, sa?, sb? }] — (ax,ay)/(bx,by) = punto bajo el puerto (ya al fondo de su fila);
 *        sa/sb (opcional, #1596/#2054) = y del borde inferior del puerto: la línea empieza y termina ahí;
 *        va/vb (opcional, #1596/#1607) = {x, y}: y = hueco bajo la fila del puerto, por donde corre al pasillo;
 *        ra/rb = índice del rack en `racks` (o -1 si el puerto no está en un rack).
 * racks: [{ left, right, top }] en el mismo sistema de coordenadas, ordenados por `left`.
 * Devuelve { id: { d, pts, largo } } con `d` el path SVG, `pts` la lista de vértices y `largo` su longitud en px.
 */
export const rutearPorPasillos = (items, racks) => {
    const arriba = racks.length ? Math.min(...racks.map((r) => r.top)) - ARRIBA_RACKS : 0;
    // Pasillo entre el rack i y el i+1 (punto medio del hueco); el de los bordes queda fuera del rack.
    const pasillo = (i) => {
        if (i < 0) return racks.length ? racks[0].left - PASILLO_MIN : 0;
        if (i >= racks.length - 1) return racks[racks.length - 1].right + PASILLO_MIN;
        return (racks[i].right + racks[i + 1].left) / 2;
    };
    const uso = new Map(); // carriles usados por pasillo / por franja
    const carril = (clave) => {
        const n = uso.get(clave) ?? 0;
        uso.set(clave, n + 1);
        return n;
    };
    const salida = {};
    items.forEach((it) => {
        const ra = it.ra, rb = it.rb;
        const ca = racks[ra] ? (racks[ra].left + racks[ra].right) / 2 : it.ax;
        const cb = racks[rb] ? (racks[rb].left + racks[rb].right) / 2 : it.bx;
        // Pasillo de salida de cada extremo, mirando hacia el otro.
        const haciaDer = cb > ca || (ra === rb && it.bx >= it.ax);
        const pa = pasillo(haciaDer ? ra : ra - 1);
        const pb = ra === rb ? pa : pasillo(haciaDer ? rb - 1 : rb);
        const adyacente = Math.abs(ra - rb) <= 1;
        // #1580: con canal propio (bajadaA/B) el cable baja 8-10 px desde su puerto; sin él, 3-9 px como antes.
        // #1607: con va/vb (placa del rack) el cable corre por el hueco bajo la fila de SU puerto hasta el
        // pasillo; antes bajaba a un «canal» al fondo del equipo que, si el puerto estaba en la última fila,
        // quedaba encima de esa fila y la línea pasaba sobre los puertos.
        const ya = it.va ? it.va.y : it.ay + (it.bajadaA ? it.bajadaA + (carril(`fa${Math.round(it.ay)}`) % 2) * 2 : 3 + (carril(`fa${Math.round(it.ay)}`) % 4) * 2);
        const yb = it.vb ? it.vb.y : it.by + (it.bajadaB ? it.bajadaB + (carril(`fb${Math.round(it.by)}`) % 2) * 2 : 3 + (carril(`fb${Math.round(it.by)}`) % 4) * 2);
        // #1596/#2054: si viene el borde del puerto (sa/sb), la línea arranca y termina ahí (anclada al puerto).
        const pts = [{ x: it.ax, y: it.sa ?? it.ay }, { x: it.ax, y: ya }];
        if (adyacente) {
            const x = (pa + pb) / 2 + (carril(`p${Math.round(pa)}`) % 6) * 4 - 10;
            pts.push({ x, y: ya }, { x, y: yb });
        } else {
            const y = arriba - (carril("top") % 6) * 4;
            const xa = pa + (carril(`p${Math.round(pa)}`) % 6) * 4 - 10;
            const xb = pb + (carril(`p${Math.round(pb)}`) % 6) * 4 - 10;
            pts.push({ x: xa, y: ya }, { x: xa, y }, { x: xb, y }, { x: xb, y: yb });
        }
        pts.push({ x: it.bx, y: yb }, { x: it.bx, y: it.sb ?? it.by });
        // #2044: el largo del latiguillo sin rejillas es el de su propio trazo (× la escala del cuarto).
        const largo = pts.reduce((s, p, i) => (i ? s + Math.hypot(p.x - pts[i - 1].x, p.y - pts[i - 1].y) : 0), 0);
        salida[it.id] = { d: "M" + pts.map((p) => `${p.x},${p.y}`).join(" L"), pts, largo };
    });
    return salida;
};
