<template>
    <!-- #1423: la placa frontal ES el equipo en el rack. #1595: mide exactamente sus U (`alto`), con la
         cabecera compacta dentro; los puertos llenan el ancho en bahías y su tamaño sale del espacio
         (helper/placaRack.js). Lo que no quepa con el mínimo se recorta y se avisa; nunca se encima. -->
    <div
        class="mr-placa-equipo"
        :id="`${device.type}-${device.id}`"
        :style="{ height: plegado ? 'auto' : `${alto}px` }"
        :class="{ 'mr-placa-equipo--plegado': plegado, 'mr-placa-equipo--activo': ['switch', 'router', 'olt'].includes(device.type), 'mr-placa-equipo--pasivo': ['odf', 'organizer'].includes(device.type) }"
    >
        <div class="mr-placa-equipo__barra draggable">
            <q-icon v-if="hasEdit" name="drag_indicator" size="14px" class="mr-placa-equipo__asa" />
            <span class="mr-placa-equipo__nombre" :title="`${device.name} · ${tipoTexto} · ${totalPuertos} puertos`"
                >{{ device.name }}<span class="mr-placa-equipo__tipo"> · {{ tipoTexto }} · {{ totalPuertos }} p</span></span
            >
            <!-- #1663: regla de numeración del motor único («1 → 24», «24 ← 1», «2 filas · impares arriba») -->
            <span v-if="reglaCabecera" class="mr-placa-equipo__regla" :title="`Numeración: ${reglaCabecera} (el puerto 1 lleva la marca «1º»)`">{{ reglaCabecera }}</span>
            <!-- #1607: el aviso de que no caben los puertos va en la cabecera (antes flotaba sobre los puertos).
                 #1601: el aviso abre la vista detalle (el acercamiento del equipo, con TODOS sus puertos y sin recorte);
                 no cambia U, posiciones ni racks. -->
            <span class="mr-placa-equipo__botones" @pointerdown.stop>
                <!-- #1671: cabecera única (ojito, editar, resto, eliminar al final); plegar/U se quedan aquí -->
                <cabecera-equipo
                    :device="device"
                    :has-edit="hasEdit"
                    :aviso-u="avisoU"
                    movible
                    @mover="emit('mover')"
                    :olt-datos="oltDatos"
                    @update="(d) => emit('update', d)"
                    @acercar="emit('acercar')"
                    @change-direction="emit('change-direction')"
                    @ligar-olt="emit('ligar-olt')"
                    @eliminar="confirmar = true"
                />
                <q-btn flat round dense size="xs" :icon="plegado ? 'unfold_more' : 'unfold_less'" @click.stop="alternarPlegado"
                    ><q-tooltip>{{ plegado ? "Desplegar" : "Plegar" }}</q-tooltip></q-btn
                >
            </span>
            <!-- Sin slots a propósito: un slot con variables del v-for del rack obliga a re-pintar cada placa
                 cada vez que el lienzo cambia (p. ej. en cada cuadro al arrastrar un rack). -->
            <span v-if="rango" class="mr-placa-equipo__u" @pointerdown.stop>
                <q-btn v-if="hasEdit" flat dense round size="xs" icon="remove" :disable="unidades <= 1" @click.stop="emit('cambiar-alto', -1)"
                    ><q-tooltip>Quitar 1U de altura</q-tooltip></q-btn
                >
                <span class="mr-placa-equipo__rango">{{ rango }}</span>
                <q-btn v-if="hasEdit" flat dense round size="xs" icon="add" @click.stop="emit('cambiar-alto', 1)"><q-tooltip>Agregar 1U de altura</q-tooltip></q-btn>
            </span>
        </div>
        <!-- #2165: clic, doble clic y teclado de TODOS los puertos y puntitos se atienden aquí (data-puerto /
             data-punto); ningún puerto lleva escuchas propias. -->
        <div v-show="!plegado" ref="cuerpo" class="mr-placa-equipo__cuerpo" v-on="eventosDeCuerpo" @scroll.passive="emit('redraw')">
            <!-- Equipo con imagen de catálogo y puertos en su posición real: el dibujo cabe en su alto. -->
            <svg v-if="conPosicion" class="mr-placa mr-placa--catalogo" :viewBox="`0 0 ${anchoSvg} ${altoSvg}`" preserveAspectRatio="xMidYMid meet" role="img" :aria-label="device.name">
                <image v-if="url" :href="url" x="0" y="0" :width="anchoSvg" :height="altoSvg" preserveAspectRatio="xMidYMid slice" />
                <rect v-else x="0" y="0" :width="anchoSvg" :height="altoSvg" rx="2" fill="#2b3042" stroke="#4a5170" />
                <g v-for="c in celdasCatalogo" :key="c.p.id" :data-puerto="c.p.element_id">
                    <rect :id="c.p.element_id" :x="c.x" :y="c.y" :width="c.w" :height="12" rx="1.5" :class="{ 'map-port-active': c.p.selected, 'mr-puerto__on-svg': puertoEncendido(c.p.id) }" :fill="c.usado || c.hilos.length ? c.color : '#11141f'" :stroke="puertoEncendido(c.p.id) ? '#ff9800' : puertoResaltado(c.p.id) ? '#1e88e5' : COLOR_FUSION[c.hilos[0]?.calidad] ?? c.color" :stroke-width="puertoEncendido(c.p.id) ? 3 : puertoResaltado(c.p.id) ? 3.2 : 1.6" />
                    <title>{{ c.texto }}</title>
                    <!-- #2158: punto del color del hilo conectado -->
                    <circle v-if="c.hilos.length" class="mr-puerto__hilo-svg" :cx="c.x + c.w / 2" :cy="c.y + 6" r="2.8" :fill="c.hilos[0].hex" />
                    <!-- #3152: lado A/B del par dual -->
                    <g v-if="c.dual" class="mr-puerto__dual-svg">
                        <rect :x="c.x + c.w - 5" :y="c.y + 6" width="6" height="7" rx="1" :fill="c.dual.color" />
                        <text :x="c.x + c.w - 2" :y="c.y + 11.6">{{ c.dual.lado }}</text>
                    </g>
                </g>
            </svg>
            <!-- #1607: la OLT se ve como chasis (un bloque por tarjeta, con su encabezado; uplink y consola aparte). -->
            <div
                v-else
                ref="puertosEl"
                class="mr-placa mr-puertos"
                :class="{ 'mr-puertos--tarjetas': esOlt, 'mr-puertos--ancla-der': anclaDer }"
                :data-ancla-der="anclaDer ? 1 : null"
                :style="[{ padding: `${PAD_Y}px ${esOlt ? PAD_X_OLT : PAD_X}px`, gap: `${esOlt ? GAP_TARJETAS : GAP_BAHIA}px` }, estiloFuentes, estiloEscala]"
                @mouseover="ponerTitulo"
                @mouseleave="cruce = null"
            >
                <div v-for="(b, k) in bloquesVista" :key="b.clave ?? k" :class="{ 'mr-tarjeta': esOlt }">
                <div v-if="b.titulo" class="mr-tarjeta__cab" :title="b.titulo">
                    <span class="mr-tarjeta__titulo">{{ b.titulo }}</span>
                    <!-- #1614: sentido de numeración de la tarjeta, a simple vista; con permiso, clic = invertir (solo orden visual) -->
                    <span
                        v-if="b.sentido"
                        class="mr-tarjeta__sentido"
                        :class="{ 'mr-tarjeta__sentido--editable': hasEdit }"
                        :title="`Numeración ${b.sentido.invertido ? 'de derecha a izquierda' : 'de izquierda a derecha'}${hasEdit ? ' · clic para invertir' : ''}${esOlt ? ' · la marca naranja del puerto 0 señala el inicio de la tarjeta' : ''}`"
                        @pointerdown.stop
                        @click.stop="hasEdit && invertirSentido(b)"
                        >{{ b.sentido.texto }}</span
                    >
                </div>
                <!-- #1663: encabezado de colores de fibra (modo buffer de 12): franja + dos letras sobre cada columna -->
                <div v-if="b.fibras" class="mr-fibras" :style="estiloFibras(b)">
                    <span v-if="b.rotulos" />
                    <span v-for="f in b.fibras" :key="f.columna" class="mr-fibra mr-fibra--clic" :class="{ 'mr-fibra--cruce': cruce?.columna === f.columna, 'mr-fibra--sel': hiloSel === f.columna }" :title="`Fibra ${f.columna} · ${f.nombre} · clic para resaltar la columna`" role="button" :aria-pressed="hiloSel === f.columna" @click.stop="elegirHilo(f)">
                        <span class="mr-fibra__codigo">{{ f.codigo }}</span><span class="mr-fibra__color" :style="{ background: f.hex }" />
                    </span>
                </div>
                <!-- #2983: nombre y color del hilo elegido -->
                <div v-if="b.fibras && bufferSelInfo" class="mr-hilo-sel"><span class="mr-hilo-sel__color" :style="{ background: bufferSelInfo.hex }" />Buffer {{ bufferSelInfo.n }}{{ bufferSelInfo.nombre ? ` · ${bufferSelInfo.nombre}` : '' }}</div>
                <div v-if="b.fibras && hiloSelInfo" class="mr-hilo-sel"><span class="mr-hilo-sel__color" :style="{ background: hiloSelInfo.hex }" />Hilo {{ hiloSelInfo.columna }} · {{ hiloSelInfo.nombre }}</div>
                <div
                    class="mr-bahia"
                    :class="{ 'mr-bahia--servicio': b.secundaria, 'mr-bahia--fisica': disposicion.fisico && !esOlt }"
                    :style="{ width: esOlt ? '100%' : `${b.ancho}px`, gridTemplateColumns: b.rotulos ? `${disposicion.anchoRotulo}px repeat(${b.cols}, 1fr)` : `repeat(${b.cols}, 1fr)`, gridAutoRows: `${altoPuertoVista}px`, gap: `${esOlt ? GAP_TARJETA : (disposicion.gap ?? GAP)}px` }"
                >
                    <template v-for="c in b.celdas" :key="c.rotulo ? `buffer-${c.n}` : c.p.id">
                    <!-- #1657: rótulo del buffer (la fila), con su color si el preset lo tiene -->
                    <div v-if="c.rotulo" class="mr-buffer mr-buffer--clic" :class="{ 'mr-buffer--corto': rotuloCorto, 'mr-buffer--cruce': cruce?.fila === c.n, 'mr-buffer--sel': bufferSel === c.n }" :title="(c.color ? `Buffer ${c.n} · ${c.color.nombre}` : `Buffer ${c.n}`) + ' · clic para resaltar la fila'" role="button" :aria-pressed="bufferSel === c.n" @click.stop="elegirBuffer(c.n)">
                        <span class="mr-buffer__letra">{{ textoBuffer(c.n, rotuloCorto) }}</span><span v-if="c.color" class="mr-buffer__linea" :style="{ background: c.color.hex }" />
                    </div>
                    <div
                        v-else
                        :id="c.p.element_id"
                        :data-puerto="c.p.element_id"
                        class="mr-puerto"
                        :title="esOlt && esPuertoCero(c.p) ? 'Puerto 0 de la tarjeta: la marca naranja solo señala dónde empieza la tarjeta' : null"
                        :style="estiloPuerto(c)"
                        :class="[
                            `mr-puerto--${c.clase}`,
                            `mr-puerto--${c.forma}`,
                            {
                                'mr-puerto--ocupado': c.usado || c.hilos.length,
                                'mr-puerto--con-hilo': c.hilos.length,
                                [`mr-puerto--fusion-${c.hilos[0]?.calidad}`]: !!c.hilos[0]?.calidad,
                                'mr-puerto--resaltado': puertoResaltado(c.p.id),
                                'mr-puerto--encendido': puertoEncendido(c.p.id),
                                'mr-puerto--servicio': c.p.type === 'console',
                                'mr-puerto--cero': esOlt && esPuertoCero(c.p),
                                'mr-puerto--detalle': detalleId === c.p.element_id,
                                'mr-puerto--origen': c.p.selected,
                                'map-port-active': c.p.selected,
                                'mr-puerto--primero': c.numero === 1,
                                'mr-puerto--fuera': fuera.has(c.p.element_id),
                                'mr-puerto--entrada': !!tinteEntrada(c),
                                'mr-puerto--entrada-atenuado': tinteEntrada(c)?.atenuado,
                                'mr-puerto--cruce': cruce && c.hilo && (c.hilo.fila === cruce.fila || c.hilo.columna === cruce.columna),
                                'mr-puerto--hilo-sel': c.hilo && ((hiloSel && c.hilo.columna === hiloSel) || (bufferSel && c.hilo.fila === bufferSel)),
                                'mr-puerto--dual': ladosPuerto.has(c.p.id),
                                'mr-puerto--dual-costados': ladosPuerto.has(c.p.id) && ladosAlCostado,
                            },
                        ]"
                    >
                        <!-- #2054: tamaño y lugar del número salen de la regla única (helper/numeroPuerto.js) -->
                        <span class="mr-puerto__num" :style="estiloNumero.get(c.p.element_id)">{{ c.etiqueta }}</span>
                        <!-- #2158: punto del color del hilo conectado (cable, buffer e hilo en el recuadro del puerto) -->
                        <span v-if="c.hilos.length" class="mr-puerto__hilo" :style="{ background: c.hilos[0].hex }" aria-hidden="true" />
                        <!-- #3152: lado A/B del par dual, con el color de su fibra (esquina inferior derecha) -->
                        <span v-if="c.dual" class="mr-puerto__dual" :style="{ background: c.dual.color }" aria-hidden="true">{{ c.dual.lado }}</span>
                        <!-- #3144: SFP dual → un cuadrito por lado con el color de su fibra. #3060: clic en un cuadrito libre elige
                             ese lado (luego un puerto libre del ODF); el resto del puerto se selecciona y enciende igual -->
                        <span v-if="ladosPuerto.has(c.p.id)" class="mr-puerto__lados" :style="{ '--mr-lado': `${TAMANO_MIN_CUADRITO}px` }">
                            <span
                                v-for="l in LADOS_DUAL"
                                :key="l"
                                class="mr-puerto__lado"
                                :class="{ 'mr-puerto__lado--ocupado': ladosPuerto.get(c.p.id)[l].ocupado, 'mr-puerto__lado--sel': ladoSel(c.p, l) }"
                                :style="{ backgroundColor: ladosPuerto.get(c.p.id)[l].color }"
                                :data-lado="l"
                                :title="`Lado ${l}${ladosPuerto.get(c.p.id)[l].ocupado ? ' · ocupado' : ' · libre'}`"
                                >{{ l }}</span
                            >
                        </span>
                        <!-- #1663: el puerto 1 de un equipo con disposición lleva la marca ámbar «1º» -->
                        <span v-if="c.numero === 1" class="mr-puerto__primero">1º</span>
                        <!-- #1615: zona del puerto PON (código del site + zona guardada) -->
                        <span v-if="esOlt && c.p.type === 'out' && c.p.zone" class="mr-puerto__zona">{{ etiquetaZona(zonas?.codigo, c.p.zone) }}</span>
                    </div>
                    </template>
                </div>
                <!-- #1663: la MISMA franja de fibras debajo del equipo -->
                <div v-if="b.fibras && fibrasAbajo" class="mr-fibras mr-fibras--abajo" :style="estiloFibras(b)" aria-hidden="true">
                    <span v-if="b.rotulos" />
                    <span v-for="f in b.fibras" :key="f.columna" class="mr-fibra" :class="{ 'mr-fibra--cruce': cruce?.columna === f.columna }" :title="`Fibra ${f.columna} · ${f.nombre}`">
                        <span class="mr-fibra__color" :style="{ background: f.hex }" /><span class="mr-fibra__codigo">{{ f.codigo }}</span>
                    </span>
                </div>
                </div>
            </div>
        </div>
        <dialog-confirm :show="confirmar" message="Seguro que deseas eliminar este dispositivo" @yes="eliminar" @no="confirmar = false" />
    </div>
