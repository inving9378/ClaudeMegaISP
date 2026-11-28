// #2067 — trazo ducto → puerto trasero: geometría pura (sin DOM ni Vue; la prueba MapaRedLineasDuctoJsTest).
// Reutiliza el ruteo existente por pasillos.
// Coordenadas del lienzo (px). `inicios` = extremo del tubo de cada cable; `puertos` = solo los dibujados.
import { rutearPorPasillos, PASILLO_MIN } from "../../../../composables/ruteoOrtogonal.js";
import { medidaPestana, puntoDeLlegada } from "./numeroPuerto.js";

export const ROJO_AVISO = "#e53935";

/** Inserta codos para que todo tramo sea horizontal o vertical (primero vertical, luego horizontal) y quita sobrantes. */
export const ortogonal = (pts) => {
    const out = [];
    for (const p of pts) {
        const u = out[out.length - 1];
        if (u && u.x !== p.x && u.y !== p.y) out.push({ x: u.x, y: p.y });
        const v = out[out.length - 1];
        if (!v || v.x !== p.x || v.y !== p.y) out.push({ x: p.x, y: p.y });
    }
    return out.filter((q, i) => {
        if (i === 0 || i === out.length - 1) return true;
        const a = out[i - 1], b = out[i + 1];
        return !((a.x === q.x && q.x === b.x) || (a.y === q.y && q.y === b.y));
    });
};

/** Vértices donde el trazo da vuelta (ahí van los rombos). */
export const vueltas = (pts) =>
    pts.filter((q, i) => i > 0 && i < pts.length - 1 && (pts[i - 1].x === q.x) !== (q.x === pts[i + 1].x));

export const largoPx = (pts) => pts.reduce((s, q, i) => (i ? s + Math.abs(q.x - pts[i - 1].x) + Math.abs(q.y - pts[i - 1].y) : 0), 0);

// Sin escala del cuarto: 1 px del lienzo = 1 cm.
export const textoMetros = (px, metrosPorPx) => `≈ ${(px * (metrosPorPx || 0.01)).toFixed(1)} m`;

/** Centro del tramo más largo: ahí se escribe la longitud. */
export const medioDelTramoLargo = (pts) => {
    let mejor = null;
    for (let i = 1; i < pts.length; i++) {
        const l = Math.abs(pts[i].x - pts[i - 1].x) + Math.abs(pts[i].y - pts[i - 1].y);
        if (!mejor || l > mejor.l) mejor = { l, x: (pts[i].x + pts[i - 1].x) / 2, y: (pts[i].y + pts[i - 1].y) / 2 };
    }
    return mejor ? { x: mejor.x, y: mejor.y } : null;
};

const puntos = (pts) => pts.map((p) => `${p.x},${p.y}`).join(" ");
const r1 = (v) => Math.round(v * 10) / 10;

/** Trazo hasta el borde inferior de un puerto visible, corriendo por el hueco bajo su fila. */
const trazoAPuerto = (clave, ini, p, racks) => {
    const bajo = r1(p.y + p.medioAlto);
    const yb = r1(bajo + medidaPestana(p.medioAlto * 2).alto);
    const rb = racks.findIndex((r) => p.x >= r.left && p.x <= r.right);
    const ra = ini.dentro === 1 ? -1 : racks.length;
    const item = { id: clave, ax: ini.x, ay: ini.y, bx: p.x, by: yb, ra, rb, va: { x: ini.x, y: ini.y }, vb: { x: p.x, y: yb }, sa: ini.y, sb: bajo };
    return rutearPorPasillos([item], racks)[clave].pts;
};

/** Trazo hasta el costado de un equipo (sus puertos no se ven en esta cara o no hay puerto registrado). */
const trazoAEquipo = (ini, e, n) => {
    const borde = ini.dentro === 1 ? e.left : e.right;
    const x = r1(borde - ini.dentro * (PASILLO_MIN / 2 + (n % 5) * 3));
    const y = r1(Math.min(e.bottom - 4, e.top + (e.bottom - e.top) / 2 + (n % 5) * 6));
    return ortogonal([ini, { x, y: ini.y }, { x, y }, { x: borde, y }]);
};

