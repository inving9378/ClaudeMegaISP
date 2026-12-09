<template>
    <!-- #2174: splitter de la caja en «Banderas». Solo pantalla: emite «punto» y quien lo usa hace el arrastre. -->
    <section class="mr-spl" :class="[`mr-spl--${splitter.orientacion}`, { 'mr-spl--movible': hasEdit, 'mr-spl--arrastrando': arrastrando }]" :style="estiloLugar" :data-splitter="splitter.id" :aria-label="`Splitter ${splitter.nombre} ${splitter.relacion}`">
        <!-- #2231: el splitter se arrastra desde cualquier punto de la franja azul; sus botones (el ojo) siguen siendo clic. -->
        <header class="mr-spl__cab" :title="hasEdit ? 'Arrastrar para mover el splitter' : null" @pointerdown="desdeCabecera">
            <span v-if="hasEdit" class="mr-spl__asa" role="button" aria-label="Mover el splitter"><i v-for="n in 4" :key="n"></i></span>
            <strong class="mr-spl__nombre" :title="splitter.nombre">{{ splitter.nombre }}</strong>
            <slot name="acciones" />
            <!-- #2333: administrar el splitter desde su cabecera; solo con permiso de edición. -->
            <q-btn v-if="hasEdit" flat round dense size="8px" color="white" icon="more_vert" class="mr-spl__menu" :aria-label="`Acciones del splitter ${splitter.nombre}`">
                <q-menu anchor="bottom right" self="top right">
                    <q-list dense style="min-width: 190px">
                        <q-item v-close-popup clickable @click="emit('editar-splitter')">
                            <q-item-section avatar><q-icon name="edit" /></q-item-section>
                            <q-item-section>Editar splitter</q-item-section>
                        </q-item>
                        <q-item v-close-popup clickable @click="emit('invertir')">
                            <q-item-section avatar><q-icon name="compare_arrows" /></q-item-section>
                            <q-item-section>Invertir</q-item-section>
                        </q-item>
                        <q-item v-close-popup clickable class="text-negative" @click="emit('eliminar-splitter')">
                            <q-item-section avatar><q-icon name="delete" /></q-item-section>
                            <q-item-section>Eliminar</q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </q-btn>
        </header>
        <div class="mr-spl__cuerpo">
            <!-- #2231: bloque izquierdo = relación, su pérdida típica debajo y la bandera IN; junto a los puertos solo va el dB de cada fusión. -->
            <div class="mr-spl__in">
                <span class="mr-spl__relacion">{{ splitter.relacion }}</span>
                <span class="mr-spl__perdida" :title="splitter.tipica ? 'Pérdida típica de esta relación' : 'Pérdida del splitter'">
                    {{ splitter.perdida === null ? "— dB" : `${splitter.perdida} dB` }}<span v-if="splitter.tipica" class="mr-spl__nota">típica</span>
                </span>
                <!-- #2231: bandera IN con la fusión de entrada (valor con el código de color de la bandeja de llegada). -->
                <button
                    v-if="splitter.entrada"
                    type="button"
                    v-bind="atributos(splitter.entrada, ladoEntrada)"
                    @pointerdown.stop.prevent="tomar($event, splitter.entrada)"
                >
                    <span class="mr-spl__inNombre">IN</span>
                    <span class="mr-spl__inDb" :class="`mr-spl__inDb--${dbIn.calidad}`" :data-calidad="dbIn.calidad">{{ dbIn.texto }}</span>
                    <q-menu v-if="editableIn">
                        <q-list dense style="min-width: 220px">
                            <q-item v-close-popup clickable @click="emit('editar', filaIn())">
                                <q-item-section avatar><q-icon name="edit" /></q-item-section>
                                <q-item-section>Editar fusión de entrada (dB)</q-item-section>
                            </q-item>
                            <q-item v-close-popup clickable class="text-negative" @click="emit('eliminar', filaIn())">
                                <q-item-section avatar><q-icon name="delete" /></q-item-section>
                                <q-item-section>Eliminar fusión</q-item-section>
                            </q-item>
                        </q-list>
                    </q-menu>
                </button>
                <span v-if="splitter.entrada" class="mr-spl__notaPuerto" :data-nota="splitter.entrada.port.id" @pointerdown.stop><slot name="nota" :puerto="splitter.entrada" /></span>
            </div>
            <div class="mr-spl__salidas" :style="{ gridTemplateRows: `repeat(${filas}, auto)` }">
                <!-- #2324: mientras se arrastra un cliente de la bandeja inferior, solo las salidas libres lo reciben. -->
                <span
                    v-for="p in splitter.salidas"
                    :key="p.port.id"
                    class="mr-spl__salida"
                    :class="{ 'mr-spl__salida--cliente': p.cliente, 'mr-spl__salida--destino': recibe(p), 'mr-spl__salida--encima': recibe(p) && encima === p.port.id }"
                    @dragenter="(ev) => sobre(ev, p)"
                    @dragover="(ev) => sobre(ev, p)"
                    @dragleave="(ev) => !ev.currentTarget.contains(ev.relatedTarget) && (encima = null)"
                    @drop="(ev) => soltarCliente(ev, p)"
                >
                    <!-- #2231: pérdida de la fusión de esta salida pegada a su número (el mismo dato que su rombo). #2307: no en salidas a cliente (sin dB ni «Eliminar fusión»: quitarla desconectaría al cliente). -->
                    <button
                        v-if="p.fusion && !p.cliente"
                        type="button"
                        class="mr-spl__db"
                        :class="`mr-spl__db--${dbSalidas.get(p.port.id).calidad}`"
                        :data-calidad="dbSalidas.get(p.port.id).calidad"
                        :disabled="!editable(p.fusion)"
                        :title="`Fusión de la salida ${p.etiqueta}: ${dbSalidas.get(p.port.id).texto}`"
                    >
                        {{ dbSalidas.get(p.port.id).texto }}
                        <q-menu v-if="editable(p.fusion)">
                            <q-list dense style="min-width: 220px">
                                <q-item v-close-popup clickable @click="emit('editar', fila(p.fusion))">
                                    <q-item-section avatar><q-icon name="edit" /></q-item-section>
                                    <q-item-section>Editar fusión de la salida {{ p.etiqueta }} (dB)</q-item-section>
                                </q-item>
                                <q-item v-close-popup clickable class="text-negative" @click="emit('eliminar', fila(p.fusion))">
                                    <q-item-section avatar><q-icon name="delete" /></q-item-section>
                                    <q-item-section>Eliminar fusión</q-item-section>
                                </q-item>
                            </q-list>
                        </q-menu>
                    </button>
                    <!-- #2314: sin fusión o sin medir, «— dB» en gris (no clicable) para que el hueco no parezca olvido. -->
                    <span v-else class="mr-spl__db mr-spl__db--vacio" :data-calidad="dbSalidas.get(p.port.id).calidad">{{ dbSalidas.get(p.port.id).texto }}</span>
                    <!-- #2334: la nota de cada puerto, como en «Equipos y puertos»; la pone quien nos usa. -->
                    <span class="mr-spl__notaPuerto" :data-nota="p.port.id" @pointerdown.stop><slot name="nota" :puerto="p" /></span>
                    <button type="button" v-bind="atributos(p, ladoSalida)" @pointerdown.stop.prevent="tomar($event, p)">{{ p.etiqueta }}</button>
                    <!-- #2320: al lado de la salida, su cliente (la bandera la pone quien nos usa) o «Libre». -->
                    <div v-if="p.cliente" class="mr-spl__lado" @pointerdown.stop><slot name="cliente" :salida="p" :lado="ladoEntrada" /></div>
                    <!-- #2324: sin arrastre (táctil), tocar «Libre» abre la lista de clientes sin ligar. -->
                    <button v-else-if="p.libre && hasEdit" type="button" class="mr-spl__lado mr-spl__lado--libre mr-spl__lado--elegir" :aria-label="`Puerto ${p.etiqueta} libre: elegir cliente`">
                        Libre
                        <q-menu anchor="bottom middle" self="top middle">
                            <q-list dense class="mr-spl__clientes" style="min-width: 240px; max-height: 260px">
                                <q-item-label header class="q-py-xs">Ligar al puerto {{ p.etiqueta }}</q-item-label>
                                <q-item v-for="c in porLigar" :key="c.clienteId" v-close-popup clickable :data-cliente="c.clienteId" @click="emit('ligar', p, c)">
                                    <q-item-section>{{ c.numero }} - {{ c.nombre }}</q-item-section>
                                </q-item>
                                <q-item v-if="!porLigar.length"><q-item-section>No hay clientes sin ligar en esta charola.</q-item-section></q-item>
                            </q-list>
                        </q-menu>
                    </button>
                    <div v-else-if="p.libre" class="mr-spl__lado mr-spl__lado--libre">Libre</div>
                </span>
            </div>
        </div>
    </section>