</template>

<script>
import axios from "axios";
// Catálogo compartido entre todas las placas: una sola petición por carga de página.
let promesaCatalogo = null;
const cargarCatalogo = () => (promesaCatalogo ??= axios.get("/mapa-red/api/equipos-catalogo").then((r) => r.data?.modelos ?? []).catch(() => []));
</script>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from "vue";
import { anchoPlaca } from "../../helper/lienzoSite";
import { connections, devices, getConnectionByPort, routes } from "../../../../../composables/useMapConnections";
import { changeCardOLTDirection, destroyDevice } from "../../helper/devices-request";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import { message } from "../../../../../helpers/toastMsg";
import { puertoEncendido, eventosPunto } from "../../../../../composables/useRutasFijas";
import { hilosDePuerto, puertoResaltado } from "../../../../../composables/useHilosPuerto";
import { textoHiloPuerto } from "../../helper/hilosPuerto";
import { AVISO_DOBLE_CLIC, tocaAvisar } from "../../helper/dobleClicPuerto";
import { eventosDelegados } from "../../helper/puertosDelegados";
import {
    CABECERA,
    COLOR_CONECTOR,
    GAP,
    GAP_BAHIA,
    GAP_TARJETA,
    GAP_TARJETAS,
    PAD_X_OLT,
    disposicionTarjetas,
    esPuertoCero,
    etiquetaTarjetaPuerto,
    etiquetaZona,
    fuentesCelda,
    tarjetasDeOlt,
    PAD_X,
    PAD_Y,
    conectorDe,
    disposicionPuertos,
    etiquetaPuerto,
    lugarEnvuelto,
    separarPuertos,
    textoDetalle,
    ANCHO_BUFFER_CORTO,
    ENCABEZADO_FIBRA,
    encabezadoFibras,
    puertosConDisposicion,
    colorHiloBuffer,
    textoBuffer,
    cuadriculaDe,
    espejarFilas,
    columnaUltimaFila,
} from "../../helper/placaRack";
import { coloresFibra } from "../../../../../helpers/coloresFibra";
import { etiquetaRegla, normalizarDisposicion } from "../../helper/disposicionRack";
import CabeceraEquipo from "./CabeceraEquipo.vue";
import { esOrganizador, puertosDeCara } from "../../helper/caraPuerto";
import { marcaDualEnCara, marcasDualOdf } from "../../helper/conexionDual";
import { LADOS_DUAL, TAMANO_MIN_CUADRITO, esPuertoDual, estadoLadosDual } from "../../helper/puertoDual";
import DialogConfirm from "./DialogConfirm.vue";
import { numeroDeCelda, tinteDePuerto } from "../../helper/entradasOdf.js";
import { numeroEnPuerto, LETRA_MINIMA } from "../../helper/numeroPuerto";

