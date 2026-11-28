// #2164 — corre el cálculo REAL de la bandeja de llegada (helper/bandejaLlegada.js) con un cable sintético
// y escribe los resultados en JSON. La usa tests/Unit/MapaRedBandejaLlegadaJsTest.php.
// Uso: node bandejaLlegada.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const fuente = readFileSync(path.join(raiz, "resources/js/components/module/mapared/helper/bandejaLlegada.js"), "utf8");
const h = await import(`data:text/javascript;base64,${Buffer.from(fuente).toString("base64")}`);

// Cable de 2 buffers de 12 hilos, entregado desordenado y agrupado por buffer como lo hace la API.
const grupo = (tubo) => Array.from({ length: 12 }, (_, i) => ({ id: tubo * 100 + i + 1, buffer: tubo, numero: i + 1 })).reverse();
const conexiones = [
    { tubo: 1, hilo: 2, puerto_id: 501, puerto: "1", origen: "lienzo", fusion_db: 0.1, fusion_estimada: true },
    { tubo: 1, hilo: 3, puerto_id: 512, puerto: "12", origen: "mapa", fusion_db: 0.45, fusion_estimada: false },
    { tubo: 2, hilo: 1, puerto_id: null, puerto: null, origen: "mapa" },
];
const color = (n) => `c${n}`;
const bandeja = h.buffersDeBandeja({ 2: grupo(2), 1: grupo(1) }, conexiones, color);
const [libre, puesto] = [bandeja[0].hilos[0], bandeja[0].hilos[1]];
const traseros = [{ id: 501, ocupado: true }, { id: 502, ocupado: false }];
const colocar = (hilo, puertoId) => h.colocarEnPuerto({ hilo, puertoId, traseros, cableId: 7, entradaId: 3, equipoId: 9 });

// #2175: buffer completo en una fila de doce.
const ids = Array.from({ length: 30 }, (_, i) => 600 + i + 1).reverse();
const filas = h.filasDeTraseros(ids);
const todos = (ocupado = 0) => ids.map((id) => ({ id, ocupado: id === ocupado }));
const limpio = h.buffersDeBandeja({ 3: grupo(3) }, [], color)[0];
const enFila = (buffer, n, tr = todos()) => h.colocarEnFila({ buffer, fila: filas[n - 1], traseros: tr, cableId: 7, entradaId: 3, equipoId: 9 });
const puestosFila = h.buffersDeBandeja({ 3: grupo(3) }, [1, 2, 3].map((n) => ({ tubo: 3, hilo: n, puerto_id: n === 3 ? 630 : 600 + n, puerto: String(n), origen: "lienzo" })), color);
const caja = (col, fila, alto = 24) => ({ left: 200 + col * 20, right: 218 + col * 20, top: 100 + fila * alto, bottom: 116 + fila * alto });
const renglon = (n, fila, alto, desde = 0) => ({ n, cajas: Array.from({ length: 12 }, (_, i) => caja(desde + i, fila, alto)) });

// #2179: la captura se aplica a la respuesta de ducto-lineas sin tocar la original.
const lineas = { traseros, cables: [{ cable_id: 7, conexiones }, { cable_id: 8, conexiones: [] }] };
const conCaptura = h.conFusion({ ...lineas, cables: lineas.cables.map((c) => ({ ...c, conexiones: c.conexiones.map((k, i) => ({ ...k, hilo_id: 100 + i })) })) }, 100, 0.45);

console.log(JSON.stringify({
    captura: [conCaptura.cables[0].conexiones.map((k) => [k.hilo_id, k.fusion_db ?? null, k.fusion_estimada ?? null]), conexiones[0].fusion_db, conexiones[0].fusion_estimada, conCaptura.traseros.length],
    filas: filas.map((f) => [f.n, f.puertoIds.length, f.puertoIds[0]]),
    fila: enFila(limpio, 2),
    filaOcupada: enFila(limpio, 2, todos(620)),
    filaCorta: enFila(limpio, 3),
    filaBufferPuesto: enFila(puestosFila[0], 2),
    filaSinBuffer: enFila(null, 1),
    lote: h.pendientesDeLote({ pares: [1, 2, 3].map((n) => ({ hilo_id: 300 + n, puerto_id: 600 + n })) }, puestosFila),
    etiquetas: h.lugaresDeFilas([renglon(1, 0), renglon(2, 1)]),
    etiquetasJuntas: h.lugaresDeFilas([renglon(1, 0, 16), renglon(2, 1, 16)]),
    etiquetasApretadas: h.lugaresDeFilas([1, 2, 3, 4].map((n) => renglon(n, n - 1, 9.6))),
    // Dos filas en el mismo renglón (24 columnas): solo la que lo empieza; sin su primer puerto a la vista, ninguna.
    etiquetasAnchas: h.lugaresDeFilas([renglon(1, 0), renglon(2, 0, 24, 12)]).map((f) => f.n),
    etiquetasSinPuerto: h.lugaresDeFilas([{ n: 1, cajas: [null, caja(1, 0)] }, { n: 2, cajas: [caja(0, 1), caja(1, 2)] }]),

    fusiones: [h.sumaFusiones(bandeja), h.textoSumaFusiones(h.sumaFusiones(bandeja)), h.textoSumaFusiones(h.sumaFusiones([]))],
    leer: ["0,256", " 0 ", "", "-0.1", "5.01", "abc"].map((t) => h.leerFusion(t)),

    titulo: h.tituloHilos(2),
    resumen: bandeja.map((b) => [b.tubo, b.hex, b.hilos.length, b.colocados]),
    orden: bandeja[0].hilos.map((x) => x.numero),
    libre,
    puesto,
    delMapa: bandeja[0].hilos[2],
    sinRegistro: bandeja[1].hilos[0],
    vacia: h.buffersDeBandeja(undefined, undefined),
    colocar: colocar(libre, 502),
    ocupado: colocar(libre, 501),
    frontal: colocar(libre, 999),
    yaColocado: colocar(puesto, 502),
    sinHilo: colocar(null, 502),
    lugar: [
        h.posicionBandeja({ left: 100, right: 500, top: 200 }, { ancho: 1366, alto: 900 }),
        h.posicionBandeja({ left: 700, right: 1300, top: 700 }, { ancho: 1366, alto: 900 }),
        h.posicionBandeja({ left: 50, right: 1340, top: 10 }, { ancho: 1366, alto: 900 }),
        h.posicionBandeja(undefined, { ancho: 1920, alto: 1000 }),
    ],
}));
