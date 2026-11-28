<template>
    <div ref="raiz" class="mr-caja-der">
        <potencia-entrada :potencia="datos.calculos?.potencia_entrada" />
        <svg v-if="cables.length" class="mr-caja-der__svg" :viewBox="`0 0 ${W} ${alto}`" preserveAspectRatio="xMidYMin meet" :style="{ '--mr-fs': `${fs}px`, '--mr-fs-tit': `${fs * 1.1}px` }">
            <text x="20" :y="fs * 1.4" class="mr-caja-der__tit">Entrada izquierda</text>
            <text :x="W / 2" :y="fs * 1.4" text-anchor="middle" class="mr-caja-der__tit">Charola</text>
            <text :x="W - 20" :y="fs * 1.4" text-anchor="end" class="mr-caja-der__tit">Entrada derecha</text>
            <rect :x="W / 2 - 150" :y="fs * 2" width="300" :height="alto - fs * 2 - 10" rx="8" class="mr-caja-der__charola" />
            <g v-for="(f, i) in filas" :key="f.id">
                <line :x1="20" :y1="f.y" :x2="W / 2 - 150" :y2="f.y" class="mr-caja-der__hilo" :style="{ stroke: f.color }" />
                <line v-if="f.derecha" :x1="W / 2 + 150" :y1="f.y" :x2="W - 20" :y2="f.y" class="mr-caja-der__hilo" :style="{ stroke: f.color }" />
                <line v-if="f.dirIzq !== 0 && vis.hormigas" :x1="20" :y1="f.y" :x2="W / 2 - 150" :y2="f.y" class="mr-caja-der__hormiga" :class="f.dirIzq < 0 ? 'mr-caja-der__hormiga--inv' : ''" />
                <line v-if="f.derecha && f.dirDer !== 0 && vis.hormigas" :x1="W / 2 + 150" :y1="f.y" :x2="W - 20" :y2="f.y" class="mr-caja-der__hormiga" :class="f.dirDer < 0 ? 'mr-caja-der__hormiga--inv' : ''" />
                <text :x="24" :y="f.y - fs * 0.35" class="mr-caja-der__txt">{{ f.etiqueta }}</text>
                <g v-if="f.corte && vis.quiebres">
                    <path :d="`M${W / 2 - 200} ${f.y - 6} l12 12 m0 -12 l-12 12`" class="mr-caja-der__corte" />
                    <text :x="W / 2 - 184" :y="f.y - fs * 0.7" class="mr-caja-der__txt">{{ f.corte }}</text>
                </g>
                <rect v-if="f.quiebre && vis.quiebres" :x="W / 4 - 5" :y="f.y - 5" width="10" height="10" transform-origin="center" class="mr-caja-der__rombo" :transform="`rotate(45 ${W / 4} ${f.y})`" />
            </g>
            <g v-for="e in puntos" :key="`e${e.id}`" class="mr-caja-der__punto" @click="seleccion = e">
                <circle :cx="e.x" :cy="e.y" r="6" />
                <title>{{ e.titulo }} · {{ e.perdida }}{{ e.estimado ? " (estimado)" : "" }}</title>
            </g>
        </svg>
        <div v-if="seleccion" class="mr-caja-der__detalle">
            <b>{{ seleccion.titulo }}</b> · {{ seleccion.perdida }}
            <span v-if="seleccion.estimado">(estimado)</span>
            <q-btn flat dense size="sm" icon="close" @click="seleccion = null" />
        </div>
        <div class="mr-caja-der__clientes">
            <div v-for="s in datos.splitters" :key="`s${s.id}`">
                <div class="mr-caja-der__tit q-mt-sm">Splitter {{ s.ratio }} · inserción {{ s.perdida_insercion_db }} dB{{ s.estimado ? " (estimado)" : "" }}</div>
                <div v-for="p in puertos(s)" :key="p.puerto" class="mr-caja-der__barra" :class="p.clase">
                    <span class="mr-caja-der__num">{{ p.puerto }}</span>
                    <span>{{ p.cliente_id != null ? `Cliente ${p.cliente_id}` : "Libre" }}</span>
                    <span class="mr-caja-der__est">{{ p.dbm != null ? `${p.dbm.toFixed(1)} dBm · ` : "" }}{{ p.etiqueta }}</span>
                </div>
            </div>
        </div>
        <div class="mr-caja-der__leyenda">
            <span v-for="(e, k) in ESTADOS_PUERTO" :key="k" class="mr-caja-der__chip" :class="e.clase">{{ e.etiqueta }}</span>
            <q-toggle v-model="vis.hormigas" dense label="Hormigas" />
            <q-toggle v-model="vis.quiebres" dense label="Quiebres y corte" />
            <q-btn flat dense size="sm" icon="mdi-sync" @click="emits('recargar')" />
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from "vue";
import PotenciaEntrada from "../caja-servicio/PotenciaEntrada.vue";
import {
    ESTADOS_PUERTO,
    cablesDeCaja,
    direccionHormigas,
    entradasPorLado,
    hiloConLuz,
    marcasDeHilos,
    puertosOrdenados,
    puntoEmpalme,
} from "../../helper/diagramaCaja";