const COLOR_FUSION = { buena: "#2e7d32", regular: "#f9a825", mala: "#c62828" };

const props = defineProps({
    device: { type: Object, required: true },
    hasEdit: Boolean,
    cara: { type: String, default: "frente" },
    /** Alto total del equipo en px (U × alto de 1U); la cabecera va dentro. */
    alto: { type: Number, default: 57 },
    /** element_id del puerto cuyo detalle se muestra bajo el rack (se resalta con contorno). */
    detalleId: { type: String, default: null },
    /** #1608: datos de la OLT ligada (contrato FuenteDatosOlt): { olt, tarjetas: [{slot, tipo, …}] } o null. */
    oltDatos: { type: Object, default: null },
    /** #1615: configuración de zonas del site: { codigo, prefijo } (la etiqueta de zona = codigo + zona). */
    zonas: { type: Object, default: null },
    /** «U2–5 · 4U» y su alto en U (para los botones −/+). */
    rango: { type: String, default: "" },
    unidades: { type: Number, default: 1 },
    /** #1690 (E2c): troncales del plan de entradas con su color ({id,color,hilos,desfase}); tintan SOLO los puertos que alimentan. */
    tintes: { type: Array, default: () => [] },
    /** #1690 (E2c): id de la troncal resaltada (cursor o clic); las demás se atenúan. */
    entradaResaltada: { type: String, default: null },
});
const emit = defineEmits(["toggle", "detalle", "redraw", "removed", "update", "change-direction", "acercar", "cambiar-alto", "ligar-olt", "mover"]);

const TIPOS = { organizer: "ODF", router: "Router", switch: "Switch", olt: "OLT", splitter: "Splitter" };
const tipoTexto = computed(() => TIPOS[props.device.type] ?? props.device.type);

const url = ref(null);
const plegado = ref(false);
const confirmar = ref(false);
const cuerpo = ref(null);
const anchoCuerpo = ref(0);
// #2967: escala proporcional (zoom) cuando el ancho natural del equipo excede el del cuerpo; sin scroll horizontal ni puertos recortados.
const puertosEl = ref(null);
const escala = ref(1);
const estiloEscala = computed(() => (escala.value < 1 ? { zoom: escala.value } : {}));
const recalcularEscala = () => {
    const c = cuerpo.value;
    const p = puertosEl.value;
    if (!c || !p || !c.clientWidth) return;
    // #2991: el ancho natural se mide SIN zoom (quitándolo un instante): dividir scrollWidth entre la escala falla según
    // cómo reporte el navegador las medidas con zoom y la escala se iba encogiendo hasta dejar una tira diminuta.
    const zoomPrevio = p.style.zoom;
    p.style.zoom = "";
    const natural = p.scrollWidth;
    p.style.zoom = zoomPrevio;
    const nueva = natural > c.clientWidth ? Math.max(0.2, Math.floor((c.clientWidth / natural) * 1000) / 1000) : 1;
    if (Math.abs(nueva - escala.value) > 0.002) escala.value = nueva;
};

// #2067: la vista trasera de un organizador muestra su lado trasero (regla única en helper/caraPuerto.js).
const puertos = computed(() => puertosDeCara(props.device, props.cara));
const totalPuertos = computed(() => puertos.value.length);

