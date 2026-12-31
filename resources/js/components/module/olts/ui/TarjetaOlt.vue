<template>
    <component
        :is="clicable ? 'button' : 'div'"
        :type="clicable ? 'button' : null"
        class="olt-tarjeta"
        :class="[`olt-tono-${tono}`, { 'olt-tarjeta--activa': activa, 'olt-tarjeta--clicable': clicable }]"
        :aria-pressed="clicable ? activa : null"
    >
        <span class="olt-tarjeta__titulo">
            <q-icon v-if="icono" :name="icono" size="18px" />
            {{ titulo }}
        </span>
        <span class="olt-tarjeta__numero">{{ numero.toLocaleString("es-MX") }}</span>
        <barra-proporcion :valor="numero" :total="total" :tono="tono" />
        <span class="olt-tarjeta__desglose">
            <slot />
        </span>
    </component>
</template>

<script setup>
import BarraProporcion from "./BarraProporcion.vue";

defineOptions({ name: "TarjetaOlt" });

defineProps({
    titulo: String,
    numero: { type: Number, default: 0 },
    total: { type: Number, default: 0 },
    tono: { type: String, default: "primario" },
    icono: String,
    clicable: Boolean,
    activa: Boolean,
});
</script>

<style scoped>
.olt-tarjeta {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 12px 14px;
    border: 1px solid var(--olt-borde);
    border-radius: 10px;
    background: var(--olt-superficie);
    color: var(--olt-texto);
    text-align: left;
    font: inherit;
    min-width: 0;
}
.olt-tarjeta--clicable { cursor: pointer; }
.olt-tarjeta--clicable:hover { border-color: var(--olt-primario-claro); }
.olt-tarjeta--clicable:focus-visible { outline: 2px solid var(--olt-primario); outline-offset: 2px; }
.olt-tarjeta--activa { border-color: var(--olt-primario); box-shadow: 0 0 0 1px var(--olt-primario); }
.olt-tarjeta__titulo {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    color: var(--olt-texto-tenue);
}
.olt-tarjeta__titulo .q-icon { color: var(--olt-tono); }
.olt-tarjeta__numero { font-size: 28px; font-weight: 700; line-height: 1.1; font-variant-numeric: tabular-nums; }
.olt-tarjeta__desglose { display: flex; flex-wrap: wrap; gap: 4px; min-height: 22px; }
</style>
