<template>
    <div ref="raiz" class="bu-raiz" :class="{ 'bu-oscuro': dark, 'bu-angosto': angosto, 'bu-enbarra': enBarra, 'bu-con-texto': !!texto, 'bu-cerrado': !listaAbierta }" @keydown.esc.stop="alEscape">
        <button v-if="angosto && !abierto" type="button" class="bu-lupa" aria-label="Buscar caja, cliente o dirección" @click="abrir">
            <q-icon name="search" size="20px" />
        </button>
        <div v-else class="bu-panel">
            <div class="bu-caja">
                <q-icon name="search" size="18px" class="bu-icono" />
                <input
                    ref="campo"
                    v-model="texto"
                    type="text"
                    class="bu-input"
                    maxlength="80"
                    placeholder="Buscar caja, cliente o dirección"
                    aria-label="Buscar caja, cliente o dirección"
                    autocomplete="off"
                    @input="alEscribir"
                    @focus="alEnfocar"
                    @click="alEnfocar"
                    @keydown="alTecla"
                />
                <q-spinner v-if="cargando" size="16px" color="primary" />
                <button v-if="texto" type="button" class="bu-x" aria-label="Borrar búsqueda" @click="limpiar">
                    <q-icon name="close" size="16px" />
                </button>
            </div>
            <div class="bu-chips" role="radiogroup" aria-label="Alcance de la búsqueda">
                <button
                    v-for="a in ALCANCES"
                    :key="a.clave"
                    type="button"
                    role="radio"
                    class="bu-chip"
                    :class="{ 'bu-chip-on': alcance === a.clave }"
                    :aria-checked="alcance === a.clave ? 'true' : 'false'"
                    @click="cambiarAlcance(a.clave)"
                >{{ a.nombre }}</button>
            </div>
            <div v-if="mostrar" ref="lista" class="bu-lista" role="listbox">
                <div v-if="error || sinDirecciones" class="bu-aviso" role="status">
                    {{ error || "La búsqueda de direcciones no respondió." }}
                    <button type="button" class="bu-reintentar" @click="reintentar">Reintentar</button>
                </div>
                <div v-if="!error && !filas.length && !sinDirecciones" class="bu-aviso">
                    <template v-if="cargando">Buscando…</template>
                    <template v-else>
                        <strong>Sin resultados</strong>
                        <div>{{ ayudaSinResultados }}</div>
                    </template>
                </div>
                <template v-if="filas.length">
                    <template v-for="g in grupos" :key="g.clave">
                        <div class="bu-grupo">{{ g.titulo }}</div>
                        <button
                            v-for="f in g.filas"
                            :key="f.llave"
                            type="button"
                            role="option"
                            class="bu-fila"
                            :class="{ 'bu-fila-on': f.indice === resaltado }"
                            :aria-selected="f.indice === resaltado ? 'true' : 'false'"
                            :data-indice="f.indice"
                            @mousemove="resaltado = f.indice"
                            @click="elegir(f)"
                        >
                            <q-icon :name="f.icono" size="18px" class="bu-fila-icono" />
                            <span class="bu-fila-txt">
                                <span class="bu-fila-nombre">{{ f.etiqueta ?? f.nombre }}</span>
                                <span v-if="f.detalle" class="bu-fila-detalle">{{ f.detalle }}</span>
                            </span>
                        </button>
                    </template>
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, nextTick, onBeforeUnmount, onMounted, watch } from "vue";
import { debounce } from "lodash";
import { buscarEnMapa, cancelarBusquedaEnMapa } from "../helper/buscar-request";
import { caminoTexto } from "../helper/buscadorArbol";
import { avisarMenu, alAbrirOtroMenu } from "../helper/menuBarra";
import {
    ALCANCES,
    MIN_RED,
    MIN_CLIENTES,
    TOPE_CLIENTES,
    TOPE_DIRECCIONES,
    pideRed,
    pideDireccion,
    pideClientes,
    moverIndice,
    elegirExacta,
    indiceAlEnter,
    accionEscape,
    esClicFuera,
    ordenarPorNombreYRuta,
    etiquetarDuplicados,
} from "../helper/buscadorUnico";
import { conTope, ESPERA_MAXIMA_DIRECCION_MS } from "../helper/estadoBusqueda";

