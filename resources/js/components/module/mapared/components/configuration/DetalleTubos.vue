<template>
    <div class="mr-tubos">
        <div v-for="t in tubos" :key="t.clave" class="q-mb-xs">
            <div class="text-caption text-weight-medium">Tubo {{ t.nombre }} · {{ t.hilos.length }} hilos</div>
            <div class="mr-tubos__hilos">
                <span
                    v-for="h in t.hilos"
                    :key="h.n"
                    class="mr-tubos__hilo"
                    :class="[`bg-${h.color}`, { 'mr-tubos__hilo--on': h.conectado }]"
                    :title="`Hilo ${h.n}${h.conectado ? ' · con conexión' : ''}`"
                ></span>
            </div>
        </div>
        <div v-if="!tubos.length" class="text-caption text-grey-7">Sin hilos.</div>
    </div>
</template>

<script setup>
defineProps({ tubos: { type: Array, default: () => [] } });
</script>

<style scoped>
.mr-tubos__hilos { display: flex; flex-wrap: wrap; gap: 3px; }
.mr-tubos__hilo { width: 12px; height: 12px; border-radius: 50%; border: 1px solid #0003; opacity: 0.55; }
.mr-tubos__hilo--on { opacity: 1; outline: 2px solid #1e1e1e; }
</style>
