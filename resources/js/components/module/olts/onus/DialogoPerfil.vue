<template>
    <q-dialog :model-value="!!onu" @update:model-value="(v) => !v && emits('cerrar')">
        <q-card :dark="darkMode" class="olt-ui" :class="{ 'olt-oscuro': darkMode }" style="width: 420px; max-width: 92vw">
            <q-card-section>
                <div class="text-h6">Cambiar perfil de velocidad</div>
                <div class="text-caption">{{ onu?.nombre }} · {{ onu?.numero_serie }}</div>
            </q-card-section>
            <q-card-section class="olt-perfil__campos">
                <q-select
                    v-model="subida"
                    :options="perfiles.upload"
                    :loading="cargando"
                    :dark="darkMode"
                    label="Perfil de subida"
                    outlined
                    dense
                />
                <q-select
                    v-model="bajada"
                    :options="perfiles.download"
                    :loading="cargando"
                    :dark="darkMode"
                    label="Perfil de bajada"
                    outlined
                    dense
                />
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" @click="emits('cerrar')" />
                <q-btn
                    no-caps
                    unelevated
                    color="primary"
                    label="Cambiar perfil"
                    :disable="!subida || !bajada"
                    @click="emits('aplicar', { perfil_subida: subida, perfil_bajada: bajada })"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { ref, watch } from "vue";
import { darkMode } from "../../../../hook/appConfig";
import { getNomenclatures } from "../helper/request";

defineOptions({ name: "DialogoPerfil" });

const props = defineProps({ onu: Object });
const emits = defineEmits(["cerrar", "aplicar"]);

const perfiles = ref({ upload: [], download: [] });
const subida = ref(null);
const bajada = ref(null);
const cargando = ref(false);

watch(
    () => props.onu,
    async (onu) => {
        subida.value = null;
        bajada.value = null;
        if (!onu || perfiles.value.upload.length) return;
        cargando.value = true;
        const datos = await getNomenclatures(["speed_profiles"]);
        const lista = datos?.speed_profiles ?? [];
        ["upload", "download"].forEach((direccion) => {
            perfiles.value[direccion] = [
                ...new Set(lista.filter((p) => p.direction === direccion).map((p) => p.name)),
            ];
        });
        cargando.value = false;
    }
);
</script>

<style scoped>
.olt-perfil__campos { display: flex; flex-direction: column; gap: 12px; }
</style>
