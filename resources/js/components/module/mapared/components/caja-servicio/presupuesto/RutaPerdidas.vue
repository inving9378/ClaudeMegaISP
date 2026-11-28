<template>
    <div v-if="visible" class="ruta-perdidas">
        <div v-if="!filas.length" class="text-grey-7">Sin ruta calculada para esta caja.</div>
        <q-markup-table v-else flat bordered dense>
            <thead>
                <tr>
                    <th class="text-left">#</th>
                    <th class="text-left">Tramo</th>
                    <th class="text-right">Pérdida</th>
                    <th class="text-right">Acumulada</th>
                    <th class="text-right">Potencia</th>
                    <th class="text-left">Origen</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="f in filas" :key="f.n" :class="{ 'text-grey-7': f.sin_dato }">
                    <td>{{ f.n }}</td>
                    <td>
                        {{ f.concepto }}
                        <q-icon v-if="f.motivo" name="info" size="xs" color="grey-7"><q-tooltip>{{ f.motivo }}</q-tooltip></q-icon>
                    </td>
                    <td class="text-right">{{ f.perdida }}</td>
                    <td class="text-right">{{ f.acumulada }}</td>
                    <td class="text-right">{{ f.potencia }}</td>
                    <td><q-badge :color="f.sin_dato ? 'warning' : 'grey-6'" :label="f.origen" /></td>
                </tr>
            </tbody>
        </q-markup-table>
    </div>
</template>

<script setup>
// #1745 (S11-b) — ruta con pérdidas tramo a tramo (OLT → cliente). Solo muestra; gateada por mapa_red.caja.presupuesto.view.
import { computed } from "vue";
import { filasCalculo, PERMISOS_PRESUPUESTO } from "../../../helper/presupuestoCaja";
defineOptions({ name: "RutaPerdidas" });
const props = defineProps({
    presupuesto: { type: Object, default: null },
    can: { type: Function, default: () => true },
});
const visible = computed(() => !!props.can(PERMISOS_PRESUPUESTO.ver));
const filas = computed(() => filasCalculo(props.presupuesto));
</script>
