<template>
    <div class="ficha-movil">
        <div v-if="cargando" class="text-grey q-pa-md">Cargando…</div>
        <div v-else-if="error" class="text-negative q-pa-md">{{ error }}</div>
        <div v-else-if="ficha">
            <h5 class="q-my-sm">{{ ficha.etiqueta || "Caja #" + ficha.caja_id }}</h5>
            <div class="text-caption text-grey">Código {{ codigo }}</div>
            <div class="q-mt-sm"><b>Tipo:</b> {{ etiquetaTipo }} · <b>Nivel:</b> {{ ficha.nivel }}</div>
            <div v-if="ficha.nivel === 'sin determinar'" class="text-caption text-grey">
                {{ ficha.splitters?.[0]?.razon || "Sin camino conocido hasta un puerto PON." }}
            </div>

            <div class="ficha-movil__titulo">Splitters</div>
            <div v-if="!ficha.splitters?.length" class="text-grey">Sin splitters</div>
            <div v-for="s in ficha.splitters" :key="s.device_id">{{ s.relacion || "?" }} · nivel {{ s.nivel }}</div>

            <div class="ficha-movil__titulo">Puertos de salida</div>
            <div v-if="!ficha.puertos?.total" class="text-grey">Sin puertos de salida</div>
            <div v-else>{{ ficha.puertos.ocupados }} ocupados · {{ ficha.puertos.libres }} libres (de {{ ficha.puertos.total }})</div>

            <div class="ficha-movil__titulo">Hilos de entrada</div>
            <div v-if="!ficha.hilos_entrada?.length" class="text-grey">Ninguno</div>
            <div v-for="h in ficha.hilos_entrada" :key="h.hilo_id">
                <span class="ficha-movil__punto" :style="{ background: hex(h.color) }"></span>{{ textoHilo(h) }}
            </div>

            <div class="ficha-movil__titulo">Potencia esperada en bajada</div>
            <div v-if="!potencia?.bajada" class="text-grey">Sin cálculo disponible (sin camino hasta un puerto PON).</div>
            <template v-else>
                <div v-if="potencia.exacta">{{ potencia.bajada.potencia_dbm }} dBm · margen {{ potencia.bajada.margen_db }} dB</div>
                <div v-else>
                    Cota (mejor caso): ≤ {{ potencia.bajada.potencia_max_dbm }} dBm · margen ≤ {{ potencia.bajada.margen_max_db }} dB
                </div>
                <div class="text-caption text-grey">Esperada (topología + catálogo), no medida.</div>
            </template>

            <!-- #1659 + #1660: mediciones con el permiso PROPIO de mediciones (no el de editar el mapa). El técnico ve y
                 corrige solo las suyas; el supervisor ve todas y marca una como dudosa sin borrarla. -->
            <div class="ficha-movil__titulo">{{ puedeMarcar ? "Mediciones de la caja" : "Tus mediciones en esta caja" }}</div>
            <div v-if="!mediciones.length" class="text-grey">Sin mediciones registradas</div>
            <div v-for="m in mediciones" :key="m.id" class="ficha-movil__medicion" :class="{ 'ficha-movil__medicion--dudosa': m.dudosa }">
                <div>
                    {{ fecha(m.medido_at) }} · {{ m.puerto || "caja" }} · <b>{{ m.dbm }} dBm</b> · {{ m.longitud_onda }} nm · {{ textoEstado(m) }}
                    <span v-if="puedeMarcar && m.usuario" class="text-grey"> · {{ m.usuario }}</span>
                    <span v-if="m.corregida_at" class="text-grey"> · corregida</span>
                </div>
                <div v-if="m.dudosa" class="ficha-movil__dudosa">Dudosa: {{ m.dudosa_motivo }}<span v-if="m.dudosa_por"> ({{ m.dudosa_por }})</span></div>

                <div v-if="editando === m.id" class="ficha-movil__form">
                    <input v-model="edicion.dbm" class="ficha-movil__campo" type="text" inputmode="decimal" placeholder="dBm" />
                    <input v-model="edicion.nota" class="ficha-movil__campo" type="text" maxlength="255" placeholder="Nota (opcional)" />
                    <button class="btn btn-primary ficha-movil__campo" type="button" :disabled="guardando" @click="corregir(m)">Guardar corrección</button>
                    <button class="btn btn-light ficha-movil__campo" type="button" @click="editando = null">Cancelar</button>
                </div>
                <div v-else-if="marcando === m.id" class="ficha-movil__form">
                    <input v-model="motivo" class="ficha-movil__campo" type="text" maxlength="255" placeholder="¿Por qué es dudosa?" />
                    <button class="btn btn-warning ficha-movil__campo" type="button" :disabled="guardando || !motivo.trim()" @click="marcarDudosa(m, true)">Marcar como dudosa</button>
                    <button class="btn btn-light ficha-movil__campo" type="button" @click="marcando = null">Cancelar</button>
                </div>
                <div v-else class="ficha-movil__acciones">
                    <button v-if="m.propia && puedeRegistrar" class="btn btn-outline-primary btn-sm ficha-movil__boton" type="button" @click="abrirCorreccion(m)">Corregir</button>
                    <template v-if="puedeMarcar">
                        <button v-if="!m.dudosa" class="btn btn-outline-warning btn-sm ficha-movil__boton" type="button" @click="abrirMarca(m)">Marcar dudosa</button>
                        <button v-else class="btn btn-outline-secondary btn-sm ficha-movil__boton" type="button" :disabled="guardando" @click="marcarDudosa(m, false)">Quitar marca</button>
                    </template>
                </div>
            </div>

            <form v-if="puedeRegistrar" class="ficha-movil__form" @submit.prevent="guardar">
                <div class="ficha-movil__titulo">Registrar medición</div>
                <select v-model="form.puerto_id" class="ficha-movil__campo">
                    <option :value="null">Caja (sin puerto)</option>
                    <option v-for="p in puertos" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                </select>
                <input v-model="form.dbm" class="ficha-movil__campo" type="text" inputmode="decimal" placeholder="dBm (ej. -18.5)" required />
                <select v-model.number="form.longitud_onda" class="ficha-movil__campo">
                    <option :value="1490">1490 nm (bajada)</option>
                    <option :value="1550">1550 nm</option>
                    <option :value="1310">1310 nm</option>
                </select>
                <input v-model="form.nota" class="ficha-movil__campo" type="text" maxlength="255" placeholder="Nota (opcional)" />
                <button class="btn btn-primary btn-block ficha-movil__campo" type="submit" :disabled="guardando">Registrar medición</button>
            </form>
            <div v-if="mensaje" class="mt-2" :class="mensajeError ? 'text-negative' : 'text-positive'">{{ mensaje }}</div>

            <a v-if="puedeVerMapa" class="btn btn-primary btn-block mt-3 ficha-movil__campo" :href="`/mapa-red?nodo=caja:${ficha.caja_id}`" data-spa-skip>Abrir en el mapa</a>
        </div>
    </div>
