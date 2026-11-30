<template>
    <!-- #2305 — «Apariencia en el mapa» compartida por el site y las cajas. -->
    <div>
        <!-- Apariencia en el mapa (muestras redondas; la paleta completa solo en el diálogo) -->
        <div class="si-titulo q-mt-lg">Apariencia en el mapa</div>
        <div class="si-subtitulo">{{ subtitulo }}</div>
        <div class="si-apariencia">
            <div class="si-apariencia__col">
                <div class="si-apariencia__titulo">
                    Color de fondo
                    <span class="si-hex">{{ (color || "—").toUpperCase() }}</span>
                </div>
                <div class="si-muestras" role="radiogroup" aria-label="Color de fondo">
                    <button v-for="c in coloresFondo" :key="c.hex" type="button" role="radio"
                        class="si-muestra" :class="{ 'si-muestra--elegida': igual(color, c.hex), 'si-muestra--clara': c.clara }"
                        :style="{ background: c.hex }" :aria-checked="igual(color, c.hex)" :aria-label="c.nombre"
                        :title="c.nombre" :disabled="!hasEdit" @click="emits('update:color', c.hex)">
                        <q-icon v-if="igual(color, c.hex)" name="check" size="18px" />
                    </button>
                </div>
                <div v-if="color && !enMuestras(coloresFondo, color)" class="si-fuera">
                    Color personalizado
                </div>
            </div>
            <div class="si-apariencia__col">
                <div class="si-apariencia__titulo">
                    Color del icono
                    <span v-if="iconColor && !enMuestras(coloresIcono, iconColor)" class="si-hex">{{ iconColor.toUpperCase() }}</span>
                </div>
                <div class="si-muestras" role="radiogroup" aria-label="Color del icono">
                    <button v-for="c in coloresIcono" :key="c.hex" type="button" role="radio"
                        class="si-muestra" :class="{ 'si-muestra--elegida': igual(iconColor, c.hex), 'si-muestra--clara': c.clara }"
                        :style="{ background: c.hex }" :aria-checked="igual(iconColor, c.hex)" :aria-label="c.nombre"
                        :title="c.nombre" :disabled="!hasEdit" @click="emits('update:iconColor', c.hex)">
                        <q-icon v-if="igual(iconColor, c.hex)" name="check" size="18px" />
                    </button>
                </div>
                <q-btn no-caps unelevated class="si-otro-color" label="Elegir otro color…"
                    :disable="!hasEdit" @click="paletaAbierta = true" />
            </div>
            <div class="si-apariencia__vista" aria-label="Vista previa del marcador">
                <div class="si-marcador" :style="{ background: color || '#3a76d0' }">
                    <q-icon :name="icono" :style="{ color: iconColor || '#fff' }" size="22px" />
                </div>
                <div class="text-caption text-grey-7">Vista previa</div>
            </div>
        </div>
        <q-dialog v-model="paletaAbierta">
            <q-card style="min-width: 320px">
                <q-card-section class="si-titulo q-pb-none">Elegir otro color</q-card-section>
                <q-card-section>
                    <awesome-marker-icon :color="color" :icon-color="iconColor" :disable="!hasEdit"
                        @change-color="(v) => emits('update:color', v)" @change-icon-color="(v) => emits('update:iconColor', v)" />
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps color="primary" label="Listo" v-close-popup />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </div>
</template>

<script setup>
import { ref } from "vue";
import AwesomeMarkerIcon from "../AwesomeMarkerIcon.vue";
import { COLORES_FONDO, COLORES_ICONO, enMuestras, igual } from "./muestras";

defineOptions({ name: "AparienciaMapa" });

defineProps({
    color: String,
    iconColor: String,
    hasEdit: Boolean,
    subtitulo: { type: String, default: "" },
    icono: { type: String, default: "router" },
    coloresFondo: { type: Array, default: () => COLORES_FONDO },
    coloresIcono: { type: Array, default: () => COLORES_ICONO },
});
const emits = defineEmits(["update:color", "update:iconColor"]);

const paletaAbierta = ref(false);
</script>

<style src="./formulario.css"></style>
