<template>
    <Teleport to="body">
        <!-- #2154: la bandera de tres columnas (compartida); aquí solo se coloca y se hace el arrastre de la punta. -->
        <bandera-cable
            v-if="anclada && troncalSel"
            class="mr-casc__cols"
            :class="{ 'mr-casc__cols--arrastrando': enJalon }"
            :style="posicion"
            modo="site"
            :titulo="anclada.titulo?.nombre ?? troncalSel.text_node"
            :destino="destino"
            :resumen="lineasResumen"
            :puede-conectar="puedeConectar"
            :hay-libres="!!resumen.libres"
            :buffers="filasBuffer"
            :buffer-sel="bufferSel?.clave ?? null"
            :hilos="filasHilo"
            @cerrar="emit('cerrar')"
            @conectar-completo="emit('conectar-completo', troncalSel)"
            @elegir-buffer="(clave) => (estado = { ...estado, buffer: clave })"
            @punto="(p) => empezar(p.evento, troncalSel, p.nivel, p.clave, p.n, p.color)"
        >
            <template #accion-buffer="{ buffer }">
                <button v-if="buffer.ruta" type="button" class="mr-casc__enc" :class="{ 'mr-casc__enc--on': encendida(buffer.ruta) }" :title="`${encendida(buffer.ruta) ? 'Apagar' : 'Encender'} la ruta del buffer ${buffer.nombre}`" :aria-label="`${encendida(buffer.ruta) ? 'Apagar' : 'Encender'} buffer ${buffer.nombre}`" @pointerdown.stop @click.stop="alternarRutaFija(buffer.ruta)"><i class="fa fa-thumbtack"></i></button>
            </template>
            <template #accion-hilo="{ hilo }">
                <button v-if="hilo.ruta" type="button" class="mr-casc__enc" :class="{ 'mr-casc__enc--on': encendida(hilo.ruta) }" :title="`${encendida(hilo.ruta) ? 'Apagar' : 'Encender'} la ruta del hilo ${hilo.n}`" :aria-label="`${encendida(hilo.ruta) ? 'Apagar' : 'Encender'} hilo ${hilo.n}`" @pointerdown.stop @click.stop="alternarRutaFija(hilo.ruta)"><i class="fa fa-thumbtack"></i></button>
            </template>
        </bandera-cable>
        <div v-if="arrastre && pista" class="mr-casc__pista" :class="pista.ok ? 'mr-casc__pista--ok' : 'mr-casc__pista--no'" :style="{ left: `${arrastre.x + 14}px`, top: `${arrastre.y + 14}px` }">{{ pista.texto }}</div>
        <svg v-if="arrastre" class="mr-casc__linea" width="100%" height="100%">
            <line :x1="arrastre.x0" :y1="arrastre.y0" :x2="arrastre.x" :y2="arrastre.y" :stroke="arrastre.color" stroke-width="3" stroke-dasharray="7 5" stroke-linecap="round" />
            <circle :cx="arrastre.x" :cy="arrastre.y" r="5" :fill="arrastre.color" />
        </svg>
    </Teleport>
</template>

<script setup>
// #1952 (1/3) / #2154: bandera del cable (Buffer › Hilos) cuyo punto de color se arrastra para conectar.
// Solo pantalla: al soltar emite «soltar» con lo que lleva y el elemento bajo el cursor; la conexión es el 2/3.
import { computed, onBeforeUnmount, ref, watch } from "vue";
import BanderaCable from "../BanderaCable.vue";
import { colors } from "../../helper/mapUtils";
import { bordeHacia } from "../../helper/numeroPuerto";
import { alternarTroncal, buffersDe, esJalon, estadoHilo, estadoInicial, hiloAtenuado, llevaPunta, posicionAnclada, resumenCable, rotuloOrganizador, textoResumenCable, COLOR_LINEA_DUCTO } from "../../helper/cascadaEntradas";
import { idDeHilos } from "../../helper/rutasFijas";
import { rutasFijas, alternarRutaFija } from "../../../../../composables/useRutasFijas";