</template>

<script setup>
// #1652: ficha móvil de una caja (destino del QR). #1659 + #1660: todo se pide por el CÓDIGO del QR (el QR solo lleva
// ese identificador) a /mapa-red/api/qr/{codigo}/…, con sesión y el permiso de mediciones. Sin nombres de clientes.
import { computed, onMounted, ref } from "vue";
import { resolverColor } from "../../../helpers/coloresFibra";

const props = defineProps({
    cajaId: { type: Number, required: true },
    codigo: { type: String, default: "" },
});
const ficha = ref(null);
const potencia = ref(null);
const puertos = ref([]);
const mediciones = ref([]);
const puedeRegistrar = ref(false);
const puedeMarcar = ref(false);
const puedeVerMapa = ref(false);
const cargando = ref(true);
const error = ref("");
const form = ref({ puerto_id: null, dbm: "", longitud_onda: 1490, nota: "" });
const guardando = ref(false);
const mensaje = ref("");
const mensajeError = ref(false);
const editando = ref(null);
const edicion = ref({ dbm: "", nota: "" });
const marcando = ref(null);
const motivo = ref("");

const url = (resto = "") => `/mapa-red/api/qr/${encodeURIComponent(props.codigo)}${resto}`;
const ESTADOS = { ok: "ok", desvio: "desvío", fuera_de_rango: "fuera de rango", sin_esperada: "sin esperada" };
const textoEstado = (m) => (m.fuera_de_rango ? ESTADOS.fuera_de_rango : (ESTADOS[m.estado] ?? m.estado));
const fecha = (f) => (f ? String(f).replace("T", " ").slice(0, 16) : "—");
const numero = (v) => String(v ?? "").replace(",", ".");
const TIPOS = { nap: "Caja de servicio", mufa_empalme: "Caja de empalme", site: "Sitio", otro: "Otro" };
const etiquetaTipo = computed(() => TIPOS[ficha.value?.tipo] ?? ficha.value?.tipo ?? "—");
const hex = (c) => resolverColor(c)?.hex ?? "#9e9e9e";
const textoHilo = (h) =>
    [h.tubo ? `tubo ${h.tubo}` : null, h.numero != null ? `hilo ${h.numero}` : null, resolverColor(h.color)?.nombre ?? h.color]
        .filter(Boolean)
        .join(" · ") || `hilo ${h.hilo_id}`;