defineOptions({ name: "BuscadorUnicoMapa" });

const props = defineProps({
    dark: Boolean,
    enBarra: Boolean, // #2497
    compacto: Boolean, // #2642: la barra pide la lupa porque no le alcanza el ancho (además del ancho de la ventana)
    // (texto) => Promise<[{ name, center, bbox }]> — el geocodificador que el mapa ya tenía.
    geocodificar: { type: Function, default: null },
});
const emit = defineEmits(["elegir-red", "elegir-direccion", "limpiar-marca"]);

const campo = ref(null);
const lista = ref(null);
const texto = ref("");
const alcance = ref("todo");
const cargando = ref(false);
const listaAbierta = ref(false);
const error = ref("");
const sinDirecciones = ref(false);
const buscado = ref("");
const red = ref([]);
const direcciones = ref([]);
const clientes = ref([]);
const resaltado = ref(-1);
const movido = ref(false); // #2700: el usuario eligió fila con flechas → Enter respeta su elección
const angosto = ref(false);
const abierto = ref(true);
let secuencia = 0;

const detalleRed = (r) => [r.etiqueta, r.numero ? `N.º ${r.numero}` : null, caminoTexto(r.camino || [])].filter(Boolean).join(" · ");

const grupos = computed(() => {
    let i = 0;
    const armar = (clave, titulo, items, icono, mapear) => ({
        clave,
        titulo,
        filas: etiquetarDuplicados(clave === "direccion" ? items.map((x) => mapear(x)) : ordenarPorNombreYRuta(items.map((x) => mapear(x)))).map((f) => ({ ...f, icono, indice: i++ })),
    });
    const salida = [];
    if (red.value.length) {
        salida.push(armar("red", "Red", red.value, "hub", (r) => ({ llave: `r-${r.grupo}-${r.tipo}-${r.id}`, tipo: "red", nombre: r.nombre, detalle: detalleRed(r), dato: r })));
    }
    if (direcciones.value.length) {
        salida.push(armar("direccion", "Dirección", direcciones.value, "place", (d, n) => ({ llave: `d-${d.name}-${d.center?.lat}-${d.center?.lng}`, tipo: "direccion", nombre: d.name, detalle: "", dato: d })));
    }
    if (clientes.value.length) {
        salida.push(armar("clientes", "Clientes", clientes.value, "person", (r) => ({ llave: `c-${r.id}`, tipo: "cliente", nombre: r.nombre, detalle: detalleRed(r), dato: r })));
    }
    return salida;
});
const filas = computed(() => grupos.value.flatMap((g) => g.filas));

const mostrar = computed(() => listaAbierta.value && texto.value.trim().length >= MIN_RED && buscado.value !== "");
const ayudaSinResultados = computed(() => {
    if (alcance.value === "clientes" && texto.value.trim().length < MIN_CLIENTES) return `Escribe al menos ${MIN_CLIENTES} caracteres del ID o nombre.`;
    return "Prueba con otro nombre, código o dirección, o cambia el alcance.";
});

const vaciar = () => {
    red.value = [];
    direcciones.value = [];
    clientes.value = [];
    resaltado.value = -1;
    movido.value = false;
    error.value = "";
    sinDirecciones.value = false;
};

const fijarResaltado = () => {
    if (resaltado.value < 0 && filas.value.length) resaltado.value = 0;
};

