<template>
    <!-- #2438: «Ruta de un cliente» en la barra nueva. Busca al cliente y enciende su ruta caja→OLT con el
         mismo evento que el botón «Encender ruta» de Banderas (mapared:ruta-encender); no pinta nada por su cuenta. -->
    <div class="mrb-menu mrb-rutacli">
        <button type="button" class="mrb-btn" aria-label="Ruta de un cliente" title="Ruta de un cliente"
            :aria-expanded="abierto ? 'true' : 'false'" @click.stop="alternar">
            <q-icon name="person_pin_circle" size="18px" /><span>Ruta de un cliente</span>
        </button>
        <div v-if="abierto" class="mrb-lista mrb-rutacli__panel" @click.stop>
            <div class="mrb-rutacli__caja">
                <input ref="campo" v-model="texto" class="mrb-rutacli__input" type="text" placeholder="Nombre o número del cliente…"
                    aria-label="Buscar cliente" @input="onInput" @keydown.esc.stop="alEscape"
                    @keydown.enter.prevent="elegirResaltado" @keydown.down.prevent="mover(1)" @keydown.up.prevent="mover(-1)" />
                <button v-if="texto" type="button" class="mrb-rutacli__x" aria-label="Borrar búsqueda y quitar la ruta" title="Borrar búsqueda y quitar la ruta" @click="limpiar">
                    <q-icon name="close" size="16px" />
                </button>
            </div>
            <div v-if="cargando" class="mrb-rutacli__msg">Buscando…</div>
            <div v-else-if="aviso" class="mrb-rutacli__msg">
                {{ aviso }}
                <button v-if="fallo" type="button" class="mrb-rutacli__reintentar" @click="reintentarBusqueda">Reintentar</button>
            </div>
            <!-- #2653: siempre hay respuesta al elegir: trazando, ruta dibujada o el motivo por el que no se pudo. -->
            <div v-if="trazando" class="mrb-rutacli__estado" role="status"><q-spinner size="14px" color="primary" /> Trazando ruta…</div>
            <div v-else-if="respuesta" class="mrb-rutacli__estado" :class="{ 'mrb-rutacli__estado--falla': !respuesta.ok }" role="status">
                <q-icon :name="respuesta.ok ? 'check_circle' : 'info'" size="16px" />
                <span>{{ respuesta.texto }}<template v-for="(l, i) in respuesta.extra" :key="i"><br />{{ l }}</template>
                    <button v-if="!respuesta.ok && ultimo" type="button" class="mrb-rutacli__reintentar" @click="elegir(ultimo)">Reintentar</button></span>
            </div>
            <button v-for="(c, i) in resultados" :key="c.id" type="button" class="mrb-item"
                :class="{ 'mrb-rutacli__item--activo': i === resaltado }" :disabled="trazando" @click="elegir(c)" @mouseenter="resaltado = i">
                <q-icon name="person" size="18px" /><span>{{ c.numero ? `N.º ${c.numero} · ` : "" }}{{ c.nombre }}</span>
            </button>
        </div>
    </div>
</template>

<script setup>
import { ref, nextTick, onMounted, onBeforeUnmount } from "vue";
import { avisarMenu, alAbrirOtroMenu } from "../helper/menuBarra";
import { debounce } from "lodash";
import { buscarEnMapa, cancelarBusquedaEnMapa } from "../helper/buscar-request";
import { ESPERA_MAXIMA_BUSQUEDA_MS, rutaAQuitar } from "../helper/estadoBusqueda";
import { rutasFijas } from "../../../../composables/useRutasFijas";

const abierto = ref(false);
const texto = ref("");
const campo = ref(null);
const cargando = ref(false);
const aviso = ref("");
const resultados = ref([]);
const fallo = ref(false); // #3210: la búsqueda no terminó bien → «Reintentar»

