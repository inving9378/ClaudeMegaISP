<template>
    <!-- #3228 — «Apariencia en el mapa» de las cajas: tres desplegables y la vista previa del pin en una fila. -->
    <div class="ac">
        <div class="si-titulo ac-titulo">Apariencia en el mapa<q-tooltip v-if="subtitulo">{{ subtitulo }}</q-tooltip></div>
        <div class="ac-fila" :class="{ 'ac-fila--sin-modelo': !conModelo }">
            <button v-for="d in colores" :key="d.clave" type="button" class="ac-campo" :disabled="!hasEdit"
                :aria-label="`${d.etiqueta}: ${nombreDeColor(d.muestras, d.valor)}`" aria-haspopup="true"
                :aria-expanded="abierto === d.clave">
                <span class="ac-etiqueta">{{ d.etiqueta }}</span>
                <span class="ac-valor">
                    <span class="ac-punto" :style="{ background: d.valor || 'transparent' }"></span>
                    <span class="ac-texto">{{ nombreDeColor(d.muestras, d.valor) }}</span>
                    <q-icon name="mdi-chevron-down" size="14px" />
                </span>
                <q-menu v-if="hasEdit" :model-value="abierto === d.clave" @update:model-value="(v) => mover(d.clave, v)"
                    class="ac-menu">
                    <div class="ac-paleta" role="radiogroup" :aria-label="d.etiqueta">
                        <button v-for="c in d.muestras" :key="c.hex" type="button" role="radio" class="ac-circulo"
                            :class="{ 'ac-circulo--elegido': igual(d.valor, c.hex) }" :style="{ background: c.hex }"
                            :aria-checked="igual(d.valor, c.hex)" :aria-label="c.nombre" :title="c.nombre"
                            @click="elegir(d.evento, c.hex)"></button>
                        <button type="button" class="ac-circulo ac-circulo--otro" aria-label="Elegir otro color…"
                            title="Elegir otro color…" @click="otroColor">
                            <q-icon name="mdi-eyedropper-variant" size="14px" />
                        </button>
                    </div>
                </q-menu>
            </button>

            <button v-if="conModelo" type="button" class="ac-campo" :disabled="!hasEdit" aria-haspopup="true"
                :aria-label="`Modelo de caja: ${elegido?.nombre ?? 'Sin elegir'}`" :aria-expanded="abierto === 'modelo'">
                <span class="ac-etiqueta">Modelo de caja</span>
                <span class="ac-valor">
                    <q-icon v-if="elegido" :name="elegido.icono" size="16px" />
                    <span class="ac-texto">{{ elegido?.nombre ?? "Sin elegir" }}</span>
                    <q-icon name="mdi-chevron-down" size="14px" />
                </span>
                <q-menu v-if="hasEdit" :model-value="abierto === 'modelo'" @update:model-value="(v) => mover('modelo', v)"
                    class="ac-menu">
                    <div class="ac-tarjetas" role="radiogroup" aria-label="Modelo de caja">
                        <button v-for="m in elegibles" :key="m.id" type="button" role="radio" class="ac-tarjeta"
                            :class="{ 'ac-tarjeta--elegida': elegido?.id === m.id }" :aria-checked="elegido?.id === m.id"
                            @click="elegir('update:modeloId', m.id)">
                            <q-icon :name="m.icono" size="22px" />
                            <span>{{ m.nombre }}</span>
                            <span v-if="m.marca" class="ac-marca">{{ m.marca }}</span>
                        </button>
                    </div>
                    <div class="ac-pie">
                        <button type="button" class="ac-enlace" @click="administrar">Administrar modelos de caja…</button>
                    </div>
                </q-menu>
            </button>

            <div class="ac-vista" role="img" aria-label="Vista previa del marcador">
                <div class="ac-pin" :style="{ background: color || '#1E88E5' }">
                    <q-icon :name="elegido?.icono ?? 'circle'" :style="{ color: iconColor || '#fff' }" size="18px" />
                </div>
            </div>
        </div>

        <modelos-caja-dialog v-if="administrando" v-model="administrando" />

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
import { computed, onMounted, ref } from "vue";
import AwesomeMarkerIcon from "../AwesomeMarkerIcon.vue";
import { COLORES_FONDO_CAJA, COLORES_ICONO, igual } from "./muestras";
import ModelosCajaDialog from "./ModelosCajaDialog.vue";
import { alCambiarDesplegable, modeloPorId, modelosElegibles, nombreDeColor } from "../../helper/modeloCaja";
import { cargarModelos, modelos } from "../../helper/modelosCajaStore";

defineOptions({ name: "AparienciaCaja" });

