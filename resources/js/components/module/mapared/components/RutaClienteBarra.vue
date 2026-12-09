<template>
    <!-- #2438: «Ruta de un cliente» en la barra nueva. Busca al cliente y enciende su ruta caja→OLT con el
         mismo evento que el botón «Encender ruta» de Banderas (mapared:ruta-encender); no pinta nada por su cuenta. -->
    <div class="mrb-menu mrb-rutacli">
        <button type="button" class="mrb-btn" aria-label="Ruta de un cliente" title="Ruta de un cliente"
            :aria-expanded="abierto ? 'true' : 'false'" @click.stop="alternar">
            <q-icon name="person_pin_circle" size="18px" /><span>Ruta de un cliente</span>
        </button>
        <div v-if="abierto" class="mrb-lista mrb-rutacli__panel" @click.stop>
            <input ref="campo" v-model="texto" class="mrb-rutacli__input" type="text" placeholder="Nombre o número del cliente…"
                aria-label="Buscar cliente" @input="onInput" @keydown.esc="abierto = false"
                @keydown.enter.prevent="elegirResaltado" @keydown.down.prevent="mover(1)" @keydown.up.prevent="mover(-1)" />
            <div v-if="cargando" class="mrb-rutacli__msg">Buscando…</div>
            <div v-else-if="aviso" class="mrb-rutacli__msg">{{ aviso }}</div>
            <!-- #2653: siempre hay respuesta al elegir: trazando, ruta dibujada o el motivo por el que no se pudo. -->
            <div v-if="trazando" class="mrb-rutacli__estado" role="status"><q-spinner size="14px" color="primary" /> Trazando ruta…</div>
            <div v-else-if="respuesta" class="mrb-rutacli__estado" :class="{ 'mrb-rutacli__estado--falla': !respuesta.ok }" role="status">
                <q-icon :name="respuesta.ok ? 'check_circle' : 'info'" size="16px" />
                <span>{{ respuesta.texto }}<template v-for="(l, i) in respuesta.extra" :key="i"><br />{{ l }}</template></span>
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

const abierto = ref(false);
const texto = ref("");
const campo = ref(null);
const cargando = ref(false);
const aviso = ref("");
const resultados = ref([]);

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
    aviso.value = r.ok ? (resultados.value.length ? "" : "Sin clientes con ese dato.") : r.message;
}, 300);

const onInput = () => {
    const q = texto.value.trim();
    aviso.value = "";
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

// Ruta de luz del cliente: de ahí sale el puerto del cliente en el mapa; se enciende con el evento de siempre.
const elegir = async (c) => {
    if (trazando.value) return;
    aviso.value = "";
    respuesta.value = null;
    trazando.value = true;
    try {
        const { data } = await axios.get(`/mapa-red/api/ruta-luz/cliente/${c.id}`);
        const puerto = (data.puertos ?? [])[0]?.puerto_cliente_id;
        if (!puerto) {
            const nap = data.liga?.caja_layer_id ? `Caja #${data.liga.caja_layer_id}${data.liga.nap_puerto_nombre ? ` · puerto ${data.liga.nap_puerto_nombre}` : ""}` : null;
            respuesta.value = { ok: false, texto: data.motivo || "No se pudo trazar la ruta hasta la OLT.", extra: nap ? [`Último punto alcanzado: ${nap}`] : [] };
            return;
        }
        respuesta.value = describir(await pedirALaCapa(`cliente-port-in-${puerto}`));
    } catch (e) {
        respuesta.value = { ok: false, texto: e.response?.data?.message || "No se pudo trazar la ruta de este cliente.", extra: [] };
    } finally {
        trazando.value = false;
    }
};
</script>

<style>
.mrb-rutacli__panel { min-width: 280px; padding: 6px; }
.mrb-rutacli__input { width: 100%; padding: 6px 8px; border: 1px solid var(--mrb-borde); border-radius: 6px; background: transparent; color: inherit; }
.mrb-rutacli__msg { padding: 6px 4px; font-size: 12px; opacity: .8; }
.mrb-rutacli__estado { display: flex; gap: 6px; align-items: flex-start; margin: 6px 0; padding: 6px 8px; font-size: 12px; border-left: 3px solid #1E88E5; border-radius: 4px; background: rgba(30, 136, 229, .1); }
.mrb-rutacli__estado .q-icon { color: #1E88E5; flex: none; }
.mrb-rutacli__estado--falla { border-left-color: #f59e0b; background: rgba(245, 158, 11, .12); }
.mrb-rutacli__estado--falla .q-icon { color: #f59e0b; }
.mrb-rutacli__item--activo { background: rgba(30, 136, 229, .15); box-shadow: inset 3px 0 0 #1E88E5; }
</style>