// ── Detalle de un puerto (tooltip y línea bajo el rack) ─────────────────────────────────────────
const nombreDe = (lista, id) => lista.find((x) => x.id === id)?.name ?? null;
const destinoDe = (p) => {
    const con = getConnectionByPort(p);
    if (!con) return null;
    const otro = con.from_element === p.element_id ? con.to : con.from;
    if (!otro) return null;
    if (otro.device_id) {
        const equipo = nombreDe(devices.value, otro.device_id) ?? "Equipo";
        return `${equipo} · Puerto ${otro.card ? etiquetaTarjetaPuerto(otro.card, otro.name) : etiquetaPuerto(otro.name, 0, 2)}`;
    }
    if (otro.fiber_id) {
        const ruta = routes.value.find((r) => r.id === otro.fiber_id);
        return `${ruta?.name ?? ruta?.text_node ?? "Troncal"} · Hilo ${otro.number ?? otro.name ?? ""}`.trim();
    }
    return null;
};
// #2218: la lámpara encendida toma el color del conector (verde APC, azul UPC, neutro sin dato).
// #3042: letrero breve la primera vez que alguien enciende un puerto con doble clic.
const avisarDobleClic = () => { if (tocaAvisar(window.localStorage)) message(AVISO_DOBLE_CLIC, "info"); };
// #3152 — marcas A/B del par dual en los puertos del ODF: un solo Map (id de puerto) por render, no por puerto.
const marcasPuerto = computed(() => {
    const mapa = new Map();
    if (!esOrganizador(props.device.type)) return mapa;
    const marcas = marcasDualOdf(connections.value);
    if (!(props.device.ports ?? []).some((p) => marcas.has(Number(p.id)))) return mapa;
    const delEquipo = new Map(devices.value.flatMap((d) => d.ports ?? []).map((p) => [Number(p.id), p]));
    puertos.value.forEach((p) => {
        const m = marcaDualEnCara(props.device, p, marcas);
        if (!m) return;
        const sfp = delEquipo.get(m.puertoEquipoId);
        const numero = sfp ? (sfp.card ? etiquetaTarjetaPuerto(sfp.card, sfp.name) : etiquetaPuerto(sfp.name, 0, 2)) : null;
        const texto = `SFP dual · lado ${m.lado}${numero ? ` · puerto ${numero} del equipo` : ""}`;
        mapa.set(p.id, { lado: m.lado, color: m.color, texto });
    });
    return mapa;
});
// #3144 — estado A/B de los puertos SFP dual: un solo Map (id de puerto) por render, no por cuadrito.
const ladosPuerto = computed(() => {
    const duales = puertos.value.filter((p) => esPuertoDual(props.device.type, p));
    if (!duales.length) return new Map();
    const conLado = connections.value.filter((c) => c.data?.dual?.lado);
    return new Map(duales.map((p) => [p.id, estadoLadosDual(p, conLado)]));
});
const celda = (p, i, total, extra = {}, etiquetaFija = null) => {
    const usado = getConnectionByPort(p) !== null;
    const conector = conectorDe(props.device.type, p.conector_tipo, p);
    // #1663: en un router/switch con disposición, el tipo del grupo (Cobre, SFP, SFP+, QSFP) dice el conector.
    // #2263: un grupo de fibra (SFP) conserva su APC/UPC.
    if (extra.tipoGrupo) conector.texto = ["cobre", "sindato"].includes(conector.clase) ? extra.tipoGrupo.texto : `${extra.tipoGrupo.texto} · ${conector.clase.toUpperCase()}`;
    const etiqueta = etiquetaFija ?? etiquetaPuerto(p.name, i, total);
    // #2158: hilo(s) conectados a este puerto; `usado` sigue siendo solo la conexión del lienzo viejo (jumpers).
    const hilos = hilosDePuerto(p.id);
    const ocupado = usado || hilos.length > 0;
    const origenHilos = hilos.map(textoHiloPuerto).join(" / ");
    const dual = marcasPuerto.value.get(p.id) ?? null;
    return {
        p,
        dual,
        usado,
        hilos,
        etiqueta,
        clase: conector.clase,
        forma: conector.forma,
        color: COLOR_CONECTOR[conector.clase],
        get texto() {
            const detalle = textoDetalle({ etiqueta, conector: conector.texto, ocupado, destino: origenHilos || (usado ? destinoDe(p) : null), hilo: extra.hilo ?? null });
            return dual ? `${detalle} · ${dual.texto}` : detalle;
        },
        /** Tooltip: con la zona delante en los puertos PON de una OLT (#1615). */
        get titulo() {
            const z = esOlt.value && p.type === "out" && p.zone ? `Zona ${etiquetaZona(props.zonas?.codigo, p.zone)} · ` : "";
            return z + this.texto;
        },
        ...extra,
    };
};

// ── Puertos en bahías (todo equipo sin posiciones de catálogo) ──────────────────────────────────
// separarPuertos ya los devuelve ordenados por número (los de servicio que no caben aparte, al final).
// #1663: router/switch con data.disposicion → motor único (filas, origen, orden; grupos extra al final del camino).
const motorPuertos = computed(() => (conPosicion.value ? null : puertosConDisposicion(props.device.type, puertos.value, props.device.data)));
const grupos = computed(() =>
    motorPuertos.value
        ? { principales: motorPuertos.value.principales.map((x) => x.p), secundarios: motorPuertos.value.secundarios }
        : separarPuertos(props.device.type, puertos.value)
);
// La regla de numeración en la cabecera: la del motor (router/switch) o, en un panel con el puerto 1 a la derecha, «N ← 1».
const reglaCabecera = computed(
    () => motorPuertos.value?.regla ?? (cuadricula.value?.origen === "der" ? etiquetaRegla({ filas: 1, origen: "der" }, 1, grupos.value.principales.length) : null)
);
// Resaltado de la columna y la fila del puerto bajo el cursor (modo buffer).
const cruce = ref(null);
// #2983: hilo elegido con clic en su encabezado (solo en Vue). Una sola selección a la vez con el buffer de la bandeja de llegada.
const hiloSel = ref(null);
const hiloSelInfo = computed(() => bloquesVista.value.find((b) => b.fibras)?.fibras.find((f) => f.columna === hiloSel.value) ?? null);
const elegirHilo = (f) => {
    hiloSel.value = hiloSel.value === f.columna ? null : f.columna;
    if (hiloSel.value) {
        bufferSel.value = null;
        window.dispatchEvent(new CustomEvent("mr-seleccion", { detail: { tipo: "hilo", origen: props.device.id } }));
    }
};
// #2977: buffer elegido con clic en su rótulo (resalta toda su fila); se sincroniza con el círculo de la bandeja de llegada.
const bufferSel = ref(null);
const bufferSelInfo = computed(() => {
    const c = bloquesVista.value.flatMap((b) => b.celdas ?? []).find((x) => x.rotulo && x.n === bufferSel.value);
    return c ? { n: c.n, hex: c.color?.hex ?? "#888", nombre: c.color?.nombre ?? "" } : null;
});
const elegirBuffer = (n) => {
    bufferSel.value = bufferSel.value === n ? null : n;
    if (bufferSel.value) {
        hiloSel.value = null;
        window.dispatchEvent(new CustomEvent("mr-seleccion", { detail: { tipo: "buffer", tubo: n, origen: "placa" } }));
    }
};
const alSeleccion = (e) => {
    if (e.detail?.tipo === "buffer") {
        hiloSel.value = null;
        if (e.detail.origen !== "placa") bufferSel.value = e.detail.tubo ?? null;
    } else if (e.detail?.tipo === "hilo") bufferSel.value = null;
};
const alEscape = (e) => {
    if (e.key !== "Escape") return;
    if (hiloSel.value) hiloSel.value = null;
    if (bufferSel.value) bufferSel.value = null;
};
window.addEventListener("mr-seleccion", alSeleccion);
window.addEventListener("keydown", alEscape);
onBeforeUnmount(() => {
    window.removeEventListener("mr-seleccion", alSeleccion);
    window.removeEventListener("keydown", alEscape);
});
const estiloFibras = (b) => ({
    width: `${b.ancho}px`,
    gridTemplateColumns: b.rotulos ? `${disposicion.value.anchoRotulo}px repeat(${b.cols}, 1fr)` : `repeat(${b.cols}, 1fr)`,
    columnGap: `${GAP}px`,
    height: `${ENCABEZADO_FIBRA - 1}px`,
});
// #1657: ODF guardado con su cuadrícula (data.cuadricula): se dibuja tal cual, una sola, numerada por filas
// (puerto = (fila − 1) × columnas + columna); en modo buffer de 12, rótulo «Buffer N» por fila y color del hilo.
const cuadricula = computed(() => cuadriculaDe(props.device.type, props.device.data));
// #1690 (E2c): tinte del puerto según la troncal que lo alimenta (solo ODF en modo buffer; solo clase y color, nada de datos).
const tinteEntrada = (c) => (props.tintes.length && c.hilo ? tinteDePuerto(props.tintes, numeroDeCelda(c.hilo, cuadricula.value?.cols ?? 12), props.entradaResaltada) : null);
const estiloPuerto = (c) => {
    const t = tinteEntrada(c);
    const pos = c.pos ? { gridRow: c.pos.fila, gridColumn: c.pos.columna } : null;
    return t ? { ...pos, "--mr-tinte-entrada": t.color } : pos;
};
// #1672: la franja de colores de fibra repetida debajo del equipo es opcional (data.fibras_abajo, por defecto sí).
const fibrasAbajo = computed(() => props.device.data?.fibras_abajo !== false);
const coloresHilo = computed(() => (cuadricula.value?.buffer && cuadricula.value.preset === "tia598_12" ? coloresFibra : null));
const numeroDePuerto = (p, i) => {
    const m = String(p?.name ?? "").match(/(\d+)\s*$/);
    return m ? Number(m[1]) : i + 1;
};
const disposicion = computed(() =>
    disposicionPuertos({
        tipo: props.device.type,
        principales: grupos.value.principales.length,
        secundarios: grupos.value.secundarios.length,
        ancho: anchoCuerpo.value || 600,
        alto: props.alto - CABECERA,
        cuadricula: cuadricula.value,
        motor: motorPuertos.value,
        fibrasAbajo: fibrasAbajo.value,
    })
);
const rotuloCorto = computed(() => disposicion.value.anchoRotulo === ANCHO_BUFFER_CORTO);
const bahias = computed(() => {
    const { principales, secundarios } = grupos.value;
    const cq = cuadricula.value;
    return disposicion.value.bahias.map((b) => {
        const lista = b.secundaria ? secundarios : principales.slice(b.desde, b.desde + b.n);
        const total = b.secundaria ? secundarios.length : principales.length;
        const base = b.secundaria ? 0 : b.desde;
        const conBuffer = !!cq?.buffer && !b.secundaria;
        const motor = !b.secundaria ? motorPuertos.value : null;
        if (motor) {
            // #1663: número del camino (25, 26… para los grupos extra) y lugar del motor; el puerto no cambia.
            const digitos = Math.max(2, String(motor.principales.length).length);
            const celdas = motor.principales.map((x, i) =>
                celda(x.p, i, total, { pos: lugarEnvuelto(x.fila, x.columna, disposicion.value.envuelta), numero: x.numero, tipoGrupo: x.tipo }, x.etiqueta || String(x.numero).padStart(digitos, "0"))
            );
            return { ...b, rotulos: false, fibras: null, celdas };
        }
        // #1673: panel con el puerto 1 a la derecha → su marca «1º» (el número del puerto no cambia).
        const extraPanel = (p, i) => (cq?.origen === "der" ? { numero: numeroDePuerto(p, base + i) } : {});
        let celdas = lista.map((p, i) => celda(p, base + i, total, conBuffer ? { hilo: colorHiloBuffer(numeroDePuerto(p, base + i), coloresHilo.value) } : extraPanel(p, i)));
        if (cq && !b.secundaria) {
            celdas = espejarFilas(celdas, b.cols, cq.origen); // #1673: panel con el puerto 1 a la derecha
            // #1693: la última fila incompleta también pegada a la derecha (columna explícita, solo dibujo).
            celdas = celdas.map((c, i) => {
                const col = columnaUltimaFila(i, celdas.length, b.cols, cq.origen);
                return col ? { ...c, pos: { fila: Math.floor(i / b.cols) + 1, columna: col } } : c;
            });
        }
        if (!conBuffer) return { ...b, rotulos: false, fibras: null, celdas };
        // Un rótulo al inicio de cada fila (la fila es un buffer completo de 12 hilos).
        const conRotulos = [];
        for (let f = 0; f < b.filas; f++) {
            const color = coloresHilo.value ? coloresHilo.value[f % coloresHilo.value.length] : null;
            conRotulos.push({ rotulo: true, n: f + 1, color });
            conRotulos.push(...celdas.slice(f * b.cols, (f + 1) * b.cols));
        }
        return { ...b, rotulos: true, fibras: encabezadoFibras(coloresHilo.value), celdas: conRotulos };
    });
});

