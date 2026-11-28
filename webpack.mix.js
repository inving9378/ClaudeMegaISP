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

mix.js("resources/js/app.js", jsOut)
    .js("resources/js/portal-flotas.js", jsOut) // #652: paquete ligero del portal (Mis vehículos), sin app.js
    .vue()
    .sass("resources/sass/app.scss", "public/css")
    .version();

// UMD (no ESM) — este archivo se sirve como <script src> plano (Portal de Colaborador, sin build
// propio); el build "chart.js" a secas es ESM puro (import/export) y revienta como script clásico.
mix.copy("node_modules/chart.js/dist/chart.umd.min.js", "public/chart.js/chart.js");