</template>

<script setup>
import { escalaDe } from "../../helper/useZoomLienzo";
import { computed, onBeforeUnmount, ref } from "vue";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";
import { UMBRALES_DB } from "../../helper/banderasCaja";
import { dbDeFusion } from "../../helper/splitterBanderas";
import { resumenSalidas } from "../../helper/franjaDrops";
import { clienteArrastrado } from "../../helper/arrastreCliente";
import { COLA_SALIDA, topeVertical } from "../../helper/curvaBanderas";

const props = defineProps({
    // Una tarjeta de helper/splitterBanderas.js (tarjetasSplitter).
    splitter: { type: Object, required: true },
    hasEdit: Boolean,
    umbrales: { type: Object, default: () => UMBRALES_DB },
    // Desplazamiento desde su lugar de siempre.
    lugar: { type: Object, default: () => ({ dx: 0, dy: 0 }) },
    // #2324: clientes de la bandeja inferior que se pueden ligar (clientesPorLigar).
    porLigar: { type: Array, default: () => [] },
    // #2423: resumen de puertos bajo el splitter.
    franja: Boolean,
});
const emit = defineEmits(["punto", "editar", "eliminar", "mover", "soltar", "cancelar", "ligar", "editar-splitter", "invertir", "eliminar-splitter"]);

