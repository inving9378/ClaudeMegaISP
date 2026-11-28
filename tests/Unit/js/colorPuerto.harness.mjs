// #1337 — corre la función REAL getColorFromPort (resources/js/composables/useMapConnections.js)
// en Node con datos sintéticos y escribe el resultado en JSON. La usa
// tests/Unit/MapasViejoColorHeredadoTest.php. Uso: node colorPuerto.harness.mjs <raíz del repo>
//
// useMapConnections la comparten el módulo Mapas viejo (modelos Map*) y el Mapa de Red
// (modelos MapaRed*): es lo que lee el color GUARDADO del hilo para pintar cada puerto.
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;

registerHooks({
    resolve(specifier, context, nextResolve) {
        // useNodeMap arrastra Leaflet y el estado del mapa; para el color solo hace falta que exista.
        if (specifier === "./useNodeMap") {
            return {
                url: "data:text/javascript,export const sincronizeRoutes = () => {};",
                shortCircuit: true,
            };
        }
        // Webpack resuelve imports relativos sin extensión; Node no.
        if (specifier.startsWith(".") && path.extname(specifier) === "") {
            return nextResolve(`${specifier}.js`, context);
        }
        return nextResolve(specifier, context);
    },
    load(url, context, nextLoad) {
        // El bundle (webpack) importa JSON sin atributos; aquí se sirve como módulo.
        if (url.startsWith(recursos) && url.endsWith(".json")) {
            const json = readFileSync(fileURLToPath(url), "utf8");
            return { format: "module", source: `export default ${json};`, shortCircuit: true };
        }
        if (url.startsWith(recursos) && url.endsWith(".js")) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});

const mc = await import(
    pathToFileURL(path.join(raiz, "resources/js/composables/useMapConnections.js")).href
);

const MODELOS = {
    viejo: ["App\\Models\\MapDevicePort", "App\\Models\\MapFiber"],
    red: ["App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort", "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedFiber"],
};

// Hilos sintéticos tal como quedan guardados en la base.
const HILOS = {
    indigo_guardado: { color: "indigo-11", buffer: 1, number: 12 },
    cyan_nuevo: { color: "cyan-11", buffer: 1, number: 12 },
    azul: { color: "blue-7", buffer: 1, number: 1 },
    sin_color: { color: null, buffer: 1, number: 3 },
    desconocido: { color: "magenta-3", buffer: 1, number: 4 },
    tubo_13: { color: "indigo-11", buffer: 13, number: 12 },
};

let id = 0;
const conexiones = [];
const puertos = {};
for (const [modulo, [tipoPuerto, tipoHilo]] of Object.entries(MODELOS)) {
    for (const [nombre, datos] of Object.entries(HILOS)) {
        const puerto = { id: ++id, model_type: tipoPuerto };
        const hilo = { id: ++id, model_type: tipoHilo, current_input: null, ...datos };
        conexiones.push({
            connection_type: "fiber-to-port",
            from_id: puerto.id,
            from_type: tipoPuerto,
            to_id: hilo.id,
            to_type: tipoHilo,
            to_input: null,
            from: puerto,
            to: hilo,
        });
        puertos[`${modulo}.${nombre}`] = puerto;
    }
}
mc.connections.value = conexiones;

const salida = {};
for (const [clave, puerto] of Object.entries(puertos)) {
    salida[clave] = mc.getColorFromPort(puerto);
}
salida["viejo.sin_conexion"] = mc.getColorFromPort({ id: 99999, model_type: MODELOS.viejo[0] });

process.stdout.write(JSON.stringify(salida));
