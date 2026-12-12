// Mapa de red: cada nombre que un componente importa de un helper propio (.js) existe en ese helper.
// Origen: al rebasar #2682 se perdió `getCoberturaWifi` de helper/cobertura-request.js; la compilación solo lo avisaba
// y la capa «Cobertura Wi-Fi» tronaba al encenderla. Lectura de texto, sin compilar ni importar.
import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";

const RAIZ = path.resolve("resources/js/components/module/mapared");

const archivos = (dir) =>
    fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
        const p = path.join(dir, e.name);
        if (e.isDirectory()) return archivos(p);
        return /\.(vue|js)$/.test(e.name) && !/\.test\.m?js$/.test(e.name) ? [p] : [];
    });

const exportados = (codigo) => {
    const nombres = new Set();
    for (const m of codigo.matchAll(/export\s+(?:async\s+)?(?:const|let|var|function\*?|class)\s+([A-Za-z_$][\w$]*)/g)) nombres.add(m[1]);
    for (const m of codigo.matchAll(/export\s*\{([^}]*)\}/g)) {
        for (const parte of m[1].split(",")) {
            const n = parte.trim().split(/\s+as\s+/).pop();
            if (n) nombres.add(n);
        }
    }
    return nombres;
};

test("los imports con nombre de helpers propios del Mapa de red existen", () => {
    const faltan = [];
    for (const archivo of archivos(RAIZ)) {
        const codigo = fs.readFileSync(archivo, "utf8");
        for (const m of codigo.matchAll(/import\s*\{([^}]*)\}\s*from\s*["'](\.{1,2}\/[^"']+)["']/g)) {
            let destino = path.resolve(path.dirname(archivo), m[2]);
            if (!destino.endsWith(".js")) destino += ".js";
            // Solo helpers del propio módulo; .vue, Quasar UMD y otros módulos quedan fuera de esta prueba.
            if (!destino.startsWith(RAIZ + path.sep) || !fs.existsSync(destino)) continue;
            const hay = exportados(fs.readFileSync(destino, "utf8"));
            for (const parte of m[1].split(",")) {
                const nombre = parte.trim().split(/\s+as\s+/)[0];
                if (nombre && !hay.has(nombre)) faltan.push(`${path.relative(RAIZ, archivo)}: ${nombre} ← ${m[2]}`);
            }
        }
    }
    assert.deepEqual(faltan, []);
});
