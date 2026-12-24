<template>
    <div v-if="info && info.nomenclatura" class="nomenclatura-caja-link">
        <span class="text-muted">Nomenclatura:</span>
        <template v-if="info.enlace">
            <a class="ms-2 fw-bold nomenclatura-ruta" :href="info.enlace" target="_blank" rel="noopener">{{ info.nomenclatura }}</a>
            <q-btn flat dense round size="sm" icon="mdi-menu-down" class="nomenclatura-ruta" aria-label="Cómo abrir la ruta en el mapa">
                <q-menu auto-close>
                    <q-list dense>
                        <q-item clickable tag="a" :href="info.enlace" target="_blank" rel="noopener">
                            <q-item-section>Abrir en pestaña nueva</q-item-section>
                        </q-item>
                        <q-item clickable tag="a" :href="info.enlace" data-spa-skip>
                            <q-item-section>Abrir en esta pestaña</q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </q-btn>
        </template>
        <strong v-else class="ms-2">{{ info.nomenclatura }}</strong>
        <small v-if="!info.ligada" class="ms-2 text-muted">(no está ligada a una caja en Red)</small>
    </div>
</template>

<script setup>
// #1933 / #3353 — la nomenclatura del cliente es el enlace a su ruta en el Mapa de red (?nodo=cliente:<id>).
// Abre en pestaña nueva; el menú deja elegir esta pestaña.
// Sin permiso de Mapa de red o sin caja ligada se muestra texto (con aviso si no está ligada).
import { ref, watch } from "vue";

defineOptions({ name: "NomenclaturaCajaLink" });
const props = defineProps({ clientId: { type: [Number, String], required: true }, version: { type: [Number, String], default: 0 } });
const info = ref(null);

const cargar = async () => {
    try {
        info.value = (await axios.get(`/cliente/nomenclatura-cajas/de-cliente/${props.clientId}`)).data;
    } catch (e) {
        info.value = null;
    }
};
watch(() => [props.clientId, props.version], cargar, { immediate: true });
</script>

<style scoped>
.nomenclatura-ruta { color: #1e88e5; }
</style>
