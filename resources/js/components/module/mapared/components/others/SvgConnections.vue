<template>
    <svg class="map-connections-overlay" width="100%" height="100%">
        <!-- #1526 (de #1520) — cables del diseño en pocos <path>: un contorno para todos y un trazo + puntos por color.
             El hit-test solo identifica el cable; la selección es la de M-S9 (seleccionar → barra Editar/Eliminar). -->
        <g
            v-if="props.pasillos"
            class="mr-cable"
            :class="{ 'map-connection-dim': activo }"
            @mousemove="moverSobreCables"
            @mouseleave="resaltar(null)"
            @click.stop="clicCable"
            @contextmenu.prevent="menuCable"
        >
            <path :d="grupos.contorno" class="mr-cable__contorno" />
            <path v-for="g in grupos.porColor" :key="'t-' + g.color" :d="g.d" class="mr-cable__trazo" :stroke="g.color" />
            <!-- #2054: pestaña bajo el borde del puerto, con el color del cable -->
            <path v-for="g in grupos.porColor" :key="'e-' + g.color" :d="g.pestanas" class="mr-cable__pestana" :fill="g.color" />
            <path :d="grupos.puntos" class="mr-cable__puntos-borde" />
            <path v-for="g in grupos.porColor" :key="'p-' + g.color" :d="g.puntos" class="mr-cable__puntos" :stroke="g.color" />
        </g>
        <!-- #1898: rutas fijas (puertos encendidos). Un solo path animado por CSS; se recalcula solo al encender/apagar. -->
        <!-- #2218: un trazo por color de conector (verde APC, azul UPC, neutro) con su texto -->
        <g v-for="f in (props.pasillos ? fijas : [])" :key="'fija-' + f.conector" class="mr-cable mr-cable--fija" :data-conector="f.conector" pointer-events="none">
            <path :d="f.d" class="mr-cable__contorno" />
            <path :d="f.d" class="mr-cable__trazo" :style="{ stroke: f.tono }" />
            <path :d="f.d" class="mr-cable__hormigas" />
        </g>
        <!-- #2263: donde la ruta encendida junta APC con UPC, el trazo va a dos colores y con su marca. -->
        <g v-for="m in (props.pasillos ? mezclas : [])" :key="'mezcla-' + m.clave" class="mr-cable mr-mezcla" data-mezcla pointer-events="none">
            <path :d="m.d" class="mr-cable__contorno" />
            <path :d="m.d" class="mr-cable__trazo" :stroke="colorRuta('apc')" />
            <path :d="m.d" class="mr-cable__trazo mr-mezcla__upc" :stroke="colorRuta('upc')" />
        </g>
        <!-- Las marcas van después de todos los trazos: así ninguno las tacha. -->
        <g v-for="m in (props.pasillos ? mezclas.filter((x) => x.medio) : [])" :key="'marca-' + m.clave" :transform="`translate(${m.medio.x} ${m.medio.y})`" pointer-events="none">
            <rect x="-34" y="-9" width="68" height="18" rx="9" class="mr-mezcla__fondo" />
            <text y="4" text-anchor="middle" class="mr-mezcla__texto">{{ TEXTO_MEZCLA }}</text>
        </g>
        <g v-if="props.pasillos && capaSel?.pathPasillo" class="mr-cable mr-cable--sel" pointer-events="none">
            <path :d="capaSel.pathPasillo" class="mr-cable__contorno" />
            <path :d="capaSel.pathPasillo" class="mr-cable__trazo" stroke="#ffb300" />
            <!-- #1613: «camino de hormigas» sobre la conexión que se está viendo (recién creada, seleccionada o
                 bajo el cursor), del origen al destino. Un solo path: no carga el lienzo. -->
            <path :d="capaSel.pathPasillo" class="mr-cable__hormigas" />
            <path :d="capaSel.pestanasPasillo" class="mr-cable__pestana" :fill="capaSel.colorTubo" />
            <path :d="puntosDe(capaSel)" class="mr-cable__puntos-borde" />
            <path :d="puntosDe(capaSel)" class="mr-cable__puntos" :stroke="capaSel.colorTubo" />
        </g>
        <g v-if="props.pasillos" class="mr-cable mr-cable--multi" pointer-events="none">
            <template v-for="c in multi" :key="'multi-' + c.id">
                <path v-if="c.pathPasillo" :d="c.pathPasillo" class="mr-cable__contorno" />
                <path v-if="c.pathPasillo" :d="c.pathPasillo" class="mr-cable__trazo mr-cable__trazo--multi" />
            </template>
        </g>
        <path
            v-if="!props.pasillos"
            v-for="conn in connections"
            :key="'connection-' + conn.id"
            :d="(props.rejilla && conn.pathGrid) || conn.path"
            class="map-connection animate-fade-in"
            tabindex="0"
            :class="{
                'map-connection-hl': activo === conn,
                'map-connection-dim': activo && activo !== conn,
                'map-connection-destroy': hasEdit && conn.id !== null,
                'map-connection-sel': seleccionada === conn,
                'map-connection-multi': multi.includes(conn),
                green: conn.id === null,
            }"
            @mouseenter="resaltar(conn)"
            @mouseleave="resaltar(null)"
            @focus="resaltar(conn)"
            @blur="resaltar(null)"
            @click.stop="seleccionar(conn, $event)"
            @contextmenu.prevent="openForm(conn)"
            v-show="conn.visible"
        />
    </svg>

    <form-junction
        :object="currentConnection?.data ?? null"
        :show="showJunction"
        @hide="showJunction = false"
        @save="onSave"
    />

    <form-zone
        :object="currentConnection ?? null"
        :show="showZone"
        @hide="showZone = false"
        @save="onSave"
    />
    <Teleport to="body">
        <div v-if="avisoRutasFijas" class="mr-ruta-aviso" @click="avisoRutasFijas = null">{{ avisoRutasFijas }}</div>
        <div
            v-if="barra"
            class="conn-barra"
            :style="{ left: barra.x + 'px', top: barra.y + 'px' }"
            @click.stop
            @contextmenu.prevent.stop
        >
            <template v-if="barra.tipo === 'linea'">
                <button type="button" @click="editarSeleccionada">
                    <i class="fa fa-pen"></i> Editar
                </button>
                <button type="button" class="peligro" @click="eliminarSeleccionada">
                    <i class="fa fa-trash"></i> Eliminar
                </button>
            </template>
            <button v-else-if="barra.tipo === 'varias'" type="button" class="peligro" @click="quitarSeleccionadas">
                <i class="fa fa-trash"></i> Quitar seleccionadas ({{ multi.length }})
            </button>
            <button v-else type="button" class="peligro" @click="quitarDePuerto">
                <i class="fa fa-unlink"></i> Quitar conexión
            </button>
        </div>
    </Teleport>
