<template>
    <q-btn
        size="sm"
        padding="5px"
        color="danger"
        icon="delete"
        @click="dialog = true"
        :aria-label="titulo"
        ><q-tooltip class="bg-danger">{{ titulo }}</q-tooltip></q-btn
    >
    <q-dialog v-model="dialog" persistent @before-show="onShowDialog">
        <q-card>
            <q-card-section class="q-pa-none">
                <q-item>
                    <q-item-section
                        ><h6>
                            Configurar motivo de eliminacion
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
            <q-card-section style="max-height: 50vh" class="scroll">
                <q-form ref="form" greedy>
                    <div class="row">
                        <div class="col">
                            <label for="object-type">Motivo</label>
                            <q-select
                                v-model="currentObject.reason"
                                for="object-type"
                                :rules="[(val) => rules.required(val)]"
                                outlined
                                dense
                                options-dense
                                emit-value
                                map-options
                                :options="options"
                                @update:model-value="
                                    (val) => {
                                        setDefaultData(false);
                                        currentObject.reason = val;
                                    }
                                "
                            />

                            <div
                                class="q-mt-sm"
                                v-if="currentObject?.reason === 'Cancelación'"
                            >
                                <input
                                    type="checkbox"
                                    v-model="currentObject.fiber_quit"
                                    id="fiber_quit"
                                    style="
                                        width: 20px;
                                        height: 20px;
                                        margin-right: 10px;
                                    "
                                />
                                <label
                                    for="fiber_quit"
                                    style="position: absolute"
                                    class="cursor-pointer"
                                    >Se retira la fibra</label
                                >
                            </div>

                            <template
                                v-if="
                                    currentObject?.reason ===
                                    'Cambio de domicilio'
                                "
                            >
                                <label for="object-address"
                                    >Dirección actual</label
                                ><q-input
                                    v-model="currentObject.current_address"
                                    type="textarea"
                                    for="object-address"
                                    :rows="3"
                                    outlined
                                    dense
                                    readonly
                                />

                                <label for="object-zip" class="q-mt-md"
                                    >Código Zip</label
                                ><q-input
                                    :rules="[(val) => rules.required(val)]"
                                    v-model="currentObject.zip"
                                    for="object-zip"
                                    outlined
                                    dense
                                />

                                <label for="object-street">Calle</label
                                ><q-input
                                    :rules="[(val) => rules.required(val)]"
                                    v-model="currentObject.street"
                                    for="object-street"
                                    outlined
                                    dense
                                />

                                <label for="object-external_number"
                                    >Número externo</label
                                ><q-input
                                    :rules="[(val) => rules.required(val)]"
                                    v-model="currentObject.external_number"
                                    for="object-external_number"
                                    outlined
                                    dense
                                />

                                <label for="object-internal_number"
                                    >Número interno</label
                                ><q-input
                                    :rules="[(val) => rules.required(val)]"
                                    v-model="currentObject.internal_number"
                                    for="object-internal_number"
                                    outlined
                                    dense
                                />

                                <label for="object-type">Estado</label>
                                <q-select
                                    v-model="currentObject.state_id"
                                    for="object-type"
                                    :rules="[(val) => rules.required(val)]"
                                    outlined
                                    dense
                                    options-dense
                                    emit-value
                                    map-options
                                    :options="relations.state.options"
                                    :loading="relations.state.loading"
                                    :error="!!relations.state.error"
                                    :error-message="relations.state.error"
                                    @update:model-value="
                                        (val) =>
                                            loadRelations('municipality', val)
                                    "
                                />

                                <label for="object-type">Municipio</label>
                                <q-select
                                    v-model="currentObject.municipality_id"
                                    for="object-type"
                                    :rules="[(val) => rules.required(val)]"
                                    outlined
                                    dense
                                    options-dense
                                    emit-value
                                    map-options
                                    :options="relations.municipality.options"
                                    :loading="relations.municipality.loading"
                                    :error="!!relations.municipality.error"
                                    :error-message="relations.municipality.error"
                                    @update:model-value="
                                        (val) => loadRelations('colony', val)
                                    "
                                />

                                <label for="object-type">Colonia</label>
                                <q-select
                                    v-model="currentObject.colony_id"
                                    for="object-type"
                                    :rules="[(val) => rules.required(val)]"
                                    outlined
                                    dense
                                    options-dense
                                    emit-value
                                    map-options
                                    :options="relations.colony.options"
                                    :loading="relations.colony.loading"
                                    :error="!!relations.colony.error"
                                    :error-message="relations.colony.error"
                                />
                            </template>
                        </div>
                    </div>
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
    <dialog-confirm
        :show="confirmar"
        :message="MENSAJE_QUITAR_DROP"
        @yes="destroy"
        @no="confirmar = false"
    />