const props = defineProps({
    color: String,
    iconColor: String,
    modeloId: { type: Number, default: null },
    hasEdit: Boolean,
    // #3237: la caja de empalme usa el «Modelo» de su ficha (#2411), no este catálogo.
    conModelo: { type: Boolean, default: true },
    subtitulo: { type: String, default: "" },
});
const emits = defineEmits(["update:color", "update:iconColor", "update:modeloId"]);

const abierto = ref(null);
const paletaAbierta = ref(false);
const elegido = computed(() => modeloPorId(props.modeloId, modelos.value));
const elegibles = computed(() => modelosElegibles(modelos.value, props.modeloId));
const administrando = ref(false);
const administrar = () => {
    abierto.value = null;
    administrando.value = true;
};
onMounted(() => cargarModelos());
const colores = computed(() => [
    { clave: "fondo", etiqueta: "Color de fondo", valor: props.color, muestras: COLORES_FONDO_CAJA, evento: "update:color" },
    { clave: "icono", etiqueta: "Color del icono", valor: props.iconColor, muestras: COLORES_ICONO, evento: "update:iconColor" },
]);

const mover = (clave, visible) => (abierto.value = alCambiarDesplegable(abierto.value, clave, visible));
const elegir = (evento, valor) => {
    emits(evento, valor);
    abierto.value = null;
};
const otroColor = () => {
    abierto.value = null;
    paletaAbierta.value = true;
};
</script>

<style scoped>
.ac-titulo { margin: 8px 0 4px; }
.ac-fila { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)) 44px; gap: 8px; align-items: center; }
.ac-fila--sin-modelo { grid-template-columns: repeat(2, minmax(0, 1fr)) 44px; }
.ac-campo { display: flex; flex-direction: column; justify-content: center; height: 34px; min-width: 0; padding: 1px 8px;
    border: 1px solid rgba(0, 0, 0, .24); border-radius: 4px; background: transparent; color: inherit; text-align: left; cursor: pointer; }
.ac-campo:disabled { cursor: default; }
.ac-campo:focus-visible, .ac-circulo:focus-visible, .ac-tarjeta:focus-visible { outline: 2px solid #1E88E5; outline-offset: 2px; }
.ac-etiqueta { font-size: 11px; line-height: 13px; color: #6b7280; white-space: nowrap; }
.ac-valor { display: flex; align-items: center; gap: 6px; font-size: 12px; line-height: 16px; min-width: 0; }
.ac-texto { flex: 1 1 auto; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.ac-punto { flex: 0 0 12px; height: 12px; border-radius: 50%; box-shadow: inset 0 0 0 1px #9aa0ac; }
.ac-vista { display: flex; justify-content: center; }
.ac-pin { width: 32px; height: 32px; border-radius: 50% 50% 50% 0; transform: rotate(-45deg); display: flex; align-items: center; justify-content: center; }
.ac-pin .q-icon { transform: rotate(45deg); }
/* El menú se monta fuera de la ficha; sus hijos conservan el atributo de «scoped». */
.ac-paleta { display: grid; grid-template-columns: repeat(8, 22px); gap: 8px; padding: 10px; }
.ac-circulo { width: 22px; height: 22px; border-radius: 50%; border: none; padding: 0; cursor: pointer; box-shadow: inset 0 0 0 1px rgba(128, 128, 128, .6);
    display: inline-flex; align-items: center; justify-content: center; }
.ac-circulo--elegido { box-shadow: 0 0 0 2px #fff, 0 0 0 4px #1E88E5; }
.ac-circulo--otro { background: transparent; color: #1E88E5; }
.ac-tarjetas { display: grid; grid-template-columns: repeat(4, 92px); gap: 6px; padding: 8px; }
.ac-tarjeta { display: flex; flex-direction: column; align-items: center; justify-content: flex-start; gap: 4px; padding: 8px 4px; font-size: 11px; line-height: 13px;
    text-align: center; border: 1px solid rgba(128, 128, 128, .45); border-radius: 6px; background: transparent; color: inherit; cursor: pointer; }
.ac-marca { font-size: 10px; color: #6b7280; }
.ac-pie { padding: 0 8px 8px; text-align: right; }
.ac-enlace { border: none; background: transparent; padding: 2px 4px; color: #1E88E5; font-size: 12px; cursor: pointer; text-decoration: underline; }
.ac-tarjeta--elegida { border-color: #1E88E5; box-shadow: inset 0 0 0 1px #1E88E5; color: #1E88E5; }
[data-layout-mode="dark"] .ac-campo { border-color: var(--border-default); }
[data-layout-mode="dark"] .ac-etiqueta { color: var(--text-secondary); }
</style>

<style>
[data-layout-mode="dark"] .ac-menu { background: var(--bg-surface); color: var(--text-primary); }
</style>