const aplicar = (d) => {
    if (d.mediciones) mediciones.value = d.mediciones;
    if (d.puede_registrar !== undefined) puedeRegistrar.value = !!d.puede_registrar;
    if (d.puede_marcar_dudosa !== undefined) puedeMarcar.value = !!d.puede_marcar_dudosa;
};
const avisar = (texto, esError = false) => {
    mensaje.value = texto;
    mensajeError.value = esError;
};
const errorDe = (e, porDefecto) => e.response?.data?.message || porDefecto;

const guardar = async () => {
    guardando.value = true;
    avisar("");
    try {
        const { data } = await axios.post(url("/mediciones"), { ...form.value, dbm: numero(form.value.dbm), nota: form.value.nota || null });
        aplicar(data);
        avisar(`Medición guardada · estado: ${data.medicion ? textoEstado(data.medicion) : "—"}`);
        form.value.dbm = "";
        form.value.nota = "";
    } catch (e) {
        avisar(errorDe(e, "No se pudo guardar la medición."), true);
    } finally {
        guardando.value = false;
    }
};
const abrirCorreccion = (m) => {
    marcando.value = null;
    editando.value = m.id;
    edicion.value = { dbm: String(m.dbm), nota: m.nota ?? "" };
};
const corregir = async (m) => {
    guardando.value = true;
    avisar("");
    try {
        const { data } = await axios.put(`/mapa-red/api/mediciones/${m.id}`, {
            puerto_id: m.puerto_id,
            dbm: numero(edicion.value.dbm),
            longitud_onda: m.longitud_onda,
            nota: edicion.value.nota || null,
        });
        aplicar(data);
        editando.value = null;
        avisar("Medición corregida.");
    } catch (e) {
        avisar(errorDe(e, "No se pudo corregir la medición."), true);
    } finally {
        guardando.value = false;
    }
};
const abrirMarca = (m) => {
    editando.value = null;
    marcando.value = m.id;
    motivo.value = "";
};
const marcarDudosa = async (m, dudosa) => {
    guardando.value = true;
    avisar("");
    try {
        const { data } = await axios.post(`/mapa-red/api/mediciones/${m.id}/dudosa`, { dudosa, motivo: dudosa ? motivo.value.trim() : null });
        aplicar(data);
        marcando.value = null;
        avisar(dudosa ? "Medición marcada como dudosa." : "Se quitó la marca de dudosa.");
    } catch (e) {
        avisar(errorDe(e, "No se pudo cambiar la marca."), true);
    } finally {
        guardando.value = false;
    }
};

onMounted(async () => {
    try {
        const { data } = await axios.get(url("/ficha"));
        ficha.value = data.caja;
        potencia.value = data.potencia;
        puertos.value = data.puertos ?? [];
        puedeVerMapa.value = !!data.puede_ver_mapa;
        aplicar(data);
    } catch (e) {
        error.value = e.response?.status === 403 ? errorDe(e, "No tienes permiso para registrar mediciones.") : "No se pudo cargar la ficha de la caja.";
    } finally {
        cargando.value = false;
    }
});
</script>

<style scoped>
/* Espacio abajo para que la barra inferior y los botones flotantes del sistema nunca tapen el formulario. */
.ficha-movil { max-width: 480px; margin: 0 auto; padding: 12px 12px 140px; font-size: 15px; }
.ficha-movil__titulo { font-weight: 600; margin-top: 14px; }
.ficha-movil__medicion { font-size: 14px; padding: 6px 0; border-bottom: 1px solid #0001; }
.ficha-movil__medicion--dudosa { background: #fff8e1; }
.ficha-movil__dudosa { color: #b26a00; font-size: 13px; }
.ficha-movil__acciones { display: flex; gap: 8px; margin-top: 4px; }
.ficha-movil__boton { min-height: 44px; }
.ficha-movil__form { display: flex; flex-direction: column; gap: 8px; margin-top: 8px; }
.ficha-movil__campo { min-height: 44px; font-size: 16px; padding: 6px 10px; width: 100%; box-sizing: border-box; }
.ficha-movil__punto { display: inline-block; width: 12px; height: 12px; border-radius: 50%; margin-right: 6px; border: 1px solid #0003; }
</style>
