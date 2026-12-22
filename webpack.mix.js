require("dotenv").config();
const mix = require("laravel-mix");
const webpack = require("webpack");
const path = require("path");

mix.webpackConfig({
    plugins: [
        new webpack.DefinePlugin({
            __VUE_OPTIONS_API__: false,
            __VUE_PROD_DEVTOOLS__: false,
        }),
    ],
});
// #2059: caché persistente del empaquetador, SOLO con MIX_CACHE=1 (la pone quien compila en dev;
// `npm run prod` de producción no la define). Directorio propio por checkout: node_modules puede ser
// un enlace compartido entre worktrees. Apagar: MIX_CACHE=0. Borrar: rm -rf .webpack-cache
if (process.env.MIX_CACHE === "1") {
    mix.webpackConfig({
        cache: {
            type: "filesystem",
            cacheDirectory: path.resolve(__dirname, ".webpack-cache"),
            buildDependencies: {
                config: [__filename, path.resolve(__dirname, "package-lock.json")],
            },
        },
    });
}
// #2059: tiempos por etapa, solo al medir (deploy/circuito/medicion/medir-build.sh).
if (process.env.MIX_PROFILE) {
    const PerfilWebpack = require("./deploy/circuito/medicion/perfil-webpack");
    mix.webpackConfig({ plugins: [new PerfilWebpack(process.env.MIX_PROFILE)] });
}
if (mix.inProduction()) {
    mix.version()
        .sourceMaps(false)
        .options({
            terser: {
                terserOptions: {
                    compress: {
                        drop_console: true,
                    },
                },
            },
        });
}

// #9990491: publicación atómica del bundle JS. `deploy/circuito/npm-build.sh` compila a un
// staging DENTRO de public/ (env MIX_JS_STAGE_DIR) y hace el swap sólo si el build terminó OK,
// para que ninguna carga en curso reciba app.js/chunks a medio escribir durante un rebuild.
// Sin la env (build manual con `npm run dev`/`watch`), el destino es EXACTAMENTE el de siempre.
const jsStage = process.env.MIX_JS_STAGE_DIR;
const jsOut = jsStage ? `public/${jsStage}/js` : "public/js";

// Archivos de cada módulo (resources/js/registro/): van a public/js/modulos/ con una huella del contenido
// en el nombre. Una sesión abierta con el app.js anterior sigue pidiendo los suyos, que siguen en el disco;
// así nunca se mezcla un app.js viejo con el archivo nuevo de un módulo. Los que ningún build ha vuelto
// a producir en 7 días se borran al terminar el build (LimpiarModulosViejos).
const jsModulos = `${jsStage ? `${jsStage}/js` : "js"}/modulos`;
mix.webpackConfig({ output: { chunkFilename: `${jsModulos}/[name].[contenthash:8].js` } });

class LimpiarModulosViejos {
    apply(compiler) {
        compiler.hooks.done.tap("LimpiarModulosViejos", (stats) => {
            if (stats.hasErrors()) return;
            const fs = require("fs");
            const dir = path.resolve(__dirname, "public/js/modulos");
            if (!fs.existsSync(dir)) return;
            const actuales = new Set(stats.compilation.getAssets().map((a) => path.basename(a.name.split("?")[0])));
            const limite = Date.now() - 7 * 24 * 3600 * 1000;
            for (const nombre of fs.readdirSync(dir)) {
                const archivo = path.join(dir, nombre);
                try {
                    if (!actuales.has(nombre) && fs.statSync(archivo).mtimeMs < limite) fs.unlinkSync(archivo);
                } catch (e) { /* otro build lo borró primero */ }
            }
        });
    }
}
mix.webpackConfig({ plugins: [new LimpiarModulosViejos()] });

mix.js("resources/js/app.js", jsOut)
    .js("resources/js/portal-flotas.js", jsOut) // #652: paquete ligero del portal (Mis vehículos), sin app.js
    .vue()
    .sass("resources/sass/app.scss", "public/css")
    .version();

// UMD (no ESM) — este archivo se sirve como <script src> plano (Portal de Colaborador, sin build
// propio); el build "chart.js" a secas es ESM puro (import/export) y revienta como script clásico.
mix.copy("node_modules/chart.js/dist/chart.umd.min.js", "public/chart.js/chart.js");