// #2058 — la lectura la pide la ventana de la caja (una sola) y aquí solo se pinta.
const props = defineProps({ datos: { type: Object, required: true } });
const emits = defineEmits(["recargar"]);
const W = 1000;
const datos = computed(() => props.datos);
const seleccion = ref(null);
const vis = reactive({ hormigas: true, quiebres: true });

// Escala del texto (#2030): el SVG se dibuja a todo el ancho del panel, así que el texto se calcula en unidades del
// viewBox para que mida ~12 px en pantalla (mínimo 11) sea cual sea el ancho.
const raiz = ref(null);
const anchoPx = ref(700);
let observador = null;
const fs = computed(() => Math.round((12 * W) / Math.max(320, anchoPx.value)));
const paso = computed(() => Math.round(fs.value * 1.9));
const y0 = computed(() => fs.value * 4);

onMounted(() => {
    if (raiz.value && typeof ResizeObserver !== "undefined") {
        observador = new ResizeObserver(([e]) => { anchoPx.value = e.contentRect.width - 16; });
        observador.observe(raiz.value);
    }
});
onBeforeUnmount(() => observador?.disconnect());

const cables = computed(() => cablesDeCaja(datos.value));
const puertos = (s) => {
    const calc = datos.value?.calculos?.splitters?.find((c) => c.id === `S${s.id}`);
    return puertosOrdenados(s).map((p) => ({ ...p, dbm: calc?.puertos?.[p.puerto]?.potencia_dbm ?? null }));
};

// Dirección de las hormigas de cada mitad del hilo (-1 derecha→izquierda, 1 izquierda→derecha, 0 sin luz), según el cálculo (#2012).
// Sin cálculo: paso de largo de izquierda a derecha, como antes.
const direcciones = (buffer, hilo, conLuz) => {
    const calc = datos.value?.calculos;
    if (!calc) return conLuz ? [direccionHormigas({ conLuz: true, lado: "izquierda" }), 1] : [0, 0];
    const lado = (l) => calc.hilos_cortados?.find((c) => c.buffer === buffer && c.hilo === hilo && c.lado === l);
    const izq = lado("izquierda");
    const der = lado("derecha");
    if (!izq && !der) {
        const pl = calc.paso_de_largo?.find((c) => c.buffer === buffer && c.hilo === hilo);
        return pl?.con_luz && conLuz ? [1, 1] : [0, 0];
    }
    const d = (c) => (!c || !c.con_luz ? 0 : c.direccion === "hacia_izquierda" ? -1 : 1);
    return [d(izq), d(der)];
};