// ── #1607: OLT como chasis — un bloque por tarjeta (puertos con su tarjeta: «2/09»), uplink y consola aparte ──
const esOlt = computed(() => props.device.type === "olt" && !conPosicion.value);
const tarjetasOlt = computed(() => {
    if (!esOlt.value) return [];
    const bloques = tarjetasDeOlt(puertos.value, props.device.data?.service_cards ?? [], props.device.data?.primera_tarjeta ?? 1);
    // #1608: con la OLT ligada, la k-ésima tarjeta PON del mapa muestra el slot y el tipo reales del módulo OLTs.
    const reales = props.oltDatos?.tarjetas ?? [];
    return bloques.map((b) => {
        const r = b.indice !== null ? reales[b.indice] : null;
        return r ? { ...b, titulo: `${b.titulo} · slot ${r.slot}${r.tipo ? ` · ${r.tipo}` : ""}` } : b;
    });
});
/** #1614: invierte el sentido de numeración de una tarjeta (orden visual; números y conexiones no cambian). */
const invertirSentido = async (b) => {
    const tarjetas = props.device.data?.service_cards;
    if (b.indice === null || !tarjetas?.[b.indice]) return;
    const antes = tarjetas[b.indice].order ?? "asc";
    const nuevo = antes === "desc" ? "asc" : "desc";
    tarjetas[b.indice].order = nuevo;
    await nextTick();
    emit("redraw"); // las líneas se vuelven a anclar a los puertos en su nuevo lugar
    const r = await changeCardOLTDirection(props.device.id, b.indice, nuevo);
    if (!r) {
        tarjetas[b.indice].order = antes;
        await nextTick();
        emit("redraw");
        message("No se pudo guardar el sentido de numeración de la tarjeta", "error");
    }
};
const dispTarjetas = computed(() =>
    disposicionTarjetas({ bloques: tarjetasOlt.value.map((b) => ({ n: b.puertos.length })), ancho: anchoCuerpo.value || 600, alto: props.alto - CABECERA })
);
/** Lo que pinta la plantilla: bahías en fila o, en una OLT, tarjetas apiladas (misma celda de puerto). */
const bloquesVista = computed(() =>
    esOlt.value
        ? tarjetasOlt.value.map((b) => ({ ...b, cols: dispTarjetas.value.cols, celdas: b.puertos.map((p, i) => celda(p, i, b.puertos.length, {}, b.etiquetas[i])) }))
        : bahias.value
);
const altoPuertoVista = computed(() => (esOlt.value ? dispTarjetas.value.altoPuerto : disposicion.value.altoPuerto));
// #3144: si el puerto no tiene alto para «número arriba, cuadritos abajo», van uno a cada lado del número.
const ladosAlCostado = computed(() => altoPuertoVista.value < TAMANO_MIN_CUADRITO * 2);
/** #1615: letra de la zona según el ancho real de la celda (en racks angostos baja para no encimarse). */
const estiloFuentes = computed(() => {
    const f = fuentesCelda(esOlt.value ? dispTarjetas.value.anchoLibre : disposicion.value.anchoLibre);
    return { "--mr-fuente-zona": `${f.zona}px` };
});

/** #2054: estilo del número de cada puerto según el tamaño real de su celda (LC = 70 % del ancho). */
const estiloNumero = computed(() => {
    const d = esOlt.value ? dispTarjetas.value : disposicion.value;
    const ancho = esOlt.value ? d.anchoLibre : d.anchoPuerto;
    const zonaLetra = parseFloat(estiloFuentes.value["--mr-fuente-zona"]);
    const m = new Map();
    for (const b of bloquesVista.value)
        for (const c of b.celdas) {
            if (!c.p) continue;
            const conZona = esOlt.value && c.p.type === "out" && c.p.zone;
            // #3144: un puerto dual usa la celda entera y deja libre el sitio de sus cuadritos (abajo o a los lados).
            const dual = ladosPuerto.value.has(c.p.id);
            const arriba = dual && !ladosAlCostado.value ? TAMANO_MIN_CUADRITO : 0;
            const aLosLados = dual && ladosAlCostado.value ? 2 * TAMANO_MIN_CUADRITO : 0;
            const n = numeroEnPuerto({ ancho: (c.forma === "lc" && !dual ? ancho * 0.7 : ancho) - aLosLados, alto: altoPuertoVista.value - arriba, texto: c.etiqueta, lampara: false, zona: conZona ? zonaLetra : 0, piso: LETRA_MINIMA });
            m.set(c.p.element_id, { fontSize: `${n.fuente}px`, left: `calc(50% + ${n.dx.toFixed(2)}px)`, top: `calc(50% + ${(n.dy - arriba / 2).toFixed(2)}px)` });
        }
    return m;
});

