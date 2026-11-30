<template>
    <div ref="yo" class="mr-lin">
        <svg class="mr-lin__svg" width="100%" height="100%" aria-hidden="true">
            <g v-for="t in trazos" :key="t.clave" :data-linea="t.nivel" :data-luz="t.luz || null" :class="{ 'mr-lin__paso': t.paso, 'mr-cable--fija': t.luz }">
                <path class="mr-lin__tramo" :d="t.tramos" />
                <!-- #2231: salida de splitter = contorno gris y encima el color de la cola o del hilo; mismas hormigas. -->
                <template v-if="t.partes">
                    <g v-for="(p, i) in t.partes" :key="i" :data-parte="p.nombre">
                        <path class="mr-lin__contorno" :class="{ 'mr-lin__contorno--cliente': p.nombre === 'cliente' }" :d="p.d" />
                        <!-- #2320: la línea de un cliente lleva siempre las hormigas, del color de su potencia. -->
                        <path v-if="!t.luz && p.nombre !== 'cliente'" class="mr-lin__color" :style="{ stroke: p.color }" :d="p.d" />
                        <path v-else class="mr-cable__hormigas mr-lin__hormigas" :style="{ stroke: p.color }" :d="p.d" />
                    </g>
                </template>
                <template v-else>
                    <path class="mr-lin__curva" :class="[`mr-lin__curva--${t.nivel}`, { 'mr-lin__curva--luz': t.luz }]" :d="t.curva" />
                    <!-- #2176: las mismas hormigas del site (SvgConnections); el path se traza en el sentido de la luz. -->
                    <path v-if="t.luz" class="mr-cable__hormigas" :d="t.curva" />
                </template>
            </g>
        </svg>
        <template v-for="t in trazos" :key="t.clave">
            <button
                v-if="!t.paso && !t.entrada"
                type="button"
                class="mr-lin__rombo mr-ban__rombo"
                :class="`mr-ban__rombo--${t.calidad}`"
                :style="{ left: `${t.x}px`, top: `${t.y}px` }"
                :data-calidad="t.calidad"
                :aria-label="`Empalme ${CALIDAD[t.calidad]}: ${t.texto || 'sin datos'}`"
                :title="`${t.uniones.length > 1 ? `${t.uniones.length} hilos · ` : ''}${t.texto || 'sin datos'} · ${CALIDAD[t.calidad]}`"
                :disabled="!hasEdit || !t.ids.length"
            >
                <q-menu v-if="hasEdit && t.ids.length">
                    <q-list dense style="min-width: 220px">
                        <q-item v-close-popup clickable @click="emit('editar', t)">
                            <q-item-section avatar><q-icon name="edit" /></q-item-section>
                            <q-item-section>Editar empalme y calidad (dB)</q-item-section>
                        </q-item>
                        <q-item v-close-popup clickable class="text-negative" @click="emit('eliminar', t)">
                            <q-item-section avatar><q-icon name="delete" /></q-item-section>
                            <q-item-section>Eliminar {{ t.ids.length > 1 ? `${t.ids.length} fusiones` : "fusión" }}</q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </button>
            <!-- #2231: en las salidas, la pérdida va como número pequeño junto al rombo (al lado, para no tapar la fila de arriba). -->
            <span v-if="t.salida" class="mr-lin__db mr-lin__db--lado" :class="`mr-lin__db--${t.calidad}`" :data-dir="t.dirSalida" :style="{ left: `${t.x + t.dirSalida * 11}px`, top: `${t.y}px` }">{{ t.db }}</span>
            <span v-if="t.rotulo" class="mr-lin__hilo" :style="{ left: `${t.rotulo.x}px`, top: `${t.rotulo.y}px` }" :data-dir="t.rotulo.dir">{{ t.rotulo.texto }}</span>
            <span v-if="!t.paso && !t.entrada && !t.salida && t.texto && t.cabeTexto" class="mr-lin__texto" :style="{ left: `${t.x + 12}px`, top: `${t.y}px` }">{{ [t.uniones.length > 1 ? `${t.uniones.length}h` : null, t.texto].filter(Boolean).join(" · ") }}</span>
        </template>
    </div>
</template>

<script setup>
// #2169 — líneas y rombos de la vista «Banderas». Qué se une lo calcula helper/banderasCaja.js (lineas); aquí solo
// se miden en pantalla las anclas (`data-ancla`) del contenedor padre y se traza entre ellas.
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";
import { fondoDibujo, salidaDeSplitter, trazo } from "../../helper/curvaBanderas";
import { HEX_POTENCIA } from "../../helper/splitterBanderas";