// ── #2423 — resumen de puertos ──────────────────────────────────────────────
const resumen = computed(() => resumenSalidas(props.splitter));
const estadoSalida = (p) => (!p.cliente ? "libre" : p.cliente.port?.client?.estado === "Activo" ? "activo" : "inactivo");

// ── #2324 — recibir un cliente arrastrado ────────────────────────────────────
const encima = ref(null);
const arrastrado = computed(() => props.porLigar.find((c) => c.clienteId === clienteArrastrado.value) ?? null);
const recibe = (p) => props.hasEdit && p.libre && !!arrastrado.value;
/** Sin `preventDefault` el navegador no deja soltar: así un puerto ocupado no acepta. */
const sobre = (ev, p) => {
    if (!recibe(p)) return;
    ev.preventDefault();
    ev.dataTransfer.dropEffect = "link";
    encima.value = p.port.id;
};
const soltarCliente = (ev, p) => {
    if (!recibe(p)) return;
    ev.preventDefault();
    const cliente = arrastrado.value;
    encima.value = null;
    clienteArrastrado.value = null;
    emit("ligar", p, cliente);
};

// ── #2231 — mover el splitter ────────────────────────────────────────────────
// A los lados no pasa de la orilla de la charola, aunque la pantalla sea más angosta que donde se guardó, y deja
// lugar para la cola y el rombo de cada lado. `MEDIO` = la mitad del ancho de la tarjeta (columna del centro).
const MEDIO = 89;
const ORILLA = MEDIO + COLA_SALIDA + 50;
// #2320: del lado de las salidas cuelgan las banderas de cliente (`ANCHO_LADO`, igual que en el CSS); la tarjeta queda
// corrida la mitad de eso y de ese lado el tope es la orilla de las banderas.
const ANCHO_LADO = 380;
const estiloLugar = computed(() => {
    const salidasDer = props.splitter.orientacion === "right";
    const min = `${(salidasDer ? ORILLA : MEDIO) + ANCHO_LADO / 2}px - 50cqw`;
    const max = `50cqw - ${(salidasDer ? MEDIO : ORILLA) + ANCHO_LADO / 2}px`;
    return { translate: `clamp(calc(${min}), ${props.lugar.dx}px, calc(${max})) ${props.lugar.dy}px` };
});
let soltarEscuchas = null;
const arrastrando = ref(false);
// Lo que dentro de la cabecera es un botón: con él no empieza el arrastre.
const INTERACTIVO = "button, a, input, select, textarea, .q-btn, [role='button']:not(.mr-spl__asa)";
/** Ratón o dedo (eventos de puntero) desde la cabecera; mismo camino de guardado, «Deshacer» y permiso. */
const desdeCabecera = (e) => {
    if (!props.hasEdit || e.button !== 0 || e.target.closest(INTERACTIVO)) return;
    e.preventDefault();
    e.stopPropagation();
    mover(e);
};
const mover = (e) => {
    const tarjeta = e.currentTarget.closest(".mr-spl");
    const marco = tarjeta.offsetParent.getBoundingClientRect();
    const r = tarjeta.getBoundingClientRect();
    // #2456 — con zoom la pantalla mide k veces el lienzo: medidas y movimiento del ratón se pasan a px del lienzo.
    const k = escalaDe(tarjeta.offsetParent);
    // Lo que se ve desplazada ahora (puede ser menos que lo guardado) y sus topes dentro de la charola.
    const x = Math.round((r.left - marco.left) / k - tarjeta.offsetLeft);
    const y = props.lugar.dy;
    const lado = COLA_SALIDA + 50;
    const salidasDer = props.splitter.orientacion === "right";
    const [margenIzq, margenDer] = salidasDer ? [lado, ANCHO_LADO] : [ANCHO_LADO, lado];
    const entre = (v, min, max) => Math.round(Math.min(Math.max(v, min), max));
    // #2231: hacia abajo, hasta donde llegan las entradas de la caja o, si es más, una vez su propio alto.
    const fondoEntradas = Math.max(0, ...[...tarjeta.offsetParent.querySelectorAll(".mr-ban__entrada")].map((n) => (n.getBoundingClientRect().bottom - marco.top) / k));
    const abajo = Math.max(fondoEntradas - tarjeta.offsetTop - tarjeta.offsetHeight, tarjeta.offsetHeight);
    let ultimo = null;
    const alMover = (m) => {
        ultimo = {
            dx: entre(x + (m.clientX - e.clientX) / k, x - (r.left - marco.left) / k + margenIzq, x + (marco.right - r.right) / k - margenDer),
            dy: topeVertical(y + (m.clientY - e.clientY) / k, tarjeta.offsetTop, abajo),
        };
        emit("mover", ultimo);
    };
    const alSoltar = () => {
        soltarEscuchas();
        if (ultimo) emit("soltar", ultimo);
    };
    const alTeclear = (k) => {
        if (k.key !== "Escape") return;
        soltarEscuchas();
        emit("cancelar");
    };
    // Si el sistema corta el gesto (táctil), se cancela igual que con Escape.
    const alCortar = () => {
        soltarEscuchas();
        emit("cancelar");
    };
    soltarEscuchas = () => {
        arrastrando.value = false;
        window.removeEventListener("pointermove", alMover);
        window.removeEventListener("pointerup", alSoltar);
        window.removeEventListener("pointercancel", alCortar);
        window.removeEventListener("keydown", alTeclear);
    };
    arrastrando.value = true;
    window.addEventListener("pointermove", alMover);
    window.addEventListener("pointerup", alSoltar);
    window.addEventListener("pointercancel", alCortar);
    window.addEventListener("keydown", alTeclear);
};
onBeforeUnmount(() => soltarEscuchas?.());