</template>

<script setup>
import Swal from "sweetalert2";
import {
    destroyConnection,
    quitarConexiones,
    restaurarConexiones,
    restoreConnection,
    saveConnection,
} from "../../helper/connections-request";
import { message } from "../../../../../helpers/toastMsg";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import FormJunction from "../devices/FormJunction.vue";
import FormZone from "../devices/FormZone.vue";
import { computed, ref, onMounted, onBeforeUnmount } from "vue";
import { conexionesFijas } from "../../helper/rutasFijas";
import { rutasFijas, avisoRutasFijas, puertoEncendido, conectorDePuerto } from "../../../../../composables/useRutasFijas";
import { colorRuta, puertoDeElemento, hayMezcla, puntoMedio, TEXTO_MEZCLA } from "../../helper/trazoSite";
import { savePortDevice } from "../../helper/devices-request";
import {
    connections,
    conexionNueva,
    quitarConexionOptimista,
    restaurarConexion,
} from "../../../../../composables/useMapConnections";

defineOptions({
    name: "AvaiablesRoutesComponent",
});

const props = defineProps({
    hasEdit: Boolean,
    // Dibujo ortogonal por canaletas + resaltado (Site y Rack)
    rejilla: Boolean,
    // #1432: trazo del diseño (por debajo del puerto, pasillos entre racks) — solo el lienzo del Site
    pasillos: Boolean,
    // Site al que pertenecen las conexiones: habilita «Quitar seleccionadas» (selección múltiple)
    siteId: { type: [Number, String], default: null },
});

const activo = ref(null);
const resaltar = (conn) => {
    if (!props.rejilla) return;
    [activo.value?.from_element, activo.value?.to_element].forEach((id) =>
        id && document.getElementById(id)?.classList.remove("puerto-hl")
    );
    activo.value = conn;
    [conn?.from_element, conn?.to_element].forEach((id) =>
        id && document.getElementById(id)?.classList.add("puerto-hl")
    );
};