const alternar = async () => {
    abierto.value = !abierto.value;
    if (abierto.value) { avisarMenu("ruta-cliente"); await nextTick(); campo.value?.focus(); }
};
// #2642: se cierra al abrir otro menú de la barra, con Esc y con clic fuera de la barra.
let quitarEscucha = () => {};
onMounted(() => { quitarEscucha = alAbrirOtroMenu("ruta-cliente", () => { abierto.value = false; }); });
onBeforeUnmount(() => quitarEscucha());

const buscar = debounce(async (q) => {
    cargando.value = true;
    const r = await buscarEnMapa(q, { grupo: "cliente", canal: "ruta-cliente" });
    if (r.cancelado) return; // solo la cancela una búsqueda más nueva de este mismo campo, que apaga «cargando»
    cargando.value = false;
    resultados.value = r.ok ? (r.data?.resultados ?? []).filter((x) => x.tipo === "cliente") : [];
    fallo.value = !r.ok;
    aviso.value = r.ok ? (resultados.value.length ? "" : "Sin clientes con ese dato.") : r.message;
}, 300);

const onInput = () => {
    const q = texto.value.trim();
    aviso.value = "";
    fallo.value = false;
    soltarTrazo(); // lo que se estaba trazando para el texto anterior ya no vale
    respuesta.value = null;
    resaltado.value = 0;
    if (q.length < 2) { buscar.cancel(); cancelarBusquedaEnMapa("ruta-cliente"); resultados.value = []; cargando.value = false; return; }
    cargando.value = true;
    buscar(q);
};

// #2653 — Enter elige el resaltado (o el primero); flechas para moverse.
const resaltado = ref(0);
const mover = (d) => {
    const n = resultados.value.length;
    if (n) resaltado.value = (resaltado.value + d + n) % n;
};
const elegirResaltado = () => {
    const c = resultados.value[resaltado.value] ?? resultados.value[0];
    if (c && !trazando.value) elegir(c);
};

const trazando = ref(false);
const respuesta = ref(null); // { ok, texto, extra: [] }

// Pide a la capa del mapa que encienda la ruta y espera su respuesta (evento de vuelta `responder`). Si nadie contesta
// (no hay mapa montado), no se queda colgado.
const pedirALaCapa = (id) => new Promise((resolve) => {
    const tope = setTimeout(() => resolve({ estado: "sin_respuesta", motivo: "El mapa no respondió; abre el mapa e inténtalo de nuevo." }), 30000);
    window.dispatchEvent(new CustomEvent("mapared:ruta-encender", { detail: { id, responder: (r) => { clearTimeout(tope); resolve(r ?? {}); } } }));
});

const describir = (r) => {
    const extra = [];
    if (r.estado === "dibujada") {
        if (r.cortes?.length) extra.push(`Ruta incompleta — ${r.cortes[0]}${r.cortes.length > 1 ? ` (+${r.cortes.length - 1} más)` : ""}`);
        if (r.resumen) extra.push(r.resumen);
        if (!r.centrada) extra.push("Sin ubicación en el mapa para centrarla.");
        return { ok: true, texto: r.ya ? "Esta ruta ya estaba encendida; se centró en el mapa." : "Ruta dibujada y centrada en el mapa.", extra };
    }
    if (r.ultimoSalto) extra.push(`Último punto alcanzado: ${r.ultimoSalto}`);
    return { ok: false, texto: r.motivo || "No se pudo trazar la ruta de este cliente.", extra };
};

// #3210: cada trazo tiene su turno; escribir de nuevo o limpiar cancela la petición y descarta la respuesta vieja.
let turno = 0;
let limpiadoHasta = 0; // turnos anteriores a un «limpiar»: su ruta no debe quedarse
let controlador = null;
const ultimo = ref(null);
const rutasEncendidasAqui = new Set();
const soltarTrazo = () => {
    turno++;
    controlador?.abort();
    controlador = null;
    trazando.value = false;
};
const apagarRuta = (id) => {
    if (rutaAQuitar(id, rutasFijas.value)) window.dispatchEvent(new CustomEvent("mapared:ruta-fija", { detail: { id, encendida: false } }));
};
// La x y Escape borran el texto y quitan del mapa la ruta que se encendió desde aquí.
const limpiar = () => {
    soltarTrazo();
    limpiadoHasta = turno;
    texto.value = "";
    onInput();
    ultimo.value = null;
    rutasEncendidasAqui.forEach(apagarRuta);
    rutasEncendidasAqui.clear();
    campo.value?.focus();
};
const alEscape = () => {
    if (texto.value || rutasEncendidasAqui.size) limpiar();
    else abierto.value = false;
};
const reintentarBusqueda = () => {
    onInput();
    campo.value?.focus();
};