// Sin `anclada` no se dibuja nada: solo sirve para arrastrar una punta desde fuera (`empezar`).
const props = defineProps({
    // #1992: bandera anclada al ducto del lienzo: { troncal, ancla: {x,y} (px de ventana), hacia, titulo: {nombre,tipo,usados,total} }.
    anclada: { type: Object, default: null },
    // Etiqueta que sigue al cursor al arrastrar: { ok, texto } (la calcula el dueño del lienzo).
    pista: { type: Object, default: null },
    // #2036: muestra «Conectar cable completo» (mismo permiso que conectar un hilo).
    puedeConectar: { type: Boolean, default: false },
});
const emit = defineEmits(["soltar", "sobre", "fin", "cerrar", "conectar-completo"]);

const GRIS = "#9e9e9e";
// #2047 — «Encender» la ruta de un hilo o de un buffer (queda en la lista de rutas fijas del site).
const encendida = (id) => rutasFijas.value.includes(id);
const idRutaBuffer = (b) => idDeHilos(b.hilos.map((h) => h.id));
const estado = ref(estadoInicial());
// La bandera se abre sola con el cable elegido; el buffer elegido se conserva mientras siga abierta.
watch(
    () => props.anclada?.troncal?.route_id ?? null,
    () => {
        if (!props.anclada) return;
        estado.value = alternarTroncal(estadoInicial(), props.anclada.troncal);
    },
    { immediate: true }
);

const troncalSel = computed(() => props.anclada?.troncal ?? null);
const buffers = computed(() => buffersDe(troncalSel.value));
const resumen = computed(() => resumenCable(troncalSel.value, props.anclada?.titulo));
const bufferSel = computed(() => buffers.value.find((b) => b.clave === estado.value.buffer) ?? buffers.value[0] ?? null);
const posicion = computed(() =>
    props.anclada ? posicionAnclada(props.anclada.ancla, props.anclada.hacia, { ancho: window.innerWidth, alto: window.innerHeight }) : null
);
const hexHilo = (n) => colors[(n - 1) % colors.length]?.hex ?? GRIS;
const hexBuffer = (b) => colors[(b.numero - 1) % colors.length]?.hex ?? GRIS;

const destino = computed(() => {
    const d = props.anclada?.titulo;
    const r = rotuloOrganizador(d);
    return r ? { nombre: d.organizador, conteo: r.conteo.split(" · ") } : null;
});
const lineasResumen = computed(() => {
    const d = props.anclada?.titulo;
    return [
        ...textoResumenCable(d?.nombre ?? troncalSel.value?.text_node, resumen.value).split(" · "),
        ...(d ? [`${d.tipo} · ${d.usados}/${d.total} usados`] : []),
    ];
});
const filasBuffer = computed(() =>
    buffers.value.map((b) => ({
        clave: b.clave,
        nombre: b.nombre,
        color: hexBuffer(b),
        total: b.hilos.length,
        jalable: b.hilos.some((h) => !h.conectado),
        arrastrando: enArrastre("buffer", b.clave),
        ruta: idRutaBuffer(b),
    }))
);
const filasHilo = computed(() =>
    (bufferSel.value?.hilos ?? []).map((h) => ({
        n: h.n,
        color: hexHilo(h.n),
        estado: estadoHilo(h),
        detalle: h.destino,
        atenuado: hiloAtenuado(h),
        jalable: !h.conectado,
        arrastrando: enArrastre("hilo", bufferSel.value.clave, h.n),
        ruta: h.id ? `hilo-${h.id}` : null,
    }))
);

defineExpose({ empezar: (e, troncal, nivel = "troncal", clave = null, n = null, color = GRIS) => empezar(e, troncal, nivel, clave, n, color) });
const enArrastre = (nivel, clave, n = null) => {
    const l = arrastre.value?.lleva;
    return !!l && l.nivel === nivel && l.buffer === clave && (nivel !== "hilo" || l.hilos[0]?.n === n);
};

