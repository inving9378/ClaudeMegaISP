<template>
    <div v-if="permitido" class="card mt-3">
        <div class="card-body">
            <h6 class="mb-3">Pasar a red principal</h6>
            <div v-for="el in elementos" :key="el.elemento_id" class="d-flex align-items-center mb-2">
                <span class="me-3">Elemento #{{ el.elemento_id }} —
                    <b>{{ el.estado === 'convertido' ? 'en red principal' : 'vinculado' }}</b></span>
                <button v-if="el.estado === 'convertido'" type="button" class="btn btn-sm btn-outline-secondary" :disabled="ocupado" @click="accion(el.elemento_id, 'revertir')">Deshacer</button>
                <button v-else type="button" class="btn btn-sm btn-primary" :disabled="ocupado" @click="accion(el.elemento_id, 'convertir')">Pasar a red principal</button>
            </div>
            <div class="input-group input-group-sm" style="max-width: 360px">
                <input v-model.number="nuevo" type="number" min="1" class="form-control" placeholder="ID del elemento del mapa" />
                <button type="button" class="btn btn-primary" :disabled="ocupado || !nuevo" @click="accion(nuevo, 'convertir')">Pasar a red principal</button>
            </div>
            <small v-if="mensaje" class="text-muted d-block mt-2">{{ mensaje }}</small>
        </div>
    </div>
</template>

<script>
import { ref, onMounted } from "vue";
export default {
    name: "TaskPasarARedPrincipal",
    props: { ordenId: { type: [Number, String], required: true } },
    setup(props) {
        const base = `/mapa-red/api/ordenes/task/${props.ordenId}/elementos`;
        const permitido = ref(false);
        const elementos = ref([]);
        const nuevo = ref(null);
        const ocupado = ref(false);
        const mensaje = ref("");
        const cargar = async () => {
            try {
                const r = await axios.get(base);
                elementos.value = r.data.elementos || [];
                permitido.value = true;
            } catch (e) {
                permitido.value = false; // sin permiso mapared_convertir_red (403): no se muestra
            }
        };
        const accion = async (layerId, tipo) => {
            const txt = tipo === "convertir"
                ? "¿Pasar este elemento a la red principal?"
                : "¿Deshacer el paso a red principal?";
            if (!window.confirm(txt)) return;
            ocupado.value = true;
            mensaje.value = "";
            try {
                await axios.post(`${base}/${layerId}/${tipo}`);
                nuevo.value = null;
                mensaje.value = tipo === "convertir" ? "Elemento pasado a red principal." : "Cambio deshecho.";
                await cargar();
            } catch (e) {
                mensaje.value = "No se pudo: " + (e.response?.data?.motivo || "error");
            } finally {
                ocupado.value = false;
            }
        };
        onMounted(cargar);
        return { permitido, elementos, nuevo, ocupado, mensaje, accion };
    },
};
</script>
