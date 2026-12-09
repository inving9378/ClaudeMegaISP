<template>
    <div class="mr-ir-extremo" :class="{ 'mr-ir-extremo--sin': destinos !== null && !destinos.length }">
        <q-btn
            flat
            dense
            no-caps
            size="sm"
            color="primary"
            icon="alt_route"
            class="mr-ir-extremo__btn"
            :disable="!destinos?.length"
            :aria-label="destinos?.length ? `Ir al otro extremo: ${leyenda}` : 'Ir al otro extremo: sin dato'"
            @click="alPulsar"
        >
            <span class="mr-ir-extremo__txt">
                <span>Ir al otro extremo</span>
                <small :title="leyenda">{{ leyenda }}</small>
            </span>
            <q-tooltip v-if="destinos?.length === 1">{{ destinos[0].nombre }}{{ textoDestino(destinos[0]) ? ` · ${textoDestino(destinos[0])}` : "" }}</q-tooltip>
            <q-tooltip v-else-if="destinos !== null && !destinos.length">Este cable no tiene registrada la siguiente caja</q-tooltip>
            <q-menu v-if="destinos?.length > 1" auto-close>
                <q-list dense style="min-width: 220px">
                    <q-item-label header>El cable sigue a los dos lados</q-item-label>
                    <q-item v-for="d in destinos" :key="d.id" clickable :disable="!d.abrible" @click="(ev) => emit('ir', d, ev?.currentTarget ?? null)">
                        <q-item-section>{{ d.nombre }}</q-item-section>
                        <q-item-section side><q-item-label caption>{{ textoDestino(d) }}</q-item-label></q-item-section>
                    </q-item>
                </q-list>
            </q-menu>
        </q-btn>
    </div>
</template>

<script setup>
// #2455 — botón «Ir al otro extremo» de una entrada de la caja. Con un destino va directo; con dos (caja de paso) abre un
// menú; sin dato sale apagado. Quien lo usa decide qué hacer con `ir(destino, ancla)`.
import { computed } from "vue";
import { leyendaDestinos, textoDestino } from "../../helper/rutaCajas";

defineOptions({ name: "IrOtroExtremo" });
const props = defineProps({
    // null = aún sin leer; [] = sin dato.
    destinos: { type: Array, default: null },
});
const emit = defineEmits(["ir"]);
const leyenda = computed(() => leyendaDestinos(props.destinos));
const alPulsar = (ev) => {
    if (props.destinos?.length === 1 && props.destinos[0].abrible) emit("ir", props.destinos[0], ev?.currentTarget ?? null);
};
</script>

<style>
.mr-ir-extremo { padding: 0 6px 2px; }
.mr-ir-extremo { min-width: 0; }
.mr-ir-extremo__btn { width: 100%; max-width: 100%; }
/* La leyenda no se sale de la tarjeta: se corta con «…» y el nombre completo queda en el title / tooltip. */
.mr-ir-extremo__btn .q-btn__content { flex-wrap: nowrap; justify-content: flex-start; text-align: left; min-width: 0; overflow: hidden; }
.mr-ir-extremo__txt { display: flex; flex-direction: column; flex: 1 1 auto; min-width: 0; line-height: 1.15; margin-left: 4px; }
.mr-ir-extremo__txt small { font-size: 10px; opacity: 0.75; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; }
.mr-ir-extremo--sin .mr-ir-extremo__txt small { font-style: italic; }
</style>
