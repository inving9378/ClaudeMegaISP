<template>
    <div class="position-relative">
        <div v-if="modelValue" class="d-flex align-items-center flex-wrap gap-2">
            <span>{{ modelValue.tipo }} · {{ modelValue.nombre }}</span>
            <button type="button" class="tc-btn" :disabled="disabled" @click="$emit('update:modelValue', null)">Quitar</button>
        </div>
        <template v-else>
            <input :id="inputId" v-model="texto" type="search" class="form-control form-control-sm" autocomplete="off"
                   placeholder="Busca la caja por nombre o código…" :disabled="disabled" @input="buscar" />
            <ul v-if="resultados.length" class="list-group position-absolute w-100 shadow" style="z-index:10;max-height:220px;overflow:auto">
                <li v-for="c in resultados" :key="c.id" class="list-group-item list-group-item-action p-0">
                    <button type="button" class="btn btn-link btn-sm text-start w-100" @click="elegir(c)">{{ c.nombre }} <span class="text-muted">· {{ c.tipo }}</span></button>
                </li>
            </ul>
            <div v-else-if="sinResultados" class="small text-muted mt-1">No hay cajas con ese texto.</div>
        </template>
    </div>
</template>

<script setup>
import { ref, onBeforeUnmount } from "vue";
import axios from "axios";

// #3255 — buscador de la caja del mapa que se trabajó en una orden de planta externa.
defineProps({ modelValue: { type: Object, default: null }, disabled: Boolean, inputId: { type: String, default: null } });
const emit = defineEmits(["update:modelValue"]);
const texto = ref("");
const resultados = ref([]);
const sinResultados = ref(false);
let espera = null;
let turno = 0;

const buscar = () => {
    clearTimeout(espera);
    sinResultados.value = false;
    const mio = ++turno;
    if (texto.value.trim().length < 2) {
        resultados.value = [];
        return;
    }
    espera = setTimeout(async () => {
        try {
            const { data } = await axios.get("/talento/api/ordenes/cajas", { params: { q: texto.value.trim() } });
            if (mio !== turno) return;
            resultados.value = data;
            sinResultados.value = !data.length;
        } catch (e) {
            resultados.value = [];
        }
    }, 300);
};
const elegir = (c) => {
    texto.value = "";
    resultados.value = [];
    emit("update:modelValue", c);
};
onBeforeUnmount(() => clearTimeout(espera));
</script>