// #2699: red y dirección van por separado — la red se pinta al llegar sin esperar al geocodificador
// (que no se puede cancelar), lo que llegue de una búsqueda ya superada se descarta por secuencia,
// y el spinner se apaga siempre en el finally si esta búsqueda sigue siendo la vigente.
const ejecutar = async (q) => {
    const mia = ++secuencia;
    const vigente = () => mia === secuencia;
    const a = alcance.value;
    cargando.value = true;
    vaciar();
    const tareaRed = (async () => {
        if (!pideRed(a, q) && !pideClientes(a, q)) return;
        const resp = await buscarEnMapa(q, { canal: "barra", ...(a === "clientes" ? { grupo: "cliente" } : {}) });
        if (resp.cancelado || !vigente()) return;
        if (resp.ok) {
            const todos = resp.data?.resultados ?? [];
            red.value = pideRed(a, q) ? todos.filter((r) => r.grupo !== "cliente") : [];
            clientes.value = pideClientes(a, q) ? todos.filter((r) => r.grupo === "cliente").slice(0, TOPE_CLIENTES) : [];
        } else {
            error.value = resp.message;
        }
        buscado.value = q;
        fijarResaltado();
    })();
    const tareaDireccion = (async () => {
        if (!pideDireccion(a, q) || !props.geocodificar) return;
        const dirs = await conTope(props.geocodificar(q), ESPERA_MAXIMA_DIRECCION_MS);
        if (!vigente()) return;
        sinDirecciones.value = dirs === null;
        direcciones.value = (dirs || []).slice(0, TOPE_DIRECCIONES);
        buscado.value = q;
        fijarResaltado();
    })();
    try {
        await Promise.allSettled([tareaRed, tareaDireccion]);
    } finally {
        if (vigente()) {
            buscado.value = q;
            fijarResaltado();
            cargando.value = false;
        }
    }
};
const buscarConEspera = debounce(ejecutar, 250);

const lanzar = () => {
    const q = texto.value.trim();
    resaltado.value = -1;
    if (q.length < MIN_RED) {
        buscarConEspera.cancel();
        cancelarBusquedaEnMapa("barra");
        secuencia++;
        cargando.value = false;
        buscado.value = "";
        vaciar();
        return;
    }
    listaAbierta.value = true;
    cargando.value = true;
    // #2699: la lista de la búsqueda anterior ya no corresponde al texto nuevo (no mostrar Z41 1N mientras se escribe Z41C6).
    vaciar();
    buscarConEspera(q);
};
const alEscribir = () => lanzar();
const alEnfocar = () => {
    if (props.enBarra) avisarMenu("buscador");
    listaAbierta.value = true;
};
const cambiarAlcance = (clave) => {
    alcance.value = clave;
    lanzar();
    campo.value?.focus();
};
// #3210: la x y Escape borran el texto Y quitan del mapa lo que la búsqueda marcó.
const limpiar = () => {
    texto.value = "";
    lanzar();
    emit("limpiar-marca");
    campo.value?.focus();
};
const reintentar = () => {
    lanzar();
    campo.value?.focus();
};
const alEscape = () => {
    if (accionEscape(listaAbierta.value) === "limpiar") limpiar();
    cerrarLista();
};
const raiz = ref(null);
const alClicFuera = (e) => {
    if (listaAbierta.value && esClicFuera(raiz.value, e.target)) cerrarLista();
};

const elegir = (f) => {
    listaAbierta.value = false;
    campo.value?.blur();
    if (angosto.value) abierto.value = false;
    if (f.tipo === "direccion") emit("elegir-direccion", f.dato);
    else emit("elegir-red", f.dato);
};

const cerrarLista = () => {
    listaAbierta.value = false;
    if (angosto.value && !listaAbierta.value) abierto.value = false;
};