defineOptions({ name: "LineasBanderas" });

// `movidos`: splitters que se están arrastrando; las líneas los siguen.
const props = defineProps({ lineas: { type: Array, default: () => [] }, movidos: { type: Object, default: () => ({}) }, hasEdit: Boolean });
// `alto`: hasta dónde llega lo dibujado; quien nos usa hace crecer el lienzo (#2231: un splitter movido abajo).
const emit = defineEmits(["editar", "eliminar", "alto"]);

const CALIDAD = { buena: "buena", regular: "regular", mala: "mala", "sin-dato": "sin medir" };
// Debajo de lo dibujado queda lugar para el aviso de «Deshacer» sin tapar nada.
const MARGEN_ABAJO = 90;

const trazos = ref([]);
let raiz = null;
let cuadro = null;
let altoAvisado = null;

const medir = () => {
    cuadro = null;
    if (!raiz) return;
    const base = raiz.getBoundingClientRect();
    const anclas = new Map([...raiz.querySelectorAll("[data-ancla]")].map((e) => [e.dataset.ancla, e]));
    // Un mapa por lado: la tarjeta de splitter tiene puertos en los dos.
    const bordes = [new Map(), new Map()];
    // Borde de la entrada que mira al centro: de ahí sale la curva, sin pasar por encima de sus banderas.
    const borde = (entrada, izq) => {
        const vistos = bordes[Number(izq)];
        if (!vistos.has(entrada)) {
            const partes = entrada.matches(".mr-spl, .mr-spl__lado") ? [entrada] : [...entrada.querySelectorAll(".mr-ban__cable, .mr-ban__bandera")];
            const xs = partes.map((e) => e.getBoundingClientRect()[izq ? "right" : "left"]);
            vistos.set(entrada, (izq ? Math.max(...xs) : Math.min(...xs)) - base.left);
        }
        return vistos.get(entrada);
    };
    // #2174 — las tarjetas de splitter van al centro: ni el rombo ni su texto deben caer encima. Ya incluyen lo que
    // se movieron (#2231), porque se miden en pantalla.
    const tarjetas = [...raiz.querySelectorAll(".mr-spl, .mr-spl__lado")].map((e) => {
        const r = e.getBoundingClientRect();
        return { x0: r.left - base.left, x1: r.right - base.left, y0: r.top - base.top, y1: r.bottom - base.top };
    });
    const choca = (x0, x1, y) => tarjetas.some((c) => x1 > c.x0 && x0 < c.x1 && y + 9 > c.y0 && y - 9 < c.y1);
    /** Punto de la curva para el rombo: el de en medio y, si una tarjeta lo tapa, el libre más cercano. */
    const sobreCurva = (xs, ys) => {
        const en = (t) => {
            const p = [(1 - t) ** 3, 3 * t * (1 - t) ** 2, 3 * t ** 2 * (1 - t), t ** 3];
            return { x: p.reduce((s, w, i) => s + w * xs[i], 0), y: p.reduce((s, w, i) => s + w * ys[i], 0) };
        };
        const pasos = [0.5, 0.4, 0.6, 0.3, 0.7, 0.2, 0.8, 0.12, 0.88, 0.05, 0.95];
        const t = pasos.find((v) => !choca(en(v).x - 10, en(v).x + 10, en(v).y)) ?? 0.5;
        return en(t);
    };
    // Rótulos de hilo que ya caen en el mismo punto: se apilan.
    const rotulos = new Map();
    const punto = (clave) => {
        const el = anclas.get(clave);
        if (!el) return null;
        // Un puerto de splitter dice por qué lado sale (`data-sale`); en una entrada, el lado que mira al centro.
        // #2320: la bandera de un cliente cuelga del splitter pero es su propio borde (`.mr-spl__lado`).
        const entrada = el.closest(".mr-ban__entrada, .mr-spl__lado, .mr-spl");
        const izq = el.dataset.sale ? el.dataset.sale === "der" : entrada.classList.contains("mr-ban__entrada--izq");
        const r = el.getBoundingClientRect();
        let y = r.top + Math.min(r.height / 2, 22);
        // Un renglón escondido por el scroll de su bandera se ancla en el borde visible de esa bandera.
        for (let c = el.parentElement; c && c !== entrada; c = c.parentElement) {
            if (!c.matches(".mr-band__lista")) continue;
            const v = c.getBoundingClientRect();
            y = Math.min(Math.max(y, v.top + 3), v.bottom - 3);
        }
        return { x: r[izq ? "right" : "left"] - base.left, fuera: borde(entrada, izq), y: y - base.top, dir: izq ? 1 : -1 };
    };
    /**
     * #2231 — salida de splitter: cola recta hasta el rombo pegado al splitter y, de ahí, la curva con el color del
     * hilo. Las mitades van en el sentido de la luz; el rótulo «hilo N» queda junto al cable.
     */
    const deSalida = (l, a, b) => {
        const desdeA = l.salida.extremo === "a";
        const [s, h] = desdeA ? [a, b] : [b, a];
        const g = salidaDeSplitter(s, h);
        const cola = l.salida.cola.numero ? colorPorNumero(l.salida.cola.numero).hex : "#ffffff";
        const hilo = l.salida.hilo ? colorPorNumero(l.salida.hilo).hex : cola;
        // De `a` a `b`: si el splitter es `b`, cada mitad se recorre al revés.
        const deAaB = (pts) => (desdeA ? pts : [...pts].reverse());
        const db = l.calidad === "sin-dato" ? "—" : Number(l.uniones[0].data.loss_insertion_db).toFixed(2);
        // #2320 — hacia un cliente: un solo trazo, del splitter a la bandera.
        if (l.salida.cliente) {
            const d = `${trazo(g.cola)}${trazo(g.hilo).replace(/^M[^C]+/, "")}`;
            const partes = [{ nombre: "cliente", color: HEX_POTENCIA[l.salida.cliente.nivel], d }];
            return { partes, rotulo: null, db, x: g.rombo[0], y: g.rombo[1], dirSalida: s.dir };
        }
        const partes = [
            { nombre: "cola", puntos: deAaB(g.cola), color: cola },
            { nombre: "hilo", puntos: deAaB(g.hilo), color: hilo },
        ].map((p) => ({ nombre: p.nombre, color: p.color, d: trazo(l.luz < 0 ? [...p.puntos].reverse() : p.puntos) }));
        let rotulo = null;
        if (l.salida.hilo) {
            const lugar = `${Math.round(h.fuera)}|${Math.round(h.y)}`;
            const n = rotulos.get(lugar) ?? 0;
            rotulos.set(lugar, n + 1);
            rotulo = { x: h.fuera + h.dir * 6, y: h.y - 9 - n * 14, dir: h.dir, texto: `hilo ${l.salida.hilo}` };
        }
        return { partes, rotulo, db, x: g.rombo[0], y: g.rombo[1], dirSalida: s.dir };
    };
    trazos.value = props.lineas.flatMap((l) => {
        const a = punto(l.a.clave);
        const b = punto(l.b.clave);
        if (!a || !b) return [];
        const tramos = `M${a.x} ${a.y}H${a.fuera}M${b.x} ${b.y}H${b.fuera}`;
        if (l.salida) return [{ ...l, tramos, cabeTexto: false, ...deSalida(l, a, b) }];
        const mismoLado = a.dir === b.dir;
        // Del mismo lado la curva se asoma al centro; de lados opuestos cruza.
        const salida = mismoLado ? (a.dir > 0 ? Math.max(a.fuera, b.fuera) : Math.min(a.fuera, b.fuera)) : null;
        const alcance = mismoLado ? Math.min(40 + Math.abs(b.y - a.y) / 6, 120) : Math.abs(b.fuera - a.fuera) / 2;
        const x0 = salida ?? a.fuera;
        const x1 = salida ?? b.fuera;
        const c0 = x0 + a.dir * alcance;
        const c1 = x1 + b.dir * alcance;
        const rombo = sobreCurva([x0, c0, c1, x1], [a.y, a.y, b.y, b.y]);
        const largo = (l.texto?.length ?? 0) * 6 + (l.uniones.length > 1 ? 40 : 10);
        return [{
            ...l,
            tramos: `M${a.x} ${a.y}H${x0}M${b.x} ${b.y}H${x1}`,
            // Con la luz de `b` hacia `a` es la misma curva recorrida al revés.
            curva: l.luz < 0 ? `M${x1} ${b.y}C${c1} ${b.y} ${c0} ${a.y} ${x0} ${a.y}` : `M${x0} ${a.y}C${c0} ${a.y} ${c1} ${b.y} ${x1} ${b.y}`,
            x: rombo.x,
            y: rombo.y,
            cabeTexto: !choca(rombo.x + 12, rombo.x + 12 + largo, rombo.y),
        }];
    });
    // #2231 — el lienzo abarca todo lo dibujado: un splitter movido abajo y sus líneas ya no se recortan.
    const alto = fondoDibujo([...tarjetas.map((c) => c.y1), ...trazos.value.flatMap((t) => [t.y + 12, ...(t.rotulo ? [t.rotulo.y + 8] : [])])], MARGEN_ABAJO);
    if (alto !== altoAvisado) {
        altoAvisado = alto;
        emit("alto", alto);
    }
};
const pedir = () => cuadro === null && (cuadro = requestAnimationFrame(medir));

