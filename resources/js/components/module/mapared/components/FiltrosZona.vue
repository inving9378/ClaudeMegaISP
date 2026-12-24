<template>
    <!-- #3100: chips de filtro sobre el mapa; solo con zonas elegidas en «Vista». -->
    <div class="mfz" :class="{ 'mfz--oscuro': dark }" role="group" aria-label="Filtros de la zona">
        <span class="mfz-chip mfz-chip--info" title="Las zonas se eligen en «Vista»">Zonas: {{ zonas }}</span>
        <select class="mfz-chip" :class="{ 'mfz-on': filtros.tipos.length }" aria-label="Tipo de elemento"
            :value="filtros.tipos[0] ?? ''" @change="cambiar({ tipos: $event.target.value ? [$event.target.value] : [] })">
            <option value="">Tipo de elemento</option>
            <option v-for="c in tipos" :key="c.dialog" :value="c.dialog">{{ c.nombre }}</option>
        </select>
        <select class="mfz-chip" :class="{ 'mfz-on': filtros.proyecto != null }" aria-label="Proyecto"
            :value="filtros.proyecto ?? ''" @change="cambiar({ proyecto: $event.target.value === '' ? null : Number($event.target.value) })">
            <option value="">Proyecto</option>
            <option v-for="p in proyectos" :key="p.id" :value="p.id">{{ p.nombre }}</option>
        </select>
        <select class="mfz-chip" :class="{ 'mfz-on': filtros.estado }" aria-label="Estado"
            :value="filtros.estado ?? ''" @change="cambiar({ estado: $event.target.value || null })">
            <option value="">Estado</option>
            <option v-for="e in ESTADOS" :key="e.value" :value="e.value">{{ e.label }}</option>
        </select>
        <label class="mfz-chip" :class="{ 'mfz-on': filtros.desde }">Alta desde
            <input type="date" :value="filtros.desde ?? ''" @change="cambiar({ desde: $event.target.value || null })" />
        </label>
        <label class="mfz-chip" :class="{ 'mfz-on': filtros.hasta }">hasta
            <input type="date" :value="filtros.hasta ?? ''" @change="cambiar({ hasta: $event.target.value || null })" />
        </label>
        <select class="mfz-chip" :class="{ 'mfz-on': filtros.hilos != null }" aria-label="Tamaño de fibra"
            title="Solo las rutas tienen tamaño de fibra" :value="filtros.hilos ?? ''"
            @change="cambiar({ hilos: $event.target.value === '' ? null : Number($event.target.value) })">
            <option value="">Tamaño de fibra</option>
            <option v-for="n in tamanos" :key="n" :value="n">{{ n }} hilos</option>
        </select>
        <button type="button" class="mfz-chip mfz-interruptor" :class="{ 'mfz-on': filtros.puertosLibres }"
            :aria-pressed="!!filtros.puertosLibres" title="Cajas de servicio con al menos un puerto libre"
            @click="cambiar({ puertosLibres: !filtros.puertosLibres })">Puertos libres</button>
        <button v-for="c in CHIPS_SIN_DATO" :key="c.key" type="button" class="mfz-chip mfz-apagado" aria-disabled="true"
            :title="c.aviso" :aria-label="c.label + ': ' + c.aviso">{{ c.label }}
            <q-tooltip>{{ c.aviso }}</q-tooltip>
        </button>
        <button v-if="hayFiltros(filtros)" type="button" class="mfz-chip mfz-limpiar" @click="$emit('filtros', { ...FILTROS_VACIOS })">Quitar filtros</button>
        <span class="mfz-chip mfz-chip--info" role="status">{{ total }} elementos</span>
    </div>
</template>

<script setup>
import { CAPAS_CONTEO, CHIPS_SIN_DATO, FILTROS_VACIOS, SIN_ESTADO, hayFiltros } from "../helper/filtrosZona";

const props = defineProps({
    filtros: { type: Object, required: true },
    proyectos: { type: Array, default: () => [] },
    tamanos: { type: Array, default: () => [] },
    zonas: { type: Number, default: 0 },
    total: { type: Number, default: 0 },
    dark: { type: Boolean, default: false },
});
const emit = defineEmits(["filtros"]);

const tipos = CAPAS_CONTEO.filter((c) => !c.sinDato);
const ESTADOS = [
    { value: "planeado", label: "Planeado" },
    { value: "en_ejecucion", label: "En ejecución" },
    { value: "ejecutado", label: "Ejecutado" },
    { value: "validado", label: "Validado" },
    { value: SIN_ESTADO, label: "Sin estado" },
];
const cambiar = (parte) => emit("filtros", { ...props.filtros, ...parte });
</script>

<style>
.mfz { position: absolute; left: 50px; right: 170px; bottom: 24px; z-index: 1000; display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; pointer-events: none; }
.mfz .mfz-chip { pointer-events: auto; width: auto; max-width: 190px; white-space: nowrap; }
.mfz-chip { display: inline-flex; align-items: center; gap: 4px; margin: 0; padding: 4px 10px; min-height: 30px; border: 1px solid #c7d0d9; border-radius: 16px; background: #fff; color: #27313b; font-size: 12px; box-shadow: 0 1px 4px rgba(0, 0, 0, .2); }
.mfz-chip input { border: 0; background: transparent; color: inherit; font: inherit; }
.mfz-on { border-color: #1e88e5; box-shadow: 0 0 0 1px #1e88e5; }
.mfz-apagado { opacity: .6; cursor: not-allowed; }
.mfz-limpiar { color: #1565c0; cursor: pointer; }
.mfz-interruptor { cursor: pointer; }
.mfz-chip:focus-visible { outline: 2px solid #1e88e5; outline-offset: 1px; }
.mfz--oscuro .mfz-chip { background: #26303a; color: #e6edf3; border-color: #4a5663; color-scheme: dark; }
</style>
