<template>
    <section v-if="r && !r.sin_permiso" class="mr-ford">
        <div class="mr-ford__titulo">De órdenes de servicio</div>
        <div v-if="!r.total" class="mr-ford__meta">Las órdenes ligadas a esta caja no tienen fotos.</div>

        <div v-for="o in r.datos" :key="o.ref" class="mr-ford__grupo">
            <div class="mr-ford__cab">
                <span>{{ o.ref }} · {{ fechaCorta(o.fecha) }}</span>
                <a :href="`/talento/ordenes?orden=${o.ref}`" target="_blank" rel="noopener">Abrir orden</a>
            </div>
            <div class="mr-ford__grid">
                <button v-for="f in o.fotos" :key="f.id" type="button" class="mr-ford__card" @click="sel = f">
                    <img :src="f.url" :alt="f.tipo || 'Foto de la orden'" loading="lazy" decoding="async" />
                    <span class="mr-ford__meta">{{ f.tipo || "Foto" }}</span>
                </button>
            </div>
        </div>

        <q-pagination v-if="paginas > 1" v-model="pagina" :max="paginas" max-pages="6" direction-links class="q-mt-sm" @update:model-value="cargar" />
        <div v-if="error" class="mr-ford__meta">No se pudieron cargar las fotos de las órdenes.</div>

        <q-dialog :model-value="!!sel" @update:model-value="sel = null">
            <q-card v-if="sel" class="mr-ford__visor">
                <img :src="sel.url" :alt="sel.tipo || 'Foto de la orden'" />
                <q-card-section>
                    <div>{{ sel.tipo || "Foto" }}</div>
                    <div class="text-caption">{{ sel.fecha.slice(0, 16) }}</div>
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cerrar" v-close-popup />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </section>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import { fechaCorta } from "../../helper/historialCaja";

// #3256 — fotos de las órdenes ligadas a la caja, solo para verlas. Sin permiso no se pinta nada.
const props = defineProps({ layerId: { type: [Number, String], required: true } });
const r = ref(null);
const pagina = ref(1);
const error = ref(false);
const sel = ref(null);
const paginas = computed(() => Math.max(1, Math.ceil((r.value?.total || 0) / (r.value?.por_pagina || 5))));

const cargar = async () => {
    error.value = false;
    try {
        r.value = (await axios.get(`/mapa-red/api/cajas/${props.layerId}/ordenes-fotos`, { params: { page: pagina.value } })).data;
    } catch (e) {
        error.value = true;
        r.value = r.value || { total: 0, datos: [] };
    }
};
onMounted(cargar);
</script>

<style scoped>
/* Sin clases .row: Bootstrap 5 estira los hijos. */
.mr-ford { margin-top: 16px; border-top: 1px solid var(--border-color, rgba(128, 128, 128, 0.3)); padding-top: 10px; }
.mr-ford__titulo { font-weight: 700; color: #1e88e5; margin-bottom: 6px; }
.mr-ford__grupo { margin-bottom: 12px; }
.mr-ford__cab { display: flex; justify-content: space-between; gap: 8px; font-size: 13px; font-weight: 600; margin-bottom: 4px; }
.mr-ford__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 8px; }
.mr-ford__card { cursor: pointer; padding: 0; text-align: left; color: inherit; background: transparent; border: 1px solid var(--border-color, rgba(128, 128, 128, 0.3)); border-radius: 8px; overflow: hidden; }
.mr-ford__card img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; display: block; }
.mr-ford__card .mr-ford__meta { display: block; padding: 3px 8px; }
.mr-ford__meta { font-size: 11px; color: var(--text-secondary); }
.mr-ford__visor { width: 640px; max-width: 95vw; }
.mr-ford__visor img { width: 100%; max-height: 65vh; object-fit: contain; display: block; background: #000; }
</style>