const yo = ref(null);
let observador = null;
onMounted(() => {
    raiz = yo.value.parentElement;
    observador = new ResizeObserver(pedir);
    observador.observe(raiz);
    raiz.addEventListener("scroll", pedir, true);
    pedir();
});
onBeforeUnmount(() => {
    observador?.disconnect();
    raiz?.removeEventListener("scroll", pedir, true);
    cuadro !== null && cancelAnimationFrame(cuadro);
});
watch(() => [props.lineas, props.movidos], () => nextTick(pedir));
</script>

<style>
/* Sin z-index propio: las líneas pasan por detrás de las tarjetas de splitter (2) y los rombos quedan encima. */
.mr-lin { position: absolute; inset: 0; pointer-events: none; }
.mr-lin__svg { position: absolute; inset: 0; z-index: 1; overflow: visible; }
.mr-lin__svg path { fill: none; stroke: #78909c; }
.mr-lin__svg .mr-lin__tramo { stroke-width: 1; stroke-dasharray: 3 3; opacity: 0.6; }
.mr-lin__curva--hilo { stroke-width: 2; }
.mr-lin__curva--buffer { stroke-width: 5; }
.mr-lin__curva--cable { stroke-width: 9; }
.mr-lin__svg .mr-lin__curva--luz { stroke: var(--mr-ruta-ambar, #ffb300); }
.mr-lin__curva--hilo.mr-lin__curva--luz { stroke-width: 4; }
.mr-lin__svg .mr-lin__contorno { stroke: #8a959c; stroke-width: 6; }
.mr-lin__svg .mr-lin__color { stroke-width: 4; }
.mr-lin__svg .mr-lin__hormigas { stroke-width: 4px; }
/* #2320: contorno claro detrás de la línea del cliente. */
.mr-lin__svg .mr-lin__contorno--cliente { stroke: #cfd8dc; stroke-width: 8; }
.mr-lin__db { position: absolute; z-index: 3; transform: translate(-50%, -50%); padding: 0 3px; font-size: 10px; line-height: 13px; white-space: nowrap; border-radius: 3px; background: #546e7a; color: #fff; }
.mr-lin__db--lado { transform: translateY(-50%); }
.mr-lin__db--lado[data-dir="-1"] { transform: translate(-100%, -50%); }
.mr-lin__db--buena { background: #2e7d32; }
.mr-lin__db--regular { background: #ffb300; color: #1e1e1e; }
.mr-lin__db--mala { background: #c62828; }
.mr-lin__hilo { position: absolute; z-index: 3; transform: translateY(-50%); padding: 0 4px; font-size: 10px; line-height: 13px; white-space: nowrap; border-radius: 3px; background: var(--ban-bg); color: var(--ban-fg); border: 1px solid var(--ban-borde); }
.mr-lin__hilo[data-dir="-1"] { transform: translate(-100%, -50%); }
[data-layout-mode="dark"] .mr-lin__db:not(#_) { color: #fff !important; }
[data-layout-mode="dark"] .mr-lin__db--regular:not(#_) { color: #1e1e1e !important; }
.mr-lin__paso { opacity: 0.4; }
.mr-lin__rombo { position: absolute; z-index: 3; width: 14px; height: 14px; padding: 0; transform: translate(-50%, -50%) rotate(45deg); border: 2px solid #fff; box-shadow: 0 0 0 1px #0008; pointer-events: auto; cursor: pointer; }
.mr-lin__rombo:disabled { cursor: default; }
.mr-lin__texto { position: absolute; z-index: 3; transform: translateY(-50%); padding: 0 5px; font-size: 11px; line-height: 15px; white-space: nowrap; border-radius: 3px; background: var(--ban-bg); color: var(--ban-fg); }
</style>
