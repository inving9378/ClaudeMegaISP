// #4127: Babel no debe convertir el UMD de Quasar en módulo ES (inyecta imports y rompe el panel).
import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { createRequire } from "node:module";

const require = createRequire(import.meta.url);
const babel = require("@babel/core");
const src = readFileSync("public/plugins/quasar/js/quasar.umd.prod.js", "utf8");
const mix = readFileSync("webpack.mix.js", "utf8");
const unambiguous = /mix\.babelConfig\(\{[^]*?sourceType:\s*"unambiguous"/.test(mix);

function transformar(sourceType) {
    const opts = {
        babelrc: false,
        configFile: false,
        presets: [[require.resolve("@babel/preset-env"), { modules: false, targets: { esmodules: true } }]],
        plugins: [[require.resolve("@babel/plugin-transform-runtime"), { helpers: true }]],
    };
    if (sourceType) opts.sourceType = sourceType;
    return babel.transformSync(src, opts).code;
}

test("webpack.mix.js declara sourceType unambiguous en el babelConfig", () => {
    assert.ok(unambiguous);
});

test("con unambiguous el UMD de Quasar sigue siendo script (sin import, con typeof exports)", () => {
    const out = transformar("unambiguous");
    assert.doesNotMatch(out, /^import /m);
    assert.match(out, /typeof exports/);
});

test("sin unambiguous (por defecto) Babel sí lo rompe: el arreglo es necesario", () => {
    assert.match(transformar(null), /^import /m);
});
