<template>
    <template v-if="object"
        ><q-btn
            color="primary"
            icon="edit"
            round
            size="sm"
            @click="dialog = true"
            ><q-tooltip>Editar</q-tooltip></q-btn
        ></template
    >
    <template v-else>
        <q-btn
            color="primary"
            icon="mdi-dip-switch"
            round
            style="font-size: 11px"
            @click="dialog = true"
            v-if="btn"
            ><q-tooltip>Agregar switch</q-tooltip></q-btn
        >
        <q-item clickable style="padding: 5px" @click="dialog = true" v-else>
            <q-item-section avatar>
                <q-icon name="mdi-dip-switch" />
            </q-item-section>
            <q-item-section style="margin-left: 5px"> Switch </q-item-section>
        </q-item>
    </template>
    <q-dialog v-model="dialog" persistent @before-show="onShowDialog">
        <q-card>
            <q-card-section class="q-pa-none">
                <q-item>
                    <q-item-section
                        ><h6>
                            {{ object ? "Editar" : "Adicionar" }}
                            switch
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
                        <div class="col">
                            <label for="object-name">Nombre</label>
                            <q-input
                                v-model="currentObject.name"
                                for="object-name"
                                :rules="[(val) => !!val || 'Requerido']"
                                outlined
                                dense
                            />
                            <template v-if="!object">
                                <label for="object-ports_eth">Puertos eth</label
                                ><q-input
                                    v-model.number="
                                        currentObject.data.ports_eth
                                    "
                                    type="number"
                                    for="object-ports_eth"
                                    :rules="[(val) => !!val || 'Requerido']"
                                    outlined
                                    dense />
                                <label for="object-console-ports"
                                    >Puertos de consola</label
                                ><q-input
                                    v-model.number="
                                        currentObject.data.console_ports
                                    "
                                    type="number"
                                    for="object-console-ports"
                                    :rules="[(val) => !!val || 'Requerido']"
                                    outlined
                                    dense />
                                <label for="object-ports_1_gb"
                                    >Puertos sfp</label
                                ><q-input
                                    v-model.number="
                                        currentObject.data.ports_1_gb
                                    "
                                    type="number"
                                    for="object-ports_1_gb"
                                    outlined
                                    dense />

                                <label for="object-ports_10_gb" class="q-mt-md"
                                    >Puertos sfp+</label
                                ><q-input
                                    v-model.number="
                                        currentObject.data.ports_10_gb
                                    "
                                    type="number"
                                    for="object-ports_10_gb"
                                    outlined
                                    dense />

                                <label for="object-ports_10_gb" class="q-mt-md"
                                    >Puertos sfp++</label
                                ><q-input
                                    v-model.number="
                                        currentObject.data.ports_100_gb
                                    "
                                    type="number"
                                    for="object-ports_100_gb"
                                    outlined
                                    dense
                            /></template>
                        </div>
                    </div>
                    <!-- #1663: disposición de puertos con el motor único -->
                    <DisposicionPuertosCampos v-if="currentObject" :key="currentObject.id ?? 'nuevo'" :datos="currentObject.data" :equipo="object" />
                    <!-- #1674: reconfigurar disposición (solo redibujar) de este equipo, con confirmación -->
                    <ReconfigurarDisposicion v-if="object && object.id" class="q-mt-md" :equipo-id="object.id" @cambio="refrescarClaves" />
                    <!-- #2893: diseñador de puertos (reemplaza el panel SFP de #2846) (solo equipos ya guardados, que tienen puertos) -->
                    <DisenadorPuertos v-if="object?.id" :ports="object.ports" :layer-id="object.layer_id ?? layer_id" />
                    <CampoTipoConector v-model="currentObject.tipo_conector" :equipo="object?.id ? object : null" solo-opticos />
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
import { errorValidation, message } from "../../../../../helpers/toastMsg";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import CampoTipoConector from "./CampoTipoConector.vue";
import { saveDevice } from "../../helper/devices-request";
import ReconfigurarDisposicion from "../ReconfigurarDisposicion.vue";
import DisposicionPuertosCampos from "./DisposicionPuertosCampos.vue";
import DisenadorPuertos from "./DisenadorPuertos.vue";

defineOptions({
    name: "FormSwitchComponent",
});

const props = defineProps({
    object: Object,
    layer_id: {
        type: Number,
        default: null,
    },
    parent_id: {
        type: Number,
        default: null,
    },
    btn: {
        type: Boolean,
        default: false,
    },
});

const emits = defineEmits(["update"]);

const dialog = ref(false);
const currentObject = ref(null);
// #1674: tras aplicar/deshacer la reconfiguración, el formulario abierto toma las claves de disposición nuevas para no pisarlas al guardar.
const CLAVES_DISPOSICION = ["cuadricula", "columns", "rows", "buffer12", "colores_hilo", "fibras_abajo", "disposicion"];
const refrescarClaves = (claves) => {
    const nuevas = claves?.[object_id()] || claves?.[String(object_id())];
    if (!nuevas || !currentObject.value) return;
    const data = { ...(currentObject.value.data || {}) };
    CLAVES_DISPOSICION.forEach((k) => (k in nuevas ? (data[k] = nuevas[k]) : delete data[k]));
    currentObject.value.data = data;
};
const object_id = () => props.object?.id;
const form = ref(null);

const setDefaultData = () => {
    // #1663: copia de data (y de su disposición) para no cambiar el equipo en pantalla antes de guardar.
    currentObject.value = props.object
        ? {
              ...props.object,
              data: {
                  ...(props.object.data ?? {}),
                  ...(props.object.data?.disposicion ? { disposicion: { ...props.object.data.disposicion } } : {}),
              },
          }
        : {
              name: "Switch",
              layer_id: props.layer_id,
              parent_id: props.parent_id,
              type: "switch",
              position_x: 20,
              position_y: 20,
              data: {
                  console_ports: 0,
                  ports_eth: 0,
                  ports_1_gb: 0,
                  ports_10_gb: 0,
                  ports_100_gb: 0,
              },
          };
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
    const result = await saveDevice(currentObject.value);
    hideLoading();
    if (result) {
        if (currentObject.value.id) {
            message("Dispositivo modificado correctamente");
        } else {
            message("Dispositivo agregado correctamente");
        }
        emits("update", result);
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
