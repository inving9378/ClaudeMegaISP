<template>
    <q-dialog
        v-model="dialog"
        persistent
        @before-show="onShowDialog"
        @hide="emits('hide', currentObject)"
    >
        <q-card>
            <q-card-section class="q-pa-none">
                <q-item>
                    <q-item-section
                        ><h6>
                            {{ object ? "Editar" : "Configurar" }}
                            ruta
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
                        <div
                            class="col-lg-6 col-xl-6 col-md-6 col-sm-12 col-xs-12"
                        >
                            <label for="object-name">Nombre</label>
                            <q-input
                                v-model="currentObject.data.name"
                                for="object-name"
                                :rules="[(val) => !!val || 'Requerido']"
                                outlined
                                dense
                            />

                            <label for="object-fibers" class="q-mt-md"
                                >Cantidad de fibras</label
                            >
                            <q-input
                                v-model.number="
                                    currentObject.data.fibers_amount
                                "
                                type="number"
                                for="object-fibers"
                                outlined
                                dense
                                readonly
                                disable
                                v-if="object !== null"
                            />
                            <q-input
                                v-model.number="
                                    currentObject.data.fibers_amount
                                "
                                type="number"
                                for="object-fibers"
                                :rules="[
                                    (val) => !!val || 'Requerido',
                                    (val) => val >= 1 || 'Mínimo 1',
                                ]"
                                outlined
                                dense
                                v-else
                            />

                            <label for="object-description" class="q-mt-md"
                                >Descripción</label
                            ><q-input
                                v-model="currentObject.data.description"
                                type="textarea"
                                for="object-description"
                                :rows="3"
                                outlined
                                dense
                            />
                        </div>
                        <div
                            class="col-lg-6 col-xl-6 col-md-6 col-sm-12 col-xs-12"
                        >
                            <label for="object-color"
                                >Color
                                <q-badge
                                    :style="{
                                        'background-color': currentObject.color,
                                    }"
                                    >{{ currentObject.color }}</q-badge
                                ></label
                            >
                            <q-color
                                v-model="currentObject.color"
                                no-header
                                no-footer
                                default-view="palette"
                                class="no-gutter-x"
                            />

                            <label for="object-weight" class="q-mt-md q-mb-none"
                                >Ancho
                                <q-badge
                                    :style="{
                                        'background-color': currentObject.color,
                                        'min-height': `${currentObject.weight}px`,
                                    }"
                                    >{{ currentObject.weight }}</q-badge
                                ></label
                            >
                            <q-slider
                                v-model="currentObject.weight"
                                :step="1"
                                :min="1"
                                :max="10"
                            />
                        </div>
                    </div>
                </q-form>
            </q-card-section>

            <q-separator />

            <q-card-actions align="right" style="margin: 0px !important">
                <q-btn
                    no-caps
                    color="primary"
                    label="Guardar"
                    :loading="loading"
                    @click="save"
                />
                <q-btn
                    v-if="object?.id && puedeAgregarRaqueta"
                    no-caps
                    flat
                    color="primary"
                    icon="mdi-lasso"
                    label="Agregar raqueta"
                    @click="agregarRaqueta"
                />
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
import { ref, watch } from "vue";
import { saveObject } from "../helper/request";
import { errorValidation, message } from "../../../../helpers/toastMsg";
import { currentNode } from "../../../../composables/useNodeMap";

defineOptions({
    name: "RouteComponent",
});

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    object: Object,
    project: Object,
    layer: Object,
    puedeAgregarRaqueta: Boolean,
});

const emits = defineEmits(["created", "updated", "cancel", "hide"]);

const dialog = ref(false);
const loading = ref(false);
const currentObject = ref(null);
const form = ref(null);

watch(
    () => props.show,
    (n) => {
        if (n) {
            dialog.value = true;
        }
    }
);

// #2878 — «Agregar raqueta» desde la ficha de la troncal: posición = punto medio (sin latlng).
const agregarRaqueta = () => {
    window.dispatchEvent(new CustomEvent("mapared:agregar-raqueta", { detail: { layerId: props.object.id, latlng: null } }));
    dialog.value = false;
};

const setDefaultData = () => {
    currentObject.value = props.object
        ? { ...props.object }
        : {
              ...props.layer,
              data: {
                  name: null,
                  map_proyect_id: props.project.id,
                  description: null,
                  fibers_amount: null,
              },
          };
};

const onShowDialog = () => {
    setDefaultData();
    loading.value = false;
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
    loading.value = true;
    const object = await saveObject(currentObject.value);
    loading.value = false;
    if (object !== null) {
        currentNode.value = object;
        if (currentObject.value.id) {
            emits("updated", object);
            message("Ruta modificada correctamente");
        } else {
            emits("created", object);
            message("Ruta agregada correctamente");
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

<style>
.q-field.row,
.q-field__control.row {
    margin-left: 0px !important;
    margin-right: 0px !important;
    --bs-gutter-x: 0px !important;
}
.q-item__section.column {
    width: auto !important;
}
.q-item__section.column {
    min-width: 10px !important;
}
</style>
