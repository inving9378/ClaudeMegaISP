<template>
    <!-- #2290: único origen del icono del splitter (una fibra que entra y se divide en tres). -->
    <svg
        class="icono-splitter"
        viewBox="0 0 64 64"
        :width="size"
        :height="size"
        :style="{ color: heredaColor ? null : '#1E88E5', width: size + 'px', height: size + 'px', flex: 'none', padding: 0 }"
        overflow="visible"
        aria-hidden="true"
        focusable="false"
    >
        <path
            d="M5 32 H22 M22 32 C32 32 32 18 44 18 H59 M22 32 H59 M22 32 C32 32 32 46 44 46 H59"
            fill="none"
            stroke="currentColor"
            :stroke-width="trazo.ancho"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <g fill="currentColor">
            <circle cx="5" cy="32" :r="trazo.punta" />
            <circle cx="22" cy="32" :r="trazo.division" />
            <circle cx="59" cy="18" :r="trazo.punta" />
            <circle cx="59" cy="32" :r="trazo.punta" />
            <circle cx="59" cy="46" :r="trazo.punta" />
        </g>
    </svg>
</template>

<script setup>
import { computed } from "vue";

const props = defineProps({
    // Lado en píxeles.
    size: { type: Number, default: 24 },
    // Solo para contextos ya azul cielo (p. ej. dentro de un botón relleno).
    heredaColor: { type: Boolean, default: false },
});

// Mientras más chico, más grueso el trazo para que se lea.
const trazo = computed(() => {
    if (props.size >= 48) return { ancho: 3.5, punta: 3.5, division: 5 };
    if (props.size >= 32) return { ancho: 4.5, punta: 4.5, division: 6 };
    if (props.size >= 24) return { ancho: 5.5, punta: 5.5, division: 7 };
    return { ancho: 7, punta: 7, division: 8 };
});
</script>