const arrastre = ref(null);
// Ya es un jalón (no un toque): la bandera se aparta para poder soltar sobre lo que tapa.
const enJalon = ref(false);
let ultimoSobre = null;
const mover = (e) => {
    if (!arrastre.value) return;
    enJalon.value ||= esJalon({ x: arrastre.value.x0, y: arrastre.value.y0 }, { x: e.clientX, y: e.clientY });
    const el = document.elementFromPoint(e.clientX, e.clientY);
    // #2054: sobre un puerto, la punta termina en su borde (el que mira al origen), no sobre el número.
    const puerto = el?.closest?.(".mr-puerto")?.getBoundingClientRect();
    const punta = puerto
        ? bordeHacia({ x: puerto.left + puerto.width / 2, y: puerto.top + puerto.height / 2, medioAncho: puerto.width / 2, medioAlto: puerto.height / 2 }, { x: arrastre.value.x0, y: arrastre.value.y0 })
        : { x: e.clientX, y: e.clientY };
    arrastre.value = { ...arrastre.value, ...punta };
    if (el !== ultimoSobre) {
        ultimoSobre = el;
        emit("sobre", { lleva: arrastre.value.lleva, destino: el });
    }
};
const soltar = (e) => {
    const a = arrastre.value;
    detener();
    if (!a) return;
    emit("fin");
    if (!esJalon({ x: a.x0, y: a.y0 }, { x: e.clientX, y: e.clientY })) return; // un toque no es un jalón
    const el = document.elementFromPoint(e.clientX, e.clientY);
    const dentro = el && !el.closest(".mr-casc__cols") ? el : null;
    if (!dentro) return; // soltó fuera de todo: se cancela
    emit("soltar", { lleva: a.lleva, destino: dentro });
};
const cancelar = (e) => e.key === "Escape" && (detener(), emit("fin"));
const detener = () => {
    window.removeEventListener("pointermove", mover);
    window.removeEventListener("pointerup", soltar);
    window.removeEventListener("keydown", cancelar);
    const a = arrastre.value;
    arrastre.value = null;
    enJalon.value = false;
    ultimoSobre = null;
    return a;
};
const empezar = (e, troncal, nivel, clave, n, color) => {
    if (!troncal) return;
    const lleva = llevaPunta(troncal, nivel, clave, n);
    if (!lleva.hilos.length) return;
    const b = e.currentTarget.getBoundingClientRect();
    arrastre.value = { x0: b.left + b.width / 2, y0: b.top + b.height / 2, x: e.clientX, y: e.clientY, color: props.anclada ? COLOR_LINEA_DUCTO : color, lleva };
    window.addEventListener("pointermove", mover);
    window.addEventListener("pointerup", soltar);
    window.addEventListener("keydown", cancelar);
};
onBeforeUnmount(detener);
</script>

<style>
/* #2154: la apariencia vive en BanderaCable.vue; aquí solo su lugar en pantalla y el arrastre. */
.mr-casc__cols { position: fixed; z-index: 6500; }
.mr-casc__cols--arrastrando { opacity: 0.25; pointer-events: none; }
.mr-casc__enc { flex: none; border: 1px solid #ff6d00; background: transparent; color: #e65100; border-radius: 4px; font-size: 9px; line-height: 1; padding: 2px 3px; cursor: pointer; }
.mr-casc__enc--on { background: #ff6d00; color: #fff; }
.mr-casc__pista { position: fixed; z-index: 6700; pointer-events: none; padding: 2px 8px; border-radius: 4px; font-size: 12px; color: #fff; box-shadow: 0 2px 8px #0004; max-width: 320px; }
.mr-casc__pista--ok { background: #2e7d32; }
.mr-casc__pista--no { background: #757575; }
.mr-casc__linea { position: fixed; inset: 0; z-index: 6600; pointer-events: none; }
/* #1953: puertos traseros durante el arrastre — verde cabe, rojo ocupado o no alcanza. */
.mr-puerto--punta-ok { outline: 3px solid #2e7d32 !important; outline-offset: 1px; background: #66bb6a66 !important; }
.mr-equipo--punta-ok { outline: 3px solid #2e7d32 !important; outline-offset: 2px; }
.mr-equipo--punta-no { outline: 3px solid #c62828 !important; outline-offset: 2px; }
.mr-puerto--punta-no { outline: 3px solid #c62828 !important; outline-offset: 1px; background: #ef535066 !important; }
</style>