// Ruta de luz del cliente: de ahí sale el puerto del cliente en el mapa; se enciende con el evento de siempre.
const elegir = async (c) => {
    if (trazando.value) return;
    const mio = ++turno;
    controlador = new AbortController();
    ultimo.value = c;
    aviso.value = "";
    respuesta.value = null;
    trazando.value = true;
    try {
        const { data } = await axios.get(`/mapa-red/api/ruta-luz/cliente/${c.id}`, { signal: controlador.signal, timeout: ESPERA_MAXIMA_BUSQUEDA_MS });
        if (mio !== turno) return;
        const puerto = (data.puertos ?? [])[0]?.puerto_cliente_id;
        if (!puerto) {
            const nap = data.liga?.caja_layer_id ? `Caja #${data.liga.caja_layer_id}${data.liga.nap_puerto_nombre ? ` · puerto ${data.liga.nap_puerto_nombre}` : ""}` : null;
            respuesta.value = { ok: false, texto: data.motivo || "No se pudo trazar la ruta hasta la OLT.", extra: nap ? [`Último punto alcanzado: ${nap}`] : [] };
            return;
        }
        const ruta = `cliente-port-in-${puerto}`;
        const r = await pedirALaCapa(ruta);
        // Si se limpió mientras se dibujaba, se apaga lo recién encendido.
        if (mio < limpiadoHasta) { if (!r.ya) apagarRuta(ruta); return; }
        if (r.estado === "dibujada" || r.estado === "sin_respuesta") rutasEncendidasAqui.add(ruta);
        if (mio !== turno) return; // ya se busca otra cosa: la respuesta vieja no pisa a la nueva
        respuesta.value = describir(r);
    } catch (e) {
        if (mio !== turno) return;
        const tardo = ["ECONNABORTED", "ETIMEDOUT"].includes(e?.code);
        respuesta.value = { ok: false, texto: tardo ? "La ruta tardó demasiado." : e.response?.data?.message || "No se pudo trazar la ruta de este cliente.", extra: [] };
    } finally {
        if (mio === turno) trazando.value = false;
    }
};
</script>

<style>
.mrb-rutacli__panel { min-width: 280px; padding: 6px; }
.mrb-rutacli__caja { display: flex; align-items: center; gap: 4px; }
.mrb-rutacli__x { border: 0; background: transparent; color: inherit; cursor: pointer; padding: 2px; display: inline-flex; }
.mrb-rutacli__reintentar { border: 0; background: transparent; color: #1E88E5; font: inherit; font-weight: 600; cursor: pointer; padding: 0 4px; }
.mrb-rutacli__input { flex: 1 1 auto; min-width: 0; padding: 6px 8px; border: 1px solid var(--mrb-borde); border-radius: 6px; background: transparent; color: inherit; }
.mrb-rutacli__msg { padding: 6px 4px; font-size: 12px; opacity: .8; }
.mrb-rutacli__estado { display: flex; gap: 6px; align-items: flex-start; margin: 6px 0; padding: 6px 8px; font-size: 12px; border-left: 3px solid #1E88E5; border-radius: 4px; background: rgba(30, 136, 229, .1); }
.mrb-rutacli__estado .q-icon { color: #1E88E5; flex: none; }
.mrb-rutacli__estado--falla { border-left-color: #f59e0b; background: rgba(245, 158, 11, .12); }
.mrb-rutacli__estado--falla .q-icon { color: #f59e0b; }
.mrb-rutacli__item--activo { background: rgba(30, 136, 229, .15); box-shadow: inset 3px 0 0 #1E88E5; }
</style>
