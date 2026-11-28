<template>
    <!-- #2183: marcar, redimensionar o quitar unidades libres de un rack. -->
    <q-dialog :model-value="!!bloque" @update:model-value="(v) => !v && emit('cerrar')">
        <q-card v-if="bloque" class="mr-unidades">
            <q-card-section class="q-pb-sm">
                <div class="text-subtitle1">{{ bloque.id ? "Unidades libres" : "Marcar unidades libres" }}</div>
                <div class="text-caption mr-unidades__sub">{{ rack?.nombre }} · {{ rack?.capacidad }}U · no es un equipo</div>
            </q-card-section>
            <q-card-section class="mr-unidades__campos q-pt-none">
                <div class="mr-unidades__fila">
                    <q-input v-model.number="inicial" outlined dense type="number" label="Desde la U" :min="1" :max="rack?.capacidad" />
                    <q-input v-model.number="cantidad" outlined dense type="number" label="Cuántas U" :min="1" :max="rack?.capacidad" />
                </div>
                <q-input v-model="etiqueta" outlined dense label="Etiqueta (opcional)" maxlength="40" />
                <div class="q-gutter-xs">
                    <q-chip v-for="s in SUGERENCIAS" :key="s" dense clickable outline color="primary" @click="etiqueta = s">{{ s }}</q-chip>
                </div>
                <div v-if="motivo" class="mr-unidades__aviso" role="alert"><q-icon name="warning" size="16px" /> {{ motivo }}</div>
            </q-card-section>
            <q-card-actions class="mr-unidades__acciones">
                <q-btn v-if="bloque.id" flat no-caps color="negative" label="Quitar" @click="emit('quitar', bloque)" />
                <q-btn flat no-caps color="primary" label="Cancelar" @click="emit('cerrar')" />
                <q-btn unelevated no-caps color="primary" label="Guardar" :disable="!!motivo" @click="guardar" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { motivoNoCabe } from "../../helper/moverEquipo";

const SUGERENCIAS = ["Reservada", "Ventilación", "Panel ciego"];

const props = defineProps({
    /** {id?, rack_id, unidad_inicial, cantidad, etiqueta}; null = cerrado. */
    bloque: { type: Object, default: null },
    /** {nombre, capacidad, otros: [{nombre, rack_u, alto_u}]} (equipos y los demás bloques). */
    rack: { type: Object, default: null },
});
const emit = defineEmits(["cerrar", "guardar", "quitar"]);

const inicial = ref(1);
const cantidad = ref(1);
const etiqueta = ref("");

const motivo = computed(() => {
    if (!Number.isInteger(inicial.value) || !Number.isInteger(cantidad.value) || cantidad.value < 1) return "Escribe la U inicial y cuántas U (1 o más).";
    return motivoNoCabe(props.rack?.otros ?? [], inicial.value, cantidad.value, props.rack?.capacidad ?? 0);
});

const guardar = () => {
    if (motivo.value) return;
    emit("guardar", {
        id: props.bloque.id,
        rack_id: props.bloque.rack_id,
        unidad_inicial: inicial.value,
        cantidad: cantidad.value,
        etiqueta: (etiqueta.value ?? "").trim() || null,
    });
};

watch(
    () => props.bloque,
    (b) => {
        if (!b) return;
        inicial.value = b.unidad_inicial;
        cantidad.value = b.cantidad;
        etiqueta.value = b.etiqueta ?? "";
    },
    { immediate: true }
);
</script>

<style scoped>
.mr-unidades {
    width: 360px;
    max-width: 92vw;
}
.mr-unidades__sub {
    color: #6b7280;
}
.mr-unidades__campos {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.mr-unidades__fila {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
}
.mr-unidades__aviso {
    color: #b45309;
    font-size: 13px;
}
</style>

<style>
[data-layout-mode="dark"] .mr-unidades {
    background: var(--bg-surface);
    color: var(--text-primary);
}
/* Bootstrap estira los hijos de las filas de Quasar: los botones van en una sola línea, «Quitar» a la izquierda. */
.mr-unidades .mr-unidades__acciones {
    padding: 8px 16px 12px;
    flex-wrap: nowrap;
    justify-content: flex-end;
}
.mr-unidades .mr-unidades__acciones > * {
    flex: 0 0 auto;
    width: auto;
}
.mr-unidades .mr-unidades__acciones > .text-negative {
    margin-right: auto;
    color: var(--q-negative, #c10015) !important;
}
[data-layout-mode="dark"] .mr-unidades .mr-unidades__acciones > .text-negative {
    color: #ff8a80 !important;
}
[data-layout-mode="dark"] .mr-unidades .q-field__native,
[data-layout-mode="dark"] .mr-unidades .q-field__label {
    color: var(--text-primary);
}
[data-layout-mode="dark"] .mr-unidades .q-field__control:before {
    border-color: var(--border-default);
}
[data-layout-mode="dark"] .mr-unidades .mr-unidades__sub {
    color: var(--text-secondary, #aab);
}
[data-layout-mode="dark"] .mr-unidades__aviso {
    color: #fbbf24;
}
</style>