const emits = defineEmits(["removed"]);


const showJunction = ref(false);
const showZone = ref(false);
const currentConnection = ref(null);

// Selección de línea (F3a de #1455): clic selecciona y muestra la barra flotante
// Editar/Eliminar; Supr elimina la seleccionada; clic derecho en un puerto
// con conexión ofrece «Quitar conexión». Eliminar va sin confirmación (el
// Deshacer llega en F3b). Misma regla de edición que ya usa el mapa (hasEdit).
const seleccionada = ref(null);
const barra = ref(null); // {tipo:'linea'|'puerto', x, y, conn}

const multi = ref([]); // selección múltiple (Ctrl/Cmd+clic)

const cerrarBarra = () => {
    barra.value = null;
    seleccionada.value = null;
    multi.value = [];
};

const seleccionar = (conn, ev) => {
    currentConnection.value = conn;
    if (!props.hasEdit || conn.id === null) {
        cerrarBarra();
        return;
    }
    if ((ev.ctrlKey || ev.metaKey) && props.siteId) {
        if (!multi.value.length && seleccionada.value) multi.value = [seleccionada.value];
        multi.value = multi.value.includes(conn) ? multi.value.filter((c) => c !== conn) : [...multi.value, conn];
        const pos = { x: ev.clientX + 8, y: ev.clientY + 8 };
        if (multi.value.length >= 2) {
            seleccionada.value = null;
            barra.value = { tipo: "varias", ...pos };
        } else if (multi.value.length === 1) {
            seleccionada.value = multi.value[0];
            barra.value = { tipo: "linea", ...pos, conn: multi.value[0] };
            multi.value = [];
        } else cerrarBarra();
        return;
    }
    multi.value = [];
    seleccionada.value = conn;
    barra.value = { tipo: "linea", x: ev.clientX + 8, y: ev.clientY + 8, conn };
};

// Quitar varias a la vez: confirmación con el número, Deshacer de 6 s con los mismos ids (endpoints de #1474).
const quitarSeleccionadas = async () => {
    const lista = multi.value.filter((c) => c.id != null);
    cerrarBarra();
    if (!props.hasEdit || !props.siteId || lista.length < 2) return;
    const ids = lista.map((c) => c.id);
    const ok = await Swal.fire({
        icon: "warning", title: `Se quitarán ${ids.length} conexiones`, showCancelButton: true,
        confirmButtonText: `Quitar ${ids.length}`, cancelButtonText: "Cancelar",
    });
    if (!ok.isConfirmed) return;
    const quitadas = ids.map((id) => quitarConexionOptimista(id)).filter(Boolean);
    const result = await quitarConexiones(props.siteId, ids);
    if (!result) {
        [...quitadas].reverse().forEach(restaurarConexion);
        return message("No se han podido quitar las conexiones; las líneas volvieron", "error");
    }
    emits("removed", result);
    const r = await Swal.fire({
        toast: true, position: "top-end", icon: "success", text: `${ids.length} conexiones quitadas`,
        showConfirmButton: true, confirmButtonText: "Deshacer", timer: 6000, timerProgressBar: true,
    });
    if (!r.isConfirmed) return;
    let conflicto = null;
    const vuelta = await restaurarConexiones(props.siteId, ids, (aviso, cambio) => (conflicto = { aviso, cambio }));
    if (!vuelta) {
        if (conflicto?.cambio) emits("removed", conflicto.cambio);
        return message(conflicto?.aviso ?? "Ya no se puede deshacer esta eliminación", "error");
    }
    emits("removed", vuelta);
    message(vuelta.rechazadas ? "Algunas conexiones no se pudieron restaurar" : "Conexiones restauradas", vuelta.rechazadas ? "warning" : "success");
};

const editarSeleccionada = () => {
    const conn = barra.value?.conn;
    barra.value = null;
    if (conn) openForm(conn);
};

const eliminarSeleccionada = async () => {
    const conn = barra.value?.conn ?? seleccionada.value;
    cerrarBarra();
    if (conn) await destroy(conn);
};

const quitarDePuerto = async () => {
    const conn = barra.value?.conn;
    cerrarBarra();
    if (conn) await destroy(conn);
};

const enCampoDeTexto = (el) =>
    el && (/^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) || el.isContentEditable);

