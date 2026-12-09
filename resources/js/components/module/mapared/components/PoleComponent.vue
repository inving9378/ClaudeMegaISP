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
                            poste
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
                        </div>

                        <div
                            class="col-lg-6 col-xl-6 col-md-6 col-sm-12 col-xs-12"
                        >
                            <label for="object-owner">Propietario</label
                            ><q-input
                                v-model="currentObject.data.owner"
                                for="object-owner"
                                outlined
                                dense
                            />
                        </div>
                    </div>
                    <!-- #2693: altura y transformador viven en data (JSON), sin migración. -->
                    <div class="row q-mt-sm">
                        <div
                            class="col-lg-4 col-xl-4 col-md-4 col-sm-12 col-xs-12"
                        >
                            <label for="object-height">Altura (m)</label
                            ><q-input
                                v-model.number="currentObject.data.height"
                                type="number"
                                min="0"
                                step="0.5"
                                for="object-height"
                                outlined
                                dense
                            />
                        </div>
                        <div
                            class="col-lg-4 col-xl-4 col-md-4 col-sm-12 col-xs-12 flex items-end"
                        >
                            <q-toggle
                                v-model="currentObject.data.has_transformer"
                                label="Tiene transformador"
                                @update:model-value="
                                    (v) => {
                                        if (!v) currentObject.data.transformer_kva = null;
                                    }
                                "
                            />
                        </div>
                        <div
                            v-if="currentObject.data.has_transformer"
                            class="col-lg-4 col-xl-4 col-md-4 col-sm-12 col-xs-12"
                        >
                            <label for="object-transformer_kva"
                                >Capacidad (kVA)</label
                            ><q-input
                                v-model.number="currentObject.data.transformer_kva"
                                type="number"
                                min="0"
                                for="object-transformer_kva"
                                outlined
                                dense
                            />
                        </div>
                    </div>
                    <div class="row q-mt-sm">
                        <div
                            class="col-lg-6 col-xl-6 col-md-6 col-sm-12 col-xs-12"
                        >
                            <label for="object-ownid">ID propio</label
                            ><q-input
                                v-model="currentObject.data.ownid"
                                for="object-ownid"
                                outlined
                                dense
                            />

                            <label for="object-grantid" class="q-mt-md"
                                >ID de concesión</label
                            ><q-input
                                v-model="currentObject.data.grantid"
                                for="object-grantid"
                                outlined
                                dense
                            />

                            <label for="object-monthly_rent" class="q-mt-md"
                                >Alquiler mensual</label
                            ><q-input
                                v-model="currentObject.data.monthly_rent"
                                type="number"
                                for="object-monthly_rent"
                                outlined
                                dense
                            />

                            <label for="object-group" class="q-mt-md"
                                >Grupo</label
                            ><q-input
                                v-model="currentObject.data.group"
                                for="object-group"
                                outlined
                                dense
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
                            <awesome-marker-icon
                                :color="currentObject.color"
                                :icon-color="currentObject.icon_color"
                                @change-color="
                                    (val) => (currentObject.color = val)
                                "
                                @change-icon-color="
                                    (val) => (currentObject.icon_color = val)
                                "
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
import AwesomeMarkerIcon from "./AwesomeMarkerIcon.vue";
import { currentNode } from "../../../../composables/useNodeMap";

defineOptions({
    name: "PoleComponent",
});

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    object: Object,
    project: Object,
    layer: Object,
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

const setDefaultData = () => {
    currentObject.value = props.object
        ? { ...props.object, data: { ...(props.object.data ?? {}) } }
        : {
              ...props.layer,
              data: {
                  name: null,
                  description: null,
                  height: null,
                  has_transformer: false,
                  transformer_kva: null,
              },
          };
    // #2693: el toggle necesita un booleano; los postes viejos no traen la clave.
    currentObject.value.data.has_transformer =
        currentObject.value.data.has_transformer === true ||
        currentObject.value.data.has_transformer === 1 ||
        currentObject.value.data.has_transformer === "1" ||
        currentObject.value.data.has_transformer === "true";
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
            message("Poste modificado correctamente");
        } else {
            emits("created", object);
            message("Poste agregado correctamente");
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