// Una fila por hilo cortado o con empalme; los demás pasan de largo (una sola línea por buffer en la lectura).
const filas = computed(() => {
    const out = [];
    let y = y0.value;
    const lados = entradasPorLado(datos.value);
    for (const c of cables.value) {
        const a = c.extremos.A;
        const b = c.extremos.B;
        for (const bf of (a ?? b)?.buffers ?? []) {
            for (const h of bf.hilos) {
                const cortado = h.estado === "corte";
                const [dirIzq, dirDer] = direcciones(bf.buffer, h.numero, hiloConLuz(h));
                out.push({
                    id: `h${h.id}`,
                    y,
                    color: h.color ? `var(--mr-fibra-${h.color}, ${h.color})` : "currentColor",
                    derecha: !!b && lados.derecha.length > 0,
                    dirIzq,
                    dirDer,
                    clave: `${bf.buffer}:${h.numero}`,
                    corte: cortado ? marcasDeHilos(a ?? b).find((m) => m.hilo_id === h.id)?.distancia || "corte" : null,
                    quiebre: h.estado === "fusion" || h.estado === "split",
                    etiqueta: `${c.nombre} · B${bf.buffer}-${h.numero}`,
                });
                y += paso.value;
            }
        }
    }
    return out;
});
const alto = computed(() => Math.max(160, (filas.value.at(-1)?.y ?? 100) + fs.value * 2));
// Cada empalme se dibuja en la fila del hilo que une (buffer + número), en el borde de la charola del lado de ese hilo.
const puntos = computed(() => {
    const d = datos.value;
    if (!d) return [];
    const info = new Map();
    for (const en of d.entradas ?? []) for (const bf of en.buffers) for (const h of bf.hilos) info.set(h.id, { clave: `${bf.buffer}:${h.numero}`, lado: en.lado });
    const yDe = new Map(filas.value.map((f) => [f.clave, f.y]));
    return (d.empalmes ?? []).map((e, i) => {
        const hilo = e.extremos.map((x) => info.get(x.caja_hilo_id)).find(Boolean);
        const y = (hilo && yDe.get(hilo.clave)) ?? y0.value + i * paso.value;
        return { ...puntoEmpalme(e), x: hilo?.lado === "der" ? W / 2 + 150 : W / 2 - 150, y };
    });
});
</script>

<style scoped>
.mr-caja-der { padding: 8px; background: var(--bg-surface); color: var(--text-primary); max-height: 70vh; overflow: auto; }
.mr-caja-der__svg { display: block; width: 100%; height: auto; }
.mr-caja-der__tit { font-weight: 600; font-size: var(--mr-fs-tit, 12px); fill: currentColor; }
.mr-caja-der__txt { font-size: var(--mr-fs, 12px); fill: currentColor; }
.mr-caja-der__charola { fill: none; stroke: var(--mr-icono-edicion); stroke-dasharray: 6 4; }
.mr-caja-der__hilo { stroke-width: 3; }
.mr-caja-der__hormiga { stroke: var(--mr-icono-exportar); stroke-width: 2; stroke-dasharray: 4 8; animation: mr-caja-hormiga 1s linear infinite; }
.mr-caja-der__hormiga--inv { animation-direction: reverse; }
@keyframes mr-caja-hormiga { to { stroke-dashoffset: -12; } }
.mr-caja-der__corte { stroke: var(--mr-icono-borrar); stroke-width: 2.5; fill: none; }
.mr-caja-der__rombo { fill: var(--mr-icono-filtro); }
.mr-caja-der__punto circle { fill: var(--mr-icono-navegacion); cursor: pointer; }
.mr-caja-der__detalle { padding: 4px 8px; }
.mr-caja-der__barra { display: flex; gap: 12px; align-items: center; padding: 4px 10px; margin: 2px 0; border-radius: 4px; border-left: 6px solid; background: rgba(128, 128, 128, 0.12); }
.mr-caja-der__num { font-weight: 700; min-width: 24px; }
.mr-caja-der__est { margin-left: auto; font-size: 12px; color: var(--text-secondary); }
.mr-caja-ok { border-color: var(--mr-icono-exportar); }
.mr-caja-susp { border-color: var(--mr-icono-filtro); }
.mr-caja-corte { border-color: var(--mr-icono-borrar); }
.mr-caja-libre { border-color: #9e9e9e; }
.mr-caja-der__leyenda > * { flex-shrink: 0; margin-right: 12px; }
[data-layout-mode="dark"] .mr-caja-der { background: var(--bg-surface); color: var(--text-primary); }
[data-layout-mode="dark"] .mr-caja-der__barra, [data-layout-mode="dark"] .mr-caja-der__chip { background: rgba(255, 255, 255, 0.08); color: var(--text-primary); }
.mr-caja-der__leyenda { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; margin-top: 8px; }
.mr-caja-der__chip { padding: 1px 8px; border-left: 6px solid; font-size: 12px; background: rgba(128, 128, 128, 0.12); }
</style>