// #2700: Enter nunca toma una fila de un texto anterior. Si la lista no es la del texto vigente
// (o sigue buscando y aún no trae la exacta), adelanta la búsqueda pendiente (flush del debounce)
// y espera su respuesta; luego elige la coincidencia exacta (indiceAlEnter en buscadorUnico.js).
let esperaEnter = 0;
const alEnter = async () => {
    const q = texto.value.trim();
    if (q.length < MIN_RED) return;
    listaAbierta.value = true;
    const mia = ++esperaEnter;
    const listaVigente = buscado.value === q && !cargando.value;
    const exactaYa = buscado.value === q && elegirExacta(filas.value, q) >= 0;
    if (!listaVigente && !exactaYa && !movido.value) {
        await buscarConEspera.flush();
        if (mia !== esperaEnter || texto.value.trim() !== q || buscado.value !== q) return;
    }
    const i = indiceAlEnter(filas.value, q, resaltado.value, movido.value);
    if (i >= 0) elegir(filas.value[i]);
};

const alTecla = (e) => {
    if (!["ArrowDown", "ArrowUp", "Enter"].includes(e.key)) return;
    e.preventDefault();
    if (e.key === "Enter") {
        alEnter();
        return;
    }
    if (!mostrar.value) {
        listaAbierta.value = true;
        return;
    }
    movido.value = true;
    resaltado.value = moverIndice(resaltado.value, e.key, filas.value.length);
    nextTick(() => lista.value?.querySelector(`[data-indice="${resaltado.value}"]`)?.scrollIntoView({ block: "nearest" }));
};

const abrir = () => {
    if (props.enBarra) avisarMenu("buscador"); // #2642: un solo menú abierto en la barra
    abierto.value = true;
    listaAbierta.value = true;
    nextTick(() => campo.value?.focus());
};

let consulta = null;
const medir = () => {
    angosto.value = !!consulta?.matches || props.compacto;
    if (!angosto.value) abierto.value = true;
    else if (!texto.value) abierto.value = false;
};
watch(() => props.compacto, () => medir());
let quitarEscucha = () => {};
onMounted(() => {
    if (props.enBarra) quitarEscucha = alAbrirOtroMenu("buscador", cerrarLista);
    consulta = window.matchMedia(props.enBarra ? "(max-width: 1100px)" : "(max-width: 640px)");
    consulta.addEventListener?.("change", medir);
    document.addEventListener("pointerdown", alClicFuera, true);
    medir();
});
onBeforeUnmount(() => {
    quitarEscucha();
    document.removeEventListener("pointerdown", alClicFuera, true);
    buscarConEspera.cancel();
    cancelarBusquedaEnMapa("barra");
    consulta?.removeEventListener?.("change", medir);
});
</script>