</template>

<script setup>
import { ref, watch } from "vue";
import { removeClientFromServiceBox } from "../../helper/request";
import { errorValidation, message } from "../../../../../helpers/toastMsg";
import { rules } from "../../../../../helpers/validations";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import axios from "axios";
import DialogConfirm from "./DialogConfirm.vue";
import { MENSAJE_QUITAR_DROP } from "../../helper/derivacionCaja";

defineOptions({
    name: "FormDisconnectClient",
});

const props = defineProps({
    object: Object,
    // #2334: texto del botón; en «Banderas» convive con «Desconectar del puerto».
    titulo: { type: String, default: "Eliminar" },
});

const emits = defineEmits(["removed"]);

const dialog = ref(false);
const currentObject = ref({
    current_address: null,
    client_id: null,
    zip: null,
    street: null,
    internal_number: null,
    external_number: null,
    state_id: null,
    municipality_id: null,
    colony_id: null,
    reason: null,
    fiber_quit: false,
});
const form = ref(null);
const relations = ref({
    state: {
        model: "App\\Models\\State",
        id: "id",
        text: "name",
        idModel: null,
        loading: false,
        options: [],
    },
    municipality: {
        model: "App\\Models\\Municipality",
        id: "id",
        text: "name",
        filter: [
            {
                field_relation: "state",
                field: "id",
                value: null,
            },
        ],
        idModel: null,
        loading: false,
        options: [],
    },
    colony: {
        model: "App\\Models\\Colony",
        id: "id",
        text: "name",
        filter: [
            {
                field_relation: "municipio",
                field: "id",
                value: null,
            },
        ],
        idModel: null,
        loading: false,
        options: [],
    },
});

const options = [
    {
        label: "Cancelación",
        value: "Cancelación",
    },
    {
        label: "Cambio de domicilio",
        value: "Cambio de domicilio",
    },
    {
        label: "Inactivo",
        value: "Inactivo",
    },
];

const setDefaultData = (resetReason = true) => {
    const { address, client_id } = props.object.client;
    currentObject.value = {
        current_address: address,
        client_id,
        zip: null,
        street: null,
        internal_number: null,
        external_number: null,
        state_id: null,
        municipality_id: null,
        colony_id: null,
        fiber_quit: false,
    };
    if (resetReason) {
        currentObject.value["reason"] = null;
    }
};

const onShowDialog = () => {
    setDefaultData();
    loadRelations("state");
};

const save = () => {
    form.value.validate().then((success) => {
        if (success) {
            confirmar.value = true;
        } else {
            errorValidation();
        }
    });
};

// #2058 — eliminar siempre pregunta antes de escribir.
const confirmar = ref(false);
const destroy = async () => {
    confirmar.value = false;
    showLoading();
    const result = await removeClientFromServiceBox(
        props.object.id,
        currentObject.value
    );
    hideLoading();
    if (result !== null) {
        emits("removed", result);
        message("Cliente eliminado correctamente");
        dialog.value = false;
    } else {
        message(
            "Ha ocurrido un error interno. Consulte al administrador",
            "error"
        );
    }
};

const loadRelations = async (relation, value = null) => {
    const rel = relations.value[relation];
    // main (f1b43bfb4) ya no define filtro en Estado; la rama (#2413) además lo quita del envío si llega vacío.
    if (rel.filter) {
        rel.filter[0].value = value;
    }
    rel.error = null;
    rel.loading = true;
    // Estado no filtra: se omite el filtro vacío (el servidor lo rechaza con 422).
    const payload = { ...rel };
    delete payload.options;
    delete payload.loading;
    delete payload.error;
    if (!payload.filter?.[0]?.field) {
        delete payload.filter;
    }
    try {
        const result = await axios.post("/get-options-select", payload);
        const options = [];
        for (let key in result.data) {
            options.push({
                label: result.data[key],
                value: parseInt(key),
            });
        }
        rel.options = options;
    } catch (e) {
        rel.options = [];
        rel.error = "No se pudo cargar la lista. Cierre e intente de nuevo.";
    } finally {
        rel.loading = false;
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
