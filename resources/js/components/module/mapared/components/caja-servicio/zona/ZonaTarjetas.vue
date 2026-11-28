<template>
    <div class="row q-col-gutter-sm">
        <div v-for="t in lista" :key="t.clave" class="col-6 col-sm-4 col-md-3">
            <q-card flat bordered class="zona-tarjeta">
                <q-card-section class="q-pa-sm">
                    <div class="text-caption text-grey-7">{{ t.titulo }}</div>
                    <div class="text-h6">{{ t.valor }}</div>
                </q-card-section>
            </q-card>
        </div>
    </div>
</template>

<script setup>
import { computed } from "vue";
import { tarjetas } from "./zonaCaja";
defineOptions({ name: "ZonaTarjetas" });
const props = defineProps({ resumen: { type: Object, default: () => ({}) } });
const lista = computed(() => tarjetas(props.resumen));
</script>