const AZUL = "#1e88e5";
const ladoEntrada = computed(() => (props.splitter.orientacion === "right" ? "izq" : "der"));
const ladoSalida = computed(() => (ladoEntrada.value === "izq" ? "der" : "izq"));
// #2320: una sola columna de salidas: al lado de cada una va su cliente o «Libre».
const filas = computed(() => Math.max(props.splitter.salidas.length, 1));

const jalable = (p) => props.hasEdit && p.libre;
const estilo = (p) => {
    // #2231: las salidas se ven como el splitter físico (blanco o pintado).
    if (p.cola) {
        const c = p.cola.numero ? colorPorNumero(p.cola.numero) : { hex: "#ffffff", texto: "#1e1e1e" };
        return { "--spl-fondo": c.hex, "--spl-texto": c.texto };
    }
    // El IN unido a un hilo toma su color, con el borde del color de su buffer (igual que «Equipos y puertos»).
    const color = p.hilo ? colorPorNumero(p.hilo.numero) : null;
    return color ? { background: color.hex, color: color.texto, borderColor: colorPorNumero(p.hilo.buffer).hex } : null;
};
const atributos = (p, sale) => {
    const cola = p.cola ? ` · cola ${p.cola.numero ? colorPorNumero(p.cola.numero).nombre.toLowerCase() : p.cola.nombre}` : "";
    return {
        class: ["mr-spl__puerto", { "mr-spl__puerto--salida": p.cola, "mr-spl__puerto--libre": p.libre, "mr-spl__puerto--jalable": jalable(p) }],
        style: estilo(p),
        title: p.con ? `${p.etiqueta}${cola}: conectado con ${p.con}` : `${p.etiqueta}${cola}: libre${props.hasEdit ? ", jálalo a un hilo" : ""}`,
        "data-ancla": p.clave,
        "data-sale": sale,
        "data-suelta": "",
        "data-puerto": p.port.id,
    };
};
// #2231: la pérdida de la entrada y la de cada salida salen de su fusión (un solo dato, el mismo del rombo).
const dbIn = computed(() => dbDeFusion(props.splitter.entrada?.fusion, props.umbrales));
const dbSalidas = computed(() => new Map(props.splitter.salidas.map((p) => [p.port.id, dbDeFusion(p.fusion, props.umbrales)])));
const editable = (fusion) => props.hasEdit && (fusion?.id ?? null) !== null;
const editableIn = computed(() => editable(props.splitter.entrada?.fusion));
// Misma forma que una línea del diagrama: la reciben `editar` y `eliminar` de AccionesFusion.
const fila = (fusion) => ({ uniones: [fusion], ids: [fusion.id] });
const filaIn = () => fila(props.splitter.entrada.fusion);
const tomar = (evento, p) => jalable(p) && emit("punto", { evento, puerto: p.port.id, color: AZUL });
</script>

