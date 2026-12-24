<template>
    <!-- #3229 — catálogo de modelos de caja: crear, editar, ordenar y desactivar (nunca se borra). -->
    <q-dialog :model-value="modelValue" @update:model-value="(v) => emits('update:modelValue', v)">
        <q-card class="mc">
            <q-card-section class="row items-center q-pb-sm">
                <div class="si-titulo">Modelos de caja</div>
                <q-space />
                <q-btn flat round dense icon="close" aria-label="Cerrar" v-close-popup />
            </q-card-section>

            <q-card-section class="mc-lista">
                <div v-for="(m, i) in filas" :key="m.id" class="mc-fila" :class="{ 'mc-fila--inactiva': !m.activo }">
                    <div class="mc-orden">
                        <q-btn flat dense size="xs" icon="keyboard_arrow_up" aria-label="Subir" :disable="ocupado || i === 0"
                            @click="mover(i, -1)" />
                        <q-btn flat dense size="xs" icon="keyboard_arrow_down" aria-label="Bajar"
                            :disable="ocupado || i === filas.length - 1" @click="mover(i, 1)" />
                    </div>
                    <q-select v-model="m.icono" :options="iconosDeCaja" dense outlined options-dense class="mc-icono"
                        aria-label="Icono">
                        <template #selected><q-icon :name="m.icono" size="20px" /></template>
                        <template #option="o">
                            <q-item v-bind="o.itemProps"><q-item-section><q-icon :name="o.opt" size="20px" /></q-item-section></q-item>
                        </template>
                    </q-select>
                    <q-input v-model="m.nombre" dense outlined maxlength="100" label="Nombre" />
                    <q-input v-model="m.marca" dense outlined maxlength="100" label="Marca (opcional)" />
                    <q-input v-model="m.entradas" dense outlined type="number" min="1" max="99" label="Entradas" placeholder="6" />
                    <span class="mc-usos">{{ m.usos ? `${m.usos} en uso` : "Sin usar" }}</span>
                    <q-toggle :model-value="m.activo" dense :disable="ocupado" :aria-label="`Activo: ${m.nombre}`"
                        @update:model-value="(v) => activar(m, v)"><q-tooltip>Activo</q-tooltip></q-toggle>
                    <q-btn flat dense round icon="save" color="primary" aria-label="Guardar cambios"
                        :disable="ocupado || !cambiada(m) || !m.nombre.trim()" @click="guardar(m)" />
                </div>
            </q-card-section>

            <q-separator />
            <q-card-section class="mc-fila mc-fila--nueva">
                <span></span>
                <q-select v-model="nuevo.icono" :options="iconosDeCaja" dense outlined options-dense class="mc-icono"
                    aria-label="Icono del modelo nuevo">
                    <template #selected><q-icon :name="nuevo.icono" size="20px" /></template>
                    <template #option="o">
                        <q-item v-bind="o.itemProps"><q-item-section><q-icon :name="o.opt" size="20px" /></q-item-section></q-item>
                    </template>
                </q-select>
                <q-input v-model="nuevo.nombre" dense outlined maxlength="100" label="Nombre del modelo nuevo" />
                <q-input v-model="nuevo.marca" dense outlined maxlength="100" label="Marca (opcional)" />
                <q-input v-model="nuevo.entradas" dense outlined type="number" min="1" max="99" label="Entradas" placeholder="6" />
                <q-btn class="mc-crear" no-caps unelevated color="primary" label="Agregar" :loading="ocupado"
                    :disable="!nuevo.nombre.trim()" @click="crear" />
            </q-card-section>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { onMounted, reactive, ref } from "vue";
import { useQuasar } from "../../../../../../../public/plugins/quasar/js/quasar.umd.prod";
import { message } from "../../../../../helpers/toastMsg";
import { moverEnOrden } from "../../helper/modeloCaja";
import { cargarModelos, iconosDeCaja, modelos } from "../../helper/modelosCajaStore";

defineOptions({ name: "ModelosCajaDialog" });

defineProps({ modelValue: Boolean });
const emits = defineEmits(["update:modelValue"]);

const $q = useQuasar();
const URL_BASE = "/mapa-red/api/modelos-caja";
const filas = ref([]);
const ocupado = ref(false);
const nuevo = reactive({ nombre: "", marca: "", icono: "mdi-help-box", entradas: "" });
// Vacío = 6 (el número por defecto de toda caja).
const numeroDeEntradas = (v) => (v === "" || v === null || v === undefined ? null : Number(v));

const copiar = () => (filas.value = modelos.value.map((m) => ({ ...m, marca: m.marca ?? "", entradas: m.entradas ?? "" })));
const refrescar = async () => {
    await cargarModelos({ forzar: true, usos: true });
    copiar();
};
const cambiada = (m) => {
    const o = modelos.value.find((x) => x.id === m.id);
    return !!o && (o.nombre !== m.nombre || (o.marca ?? "") !== m.marca || o.icono !== m.icono || (o.entradas ?? null) !== numeroDeEntradas(m.entradas));
};

const enviar = async (peticion) => {
    ocupado.value = true;
    try {
        await peticion();
        await refrescar();
        return true;
    } catch (e) {
        message(e?.response?.data?.message || "No se pudo guardar el modelo de caja", "error");
        return false;
    } finally {
        ocupado.value = false;
    }
};

const guardar = (m) => enviar(() => axios.put(`${URL_BASE}/${m.id}`, { nombre: m.nombre.trim(), marca: m.marca.trim() || null, icono: m.icono, entradas: numeroDeEntradas(m.entradas) }));

const crear = async () => {
    const ok = await enviar(() => axios.post(URL_BASE, { nombre: nuevo.nombre.trim(), marca: nuevo.marca.trim() || null, icono: nuevo.icono, entradas: numeroDeEntradas(nuevo.entradas) }));
    if (ok) Object.assign(nuevo, { nombre: "", marca: "", icono: "mdi-help-box", entradas: "" });
};

const mover = (i, paso) => {
    const ids = moverEnOrden(filas.value.map((m) => m.id), i, paso);
    if (ids) enviar(() => axios.put(`${URL_BASE}/orden`, { ids }));
};

const activar = (m, activo) => {
    const aplicar = () => enviar(() => axios.put(`${URL_BASE}/${m.id}`, { activo }));
    if (activo || !m.usos) return aplicar();
    $q.dialog({
        title: "Desactivar modelo en uso",
        message: `${m.usos} ${m.usos === 1 ? "caja usa" : "cajas usan"} este modelo. Lo seguirán mostrando, pero ya no se podrá elegir. ¿Desactivarlo?`,
        cancel: { flat: true, noCaps: true, label: "Cancelar" },
        ok: { noCaps: true, color: "primary", label: "Desactivar" },
    }).onOk(aplicar);
};

onMounted(refrescar);
</script>

<style scoped>
.mc { width: 850px; max-width: 95vw; }
.mc-lista { max-height: 60vh; overflow-y: auto; padding-top: 0; }
.mc-fila { display: grid; grid-template-columns: 28px 64px minmax(0, 1fr) minmax(0, 1fr) 76px 72px 40px 32px; gap: 8px; align-items: center; padding: 3px 0; }
.mc-fila--nueva { padding: 12px 16px; }
.mc-fila--inactiva .mc-icono, .mc-fila--inactiva .q-input { opacity: .55; }
.mc-orden { display: flex; flex-direction: column; }
.mc-usos { font-size: 11px; color: #6b7280; white-space: nowrap; }
.mc-crear { grid-column: span 3; }
</style>