/** #1607: ¿no caben los puertos con el mínimo? (se avisa en la cabecera). */
const avisoU = computed(() => !conPosicion.value && (esOlt.value ? dispTarjetas.value.aviso : disposicion.value.aviso));

/**
 * #1691: con el puerto 1 a la derecha y sin ancho suficiente, la rejilla se ancla al borde DERECHO del cuerpo: el recorte
 * cae a la izquierda (los números altos y los grupos extra al final del camino), no sobre los puertos 1, 2…
 */
const origenDer = computed(() => (motorPuertos.value ? normalizarDisposicion(props.device.data?.disposicion).origen === "der" : cuadricula.value?.origen === "der"));
// #2891: con desplazamiento horizontal el ancla derecha dejaría puertos inalcanzables a la izquierda: siempre a la izquierda.
const anclaDer = computed(() => false);

// ── Equipo de catálogo con puertos en su posición real (M-S3) ───────────────────────────────────
const conPosicion = computed(() => puertos.value.length > 0 && puertos.value.every((p) => p.pos_x != null && p.pos_y != null));
const anchoSvg = computed(() => anchoPlaca(props.device));
const altoSvg = computed(() => Math.max(24, ...puertos.value.map((p) => Number(p.pos_y) + 18)));
const celdasCatalogo = computed(() =>
    puertos.value.map((p, i) => {
        const c = celda(p, i, puertos.value.length);
        return { ...c, texto: c.texto, x: 6 + Number(p.pos_x), y: Number(p.pos_y), w: c.forma === "lc" ? 8 : 12 };
    })
);

/**
 * #2891 (F1 del diseñador de puertos): ya no se oculta ningún puerto. Si el equipo es más ancho que el rack, el cuerpo
 * se reduce en proporción (#2967, zoom según el ancho disponible; antes se desplazaba con overflow-x). Se mantiene el nombre `fuera` (siempre vacío)
 * para los consumidores de clases/ancla.
 */
const fuera = computed(() => new Set());

// ── Interacción ─────────────────────────────────────────────────────────────────────────────────
// El tooltip se arma al pasar el cursor (no en cada pintada): buscar la conexión de cientos de puertos en
// cada render volvía lento todo lo que re-pinta el lienzo, como arrastrar un rack.
const celdaPorId = computed(() => {
    const m = new Map();
    for (const b of bloquesVista.value) for (const c of b.celdas) if (c.p) m.set(c.p.element_id, c);
    return m;
});
const ponerTitulo = (e) => {
    const el = e.target?.closest?.(".mr-puerto");
    const c = el && celdaPorId.value.get(el.id);
    if (c) el.title = c.titulo;
    // #1663: resaltar su columna y su fila (solo puertos de un buffer)
    const nuevo = c?.hilo ? { fila: c.hilo.fila, columna: c.hilo.columna } : null;
    if (nuevo?.fila !== cruce.value?.fila || nuevo?.columna !== cruce.value?.columna) cruce.value = nuevo;
};
// #3060 — puerto dual: lados A/B independientes (el lado vive en data.dual.lado de cada conexión; estado de #3144).
const esDual = (p) => esPuertoDual(props.device.type, p);
const ladoOcupado = (p, lado) => Boolean(ladosPuerto.value.get(p.id)?.[lado]?.ocupado);
const ladoSel = (p, lado) => !!p.selected && p.ladoSel === lado;
/** Clic en un puerto: siempre muestra su detalle; con permiso y libre, además lo elige como origen. */
const clicPuerto = (c, lado = null) => {
    if (lado && esDual(c.p) && props.hasEdit && !ladoOcupado(c.p, lado)) {
        emit("detalle", { id: c.p.element_id, texto: `${c.texto} · lado ${lado}`, forzar: true, portId: c.p.id, zonaEditable: false, zona: null });
        emit("toggle", c.p, lado);
        return;
    }
    const libre = !c.usado && !c.hilos.length;
    emit("detalle", {
        id: c.p.element_id,
        texto: c.texto,
        forzar: libre && props.hasEdit,
        // #1615: la zona se ve y se edita en la línea de detalle (solo puertos PON de una OLT)
        portId: c.p.id,
        zonaEditable: esOlt.value && c.p.type === "out",
        zona: c.p.zone ?? null,
    });
    if (props.hasEdit && libre) emit("toggle", c.p);
};
// #2165: un solo juego de escuchas por placa; la celda se busca al hacer clic (catálogo o bahías).
const eventosDeCuerpo = eventosDelegados({
    eventosPunto,
    alDobleClic: (elementId) => {
        eventosPunto(elementId).dblclick({ preventDefault() {}, stopPropagation() {}, repeat: false });
        avisarDobleClic();
    },
    alPuerto: (elementId, ev) => {
        const c = conPosicion.value ? celdasCatalogo.value.find((x) => x.p.element_id === elementId) : celdaPorId.value.get(elementId);
        if (c) clicPuerto(c, ev?.target?.closest?.("[data-lado]")?.getAttribute("data-lado") ?? null);
    },
});

const alternarPlegado = () => {
    plegado.value = !plegado.value;
    emit("redraw");
};

const eliminar = async () => {
    showLoading();
    const result = await destroyDevice(props.device.id);
    hideLoading();
    if (result) {
        emit("removed", result);
        message("Dispositivo eliminado correctamente", "success");
    } else {
        message("No se ha podido eliminar este dispositivo", "error");
    }
    confirmar.value = false;
};

// El ancho real del cuerpo (no depende del zoom: es ancho de layout) decide el tamaño de los puertos.
let observador = null;
onMounted(async () => {
    if (cuerpo.value) {
        anchoCuerpo.value = cuerpo.value.clientWidth;
        observador = new ResizeObserver(() => {
            const w = cuerpo.value?.clientWidth ?? 0;
            if (w && w !== anchoCuerpo.value) anchoCuerpo.value = w;
            recalcularEscala();
        });
        observador.observe(cuerpo.value);
        if (puertosEl.value) observador.observe(puertosEl.value);
        nextTick(recalcularEscala);
    }
    if (!props.device.modelo_id) return;
    const m = (await cargarCatalogo()).find((x) => x.id === props.device.modelo_id);
    url.value = m?.imagen_frontal || null;
});
watch(puertosEl, (el, ant) => {
    if (ant) observador?.unobserve(ant);
    if (el) observador?.observe(el);
    nextTick(recalcularEscala);
});
onBeforeUnmount(() => observador?.disconnect());
</script>

