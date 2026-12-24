<template>
    <q-dialog v-model="abierto" persistent>
        <q-card class="mr-guardar-ruta" style="width: 420px; max-width: 92vw">
            <q-card-section class="text-h6 q-pb-none">{{ tituloGuardar(tipo) }}</q-card-section>
            <q-card-section class="q-gutter-y-sm">
                <q-select v-model="tipo" :options="opcionesTipo" label="Tipo de elemento" emit-value map-options outlined dense />
                <q-input v-model="zona" label="Zona" outlined dense />
                <q-input v-model="tramo" label="Tramo" outlined dense />
                <q-select v-model="carpetaId" :options="opcionesCarpeta" label="Carpeta del proyecto" emit-value map-options outlined dense />
                <div class="text-caption text-grey-7">Se guarda como planeado, a tu nombre.</div>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" style="color: #1e88e5" @click="cancelar" />
                <q-btn unelevated no-caps label="Continuar" text-color="white" style="background: #1e88e5" :disable="!carpetaId" @click="continuar" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { ETIQUETAS_TIPO, tituloGuardar } from "../helper/guardarRuta";
import { opcionesProyectos } from "../helper/proyectoActivo";
import { getListaProyectos } from "../helper/proyecto-activo-request";

defineOptions({ name: "GuardarRutaDialog" });

// `datos`: { tipo, tipos, zona, tramo, carpeta: { id, name } } o null (cerrado).
const props = defineProps({ datos: Object });
const emits = defineEmits(["continuar", "cancelar"]);

const abierto = ref(false);
const tipo = ref(null);
const zona = ref("");
const tramo = ref("");
const carpetaId = ref(null);
const filas = ref([]);

const opcionesTipo = computed(() => (props.datos?.tipos ?? []).map((t) => ({ value: t, label: ETIQUETAS_TIPO[t] })));
const opcionesCarpeta = computed(() =>
    opcionesProyectos(filas.value, props.datos?.carpeta).map((o) => ({ value: o.id, label: o.name }))
);

watch(
    () => props.datos,
    async (d) => {
        abierto.value = !!d;
        if (!d) return;
        tipo.value = d.tipo;
        zona.value = d.zona ?? "";
        tramo.value = d.tramo ?? "";
        carpetaId.value = d.carpeta?.id ?? null;
        filas.value = (await getListaProyectos()) ?? [];
    }
);

// La sugerencia de zona llega después de abrir: no pisa lo que ya se haya escrito.
watch(
    () => props.datos?.zona,
    (z) => {
        if (z && !zona.value) zona.value = z;
    }
);

const continuar = () => {
    const carpeta = opcionesCarpeta.value.find((o) => o.value === carpetaId.value);
    emits("continuar", {
        tipo: tipo.value,
        zona: zona.value,
        tramo: tramo.value,
        carpeta: carpeta ? { id: carpeta.value, name: carpeta.label } : props.datos.carpeta,
    });
};

const cancelar = () => emits("cancelar");
</script>
