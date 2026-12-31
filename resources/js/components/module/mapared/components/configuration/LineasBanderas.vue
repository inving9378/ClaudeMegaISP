<template>
    <div ref="yo" class="mr-lin">
        <svg class="mr-lin__svg" width="100%" height="100%" aria-hidden="true">
            <g v-for="t in trazos" :key="t.clave" :data-linea="t.nivel" :data-luz="t.luz || null" :class="{ 'mr-lin__paso': t.paso, 'mr-cable--fija': t.luz, 'mr-lin__atenuada': t.atenuada, 'mr-lin__sindato': sinDato(t) }">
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
                    <path class="mr-lin__curva" :class="[`mr-lin__curva--${t.nivel}`, { 'mr-lin__curva--luz': t.luz && !t.mitades }]" :d="t.curva" />
                    <!-- #3277: sin luz, cada mitad de la fusión con el color de su buffer. -->
                    <g v-for="m in t.fusion || []" :key="`f-${m.lado}`" :data-fusion="m.lado">
                        <path v-if="m.borde" class="mr-lin__par-borde" :class="`mr-lin__borde--${t.nivel}`" :d="m.d" />
                        <path class="mr-lin__curva mr-lin__color-buffer" :class="`mr-lin__curva--${t.nivel}`" :style="{ stroke: m.color }" :d="m.d" />
                    </g>
                    <!-- #2520: con luz, cada mitad de la curva con el color del hilo continuo y encima las rayas del buffer que
                         avanzan (como el mapa de afuera, #2366); borde fino si es blanco o negro. Sin dato: ámbar de siempre. -->
                    <g v-for="m in t.mitades || []" :key="m.lado" :data-mitad="m.lado" :data-buffer="m.buffer" :data-hilo="m.hilo">
                        <path v-if="m.borde" class="mr-lin__par-borde" :d="m.d" />
                        <path class="mr-lin__par-hilo" :style="{ stroke: m.hilo }" :d="m.d" />
                        <path class="mr-cable__hormigas mr-lin__par-buffer" :style="{ stroke: m.rayas }" :d="m.d" />
                    </g>
                    <!-- #2176: las mismas hormigas del site (SvgConnections); el path se traza en el sentido de la luz. -->
                    <path v-if="t.luz && !t.mitades" class="mr-cable__hormigas" :d="t.curva" />
                </template>
            </g>
        </svg>
        <template v-for="t in trazos" :key="t.clave">
            <button
                v-if="!t.paso && !t.entrada"
                type="button"
                class="mr-lin__rombo mr-ban__rombo"
                :class="[`mr-ban__rombo--${t.calidad}`, `mr-lin__rombo--${t.nivel}`]"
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
            <!-- #2521: una sola etiqueta por rombo — pérdida en dB o el tipo, y «sin dato» pequeño y gris en el mismo
                 renglón (#2405). Si no cabe sin encimarse con otra, no se pinta: queda en el title del rombo. -->
            <span v-if="t.etiqueta" class="mr-lin__texto" :data-dir="t.etiqueta.lado" :style="{ left: `${t.x + t.etiqueta.lado * HUECO}px`, top: `${t.y}px` }"
                >{{ t.etiqueta.texto }}<small v-if="t.etiqueta.sinDato" class="mr-lin__sindato-aviso">sin dato</small></span>
        </template>
    </div>
</template>

<script setup>
// #2169 — líneas y rombos de la vista «Banderas». Qué se une lo calcula helper/banderasCaja.js (lineas); aquí solo
// se miden en pantalla las anclas (`data-ancla`) del contenedor padre y se traza entre ellas.
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { colorPorNumero, resolverColor } from "../../../../../helpers/coloresFibra";
import { hormigasDeLinea, mitadesDeCurva, necesitaBorde } from "../../helper/hormigasCaja";
import { colorDeRayas } from "../../helper/rutasEncendidasMapa";
import { fondoDibujo, salidaDeSplitter, trazo } from "../../helper/curvaBanderas";
import { HEX_POTENCIA } from "../../helper/splitterBanderas";
import { anchoEtiqueta, cajaRombo, colocarEtiquetas, etiquetaEmpalme } from "../../helper/etiquetasEmpalme";

defineOptions({ name: "LineasBanderas" });

// `movidos`: splitters que se están arrastrando; las líneas los siguen.
const props = defineProps({ lineas: { type: Array, default: () => [] }, movidos: { type: Object, default: () => ({}) }, hasEdit: Boolean });
// `alto`: hasta dónde llega lo dibujado; quien nos usa hace crecer el lienzo (#2231: un splitter movido abajo).
const emit = defineEmits(["editar", "eliminar", "alto"]);

// #2405: solo las líneas de hilo (no paso, no splitter) con empalme sin medir.
const sinDato = (t) => t.nivel === "hilo" && !t.paso && !t.partes && t.calidad === "sin-dato";
const CALIDAD = { buena: "buena", regular: "regular", mala: "mala", "sin-dato": "sin medir" };
// #2521: separación rombo ↔ etiqueta y lado del rombo según el nivel (el de un hilo es más chico: filas de 22px).
const HUECO = 12;
const ladoRombo = (nivel) => (nivel === "hilo" ? 11 : 14);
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
    // #2456 — con zoom (transform: scale) la pantalla mide k veces el lienzo: todo se pasa a px del lienzo, que es
    // donde se dibuja el svg. Sin zoom k = 1 y nada cambia.
    const k = raiz.offsetWidth ? base.width / raiz.offsetWidth || 1 : 1;
    const anclas = new Map([...raiz.querySelectorAll("[data-ancla]")].map((e) => [e.dataset.ancla, e]));
    // Un mapa por lado: la tarjeta de splitter tiene puertos en los dos.
    const bordes = [new Map(), new Map()];
    // Borde de la entrada que mira al centro: de ahí sale la curva, sin pasar por encima de sus banderas.
    const borde = (entrada, izq) => {
        const vistos = bordes[Number(izq)];
        if (!vistos.has(entrada)) {
            const partes = entrada.matches(".mr-spl, .mr-spl__lado") ? [entrada] : [...entrada.querySelectorAll(".mr-ban__cable, .mr-ban__bandera")];
            const xs = partes.map((e) => e.getBoundingClientRect()[izq ? "right" : "left"]);
            vistos.set(entrada, ((izq ? Math.max(...xs) : Math.min(...xs)) - base.left) / k);
        }
        return vistos.get(entrada);
    };
    // #2174 — las tarjetas de splitter van al centro: ni el rombo ni su texto deben caer encima. Ya incluyen lo que
    // se movieron (#2231), porque se miden en pantalla.
    const tarjetas = [...raiz.querySelectorAll(".mr-spl, .mr-spl__lado")].map((e) => {
        const r = e.getBoundingClientRect();
        return { x0: (r.left - base.left) / k, x1: (r.right - base.left) / k, y0: (r.top - base.top) / k, y1: (r.bottom - base.top) / k };
    });
    // #4267 — las tarjetas abiertas de cable (.mr-band) también ocupan lugar, pero solo para las etiquetas: no entran en
    // `tarjetas` porque moverían los rombos y el alto del lienzo.
    const banderasAbiertas = [...raiz.querySelectorAll(".mr-band")].map((e) => {
        const r = e.getBoundingClientRect();
        return { x0: (r.left - base.left) / k, x1: (r.right - base.left) / k, y0: (r.top - base.top) / k, y1: (r.bottom - base.top) / k };
    });
    const choca = (x0, x1, y) => tarjetas.some((c) => x1 > c.x0 && x0 < c.x1 && y + 9 > c.y0 && y - 9 < c.y1);
    // #2521 — rombos ya puestos: el siguiente busca otro punto de su curva para no encimarse.
    const rombos = [];
    const pisaRombo = (x, y, lado) => {
        const a = cajaRombo(x, y, lado);
        return rombos.some((b) => a.x0 < b.x1 && b.x0 < a.x1 && a.y0 < b.y1 && b.y0 < a.y1);
    };
    /** Punto de la curva para el rombo: el de en medio y, si una tarjeta u otro rombo lo tapa, el libre más cercano. */
    const sobreCurva = (xs, ys, lado) => {
        const en = (t) => {
            const p = [(1 - t) ** 3, 3 * t * (1 - t) ** 2, 3 * t ** 2 * (1 - t), t ** 3];
            return { x: p.reduce((s, w, i) => s + w * xs[i], 0), y: p.reduce((s, w, i) => s + w * ys[i], 0) };
        };
        const pasos = [0.5, 0.4, 0.6, 0.3, 0.7, 0.2, 0.8, 0.12, 0.88, 0.05, 0.95];
        const sinTarjeta = (v) => !choca(en(v).x - 10, en(v).x + 10, en(v).y);
        const t = pasos.find((v) => sinTarjeta(v) && !pisaRombo(en(v).x, en(v).y, lado)) ?? pasos.find(sinTarjeta) ?? 0.5;
        const p = en(t);
        rombos.push(cajaRombo(p.x, p.y, lado));
        return p;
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
        let y = r.top + Math.min(r.height / 2, 22 * k);
        // Un renglón escondido por el scroll de su bandera se ancla en el borde visible de esa bandera.
        for (let c = el.parentElement; c && c !== entrada; c = c.parentElement) {
            if (!c.matches(".mr-band__lista")) continue;
            const v = c.getBoundingClientRect();
            y = Math.min(Math.max(y, v.top + 3 * k), v.bottom - 3 * k);
        }
        return { x: (r[izq ? "right" : "left"] - base.left) / k, fuera: borde(entrada, izq), y: (y - base.top) / k, dir: izq ? 1 : -1 };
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
        if (l.salida) {
            const s = deSalida(l, a, b);
            rombos.push(cajaRombo(s.x, s.y, ladoRombo(l.nivel)));
            return [{ ...l, tramos, etiqueta: null, ...s }];
        }
        const mismoLado = a.dir === b.dir;
        // Del mismo lado la curva se asoma al centro; de lados opuestos cruza.
        const salida = mismoLado ? (a.dir > 0 ? Math.max(a.fuera, b.fuera) : Math.min(a.fuera, b.fuera)) : null;
        const alcance = mismoLado ? Math.min(40 + Math.abs(b.y - a.y) / 6, 120) : Math.abs(b.fuera - a.fuera) / 2;
        const x0 = salida ?? a.fuera;
        const x1 = salida ?? b.fuera;
        const c0 = x0 + a.dir * alcance;
        const c1 = x1 + b.dir * alcance;
        const rombo = sobreCurva([x0, c0, c1, x1], [a.y, a.y, b.y, b.y], ladoRombo(l.nivel));
        // #2520 — colores del buffer y del hilo de cada lado (misma función que el mapa de afuera).
        const par = hormigasDeLinea(l, { colorPorNumero, resolverColor });
        const d = par && mitadesDeCurva([[x0, a.y], [c0, a.y], [c1, b.y], [x1, b.y]], l.luz);
        const medias = !l.luz && !l.paso && l.colores && mitadesDeCurva([[x0, a.y], [c0, a.y], [c1, b.y], [x1, b.y]], 0);
        const fusion = medias && ["a", "b"].filter((lado) => l.colores[lado]).map((lado) => ({ lado, d: medias[lado], color: l.colores[lado], borde: necesitaBorde(l.colores[lado]) }));
        const mitades = par && ["a", "b"].map((lado) => ({ lado, d: d[lado], ...par[lado], rayas: colorDeRayas(par[lado]) }));
        return [{
            ...l,
            tramos: `M${a.x} ${a.y}H${x0}M${b.x} ${b.y}H${x1}`,
            // Con la luz de `b` hacia `a` es la misma curva recorrida al revés.
            curva: l.luz < 0 ? `M${x1} ${b.y}C${c1} ${b.y} ${c0} ${a.y} ${x0} ${a.y}` : `M${x0} ${a.y}C${c0} ${a.y} ${c1} ${b.y} ${x1} ${b.y}`,
            x: rombo.x,
            y: rombo.y,
            mitades,
            fusion,
            etiqueta: null,
        }];
    });
    // #2521 — etiquetas al final, cuando ya están todos los rombos: ninguna pisa otra, ni un rombo, ni una tarjeta.
    const conEtiqueta = trazos.value.filter((t) => !t.paso && !t.entrada && !t.salida).map((t) => ({ t, e: { ...etiquetaEmpalme(t), sinDato: sinDato(t) } })).filter(({ e }) => e.texto || e.sinDato);
    const lados = colocarEtiquetas(conEtiqueta.map(({ t, e }) => ({ x: t.x, y: t.y, ancho: anchoEtiqueta(e) })), [...tarjetas, ...banderasAbiertas, ...rombos], { hueco: HUECO });
    conEtiqueta.forEach(({ t, e }, i) => { if (lados[i]) t.etiqueta = { ...e, lado: lados[i] }; });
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
.mr-lin__svg .mr-lin__borde--buffer { stroke-width: 7; }
.mr-lin__svg .mr-lin__borde--cable { stroke-width: 11; }
.mr-lin__svg .mr-lin__borde--hilo { stroke-width: 4; }
.mr-lin__svg .mr-lin__sindato .mr-lin__color-buffer { stroke-dasharray: 5 4; }
.mr-lin__svg .mr-lin__curva--luz { stroke: var(--mr-ruta-ambar, #ffb300); }
.mr-lin__curva--hilo.mr-lin__curva--luz { stroke-width: 4; }
/* #2405: hilo sin dato — punteada gris (el color de la luz no aplica: no hay medición). */
.mr-lin__svg .mr-lin__sindato .mr-lin__curva { stroke: #90a4ae; stroke-dasharray: 5 4; }
/* #2521: «sin dato» va dentro de la etiqueta del rombo, pequeño y gris, en el mismo renglón. */
.mr-lin__sindato-aviso { margin-left: 4px; font-size: 9px; color: #90a4ae; font-style: italic; }
/* #2404: línea de un buffer cerrado mientras hay otro abierto (bandera ESTILO_BUFFERS_CERRADOS = 'atenuar'). */
.mr-lin__svg .mr-lin__atenuada { opacity: 0.2; }
.mr-lin__svg .mr-lin__contorno { stroke: #8a959c; stroke-width: 6; }
.mr-lin__svg .mr-lin__color { stroke-width: 4; }
.mr-lin__svg .mr-lin__hormigas { stroke-width: 4px; }
/* #2520: hormigas de dos colores (hilo continuo + rayas del buffer que avanzan); borde fino para blanco/negro. */
.mr-lin__svg .mr-lin__par-borde { stroke: #607d8b; stroke-width: 6; }
.mr-lin__svg .mr-lin__par-hilo { stroke-width: 4; stroke-linecap: butt; }
.mr-lin__svg .mr-lin__par-buffer { stroke-width: 4px; stroke-dasharray: 8 8; }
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
.mr-lin__rombo--hilo { width: 11px; height: 11px; }
.mr-lin__texto { position: absolute; z-index: 3; transform: translateY(-50%); padding: 0 5px; font-size: 11px; line-height: 15px; white-space: nowrap; border-radius: 3px; background: var(--ban-bg); color: var(--ban-fg); }
.mr-lin__texto[data-dir="-1"] { transform: translate(-100%, -50%); }
</style>
