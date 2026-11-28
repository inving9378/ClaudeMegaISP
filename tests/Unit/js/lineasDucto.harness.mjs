// #2067 — corre el helper real del trazo ducto → puerto. Uso: node lineasDucto.harness.mjs <raíz del repo>
import { pathToFileURL } from "node:url";
import { readFileSync, writeFileSync, mkdtempSync, mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

// Los helpers son ESM sin extensión .mjs: se copian a una carpeta temporal para que Node los importe.
const raiz = process.argv[2];
const tmp = mkdtempSync(path.join(tmpdir(), "mr-ld-"));
const copiar = (rel) => {
    const destino = path.join(tmp, rel.replace(/(\.js)?$/, ".mjs"));
    mkdirSync(path.dirname(destino), { recursive: true });
    const src = readFileSync(path.join(raiz, "resources/js", rel.replace(/(\.js)?$/, ".js")), "utf8");
    writeFileSync(destino, src.replace(/(from\s+"\.[^"]*?)(\.js)?"/g, '$1.mjs"'));
    return pathToFileURL(destino).href;
};
const base = "components/module/mapared/helper/";
copiar(base + "numeroPuerto");
copiar("composables/ruteoOrtogonal");
const L = await import(copiar(base + "lineasDucto"));
const C = await import(copiar(base + "caraPuerto"));
const N = await import(pathToFileURL(path.join(tmp, base + "numeroPuerto.mjs")).href);

const puerto = (x, y) => ({ x, y, medioAncho: 15, medioAlto: 15 });
const comun = {
    inicios: { 1: { x: 40, y: 200, dentro: 1, punta: { x: 160, y: 200 }, color: "#999999" }, 2: { x: 40, y: 230, dentro: 1, punta: { x: 160, y: 230 }, color: "#888888" } },
    puertos: { 11: puerto(300, 120), 12: puerto(340, 120), 13: puerto(380, 120) },
    equipos: { 7: { left: 260, right: 760, top: 90, bottom: 180 }, 8: { left: 260, right: 760, top: 300, bottom: 360 } },
    racks: [{ left: 240, right: 780, top: 60, bottom: 600 }],
    color: (n) => ["#0000ff", "#ff8000"][n - 1],
};
const k = (hilo, equipo_id, puerto_id, aviso = null) => ({ hilo, tubo: 1, equipo_id, puerto_id, puerto: "x", equipo: "EQ", aviso });
const d = L.armarLineas({
    ...comun,
    cables: [
        { cable_id: 1, entrada_id: 5, nombre: "A", ligado: true, conexiones: [k(1, 7, 11), k(2, 7, 12), k(3, 8, 99), k(4, 7, null), k(5, 8, 98, "activo")] },
        { cable_id: 2, entrada_id: 5, nombre: "B", ligado: false, conexiones: [] },
    ],
    traseros: [{ id: 11, ocupado: true }, { id: 12, ocupado: true }, { id: 13, ocupado: false }, { id: 99, ocupado: true }],
});
const conEscala = L.armarLineas({
    ...comun,
    metrosPorPx: 0.02,
    cables: [{ cable_id: 1, entrada_id: 5, nombre: "A", ligado: true, conexiones: [k(1, 7, 11)] }],
});
const ortogonal = (l) => l.pts.every((p, i) => !i || p.x === l.pts[i - 1].x || p.y === l.pts[i - 1].y);
const device = { type: "organizer", active: "in", ports: [{ id: 1, type: "in" }, { id: 2, type: "out" }] };

console.log(JSON.stringify({
    lineas: d.lineas.map((l) => ({ clave: l.clave, color: l.color, agrupada: l.agrupada, aviso: !!l.aviso, orto: ortogonal(l), ini: l.pts[0], fin: l.pts[l.pts.length - 1], vueltas: L.vueltas(l.pts).length })),
    rombos: d.rombos.length,
    etiquetas: d.etiquetas.map((e) => e.texto),
    llegadas: d.llegadas.map((p) => ({ id: p.puerto_id, lleno: p.lleno, color: p.color, y: p.y })),
    sueltas: d.sueltas,
    tintaPuerto: 135,
    radio: N.RADIO_PUNTO,
    escala: { texto: conEscala.etiquetas[0].texto, largo: L.largoPx(conEscala.lineas[0].pts) },
    metros: [L.textoMetros(350, null), L.textoMetros(350, 0.02)],
    cara: { frente: C.puertosDeCara(device, "frente").map((p) => p.id), atras: C.puertosDeCara(device, "atras").map((p) => p.id), trasero: [C.esTrasero("organizer", { type: "out" }), C.esTrasero("organizer", { type: "in" }), C.esTrasero("olt", { type: "out", vista: "atras" }), C.esTrasero("odf", { type: "in", vista: "atras" })] },
}));