<style>
.bu-raiz { --bu-bg: #fff; --bu-fg: #1f2937; --bu-borde: #cbd5e1; --bu-on: #1e88e5; position: relative; width: 320px; max-width: 100%; color: var(--bu-fg); }
.bu-raiz.bu-oscuro { --bu-bg: #1f2937; --bu-fg: #f1f5f9; --bu-borde: #475569; }
.bu-panel { background: var(--bu-bg); border: 1px solid var(--bu-borde); border-radius: 10px; box-shadow: 0 1px 5px rgba(0,0,0,.35); padding: 4px; }
.bu-caja { display: flex; align-items: center; gap: 6px; min-height: 34px; padding: 0 8px; }
.bu-icono { color: var(--bu-on); }
.bu-input { flex: 1 1 auto; min-width: 0; border: 0; outline: 0; background: transparent; color: inherit; font: inherit; height: 32px; padding: 0; }
.bu-input::placeholder { color: inherit; opacity: .6; }
.bu-x { border: 0; background: transparent; color: inherit; cursor: pointer; padding: 2px; display: inline-flex; }
.bu-chips { display: flex; gap: 4px; padding: 2px 4px 4px; flex-wrap: wrap; }
.bu-chip { border: 1px solid var(--bu-borde); border-radius: 12px; background: transparent; color: inherit; font: inherit; font-size: 12px; line-height: 20px; padding: 0 10px; cursor: pointer; }
.bu-chip.bu-chip-on { background: var(--bu-on); border-color: var(--bu-on); color: #fff; }
.bu-chip:focus-visible, .bu-fila:focus-visible, .bu-x:focus-visible, .bu-lupa:focus-visible, .bu-input:focus-visible { outline: 2px solid var(--bu-on); outline-offset: 1px; }
.bu-lista { max-height: 55vh; overflow-y: auto; border-top: 1px solid var(--bu-borde); margin-top: 2px; }
.bu-aviso { padding: 10px 12px; font-size: 12px; opacity: .85; }
.bu-reintentar { border: 0; background: transparent; color: var(--bu-on); font: inherit; font-weight: 600; cursor: pointer; padding: 0 4px; }
.bu-grupo { padding: 6px 10px 2px; font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--bu-on); }
.bu-fila { display: flex; align-items: center; gap: 8px; width: 100%; min-height: 36px; padding: 2px 10px; border: 0; background: transparent; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.bu-fila.bu-fila-on { background: rgba(30,136,229,.14); box-shadow: inset 3px 0 0 var(--bu-on); }
.bu-fila-icono { color: var(--bu-on); flex: 0 0 auto; }
.bu-fila-txt { display: flex; flex-direction: column; min-width: 0; }
.bu-fila-nombre, .bu-fila-detalle { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bu-fila-nombre { font-weight: 600; font-size: 13px; }
.bu-fila-detalle { font-size: 11px; opacity: .7; }
.bu-lupa { width: 34px; height: 34px; border: 1px solid var(--bu-borde); border-radius: 10px; background: var(--bu-bg); color: var(--bu-on); cursor: pointer; box-shadow: 0 1px 5px rgba(0,0,0,.35); display: inline-flex; align-items: center; justify-content: center; }
.bu-raiz.bu-angosto { width: auto; }
.bu-raiz.bu-angosto .bu-panel { width: min(320px, calc(100vw - 90px)); }
</style>

<style>
/* #2497: buscador dentro de la barra. Compacto; los filtros salen en una fila chica bajo el campo solo con foco o texto. */
.bu-raiz.bu-enbarra { width: 230px; }
.bu-enbarra .bu-panel { border: 0; box-shadow: none; padding: 0; background: transparent; }
.bu-enbarra .bu-caja { min-height: 34px; background: rgba(30,136,229,.08); border-radius: 8px; }
.bu-enbarra .bu-chips, .bu-enbarra .bu-lista { display: none; position: absolute; left: 0; background: var(--bu-bg); border: 1px solid var(--bu-borde); border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,.35); z-index: 1004; }
.bu-enbarra .bu-chips { top: 40px; padding: 4px; }
.bu-enbarra .bu-lista { top: 74px; width: 320px; margin-top: 0; }
.bu-enbarra:focus-within .bu-chips, .bu-enbarra.bu-con-texto .bu-chips, .bu-enbarra:focus-within .bu-lista, .bu-enbarra.bu-con-texto .bu-lista { display: flex; }
.bu-enbarra:focus-within .bu-lista, .bu-enbarra.bu-con-texto .bu-lista { display: block; }
.bu-enbarra.bu-cerrado .bu-chips, .bu-enbarra.bu-cerrado .bu-lista { display: none !important; } /* #4141 */
.bu-raiz.bu-enbarra.bu-angosto { width: auto; }
.bu-enbarra.bu-angosto .bu-lupa { box-shadow: none; border: 0; width: 34px; }
.bu-enbarra.bu-angosto .bu-panel { position: absolute; top: 40px; left: 0; width: 280px; background: var(--bu-bg); border: 1px solid var(--bu-borde); box-shadow: 0 4px 12px rgba(0,0,0,.35); padding: 4px; z-index: 1004; }
.bu-enbarra.bu-angosto .bu-chips, .bu-enbarra.bu-angosto .bu-lista { position: static; border: 0; box-shadow: none; width: auto; }
</style>