<style scoped>
.mr-placa-equipo {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: #2b3042;
    box-shadow: inset 0 0 0 1px #4a5170;
    border-radius: 2px;
}
.mr-placa-equipo__barra {
    flex: 0 0 20px;
    height: 20px;
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 0 4px;
    background: #11141b;
    color: #cdd3e6;
    font-size: 12px; /* #3147: nombre del equipo legible */
    line-height: 20px;
}
.mr-placa-equipo__asa {
    color: #7e869e;
}
.mr-placa-equipo__nombre {
    flex: 1 1 0;
    min-width: 0;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    font-weight: 600;
}
.mr-placa-equipo__tipo {
    font-weight: 400;
    color: #9aa3bd;
}
.mr-placa-equipo__botones,
.mr-placa-equipo__u {
    display: inline-flex;
    align-items: center;
    gap: 1px;
    flex: 0 0 auto;
}
.mr-placa-equipo__u {
    margin-left: 4px;
    font-family: monospace;
    color: #9aa3bd;
}
/* Botones de la cabecera (incluido el «Editar» de cada formulario) a 18 px para caber en la U. */
.mr-placa-equipo__barra :deep(.q-btn) {
    font-size: 6px !important;
    min-height: 18px;
    min-width: 18px;
}
.mr-placa-equipo__barra :deep(.q-btn .q-icon) {
    font-size: 12px !important;
}
.mr-placa-equipo__cuerpo {
    position: relative;
    flex: 1 1 auto;
    min-height: 0;
    overflow: hidden;
}
.mr-puertos {
    display: flex;
    align-items: flex-start;
    height: 100%;
}
.mr-puertos--ancla-der {
    justify-content: flex-end;
}
.mr-bahia {
    display: grid;
    flex: 0 0 auto;
}
/* #1607: chasis de la OLT — tarjetas apiladas, cada una con su encabezado. */
.mr-puertos--tarjetas {
    flex-direction: column;
    align-items: stretch;
}
.mr-tarjeta {
    padding: 2px;
    border: 1px solid #4a5170;
    border-radius: 3px;
    background: #232838;
}
.mr-tarjeta__cab {
    display: flex;
    align-items: center;
    gap: 6px;
    height: 14px;
    line-height: 14px;
    padding: 0 4px;
    font-size: 10px;
    font-weight: 600;
    color: #c5cbe0;
    white-space: nowrap;
}
.mr-tarjeta__titulo {
    flex: 1 1 auto;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}