const onKeydown = (ev) => {
    if (ev.key === "Escape") return cerrarBarra();
    if (ev.key !== "Delete" || !props.hasEdit || !seleccionada.value) return;
    if (enCampoDeTexto(ev.target)) return;
    ev.preventDefault();
    eliminarSeleccionada();
};

const onContextPuerto = (ev) => {
    if (!props.hasEdit) return;
    for (let el = ev.target; el && el !== document.body; el = el.parentElement) {
        if (!el.id) continue;
        const conn = connections.value?.find(
            (c) => c.id !== null && (c.from_element === el.id || c.to_element === el.id)
        );
        if (conn) {
            ev.preventDefault();
            seleccionada.value = null;
            barra.value = { tipo: "puerto", x: ev.clientX + 4, y: ev.clientY + 4, conn };
        }
        return;
    }
};

// #1526 — agrupación de cables por color y hit-test (de #1520).
const puntosDe = (c) =>
    c.iniPasillo && c.finPasillo
        ? `M${c.iniPasillo.x} ${c.iniPasillo.y}h0M${c.finPasillo.x} ${c.finPasillo.y}h0`
        : "";
const grupos = computed(() => {
    const porColor = new Map();
    let contorno = "";
    let puntos = "";
    for (const c of connections.value) {
        if (!c.visible || !c.pathPasillo) continue;
        const color = c.colorTubo ?? "#888";
        let g = porColor.get(color);
        if (!g) porColor.set(color, (g = { color, d: "", puntos: "", pestanas: "" }));
        g.d += c.pathPasillo;
        g.pestanas += c.pestanasPasillo ?? "";
        const pt = puntosDe(c);
        g.puntos += pt;
        puntos += pt;
        contorno += c.pathPasillo;
    }
    return { contorno, puntos, porColor: [...porColor.values()] };
});

const segsCache = new Map();
const puntosDePath = (d) => {
    let pts = segsCache.get(d);
    if (!pts) {
        pts = [];
        const re = /([MLmlHhVv])\s*(-?[\d.]+)(?:[ ,]+(-?[\d.]+))?/g;
        let m, x = 0, y = 0;
        while ((m = re.exec(d))) {
            const k = m[1], a = parseFloat(m[2]), b = parseFloat(m[3]);
            if (k === "M" || k === "L") { x = a; y = b; }
            else if (k === "m" || k === "l") { x += a; y += b; }
            else if (k === "H") x = a; else if (k === "h") x += a;
            else if (k === "V") y = a; else if (k === "v") y += a;
            pts.push([x, y, k === "M" || k === "m"]);
        }
        if (segsCache.size > 1000) segsCache.clear();
        segsCache.set(d, pts);
    }
    return pts;
};
const distSeg = (px, py, ax, ay, bx, by) => {
    const dx = bx - ax, dy = by - ay, l = dx * dx + dy * dy;
    const t = l ? Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / l)) : 0;
    return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
};
const TOLERANCIA = 6;
const cableBajo = (ev) => {
    const svg = ev.currentTarget.ownerSVGElement;
    const ctm = svg?.getScreenCTM();
    if (!ctm) return null;
    const pt = svg.createSVGPoint();
    pt.x = ev.clientX; pt.y = ev.clientY;
    const { x, y } = pt.matrixTransform(ctm.inverse());
    let mejor = null, md = TOLERANCIA;
    for (const c of connections.value) {
        if (!c.visible || !c.pathPasillo) continue;
        const pts = puntosDePath(c.pathPasillo);
        for (let i = 1; i < pts.length; i++) {
            if (pts[i][2]) continue;
            const d = distSeg(x, y, pts[i - 1][0], pts[i - 1][1], pts[i][0], pts[i][1]);
            if (d <= md) { md = d; mejor = c; }
        }
    }
    return mejor;
};
let rafMov = 0;
const moverSobreCables = (ev) => {
    if (rafMov) return;
    const g = ev.currentTarget;
    const evento = { currentTarget: g, clientX: ev.clientX, clientY: ev.clientY };
    rafMov = requestAnimationFrame(() => {
        rafMov = 0;
        const c = cableBajo(evento);
        if (c !== activo.value) resaltar(c);
        g.style.cursor = c ? "pointer" : "";
    });
};
// Una sola capa de selección: el hit-test solo dice qué cable; seleccionar() (M-S9) hace el resto.
const clicCable = (ev) => {
    const c = cableBajo(ev);
    if (c) seleccionar(c, ev);
    else cerrarBarra();
};
const menuCable = (ev) => {
    const c = cableBajo(ev);
    if (c) openForm(c);
};

