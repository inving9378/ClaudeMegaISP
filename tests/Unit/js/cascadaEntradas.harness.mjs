// #1952 — corre el helper REAL helper/cascadaEntradas.js. Uso: node cascadaEntradas.harness.mjs <raíz>
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
registerHooks({
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".js")) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});
const C = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/cascadaEntradas.js")).href);
const troncal = (id, buffers, porBuffer, conectados = []) => ({
    route_id: id,
    fibers: Array.from({ length: buffers * porBuffer }, (_, i) => ({
        number: (i % porBuffer) + 1, buffer: Math.floor(i / porBuffer) + 1, parent_buffer: null, connected: conectados.includes(i + 1),
    })),
});
const t96 = troncal(7, 8, 12, [2, 3, 13]);
const s = {};
let e = C.estadoInicial();
e = C.alternarTroncal(e, t96);
s.abre = e;
s.cierraTroncal = C.alternarTroncal(e, t96);
s.sinHilos = C.alternarTroncal(C.estadoInicial(), { route_id: 1, fibers: [] });
s.buffers96 = C.buffersDe(t96).length;
s.hilosPorBuffer = C.buffersDe(t96).map((b) => b.hilos.length);
s.libresTroncal = C.llevaPunta(t96, "troncal").hilos.length;
s.libresBuffer1 = C.llevaPunta(t96, "buffer", "-1").hilos.length;
s.libresBuffer2 = C.llevaPunta(t96, "buffer", "-2").hilos.map((h) => h.buffer + ":" + h.n);
s.hiloLibre = C.llevaPunta(t96, "hilo", "-1", 5).hilos;
s.hiloConectado = C.llevaPunta(t96, "hilo", "-1", 2).hilos;
s.hiloOtroBuffer = C.llevaPunta(t96, "hilo", "-2", 1).hilos;
s.atenuados = C.buffersDe(t96)[0].hilos.filter(C.hiloAtenuado).map((h) => h.n);
s.dom = [C.idPuertoDeDom("odf-port-in-123"), C.idPuertoDeDom("organizer-port-out-7"), C.idPuertoDeDom("rack-4"), C.idPuertoDeDom(null)];
s.tubos = [C.tuboDeClave("-3"), C.tuboDeClave("2-5"), C.tuboDeClave(null)];
s.alcances = [C.alcanceDeLleva(C.llevaPunta(t96, "troncal")), C.alcanceDeLleva(C.llevaPunta(t96, "buffer", "-2")), C.alcanceDeLleva(C.llevaPunta(t96, "hilo", "-1", 5))];
// #1992: cascada anclada al ducto
const v = { ancho: 1366, alto: 768 };
s.apertura = [C.aperturaDeDucto("derecha"), C.aperturaDeDucto("izquierda")];
s.posIzq = C.posicionAnclada({ x: 300, y: 200 }, "derecha", v);
s.posDer = C.posicionAnclada({ x: 1100, y: 200 }, "izquierda", v);
s.posBordeDer = C.posicionAnclada({ x: 1300, y: 200 }, "derecha", v);
s.posBordeIzq = C.posicionAnclada({ x: 20, y: 900 }, "izquierda", v);
s.posApilada = C.posicionAnclada({ x: 900, y: 500 }, "derecha", { ancho: 1024, alto: 700 });
s.pistas = [C.pistaDeDestino({ cabe: true, puertos: [{ estado: "libre", nombre: "3" }] }), C.pistaDeDestino({ cabe: false, mensaje: "No cabe: hay puertos ocupados en ese tramo." }), C.pistaDeDestino(null)];
s.jalon = [C.esJalon({ x: 0, y: 0 }, { x: 2, y: 2 }), C.esJalon({ x: 0, y: 0 }, { x: 10, y: 0 })];
s.anchos = [C.ANCHO_BANDERA, C.ANCHO_APILADA];
// #2020 — cable del ducto por su cable_id del puente, genérico («Troncal A»)
const trA = { route_id: "cable-7", text_node: "Troncal A", fibers: [], cable_id: 7, entrada_id: 3 };
s.cableDucto = C.cableDeLleva(C.llevaPunta(trA, "troncal"), null);
s.cableViejo = C.cableDeLleva({ route_id: "r1" }, { id: 5, cable_id: 9 });
s.cableNinguno = C.cableDeLleva({ route_id: "cable-7" }, null);
s.colorDucto = C.COLOR_LINEA_DUCTO;
// #2021 — hilo desde la forma real de la API (buffers por tubo) y caché de una carga
const resp = { cable_id: 7, total: 3, buffers: { 1: [{ id: 11, buffer: 1, numero: 1 }, { id: 12, buffer: 1, numero: 2 }], 2: [{ id: 21, buffer: 2, numero: 1 }] } };
s.hiloReal = [C.hiloDeRespuesta(resp, 1, 2)?.id, C.hiloDeRespuesta(resp, 2, 1)?.id, C.hiloDeRespuesta(resp, 2, 2), C.hiloDeRespuesta(null, 1, 1)];
let cargas = 0;
const cache = C.cacheHilos(async () => (cargas++, resp));
await Promise.all([cache.get(7), cache.get(7), cache.get(7)]);
s.cargasUnaVez = cargas;
cache.limpiar();
await cache.get(7);
s.cargasTrasLimpiar = cargas;
// #2037 — conectados por asignación u organizador, con buffers padre (1.1, 2.1 → buffers corridos 1 y 3)
const fib = [[1, 1], [1, 2], [2, 1], [2, 2]].flatMap(([p, b]) => [1, 2].map((n) => ({ parent_buffer: p, buffer: b, number: n, connected: true })));
const org = { organizadores: [{ id: 4, nombre: "ODF A" }], hilos: [{ buffer: 3, numero: 1, equipo_id: 4, puerto_id: 9, puerto: "P1" }, { buffer: 3, numero: 2, equipo_id: 4, puerto_id: null }] };
const marc = C.marcarHilos(fib, [{ tubo: 2, hilos_asignados: [2] }], org);
s.marcados = marc.map((f) => (f.connected ? 1 : 0));
s.destinos = [marc[4].destino, marc[5].destino, marc[3].destino];
// #2154 — estado de cada renglón de la bandera
s.estados = C.buffersDe({ fibers: marc }).flatMap((b) => b.hilos).map(C.estadoHilo);
s.lleva = C.llevaPunta({ fibers: marc }, "troncal").hilos.length;
s.rotulo = [C.rotuloOrganizador({ organizador: "ODF A", con_puerto: 1, sin_puerto: 2, libres: 3 }), C.rotuloOrganizador({ nombre: "x" })];
// #2036 — resumen del cable entero y líneas de la previsualización
s.resumenCable = C.textoResumenCable("Troncal A", C.resumenCable({ fibers: marc }));
s.resumenSinTrazo = C.textoResumenCable("Cable B", C.resumenCable({ fibers: [] }, { total: 24, usados: 4 }));
s.lineasPrevia = C.lineasPrevia({ buffers: [{ buffer: 1, hilos: 11, hilo_desde: 2, hilo_hasta: 12, puerto_desde: "1", puerto_hasta: "11" }, { buffer: 2, hilos: 1, hilo_desde: 1, hilo_hasta: 1, puerto_desde: "12", puerto_hasta: "12" }] });
s.ofrece = [C.ofreceCompletos({ cabe: false, completos: { buffers: 2 } }), C.ofreceCompletos({ cabe: false, completos: { buffers: 0 } }), C.ofreceCompletos({ cabe: true, completos: { buffers: 2 } }), C.ofreceCompletos(null)];
console.log(JSON.stringify(s));
