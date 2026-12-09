// #2453 — la franja de drops pinta cada banderita con el código ÚNICO de estado del cliente (helpers/clientStatus.js,
// item #488: el mismo del listado y la ficha), y la caja de servicio ya no pinta la tira vieja con la franja encendida.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { clientStatusToneClass } from "../../resources/js/helpers/clientStatus.js";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../${r}`, import.meta.url)), "utf8");
const franjaVue = leer("resources/js/components/module/mapared/components/configuration/FranjaDrops.vue");
const franjaJs = leer("resources/js/components/module/mapared/helper/franjaDrops.js");
const cajaServicio = leer("resources/js/components/module/mapared/components/configuration/ServiceBoxConfiguration.vue");
const scss = leer("resources/sass/app.scss");

test("los estados del cliente usan los tonos del sistema (listado y ficha)", () => {
    assert.equal(clientStatusToneClass("Activo"), "estado-tono--activo");
    assert.equal(clientStatusToneClass("Bloqueado"), "estado-tono--bloqueado");
    assert.equal(clientStatusToneClass("Inactivo"), "estado-tono--inactivo");
    assert.equal(clientStatusToneClass("Nuevo"), "estado-tono--nuevo");
    assert.equal(clientStatusToneClass("Cancelado"), "estado-tono--cancelado");
    assert.equal(clientStatusToneClass("Desinstalado"), "estado-tono--desinstalado");
    assert.equal(clientStatusToneClass("Otro"), "", "estado desconocido: sin tono (neutro)");
    for (const e of ["Activo", "Bloqueado", "Inactivo", "Nuevo", "Cancelado", "Desinstalado"]) {
        assert.match(scss, new RegExp(`"${e}":\\s*\\("client-`), `${e} está en $c3-filled-states`);
    }
});

test("la franja lee el estado del cliente y aplica su tono, sin colores propios", () => {
    assert.match(franjaJs, /estadoCliente = cliente\?\.estado/);
    assert.match(franjaVue, /import \{ clientStatusToneClass \} from "..\/..\/..\/..\/..\/helpers\/clientStatus"/);
    assert.match(franjaVue, /:class="\[`mr-fd__ban--\$\{b\.estado\}`, tonoDe\(b\)\]"/);
    assert.match(franjaVue, /\.mr-fd__ban--tono \{ background: var\(--estado-bg\)/);
});

test("con la franja encendida y la vista Banderas la caja de servicio no pinta la tira vieja del drop", () => {
    assert.match(cajaServicio, /!nuevaEnCharola &&/);
    assert.match(cajaServicio, /const franjaDrops = inject\("franjaDropsEnabled", false\)/);
    assert.match(cajaServicio, /<drop-out/, "el componente viejo sigue en el código (reversible)");
});