// Cable dibujado encima: el resaltado por hover, el seleccionado o (#1607) el recién creado.
const capaSel = computed(
    () => activo.value ?? seleccionada.value ?? (conexionNueva.value ? connections.value.find((c) => c.id === conexionNueva.value) ?? null : null)
);

// #1596 — y viceversa: pasar el cursor sobre un puerto conectado resalta su línea (y sus dos puertos).
const conexionPorElemento = computed(() => {
    const m = new Map();
    for (const c of connections.value) {
        if (!c.visible) continue;
        if (c.from_element) m.set(c.from_element, c);
        if (c.to_element) m.set(c.to_element, c);
    }
    return m;
});
// #1898 — rutas fijas: el hover (arriba) sigue siendo vista previa temporal; esto es independiente de él.
const encendidas = computed(() => {
    const directas = new Set(conexionesFijas(connections.value, rutasFijas.value));
    return connections.value.filter((c) => {
        if (!(c?.visible || c?.porRuta) || !c.pathPasillo) return false; // #3142
        return directas.has(c) || [c.from_element, c.to_element].map(puertoDeElemento).every((id) => id && puertoEncendido(id));
    });
});
const mezclas = computed(() =>
    encendidas.value
        .filter((c) => hayMezcla(c, conectorDePuerto))
        .map((c) => ({ clave: c._k, d: c.pathPasillo, medio: puntoMedio(puntosDePath(c.pathPasillo)) }))
);
const fijas = computed(() => {
    const grupos = new Map();
    for (const c of encendidas.value) {
        if (hayMezcla(c, conectorDePuerto)) continue;
        const conector = [c.from_element, c.to_element].map((el) => conectorDePuerto(puertoDeElemento(el))).find(Boolean) ?? "neutro";
        grupos.set(conector, (grupos.get(conector) ?? "") + c.pathPasillo);
    }
    return [...grupos].map(([conector, d]) => ({ conector, d, tono: colorRuta(conector) }));
});
let activoPorPuerto = false;
const alPasarPuerto = (ev) => {
    if (!props.rejilla) return;
    const el = ev.target?.closest?.("[id]");
    const c = el ? conexionPorElemento.value.get(el.id) : null;
    if (c) {
        activoPorPuerto = true;
        if (c !== activo.value) resaltar(c);
    } else if (activoPorPuerto) {
        activoPorPuerto = false;
        resaltar(null);
    }
};

onMounted(() => {
    document.addEventListener("keydown", onKeydown);
    document.addEventListener("contextmenu", onContextPuerto);
    document.addEventListener("click", cerrarBarra);
    document.addEventListener("mouseover", alPasarPuerto);
});
onBeforeUnmount(() => {
    document.removeEventListener("keydown", onKeydown);
    document.removeEventListener("contextmenu", onContextPuerto);
    document.removeEventListener("click", cerrarBarra);
    document.removeEventListener("mouseover", alPasarPuerto);
});

const openForm = (con) => {
    if (props.hasEdit) {
        if (con.connection_type === "fiber-to-fiber") {
            currentConnection.value = con;
            showJunction.value = true;
        } else if (
            con.from?.device_type === "olt" ||
            con.to?.device_type === "olt"
        ) {
            currentConnection.value =
                con.from?.device_type === "olt" ? con.from : con.to;
            showZone.value = true;
        }
    }
};

const onSave = async (data) => {
    showLoading();
    let result = null;
    if (showJunction.value) {
        result = await saveConnection({
            id: currentConnection.value.id,
            data: data,
        });
    } else {
        result = await savePortDevice(data);
    }
    hideLoading();
    if (result) {
        Object.assign(currentConnection.value, result);
        showJunction.value = false;
        showZone.value = false;
        message("Configuración guardada correctamente", "success");
    } else {
        message("No se ha podido guardar esta configuracion", "error");
    }
};

// #2452 — Deshacer de 6 s tras quitar desde el lienzo (mismo patrón que EquipoAcercamiento): restaura con el mismo id.
// Corre sin bloquear destroy(); la reversión por fallo ya terminó antes de ofrecerlo, así que no se pisan.
const ofrecerDeshacer = async (id) => {
    const r = await Swal.fire({
        toast: true, position: "top-end", icon: "success", text: "Conexión eliminada",
        showConfirmButton: true, confirmButtonText: "Deshacer", timer: 6000, timerProgressBar: true,
    });
    if (!r.isConfirmed) return;
    let conflicto = null;
    const vuelta = await restoreConnection(id, (aviso, cambio) => (conflicto = { aviso, cambio }));
    if (!vuelta) {
        if (conflicto?.cambio) emits("removed", conflicto.cambio);
        return message(conflicto?.aviso ?? "Ya no se puede deshacer esta eliminación", "error");
    }
    emits("removed", vuelta);
    message("Conexión restaurada", "success");
};

