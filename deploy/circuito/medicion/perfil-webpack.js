// #2059 — tiempos por etapa del empaquetador. Solo se carga con MIX_PROFILE=<archivo>
// (ver webpack.mix.js y medir-build.sh); sin la variable no existe en la compilación.
const fs = require("fs");

module.exports = class PerfilWebpack {
    constructor(archivo) {
        this.archivo = archivo;
    }

    apply(compiler) {
        const t0 = Date.now();
        const marca = (etapa) =>
            fs.appendFileSync(
                this.archivo,
                `${((Date.now() - t0) / 1000).toFixed(1)}s\tuptime=${process.uptime().toFixed(1)}s\t${etapa}\n`
            );

        marca("plugin cargado (uptime = arranque de Mix + configuración)");
        compiler.hooks.make.tap("Perfil", () => marca("inicio: compilar módulos"));
        compiler.hooks.thisCompilation.tap("Perfil", (compilation) => {
            let ultimoSass = null;
            compilation.hooks.succeedModule.tap("Perfil", (m) => {
                if (/\.scss/.test(m.identifier())) ultimoSass = process.uptime().toFixed(1);
            });
            compilation.hooks.finishModules.tap("Perfil", () => {
                marca(`fin: compilar módulos (último Sass en uptime=${ultimoSass || "caché"}s)`);
            });
            compilation.hooks.seal.tap("Perfil", () => marca("inicio: armar pedazos y generar código"));
            const Wp = compiler.webpack.Compilation;
            compilation.hooks.processAssets.tap(
                { name: "Perfil", stage: Wp.PROCESS_ASSETS_STAGE_OPTIMIZE_SIZE - 1 },
                () => marca("inicio: minificación")
            );
            compilation.hooks.processAssets.tap(
                { name: "Perfil", stage: Wp.PROCESS_ASSETS_STAGE_OPTIMIZE_SIZE + 1 },
                () => marca("fin: minificación")
            );
        });
        compiler.hooks.emit.tap("Perfil", () => marca("inicio: escritura"));
        compiler.hooks.afterEmit.tap("Perfil", () => marca("fin: escritura"));
        compiler.hooks.done.tap("Perfil", () => marca("compilación lista"));
        compiler.hooks.shutdown.tap("Perfil", () => marca("cierre (incluye guardar la caché)"));
    }
};
