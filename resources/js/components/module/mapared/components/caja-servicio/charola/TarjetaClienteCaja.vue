<template>
    <div class="tarjeta-cliente-caja" :class="`estado-${estado.clave}`">
        <div class="row items-center no-wrap">
            <q-icon name="person" :color="estado.color" size="18px" class="q-mr-xs" />
            <span class="text-weight-medium ellipsis">{{ cliente ? cliente.nombre : "Sin cliente" }}</span>
            <q-badge v-if="cliente && origen === 'manual'" color="grey-7" class="q-ml-xs" label="manual" />
        </div>
        <div class="text-caption text-grey-8">{{ codigo }}</div>
        <template v-if="cliente">
            <div class="text-caption"><q-badge :color="estado.color" :label="estado.texto" /> · {{ textoOnu(cliente.onu) }}</div>
            <div class="text-caption" :class="rx.bajo ? 'text-negative' : ''">{{ rx.texto }}</div>
            <div class="text-caption text-grey-7">{{ hora }}</div>
        </template>
    </div>
</template>

<script setup>
// #1700 (S5) — Tarjeta de cliente de una salida. Autónoma.
// Props: cliente (objeto del contrato de vista o null), codigo (nomenclatura D1Z25C2:6.1),
//        lectura (objeto de vista.lecturas o null), rxEsperada (dBm o null).
// Sin eventos: es de solo lectura; el servicio del cliente no se cambia desde aquí.
import { computed } from "vue";
import { estadoCliente, textoOnu, comparaRx, textoHoraLectura, origenCliente } from "../../../helper/splitterCaja.js";

defineOptions({ name: "TarjetaClienteCaja" });
const props = defineProps({
    cliente: { type: Object, default: null },
    codigo: { type: String, default: "" },
    lectura: { type: Object, default: null },
    rxEsperada: { type: Number, default: null },
});
const estado = computed(() => estadoCliente(props.cliente));
const origen = computed(() => origenCliente(props.cliente));
const rx = computed(() => comparaRx(props.lectura?.rx_dbm ?? props.cliente?.rx_dbm, props.rxEsperada));
const hora = computed(() => textoHoraLectura(props.lectura));
</script>

<style scoped>
.tarjeta-cliente-caja { border: 1px solid #ccc; border-left-width: 4px; border-radius: 4px; padding: 6px 8px; background: #fff; min-width: 180px; }
.estado-verde { border-left-color: #21ba45; }
.estado-ambar { border-left-color: #f2c037; }
.estado-gris { border-left-color: #9e9e9e; }
</style>