/* #1614: «0 → 15» / «15 ← 0» */
.mr-tarjeta__sentido {
    flex: 0 0 auto;
    padding: 0 5px;
    border-radius: 7px;
    background: #3a4054;
    color: #fff;
    font-family: monospace;
}
.mr-tarjeta__sentido--editable {
    cursor: pointer;
}
.mr-tarjeta__sentido--editable:hover {
    background: var(--mn-principal);
}
/* #1614: el puerto 0 de cada tarjeta lleva una marca distinta (esquina inferior izquierda). */
.mr-puerto--cero::before {
    content: "";
    position: absolute;
    left: 1px;
    bottom: 1px;
    width: 0;
    height: 0;
    border-left: 7px solid #ffb300;
    border-top: 7px solid transparent;
    pointer-events: none;
}
.mr-bahia--servicio .mr-puerto,
.mr-puerto--servicio {
    border-style: dashed;
}
.mr-puerto {
    --c: #639922;
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-width: 0;
    border: 2px solid var(--c);
    border-radius: 3px;
    background: #eef0ea;
    color: #1f2430;
    font: 700 12px / 1 system-ui, sans-serif;
    overflow: hidden;
    cursor: pointer;
    user-select: none;
}
.mr-puerto--apc { --c: #639922; }
.mr-puerto--upc { --c: #1e88e5; }
.mr-puerto--cobre { --c: #888780; }
.mr-puerto--sindato { --c: #b4b2a9; border-style: dashed; }
/* Estrecho = LC (cuadrado = SC), como dice la leyenda. */
/* #2079: puerto que no cabe entero a lo ancho: conserva su lugar (ancla de su cable) pero no se dibuja. */
.mr-puerto--fuera {
    visibility: hidden;
}
.mr-puerto--fuera .mr-puerto__num {
    display: none;
}
.mr-fuera {
    position: absolute;
    top: 2px;
    bottom: 11px;
    right: 2px;
    width: 22px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    border: 1px solid #ffb300;
    border-radius: 3px;
    background: #11141b;
    color: #ffd54f;
    font: 700 9px / 1 system-ui, sans-serif;
    cursor: pointer;
}
.mr-fuera--izq {
    right: auto;
    left: 2px;
}
/* #2992: puerto de equipo activo a tamaño físico (22 px a escala 1), centrado en su celda repartida a lo ancho. */
.mr-bahia--fisica .mr-puerto {
    /* #3067: el puerto ocupa toda su celda (lo más grande posible), sin ancho fijo */
    justify-self: stretch;
}
.mr-puerto--lc {
    width: 70%;
    justify-self: center;
}
.mr-puerto--ocupado {
    background: var(--c);
    color: #fff;
}
/* #2979: equipos activos (switch, router, OLT): en uso azul, libre gris claro. */
.mr-placa-equipo--activo .mr-puerto { --c: #1e88e5; background: #e3e6ec; border-color: #b8bfcc; }
.mr-placa-equipo--activo .mr-puerto--ocupado { background: #1e88e5; border-color: #1e88e5; color: #fff; }
/* #3041: el número del puerto libre de un equipo activo va en negro. */
.mr-placa-equipo--activo .mr-puerto:not(.mr-puerto--ocupado) { color: #000; }
/* #3041: ODF con conector APC (verde): libre = tapón negro con número blanco; ocupado = verde con número negro. UPC conserva el azul. */
.mr-placa-equipo--pasivo .mr-puerto--apc:not(.mr-puerto--ocupado) { background: #111; color: #fff; }
.mr-placa-equipo--pasivo .mr-puerto--apc.mr-puerto--ocupado { background: #639922; color: #000; }
/* #3041: sin conector definido: gris (el letrero sale al pasar el cursor). */
.mr-puerto--sindato { background: #b4b2a9; color: #000; }
/* #2178: borde según la calidad de la fusión del hilo colocado (mismos colores que la bandeja de llegada). */
.mr-puerto.mr-puerto--fusion-buena { border-color: #2e7d32; }
.mr-puerto.mr-puerto--fusion-regular { border-color: #f9a825; }
.mr-puerto.mr-puerto--fusion-mala { border-color: #c62828; }
/* El aro claro separa el borde del relleno del puerto ocupado, sin usar box-shadow (resaltado, cruce y tinte de entrada). */
.mr-puerto[class*="mr-puerto--fusion-"]::before { content: ""; position: absolute; inset: 0; border: 1px solid #fff; border-radius: 1px; pointer-events: none; }
/* #2158: punto del color del hilo, con aro blanco y sombra para verse sobre cualquier relleno (blanco y negro incluidos). */
.mr-puerto__hilo {
    position: absolute;
    top: 2px;
    left: 2px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    border: 1px solid #fff;
    box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.6);
    pointer-events: none;
}
.mr-puerto__hilo-svg {
    stroke: #fff;
    stroke-width: 0.8px;
    pointer-events: none;
}
.mr-puerto.mr-puerto--resaltado {
    outline: 3px solid #1e88e5;
    outline-offset: 0;
    box-shadow: 0 0 8px 3px #1e88e5;
    overflow: visible;
    z-index: 2;
}
.mr-puerto--origen {
    outline: 2px solid var(--mn-principal);
    outline-offset: 1px;
}
.mr-puerto--detalle {
    outline: 2px solid #ffb300;
    outline-offset: 1px;
}
.mr-puerto__num {
    position: absolute;
    transform: translate(-50%, -50%);
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    pointer-events: none;
}
/* #1615: zona del puerto PON, chica, bajo el número (#2054: pegada al pie) */
.mr-puerto__zona {
    position: absolute;
    bottom: 0;
    font-size: var(--mr-fuente-zona, 8.5px);
    font-weight: 600;
    line-height: 1;
    opacity: 0.85;
    pointer-events: none;
    white-space: nowrap;
}
/* #3144: cuadritos A/B del SFP dual. Libre = solo contorno (color del texto del puerto, claro u oscuro);
   ocupado = relleno con el color de su fibra, aro blanco y sombra para verse sobre el azul. */
.mr-puerto.mr-puerto--dual { width: 100%; justify-self: stretch; }
.mr-puerto__lados { position: absolute; inset: 0; display: flex; justify-content: center; align-items: flex-end; gap: 2px; pointer-events: none; }
.mr-puerto--dual-costados .mr-puerto__lados { justify-content: space-between; align-items: center; }
.mr-puerto__lado { box-sizing: border-box; flex: none; width: var(--mr-lado); height: var(--mr-lado); display: flex; align-items: center; justify-content: center; border: 1.5px solid currentColor; border-radius: 2px; font: 800 9px / 1 system-ui, sans-serif; }
.mr-puerto__lado--ocupado { border-color: #fff; box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.5) inset; color: #fff; text-shadow: 0 0 2px #000, 0 0 2px #000; }
.mr-puerto--encendido .mr-puerto__lado { border: 2px solid #ff9800; }
.mr-puerto--dual-costados .mr-puerto__hilo { top: 0; left: 15px; width: 6px; height: 6px; }
.mr-puerto--dual-costados .mr-puerto__primero { left: 15px; top: auto; bottom: 0; }
/* #3060: el cuadrito sí recibe el clic (el contenedor sigue sin atenderlo) y marca el lado elegido. */
.mr-puerto__lado { pointer-events: auto; cursor: pointer; }
.mr-puerto__lado--ocupado { cursor: not-allowed; }
.mr-puerto__lado--sel { outline: 2px solid #1e88e5; outline-offset: 1px; }
/* #3042: puerto encendido = contorno naranja fijo + aureola suave (sin botoncito; doble clic en el puerto).
   El mismo naranja del contorno que sale al pasar el cursor. Solo lo encendido lleva aureola. */
.mr-puerto { touch-action: manipulation; -webkit-user-select: none; user-select: none; }
.mr-puerto--encendido {
    outline: 2px solid #ff9800;
    outline-offset: -1px;
    box-shadow: 0 0 8px 3px rgba(255, 152, 0, 0.55);
    z-index: 1;
}
[data-puerto] { touch-action: manipulation; }
.mr-puerto__on-svg { filter: drop-shadow(0 0 3px rgba(255, 152, 0, 0.85)); }
/* #3065: al pasar el mouse, todo el puerto se rodea con halo naranja (el fijo del encendido queda más intenso). */
@media (hover: hover) {
    .mr-puerto:hover { outline: 2px solid #ff9800; outline-offset: -1px; box-shadow: 0 0 6px 2px rgba(255, 152, 0, 0.45); z-index: 1; }
    .mr-puerto--encendido:hover { box-shadow: 0 0 8px 3px rgba(255, 152, 0, 0.55); }
    [data-puerto]:hover > rect { filter: drop-shadow(0 0 3px rgba(255, 152, 0, 0.7)); stroke: #ff9800; }
}
/* #1657: franja del color del hilo (TIA-598) en la orilla de abajo de la celda, con contorno para que el
   blanco y el negro se distingan sobre puerto libre u ocupado. */
/* #1663: encabezado de colores de fibra (arriba y abajo del equipo en modo buffer): franja + dos letras. */
.mr-fibras {
    display: grid;
    flex: 0 0 auto;
    margin: 0 0 1px;
}
.mr-fibras--abajo {
    margin: 1px 0 0;
}
.mr-fibras--abajo .mr-fibra {
    flex-direction: column-reverse;
}
.mr-fibras--abajo .mr-fibra__codigo {
    margin: 1px 0 0;
}
.mr-fibra {
    display: flex;
    flex-direction: column;
    align-items: center;
    min-width: 0;
    line-height: 1;
}
.mr-fibra__color {
    width: 100%;
    height: 3px;
    border-radius: 1px;
    /* borde fino en todos: así el blanco y el negro sobre el fondo oscuro se distinguen (#1672) */
    box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.6);
}
.mr-fibra__codigo {
    margin-bottom: 1px;
    font: 700 6.5px / 1 system-ui, sans-serif;
    letter-spacing: 0.3px;
    color: #cdd3e6;
}
.mr-fibra--cruce .mr-fibra__codigo,
.mr-buffer--cruce {
    color: #90caf9;
}
/* #1672: resaltado de fila y columna en azul suave, solo contorno (el puerto lleno conserva su verde y su número blanco). */
.mr-puerto--entrada {
    box-shadow: inset 0 0 0 2px var(--mr-tinte-entrada), inset 0 0 0 99px color-mix(in srgb, var(--mr-tinte-entrada) 28%, transparent);
    transition: opacity 0.12s;
}
.mr-puerto--entrada-atenuado {
    opacity: 0.25;
}
.mr-fibra--clic,
.mr-buffer--clic {
    cursor: pointer;
}
.mr-buffer--sel {
    outline: 2px solid #1e88e5;
    outline-offset: 1px;
}
.mr-fibra--sel {
    outline: 2px solid #1e88e5;
    outline-offset: 1px;
}
.mr-puerto--hilo-sel {
    outline: 2px solid #1e88e5;
    outline-offset: 1px;
}
.mr-hilo-sel {
    display: flex;
    align-items: center;
    gap: 4px;
    font: 600 9px / 1.4 system-ui, sans-serif;
    color: #90caf9;
}
.mr-hilo-sel__color {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    border: 1px solid #fff9;
}
.mr-puerto--cruce {
    box-shadow: 0 0 0 2px rgba(100, 181, 246, 0.9);
}
/* #1663: puerto 1 de un equipo con disposición (marca ámbar «1º»), y la regla en la cabecera. */
.mr-puerto--primero::after {
    content: "";
    position: absolute;
    left: 0;
    top: 0;
    border-left: 8px solid #ffb300;
    border-bottom: 8px solid transparent;
    pointer-events: none;
}
.mr-puerto__primero {
    position: absolute;
    left: 0;
    top: 0;
    font: 700 7px / 1 system-ui, sans-serif;
    color: #3e2a00;
    pointer-events: none;
}
/* #3152: aro blanco y sombra para verse sobre cualquier relleno, en claro y oscuro; no tapa el número (centrado). */
.mr-puerto__dual {
    position: absolute;
    right: -1px;
    bottom: -1px;
    padding: 1px 2px;
    border-radius: 2px;
    border: 1px solid #fff;
    box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.6);
    font: 800 8px / 1 system-ui, sans-serif;
    color: #fff;
    text-shadow: 0 0 2px #000, 0 0 1px #000;
    pointer-events: none;
}
.mr-puerto__dual-svg { pointer-events: none; }
.mr-puerto__dual-svg rect { stroke: #fff; stroke-width: 0.6px; }
.mr-puerto__dual-svg text { fill: #fff; stroke: #000; stroke-width: 1px; paint-order: stroke; font: 800 5.5px system-ui, sans-serif; text-anchor: middle; }
.mr-placa-equipo__regla {
    flex: 0 0 auto;
    margin-left: 4px;
    padding: 0 5px;
    border-radius: 7px;
    background: #3a4054;
    color: #fff;
    font: 600 10px / 14px monospace;
    white-space: nowrap;
}
.mr-buffer {
    display: flex;
    align-items: center;
    gap: 4px;
    min-width: 0;
    color: #cdd3e6;
    font: 600 10px / 1 system-ui, sans-serif;
    white-space: nowrap;
}
.mr-buffer--corto {
    gap: 2px;
    font-size: 9.5px;
}
.mr-buffer {
    justify-content: space-between;
    align-self: stretch;
}
.mr-buffer__linea {
    flex: 0 0 auto;
    align-self: stretch;
    width: 3px;
    border-radius: 1px;
    box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.55);
}
.mr-placa-equipo__ligada :deep(.q-icon) {
    color: #7ee08a;
}
.mr-placa-equipo__avisoU {
    flex: 0 0 auto;
    color: #ffb300;
    cursor: pointer;
}
.mr-placa-equipo__avisoU:hover,
.mr-placa-equipo__avisoU:focus-visible {
    color: #ffd54f;
    outline: none;
}
.mr-placa--catalogo {
    display: block;
    width: 100%;
    height: 100%;
}
.mr-placa--catalogo g {
    cursor: pointer;
}
</style>
