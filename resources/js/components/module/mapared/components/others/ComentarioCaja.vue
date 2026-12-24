<template>
    <div class="mr-comentario">
        <div class="flex items-center mr-comentario-cabeza">
            <q-badge color="blue-6" label="Comentario" />
            <span class="text-caption text-grey-7">
                {{ fechaCorta(c.fecha) }}<template v-if="mostrarOrden && c.orden"> · orden {{ c.orden }}</template>
                · {{ c.autor || "—" }}, escrito el {{ fechaCorta(c.creado) }}<template v-if="c.editado"> (editado)</template>
            </span>
            <template v-if="puedeComentar && c.propio && !c.retirado_at && !editando">
                <q-btn flat dense no-caps size="sm" color="blue-7" label="Editar" @click="abrir" />
                <q-btn flat dense no-caps size="sm" color="grey-8" label="Quitar" @click="quitar" />
            </template>
        </div>
        <form v-if="editando" class="flex items-center mr-comentario-form" @submit.prevent="guardar">
            <q-input v-model="texto" outlined dense autogrow maxlength="2000" class="col" />
            <q-input v-model="fecha" type="date" outlined dense />
            <q-btn unelevated dense no-caps color="blue-6" label="Guardar" type="submit" :loading="enviando" :disable="!texto.trim() || !fecha" />
            <q-btn flat dense no-caps label="Cancelar" @click="editando = false" />
        </form>
        <template v-else-if="c.retirado_at">
            <div class="mr-comentario-texto text-grey-6 mr-retirado">{{ c.texto }}</div>
            <div class="text-caption text-grey-7">Retirado por {{ c.retirado_por || "—" }} el {{ fechaCorta(c.retirado_at) }}</div>
        </template>
        <div v-else class="mr-comentario-texto">{{ c.texto }}</div>
    </div>
</template>

<script setup>
import { ref } from "vue";
import axios from "axios";
import Swal from "sweetalert2";
import { fechaCorta, urlComentarios } from "../../helper/historialCaja";

const props = defineProps({
    layerId: { type: [Number, String], required: true },
    c: { type: Object, required: true },
    puedeComentar: { type: Boolean, default: false },
    mostrarOrden: { type: Boolean, default: false },
});
const emit = defineEmits(["cambio"]);

const editando = ref(false);
const enviando = ref(false);
const texto = ref("");
const fecha = ref("");

const abrir = () => {
    texto.value = props.c.texto;
    fecha.value = props.c.fecha;
    editando.value = true;
};
const avisar = () => Swal.fire({ icon: "error", text: "No se pudo guardar el cambio." });

const guardar = async () => {
    enviando.value = true;
    try {
        await axios.put(urlComentarios(props.layerId, props.c.id), { texto: texto.value, fecha: fecha.value });
        editando.value = false;
        emit("cambio");
    } catch (e) {
        avisar();
    } finally {
        enviando.value = false;
    }
};

const quitar = async () => {
    const { isConfirmed } = await Swal.fire({
        text: "¿Quitar este comentario? Quedará marcado como retirado, con tu nombre y la hora.",
        showCancelButton: true,
        confirmButtonText: "Quitar",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#1E88E5",
    });
    if (!isConfirmed) return;
    try {
        await axios.delete(urlComentarios(props.layerId, props.c.id));
        emit("cambio");
    } catch (e) {
        avisar();
    }
};
</script>

<style scoped>
.mr-comentario { padding: 4px 0; }
.mr-comentario-cabeza, .mr-comentario-form { gap: 8px; }
.mr-comentario-texto { white-space: pre-wrap; overflow-wrap: anywhere; }
.mr-retirado { text-decoration: line-through; }
</style>
