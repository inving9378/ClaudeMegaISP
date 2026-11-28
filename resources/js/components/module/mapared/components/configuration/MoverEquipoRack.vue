<template>
    <!-- #2182: «Mover a otro rack» — rack y posición destino; sirve igual con el dedo. -->
    <q-dialog :model-value="!!equipo" @update:model-value="(v) => !v && emit('cerrar')">
        <q-card v-if="equipo" class="mr-mover">
            <q-card-section class="q-pb-sm">
                <div class="text-subtitle1">Mover a otro rack</div>
                <div class="text-caption mr-mover__sub">{{ equipo.name }} · {{ alto }}U · sus conexiones no cambian</div>
            </q-card-section>
            <q-card-section class="q-gutter-y-sm q-pt-none">
                <q-select v-model="rackId" outlined dense options-dense emit-value map-options label="Rack destino" :options="opcionesRack" />
                <q-select v-model="u" outlined dense options-dense emit-value map-options label="Posición" :options="opcionesU" :disable="!opcionesU.length" />
                <div v-if="rackId && !opcionesU.length" class="mr-mover__aviso" role="alert">
                    <q-icon name="warning" size="16px" /> No cabe: este rack no tiene {{ alto }}U libres seguidas.
                </div>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps color="primary" label="Cancelar" @click="emit('cerrar')" />
                <q-btn unelevated no-caps color="primary" label="Mover" :disable="!u" @click="emit('mover', { rackId, u })" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { posicionesDestino } from "../../helper/moverEquipo";

const props = defineProps({
    /** Equipo a mover; null = cerrado. */
    equipo: { type: Object, default: null },
    alto: { type: Number, default: 1 },
    /** [{id, nombre, capacidad, otros: [{nombre, rack_u, alto_u}]}] (`otros` sin el equipo que se mueve). */
    racks: { type: Array, default: () => [] },
});
const emit = defineEmits(["cerrar", "mover"]);

const rackId = ref(null);
const u = ref(null);

const opcionesRack = computed(() =>
    props.racks.map((r) => ({ value: r.id, label: r.id === props.equipo?.parent_id ? `${r.nombre} (donde está)` : r.nombre }))
);
const opcionesU = computed(() => {
    const rack = props.racks.find((r) => r.id === rackId.value);
    if (!rack) return [];
    const actual = rack.id === props.equipo?.parent_id ? rack.actual : null;
    return posicionesDestino(rack.otros, props.alto, rack.capacidad)
        .filter((p) => p.u !== actual)
        .map((p) => ({ value: p.u, label: p.etiqueta }));
});

watch(
    () => props.equipo?.id,
    () => {
        rackId.value = null;
        u.value = null;
    }
);
watch(rackId, () => (u.value = null));
</script>

<style scoped>
.mr-mover {
    width: 360px;
    max-width: 92vw;
}
.mr-mover__sub {
    color: #6b7280;
}
.mr-mover__aviso {
    color: #b45309;
    font-size: 13px;
}
</style>

<style>
[data-layout-mode="dark"] .mr-mover {
    background: var(--bg-surface);
    color: var(--text-primary);
}
[data-layout-mode="dark"] .mr-mover .mr-mover__sub {
    color: var(--text-secondary, #aab);
}
[data-layout-mode="dark"] .mr-mover__aviso {
    color: #fbbf24;
}
</style>
