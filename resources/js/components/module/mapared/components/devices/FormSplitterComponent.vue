<template>
    <q-btn
        round
        dense
        :icon="object ? 'edit' : undefined"
        :size="object ? '13px' : null"
        color="primary"
        @click="dialog = true"
        v-if="!sinBoton && (btn || object)"
        ><icono-splitter v-if="!object" hereda-color /><q-tooltip>
            {{ object ? "Editar" : "Agregar splitter" }}
        </q-tooltip></q-btn
    >
    <q-item clickable style="padding: 5px" @click="dialog = true" v-else-if="!sinBoton">
        <q-item-section avatar>
            <icono-splitter />
        </q-item-section>
        <q-item-section style="margin-left: 5px"> Splitter </q-item-section>
    </q-item>
    <q-dialog v-model="dialog" persistent @before-show="onShowDialog">
        <q-card>
            <q-card-section class="q-pa-none">
                <q-item>
                    <q-item-section
                        ><h6>
                            {{ object ? "Editar" : "Adicionar" }}
                            splitter
                        </h6></q-item-section
                    >
                    <q-item-section avatar>
                        <q-btn
                            icon="close"
                            flat
                            round
                            dense
                            @click="dialog = false"
                        />
                    </q-item-section>
                </q-item>
            </q-card-section>
            <q-separator />
            <q-card-section>
                <q-form ref="form" greedy>
                    <div class="row">
                        <div class="col2">
                            <label for="object-name">Nombre</label>
                            <q-input
                                v-model="currentObject.name"
                                for="object-name"
                                :rules="[(val) => rules.required(val)]"
                                outlined
                                dense
                            />

                            <label for="object-ports"
                                >Cantidad de puertos</label
                            >
                            <q-select
                                v-model.number="currentObject.data.ports"
                                for="object-ports"
                                :rules="[(val) => rules.required(val)]"
                                outlined
                                dense
                                options-dense
                                clearable
                                emit-value
                                :options="portOptions"
                            />

                            <label for="object-orientation">Orientación</label>
                            <q-select
                                v-model="currentObject.orientation"
                                for="object-orientation"
                                :rules="[(val) => rules.required(val)]"
                                outlined
                                dense
                                options-dense
                                clearable
                                emit-value
                                map-options
                                :options="[
                                    {
                                        label: 'Izquierda',
                                        value: 'left',
                                    },
                                    {
                                        label: 'Derecha',
                                        value: 'right',
                                    },
                                ]"
                            />
                        </div>
                    </div>
                    <!-- #2231: el splitter se dibuja tal cual lo trae el físico. -->
                    <div class="q-mt-sm">
                        <label>Color del splitter</label>
                        <div>
                            <q-btn-toggle v-model="currentObject.color_splitter" :options="[{ label: 'Blanco', value: 'blanco' }, { label: 'Pintado', value: 'pintado' }]" dense no-caps unelevated toggle-color="primary" padding="2px 12px" />
                        </div>
                    </div>
                    <div v-if="currentObject.color_splitter === 'pintado' && currentObject.data.ports" class="mr-colas">
                        <div v-for="n in Number(currentObject.data.ports)" :key="n" class="mr-colas__puerto">
                            <span class="mr-colas__muestra" :style="{ background: colorPorNumero(colorDe(n)).hex, color: colorPorNumero(colorDe(n)).texto }">{{ n }}</span>
                            <q-select :model-value="colorDe(n)" :options="COLORES" :aria-label="`Color de la cola del puerto ${n}`" emit-value map-options dense outlined options-dense class="col" @update:model-value="(v) => (currentObject.colores_cola[n] = v)" />
                        </div>
                    </div>
                    <CampoTipoConector v-model="currentObject.tipo_conector" :equipo="object?.id ? object : null" />
                </q-form>
            </q-card-section>

            <q-separator />

            <q-card-actions align="right" style="margin: 0px !important">
                <q-btn no-caps color="primary" label="Guardar" @click="save" />
                <q-btn
                    no-caps
                    flat
                    color="primary"
                    label="Cancelar"
                    @click="dialog = false"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { ref } from "vue";
