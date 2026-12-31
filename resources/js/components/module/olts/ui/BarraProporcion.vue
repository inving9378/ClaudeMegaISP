<template>
    <div
        class="olt-barra"
        :class="`olt-tono-${tono}`"
        role="img"
        :aria-label="`${porcentaje} % del total`"
    >
        <div class="olt-barra__relleno" :style="{ width: `${porcentaje}%` }" />
    </div>
</template>

<script setup>
import { computed } from "vue";

defineOptions({ name: "BarraProporcion" });

const props = defineProps({
    valor: { type: Number, default: 0 },
    total: { type: Number, default: 0 },
    tono: { type: String, default: "primario" },
});

const porcentaje = computed(() =>
    props.total > 0 ? Math.round((props.valor / props.total) * 1000) / 10 : 0
);
</script>

<style scoped>
.olt-barra {
    height: 6px;
    border-radius: 999px;
    background: var(--olt-pista);
    overflow: hidden;
}
.olt-barra__relleno {
    height: 100%;
    background: var(--olt-tono);
    transition: width 0.3s ease;
}
</style>