<style>
.mr-spl { position: relative; z-index: 2; display: flex; flex-direction: column; min-width: 0; background: var(--ban-tarjeta); border: 1px solid var(--ban-azul); border-radius: 8px; box-shadow: 0 2px 8px #0003; }
.mr-spl__cab { display: flex; align-items: center; gap: 4px; padding: 3px 4px 3px 8px; background: #1e88e5; color: #fff; border-radius: 7px 7px 0 0; }
.mr-spl__nombre { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; }
.mr-spl--movible { border: 1px dashed var(--ban-azul); }
.mr-spl__menu { flex: none; }
/* El `.row` de Bootstrap ensancha el contenido y el icono del botón. */
.mr-spl__menu .q-btn__content, .mr-spl__menu .q-btn__content > .q-icon { margin: 0; padding: 0; }
.mr-spl__asa { flex: none; display: grid; grid-template-columns: repeat(2, 4px); gap: 3px; padding: 4px 3px; }
/* #2231: toda la franja azul es el asa (mano al pasar, sin desplazar la página al tocarla); sus botones siguen con su cursor. */
.mr-spl--movible .mr-spl__cab { cursor: grab; touch-action: none; user-select: none; }
.mr-spl--movible .mr-spl__cab :is(button, a, .q-btn) { cursor: pointer; }
.mr-spl--arrastrando .mr-spl__cab { cursor: grabbing; }
.mr-spl__asa i { width: 4px; height: 4px; border-radius: 50%; background: #fff; }
.mr-spl__cuerpo { display: flex; align-items: center; gap: 6px; padding: 6px; }
.mr-spl--left .mr-spl__cuerpo { flex-direction: row-reverse; }
.mr-spl__relacion { font-size: 18px; font-weight: 700; line-height: 1.1; color: var(--ban-fg); }
.mr-spl__perdida { display: flex; flex-direction: column; align-items: center; margin-bottom: 4px; font-size: 11px; line-height: 1.2; color: var(--ban-fg); white-space: nowrap; }
.mr-spl__nota { font-size: 9px; color: var(--ban-sub); }
.mr-spl__salidas { display: grid; grid-auto-flow: column; gap: 4px; margin-left: auto; }
.mr-spl--left .mr-spl__salidas { margin-left: 0; margin-right: auto; }
/* #2231: cada salida = su pérdida (hacia dentro) + su número (hacia la orilla, de donde sale la línea). */
.mr-spl__salida { position: relative; display: flex; align-items: center; justify-content: flex-end; gap: 2px; min-height: 24px; }
/* #2320: filas altas solo donde hay cliente; su bandera (76 px) queda centrada en la salida, sin tocar a las vecinas. */
.mr-spl__salida--cliente { min-height: 80px; }
/* #2334: hueco fijo (con o sin botón) para que los números queden alineados. */
.mr-spl__notaPuerto { flex: none; display: flex; align-items: center; justify-content: center; width: 20px; min-height: 20px; }
.mr-spl__notaPuerto .q-btn { width: 20px !important; height: 20px; min-width: 20px; min-height: 0; padding: 0 !important; font-size: 8px !important; }
/* El `.row` de Bootstrap ensancha el icono de un botón chico. */
.mr-spl__notaPuerto .q-btn .q-btn__content { margin: 0; }
.mr-spl__notaPuerto .q-btn .q-btn__content > .q-icon { padding: 0; margin: 0; }
.mr-spl__lado { position: absolute; top: 50%; left: calc(100% + 91px); width: 296px; transform: translateY(-50%); }
.mr-spl--left .mr-spl__lado { left: auto; right: calc(100% + 91px); }
.mr-spl__lado--libre { height: 22px; font-size: 11px; line-height: 20px; text-align: center; border: 1px dashed #90a4ae; border-radius: 4px; background: var(--ban-bg); color: var(--ban-sub); }
.mr-spl--left .mr-spl__salida { flex-direction: row-reverse; }
.mr-spl__lado--elegir { padding: 0; cursor: pointer; }
.mr-spl__lado--elegir:hover, .mr-spl__lado--elegir:focus-visible { border-color: #1e88e5; }
/* #2324: al arrastrar un cliente, los puertos libres se resaltan; el que está debajo, más fuerte. */
.mr-spl__salida--destino .mr-spl__lado--libre { border: 2px solid #1e88e5; background: #1e88e533; color: var(--ban-fg); line-height: 18px; }
.mr-spl__salida--destino .mr-spl__puerto { border: 2px solid #1e88e5; box-shadow: 0 0 0 3px #1e88e566; }
.mr-spl__salida--encima .mr-spl__lado--libre { background: #1e88e5; color: #fff; }
[data-layout-mode="dark"] .mr-spl__salida--encima .mr-spl__lado--libre:not(#_) { color: #fff !important; }
.mr-spl__db { flex: none; min-width: 44px; height: 16px; padding: 0 3px; border: 0; border-radius: 3px; font-size: 10px; line-height: 16px; white-space: nowrap; text-align: center; background: #546e7a; color: #fff; cursor: default; }
.mr-spl__db:not(:disabled) { cursor: pointer; }
.mr-spl__db--buena { background: #2e7d32; }
.mr-spl__db--regular { background: #ffb300; color: #1e1e1e; }
.mr-spl__db--mala { background: #c62828; }
.mr-spl__db--vacio { background: none; color: #607d8b; }
[data-layout-mode="dark"] .mr-spl__db:not(#_) { color: #fff !important; }
[data-layout-mode="dark"] .mr-spl__db--regular:not(#_) { color: #1e1e1e !important; }
[data-layout-mode="dark"] .mr-spl__db--vacio:not(#_) { color: #90a4ae !important; }
.mr-spl__puerto { width: 28px; height: 22px; flex: none; padding: 0; font-size: 11px; font-weight: 700; line-height: 1; border: 3px solid var(--ban-azul); border-radius: 4px; background: var(--ban-azul); color: #fff; box-shadow: 0 0 0 1px #0006; touch-action: none; cursor: default; }
.mr-spl__in { display: flex; flex-direction: column; align-items: center; gap: 2px; }
.mr-spl__in .mr-spl__puerto { width: 58px; height: auto; min-height: 40px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; padding: 3px 1px; }
.mr-spl__in .mr-spl__puerto:not(.mr-spl__puerto--libre) { cursor: pointer; }
.mr-spl__inNombre { font-size: 12px; }
.mr-spl__inDb { padding: 1px 3px; border-radius: 3px; font-size: 10px; white-space: nowrap; background: #546e7a; color: #fff; }
.mr-spl__inDb--buena { background: #2e7d32; }
.mr-spl__inDb--regular { background: #ffb300; color: #1e1e1e; }
.mr-spl__inDb--mala { background: #c62828; }
.mr-spl__puerto--libre { background: var(--ban-bg); color: var(--ban-fg); border-width: 1px; }
.mr-spl__puerto--salida { background: var(--spl-fondo); color: var(--spl-texto); border: 2px solid #78909c; }
.mr-spl__puerto--salida.mr-spl__puerto--libre { border: 2px dashed #90a4ae; }
[data-layout-mode="dark"] .mr-spl__puerto--salida:not(#_) { color: var(--spl-texto) !important; }
.mr-spl__puerto--jalable { cursor: grab; }
.mr-spl__puerto--jalable:hover { box-shadow: 0 0 0 3px #1e88e566; }
/* El color global de span en oscuro no debe pisar el texto de la cabecera. */
[data-layout-mode="dark"] .mr-spl__cab *:not(#_) { color: #fff !important; }
[data-layout-mode="dark"] .mr-spl__inDb:not(#_) { color: #fff !important; }
[data-layout-mode="dark"] .mr-spl__inDb--regular:not(#_) { color: #1e1e1e !important; }
.mr-spl__resumen { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 4px 8px 6px; font-size: 11px; }
.mr-spl__cuadros { display: inline-flex; gap: 3px; flex-wrap: wrap; }
.mr-spl__cuadro { font-style: normal; width: 18px; height: 18px; box-sizing: border-box; border-radius: 3px; display: inline-flex; align-items: center; justify-content: center; font-size: 10px; border: 1px solid transparent; }
.mr-spl__cuadro--activo { background: #1e88e5; color: #fff; }
.mr-spl__cuadro--inactivo { background: #cfd8dc; color: #37474f; }
.mr-spl__cuadro--libre { border: 1px dashed currentColor; opacity: 0.7; }
</style>