import IconoSplitter from "../../../../base/shared/IconoSplitter.vue";
import { errorValidation, message } from "../../../../../helpers/toastMsg";
import { rules } from "../../../../../helpers/validations";
import { colorPorNumero, coloresFibra } from "../../../../../helpers/coloresFibra";
import CampoTipoConector from "./CampoTipoConector.vue";
import { saveDevice } from "../../helper/devices-request";
import { hideLoading, showLoading } from "../../../../../helpers/loading";

defineOptions({
    name: "FormSplitterComponent",
});

const props = defineProps({
    object: Object,
    parent_id: {
        type: Number,
        default: null,
    },
    box: Object,
    btn: {
        type: Boolean,
        default: false,
    },
    // #2333: sin botón propio; quien lo usa abre el diálogo con `abrir()` (menú del splitter en «Banderas»).
    sinBoton: Boolean,
});

const emits = defineEmits(["created", "updated", "update", "cancel", "hide"]);

const dialog = ref(false);
const currentObject = ref(null);
const form = ref(null);
defineExpose({ abrir: () => (dialog.value = true) });

const defaultOptions = [
    {
        label: 2,
        value: 2,
    },
    {
        label: 4,
        value: 4,
    },
    {
        label: 6,
        value: 6,
    },
    {
        label: 8,
        value: 8,
    },
    {
        label: 12,
        value: 12,
    },
    {
        label: 16,
        value: 16,
    },
    {
        label: 24,
        value: 24,
    },
    {
        label: 32,
        value: 32,
    },
    {
        label: 64,
        value: 64,
    },
];

const portOptions = ref([]);
const COLORES = coloresFibra.map((c, i) => ({ label: c.nombre, value: i + 1 }));
// Sin color propio la cola lleva el de su número (TIA-598).
const colorDe = (n) => currentObject.value.colores_cola[n] ?? ((n - 1) % COLORES.length) + 1;
const colasGuardadas = (ports) =>
    Object.fromEntries((ports ?? []).filter((p) => p.type !== "in" && p.color_cola).map((p) => [Number(p.name), p.color_cola]));

const setDefaultData = () => {
    if (props.object) {
        currentObject.value = {
            ...props.object,
            color_splitter: props.object.color_splitter ?? "blanco",
            colores_cola: colasGuardadas(props.object.ports),
        };
        portOptions.value = defaultOptions.filter(
            (o) => o.value >= props.object.ports.length
        );
    } else {
        currentObject.value = {
            name: null,
            layer_id: props.box.id,
            orientation: "right",
            position_x: 20,
            position_y: 20,
            type: "splitter",
            color_splitter: "blanco",
            colores_cola: {},
            data: { ports: null },
            parent_id: props.parent_id,
        };
        portOptions.value = defaultOptions;
    }
};

const onShowDialog = () => {
    setDefaultData();
};

const save = () => {
    form.value.validate().then((success) => {
        if (success) {
            storeOrSave();
        } else {
            errorValidation();
        }
    });
};

const storeOrSave = async () => {
    showLoading();
    const object = await saveDevice(currentObject.value);
    hideLoading();
    if (object !== null) {
        if (currentObject.value.id) {
            emits("updated", object);
            message("Dispositivo modificado correctamente");
        } else {
            emits("created", object);
            message("Dispositivo agregado correctamente");
        }
        currentObject.value = object;
        dialog.value = false;
    } else {
        message(
            "Ha ocurrido un error interno. Consulte al administrador",
            "error"
        );
    }
};
</script>

<style scoped>
.mr-colas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 12px; max-height: 240px; overflow: auto; margin-top: 8px; }
.mr-colas__puerto { display: flex; align-items: center; gap: 6px; }
.mr-colas__muestra { width: 28px; height: 22px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #9e9e9e; border-radius: 4px; font-size: 11px; font-weight: 700; }
:deep(.q-field.row),
:deep(.q-field__control.row) {
    margin-left: 0px !important;
    margin-right: 0px !important;
    --bs-gutter-x: 0px !important;
}
:deep(.q-item__section.column) {
    width: auto !important;
    min-width: 10px !important;
}
</style>
