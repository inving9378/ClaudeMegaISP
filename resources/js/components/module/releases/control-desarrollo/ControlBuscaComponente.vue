<template>
  <!-- #2205 — elegir un componente del inventario completo (el listado del servidor es paginado). -->
  <div>
    <input v-model="q" type="search" class="form-control form-control-sm cd-control mb-1" :placeholder="`Buscar: ${etiqueta}`"
           :aria-label="`Buscar ${etiqueta}`" @input="buscar" @keydown.enter.prevent="cargar" />
    <select class="form-select form-select-sm cd-control" :value="modelValue" :aria-label="etiqueta" required
            @change="$emit('update:modelValue', Number($event.target.value) || '')">
      <option value="">— {{ etiqueta }} —</option>
      <option v-for="c in opciones" :key="c.id" :value="c.id">{{ c.nombre }} ({{ c.clave }})</option>
    </select>
    <div v-if="aviso" class="small cd-muted">{{ aviso }}</div>
  </div>
</template>

<script>
import { ref, onMounted, onBeforeUnmount } from "vue";
import axios from "axios";
import { debounce } from "lodash";
import { BASE, mensajeError } from "./controlTextos.js";

export default {
    name: "ControlBuscaComponente",
    props: { modelValue: { type: [Number, String], default: "" }, etiqueta: { type: String, required: true } },
    emits: ["update:modelValue"],
    setup(props, { emit }) {
        const q = ref("");
        const opciones = ref([]);
        const aviso = ref("");
        let turno = 0;

        async function cargar() {
            const mio = ++turno;
            try {
                const params = { por_pagina: 100 };
                if (q.value.trim()) params.q = q.value.trim();
                const { data } = await axios.get(`${BASE}/componentes`, { params });
                if (mio !== turno) return;
                opciones.value = data.componentes;
                aviso.value = data.paginacion.total > data.componentes.length
                    ? `Se muestran ${data.componentes.length} de ${data.paginacion.total}: escriba para acotar.` : "";
                // Lo elegido que ya no está a la vista no debe quedar seleccionado a ciegas.
                if (props.modelValue && !opciones.value.some((c) => c.id === props.modelValue)) emit("update:modelValue", "");
            } catch (e) {
                if (mio === turno) aviso.value = mensajeError(e, "No se pudo buscar.");
            }
        }

        const buscar = debounce(cargar, 350);
        onMounted(cargar);
        onBeforeUnmount(() => buscar.cancel());

        return { q, opciones, aviso, buscar, cargar };
    },
};
</script>