const destroy = async (conn = currentConnection.value) => {
    if (props.hasEdit && conn?.id != null) {
        // #1469 — la línea se quita al instante; si el servidor la rechaza, vuelve con aviso.
        const quitada = quitarConexionOptimista(conn.id);
        const result = await destroyConnection(conn.id);
        if (result) {
            emits("removed", result);
            ofrecerDeshacer(conn.id);
        } else {
            restaurarConexion(quitada);
            message("No se ha podido eliminar esta conexión; la línea volvió", "error");
        }
    }
};
</script>

<style>
.mr-cable { cursor: default; }
.mr-cable--sel { cursor: pointer; }
.mr-cable__contorno { pointer-events: visibleStroke; fill: none; stroke: #fff; stroke-width: 4.5px; stroke-linejoin: round; }
.mr-cable--sel .mr-cable__contorno { pointer-events: none; }
.mr-cable__trazo { fill: none; stroke-width: 2.5px; stroke-linejoin: round; }
.mr-cable__pestana { stroke: #fff; stroke-width: 1px; stroke-linejoin: round; pointer-events: none; }
.mr-cable__puntos-borde { fill: none; stroke: #fff; stroke-width: 9px; stroke-linecap: round; }
.mr-cable__puntos { fill: none; stroke-width: 7px; stroke-linecap: round; }
/* #1613: camino de hormigas (stroke-dasharray + stroke-dashoffset). Cada tramo del path va del origen al destino. */
.mr-cable__hormigas { fill: none; stroke: #3e2a00; stroke-width: 2.5px; stroke-linecap: butt; stroke-dasharray: 6 10; animation: mr-hormigas 0.8s linear infinite; pointer-events: none; }
@keyframes mr-hormigas { from { stroke-dashoffset: 16; } to { stroke-dashoffset: 0; } }
@media (prefers-reduced-motion: reduce) { .mr-cable__hormigas { animation: none; } }
.map-connection-hl {
    stroke: #ffb300 !important;
    stroke-width: 5px !important;
    filter: drop-shadow(0 0 4px #ffb300);
}
.map-connection-dim {
    opacity: 0.2;
}
.mr-cable__trazo--multi { stroke: #1E88E5; stroke-width: 4.5px; }
.map-connection-multi {
    stroke: #1E88E5 !important;
    stroke-width: 5px !important;
}
.map-connection-sel {
    stroke: #ff6d00 !important;
    stroke-width: 5px !important;
}
.conn-barra {
    position: fixed;
    z-index: 10050;
    display: flex;
    gap: 4px;
    padding: 4px;
    background: #fff;
    border-radius: 6px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
}
.conn-barra button {
    border: 0;
    background: #f1f3f5;
    border-radius: 4px;
    padding: 4px 10px;
    cursor: pointer;
    font-size: 13px;
}
.conn-barra button.peligro {
    color: #c62828;
}
/* #1898/#2053: el ámbar de la ruta encendida, uno solo para su trazo y para el puntito del puerto. */
:root { --mr-ruta-ambar: #ffb300; }
.mr-cable--fija .mr-cable__hormigas { stroke: #3e2a00; }
[data-layout-mode="dark"] .mr-cable--fija .mr-cable__hormigas { stroke: #fff; }
.mr-mezcla__upc { stroke-dasharray: 8 8; }
.mr-mezcla__fondo { fill: #ffb300; stroke: #3e2a00; stroke-width: 1px; }
.mr-mezcla__texto { fill: #231a00; font: 700 10px system-ui, sans-serif; }
.mr-ruta-aviso { position: fixed; z-index: 10060; left: 50%; bottom: 24px; transform: translateX(-50%); background: #263238; color: #fff; padding: 8px 14px; border-radius: 6px; font-size: 13px; cursor: pointer; }
.puerto-hl {
    box-shadow: 0 0 0 3px #ffb300, 0 0 8px #ffb300 !important;
}
</style>
