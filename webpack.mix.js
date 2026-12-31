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

// #3434: el calendario (@vuepic/vue-datepicker + date-fns) y Leaflet ya no van en app.js, pero varios módulos
// los importan. Sin esto cada módulo guardaría su propia copia y una página que usa dos (Pagos: su módulo y el
// campo de fecha del formulario) la bajaría dos veces. Así cada librería queda en un archivo compartido
// (js/modulos/calendario|leaflet.<huella>.js) que baja solo con los módulos que la usan. El reparto general
// (lo demás que comparten 2+ módulos) lo hace el grupo `compartidos` (#3437).
const libreriaCompartida = (name, test) => ({ name, test, chunks: "async", enforce: true, priority: 10 });
mix.webpackConfig({
    optimization: {
        splitChunks: {
            cacheGroups: {
                calendario: libreriaCompartida("calendario", /[\\/]node_modules[\\/](@vuepic[\\/]vue-datepicker|date-fns)[\\/]/),
                leaflet: libreriaCompartida("leaflet", /[\\/]node_modules[\\/](leaflet|leaflet\.awesome-markers|leaflet-mouse-position|leaflet-control-geocoder)[\\/]/),
                // #3437: Mix apaga el reparto automático (default:false); sin esto cada módulo lleva su propia copia de
                // lo que otros también usan (fullcalendar en 4 módulos, jsPDF en 2…). Solo fragmentos asíncronos:
                // lo que 2+ archivos de módulo comparten (≥30 KB) sale a un archivo común que baja una sola vez.
                // No toca app.js ni el entry portal-flotas (chunks:"async").
                compartidos: { chunks: "async", minChunks: 2, minSize: 30000, priority: 5, reuseExistingChunk: true },
            },
        },
    },
});

// #3435: una sola copia de jQuery. El layout carga la suelta (assets/libs/jquery, 3.6.0) ANTES de app.js y todo
// `require("jquery")` (bootstrap.js, toastr) la usa. Antes app.js traía además la 3.7.1 de npm, que el layout
// reemplazaba en window.$ al cargar la suelta después: 85 KB repetidos en cada página.
mix.webpackConfig({ externals: { jquery: "jQuery" } });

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

// #3438: navegadores modernos (esmodules: Chrome 61+, Safari 10.1+, Firefox 60+) en vez de ES5 forzado
// (default de Mix: forceAllTransforms). Los auxiliares de Babel (async/await, etc.) se importan de
// @babel/runtime en vez de copiarse en cada archivo (helpers:true). Mix deduplica preset/plugin por nombre.
mix.babelConfig({
    sourceType: "unambiguous", // UMD de Quasar (<script> plano): sin esto Babel lo trata como ES e inyecta imports
    presets: [["@babel/preset-env", { modules: false, targets: { esmodules: true } }]],
    plugins: [["@babel/plugin-transform-runtime", { helpers: true }]],
});

mix.js("resources/js/app.js", jsOut)
    .js("resources/js/portal-flotas.js", jsOut) // #652: paquete ligero del portal (Mis vehículos), sin app.js
    .vue()
    .sass("resources/sass/app.scss", "public/css")
    .version();

// UMD (no ESM) — este archivo se sirve como <script src> plano (Portal de Colaborador, sin build
// propio); el build "chart.js" a secas es ESM puro (import/export) y revienta como script clásico.
mix.copy("node_modules/chart.js/dist/chart.umd.min.js", "public/chart.js/chart.js");