/**
 * @param d { cables, traseros (de la API), inicios: {cable_id: {x, y, dentro, punta:{x,y}, color}},
 *            puertos: {puerto_id: {x, y, medioAncho, medioAlto}}, equipos: {id: {left,right,top,bottom}},
 *            racks: [{left,right,top,bottom}] ordenados por left, metrosPorPx, color: (hilo) => hex }
 */
export const armarLineas = ({ cables = [], traseros = [], inicios = {}, puertos: ps = {}, equipos = {}, racks = [], metrosPorPx = null, color = () => "#1e88e5" }) => {
    const lineas = [], etiquetas = [], llegadas = [], sueltas = [];
    const rombos = new Map();
    const conPunto = new Set();
    let nEquipo = 0;
    for (const c of cables) {
        const ini = inicios[c.cable_id];
        if (!ini) continue;
        if (!c.ligado) sueltas.push({ cable_id: c.cable_id, entrada_id: c.entrada_id, nombre: c.nombre, x: ini.punta.x, y: ini.punta.y, dentro: ini.dentro });
        const etiquetados = new Set();
        const agrupadas = new Map(); // equipo + motivo → hilos sin puerto a la vista
        const agregar = (clave, pts, extra, equipoId, texto) => {
            lineas.push({ clave, cable_id: c.cable_id, pts, puntos: puntos(pts), ...extra });
            for (const v of vueltas(pts)) rombos.set(`${c.cable_id}:${r1(v.x)},${r1(v.y)}`, { x: v.x, y: v.y, cable_id: c.cable_id, color: extra.color });
            const marca = `${equipoId}:${texto}`;
            const m = medioDelTramoLargo(pts);
            if (!etiquetados.has(marca) && m) {
                etiquetados.add(marca);
                etiquetas.push({ clave, cable_id: c.cable_id, x: m.x, y: m.y - 4, aviso: !!extra.aviso, texto: [textoMetros(largoPx(pts), metrosPorPx), texto].filter(Boolean).join(" · ") });
            }
        };
        for (const k of c.conexiones ?? []) {
            const p = k.puerto_id ? ps[k.puerto_id] : null;
            if (p) {
                const clave = `${c.cable_id}:${k.tubo}:${k.hilo}`;
                const pts = trazoAPuerto(clave, ini, p, racks);
                agregar(clave, pts, { color: color(k.hilo), aviso: k.aviso, agrupada: false, puertos: [k.puerto_id] }, k.equipo_id, k.aviso ? "⚠ corrígela a mano" : "");
                if (!k.aviso) {
                    conPunto.add(k.puerto_id);
                    llegadas.push({ puerto_id: k.puerto_id, ...llegada(p), color: color(k.hilo), lleno: true });
                }
                continue;
            }
            const motivo = k.aviso ? "aviso" : k.puerto_id ? "atras" : "sinpuerto";
            const g = agrupadas.get(`${k.equipo_id}:${motivo}`) ?? { ...k, motivo, n: 0 };
            g.n++;
            g.ids = [...(g.ids ?? []), k.puerto_id].filter(Boolean);
            agrupadas.set(`${k.equipo_id}:${motivo}`, g);
        }
        for (const [id, g] of agrupadas) {
            const e = equipos[g.equipo_id];
            if (!e) continue;
            const hilos = `${g.n} hilo${g.n === 1 ? "" : "s"}`;
            const texto = g.motivo === "aviso" ? `⚠ ${hilos}: corrígelo a mano` : g.motivo === "atras" ? `${hilos} atrás` : `${hilos} sin puerto registrado`;
            agregar(`${c.cable_id}:${id}`, trazoAEquipo(ini, e, nEquipo++), { color: ini.color, aviso: g.aviso, agrupada: true, sinPuerto: g.motivo === "sinpuerto", puertos: g.ids }, g.equipo_id, texto);
        }
    }
    for (const t of traseros) {
        const p = ps[t.id];
        if (p && !conPunto.has(t.id)) llegadas.push({ puerto_id: t.id, ...llegada(p), color: null, lleno: !!t.ocupado });
    }
    return { lineas, rombos: [...rombos.values()], etiquetas, llegadas, sueltas };
};

/** Punto de llegada bajo el puerto (nunca sobre su número). */
const llegada = (p) => {
    const y = p.y + p.medioAlto;
    return puntoDeLlegada({ x: p.x, y, alto: medidaPestana(p.medioAlto * 2).alto });
};
