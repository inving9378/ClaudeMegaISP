<template>
    <div class="q-pa-md">
        <q-inner-loading :showing="cargando" />

        <form v-if="r?.puede_comentar" class="flex items-center mr-nuevo q-mb-sm" @submit.prevent="agregar(null)">
            <q-input v-model="nuevo.texto" outlined dense autogrow maxlength="2000" class="col" placeholder="Escribe un comentario o nota de esta caja…" />
            <q-input v-model="nuevo.fecha" type="date" outlined dense />
            <q-btn unelevated no-caps color="blue-6" label="Agregar" type="submit" :loading="enviando" :disable="!nuevo.texto.trim() || !nuevo.fecha" />
        </form>

        <q-banner v-if="error" class="bg-grey-3 text-grey-9" rounded>No se pudo cargar el historial.</q-banner>
        <template v-else-if="r">
            <q-banner v-if="r.sin_permiso" dense class="bg-grey-3 text-grey-9 q-mb-sm" rounded>No tienes permiso para ver las órdenes de servicio.</q-banner>
            <template v-else>
                <div class="text-caption text-grey-7 q-mb-sm">
                    {{ r.total_ordenes }} {{ r.total_ordenes === 1 ? "orden" : "órdenes" }}
                    <template v-if="r.caja_tipo === 'junction_box'">{{ r.total_ordenes === 1 ? "ligada" : "ligadas" }} a esta caja de empalme.</template>
                    <template v-else>ligadas a esta caja o de los clientes que hoy tienen puerto en ella.</template>
                </div>
            </template>
            <div v-if="!r.total" class="text-grey-7">Todavía no hay órdenes ni comentarios de esta caja.</div>

            <div v-for="f in r.datos" :key="claveRenglon(f)" class="mr-renglon">
                <comentario-caja
                    v-if="f.tipo === 'comentario'"
                    :layer-id="layerId"
                    :c="f.comentario"
                    :puede-comentar="r.puede_comentar"
                    mostrar-orden
                    @cambio="cargar"
                />
                <div v-else-if="f.tipo === 'fusion'" class="flex items-center no-wrap mr-orden">
                    <div class="mr-fecha">{{ fechaCorta(f.fecha) }}</div>
                    <div class="col mr-datos">
                        {{ f.total }} {{ f.total === 1 ? "fusión medida" : "fusiones medidas" }} · Responsable: {{ f.responsable || "—" }}
                    </div>
                </div>
                <template v-else>
                    <div class="flex items-center no-wrap mr-orden">
                        <div class="mr-fecha">{{ fechaCorta(f.fecha) }}</div>
                        <div class="col mr-datos">
                            <div>{{ f.ref }} · {{ f.titulo || "—" }}</div>
                            <div class="text-caption text-grey-7">
                                Atendió: {{ f.atendio || "—" }} · Validó: {{ f.valido || "—" }} · Estado: {{ f.estado || "—" }} ·
                                {{ f.evidencias }} {{ f.evidencias === 1 ? "evidencia" : "evidencias" }}
                            </div>
                        </div>
                        <q-btn v-if="r.puede_comentar" flat dense no-caps size="sm" color="blue-7" label="Comentar" @click="abrirComentario(f.ref)" />
                        <a :href="`/talento/ordenes?orden=${f.ref}`" target="_blank" rel="noopener">Abrir orden</a>
                    </div>
                    <div v-if="f.comentarios.length || respuesta.orden === f.ref" class="mr-hijos">
                        <comentario-caja
                            v-for="c in f.comentarios"
                            :key="c.id"
                            :layer-id="layerId"
                            :c="c"
                            :puede-comentar="r.puede_comentar"
                            @cambio="cargar"
                        />
                        <form v-if="respuesta.orden === f.ref" class="flex items-center mr-nuevo q-mt-xs" @submit.prevent="agregar(f.ref)">
                            <q-input v-model="respuesta.texto" outlined dense autogrow autofocus maxlength="2000" class="col" :placeholder="`Comentario de la orden ${f.ref}…`" />
                            <q-input v-model="respuesta.fecha" type="date" outlined dense />
                            <q-btn unelevated dense no-caps color="blue-6" label="Agregar" type="submit" :loading="enviando" :disable="!respuesta.texto.trim() || !respuesta.fecha" />
                            <q-btn flat dense no-caps label="Cancelar" @click="respuesta.orden = null" />
                        </form>
                    </div>
                </template>
            </div>
            <q-pagination v-if="paginas > 1" v-model="pagina" :max="paginas" max-pages="6" direction-links class="q-mt-sm" @update:model-value="cargar" />
        </template>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from "vue";
import axios from "axios";
import Swal from "sweetalert2";
import ComentarioCaja from "./ComentarioCaja.vue";
import { claveRenglon, fechaCorta, hoy, urlComentarios, urlHistorialCaja } from "../../helper/historialCaja";

// #3071/#3231 — Historial > Órdenes de servicio: órdenes y comentarios de la caja, lo más nuevo arriba.
const props = defineProps({ layerId: { type: [Number, String], required: true } });
const r = ref(null);
const cargando = ref(false);
const enviando = ref(false);
const error = ref(false);
const pagina = ref(1);
const nuevo = reactive({ texto: "", fecha: hoy() });
const respuesta = reactive({ orden: null, texto: "", fecha: hoy() });
const paginas = computed(() => Math.max(1, Math.ceil((r.value?.total || 0) / (r.value?.por_pagina || 20))));

const cargar = async () => {
    cargando.value = true;
    error.value = false;
    try {
        const { data } = await axios.get(urlHistorialCaja(props.layerId), { params: { page: pagina.value } });
        r.value = data;
    } catch (e) {
        error.value = true;
    } finally {
        cargando.value = false;
    }
};

const abrirComentario = (ref_) => Object.assign(respuesta, { orden: ref_, texto: "", fecha: hoy() });

const agregar = async (orden) => {
    const origen = orden ? respuesta : nuevo;
    enviando.value = true;
    try {
        await axios.post(urlComentarios(props.layerId), { texto: origen.texto, fecha: origen.fecha, orden });
        if (orden) respuesta.orden = null;
        else Object.assign(nuevo, { texto: "", fecha: hoy() });
        await cargar();
    } catch (e) {
        Swal.fire({ icon: "error", text: "No se pudo agregar el comentario." });
    } finally {
        enviando.value = false;
    }
};
onMounted(cargar);
</script>

<style scoped>
/* Sin clases .row: Bootstrap 5 estira los hijos. */
.mr-nuevo, .mr-orden { gap: 8px; }
.mr-renglon { border-bottom: 1px solid rgba(128, 128, 128, 0.3); padding: 6px 0; }
.mr-fecha { flex: 0 0 82px; }
.mr-datos { min-width: 0; overflow-wrap: anywhere; }
.mr-hijos { margin-left: 90px; border-left: 3px solid #1e88e5; padding-left: 10px; }
</style>
