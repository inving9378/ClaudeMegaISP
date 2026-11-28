// #2054 — corre la regla REAL del número del puerto (resources/js/components/module/mapared/helper/
// numeroPuerto.js) con puertos genéricos y escribe los resultados en JSON. La usa
// tests/Unit/MapaRedNumeroPuertoJsTest.php. Uso: node numeroPuerto.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const fuente = readFileSync(path.join(raiz, "resources/js/components/module/mapared/helper/numeroPuerto.js"), "utf8");
const h = await import(`data:text/javascript;base64,${Buffer.from(fuente).toString("base64")}`);

// [nombre, ancho, alto, texto, letra de zona, hueco con la fila de abajo]
const puertos = [
    ["odf_grande", 44, 44, "54", 0, 5],
    ["odf_chico", 30, 26, "96", 0, 5],
    ["switch", 36, 30, "03", 0, 5],
    ["lc", 25.2, 30, "54", 0, 5],
    ["tres_cifras", 36, 32, "144", 0, 5],
    ["olt", 36, 40, "0/00", 0, 2],
    ["olt_chico_zona", 36, 30, "0/00", 7.5, 2],
    ["olt_angosto", 27.8, 30, "15/15", 6.5, 2],
];

const casos = puertos.map(([nombre, ancho, alto, texto, zona, hueco]) => {
    const n = h.numeroEnPuerto({ ancho, alto, texto, zona });
    const puerto = { x: ancho / 2, y: alto / 2, medioAncho: ancho / 2, medioAlto: alto / 2 };
    const abajo = h.puntoDeBorde(puerto);
    const pestana = { ...abajo, ...h.medidaPestana(alto, hueco) };
    const punto = h.puntoDeLlegada(pestana);
    // El número del puerto de la fila de abajo (el que más arriba empieza: sin lámpara ni zona), en coordenadas de este.
    const vecino = h.numeroEnPuerto({ ancho, alto, texto, lampara: false });
    const llegadas = ["abajo", "arriba", "izq", "der"].map((lado) => ({ lado, ...h.puntoDeBorde(puerto, lado) }));
    return {
        nombre, ancho, alto, texto, numero: n, lampara: h.rectLampara(ancho), pestana, punto, llegadas,
        trazo: h.trazoPestana(pestana),
        vecinoArriba: alto + hueco + vecino.caja.y,
    };
});

const p = { x: 100, y: 100, medioAncho: 18, medioAlto: 15 };
process.stdout.write(JSON.stringify({
    casos,
    desde: {
        abajo: h.bordeHacia(p, { x: 110, y: 300 }),
        arriba: h.bordeHacia(p, { x: 90, y: -50 }),
        izq: h.bordeHacia(p, { x: -200, y: 110 }),
        der: h.bordeHacia(p, { x: 400, y: 90 }),
        mismo: h.bordeHacia(p, { x: 100, y: 100 }),
    },
}));
