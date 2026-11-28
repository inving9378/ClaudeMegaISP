<template>
    <!-- #2065: icono propio: dos pines de ubicación unidos por una ruta punteada. Verde = hay rutas encendidas. -->
    <svg class="mr-icono-rutas" :class="encendidas ? 'mr-icono-rutas--on' : 'mr-icono-rutas--off'" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false">
        <path class="mr-icono-rutas__ruta" d="M6 14 C6 21 13 22 14.5 19 S18 21 18 18" fill="none" :stroke="encendidas ? '#1f2430' : '#8a8f99'" stroke-width="1.8" stroke-linecap="round" stroke-dasharray="1.2 2.8" />
        <g :fill="encendidas ? '#2eb85c' : '#e5484d'" stroke="#1f2430" stroke-width="1.1" stroke-linejoin="round">
            <path d="M6 14 C4 11.2 1.5 9 1.5 6 a4.5 4.5 0 0 1 9 0 C10.5 9 8 11.2 6 14 Z" />
            <path d="M18 18 C16 15.2 13.5 13 13.5 10 a4.5 4.5 0 0 1 9 0 C22.5 13 20 15.2 18 18 Z" />
        </g>
        <g fill="#fff">
            <circle cx="6" cy="6" r="1.6" />
            <circle cx="18" cy="10" r="1.6" />
        </g>
    </svg>
</template>

<script setup>
defineOptions({ name: "IconoRutas" });
defineProps({ encendidas: { type: Boolean, default: false } });
</script>
