<template>
    <div
        class="modal fade"
        id="modalinternetservice"
        data-backdrop="static"
        data-keyboard="false"
    >
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="m-auto">{{ title }}</h6>
                </div>
                <div class="modal-body m-0">
                    <form
                        method="POST"
                        @submit.prevent="onSubmit"
                        @change="dataForm.data.errors.clear($event.target.name)"
                        @keydown="
                            dataForm.data.errors.clear($event.target.name)
                        "
                    >
                        <SelectComponent
                            v-if="
                                fieldsJson['init'] &&
                                fieldsJson['init']['internet_id']
                            "
                            :key="fieldsJson['init']['internet_id']"
                            :property="fieldsJson['init']['internet_id']"
                            :errors="dataForm.data.errors"
                            @click="clearError({ field: 'internet_id' })"
                            v-model="dataForm.data['internet_id']"
                            @update-field="updateThisField"
                        />

                        <!-- #3383: fuera del v-show para que se vea desde que se abre el alta, no solo tras elegir el plan. -->
                        <NomenclaturaCajaSelect
                            v-if="esAlta"
                            :client-id="idClient"
                            :error="dataForm.data.errors.get('nomenclatura_id') || ''"
                            @update:modelValue="elegirCaja"
                        />

                        <div v-show="show">
                            <template v-for="val in fieldsJson['init']">
                                <ComponentFormDefault
                                    v-if="val.include"
                                    :id="idClient"
                                    :json="val"
                                    :errors="dataForm.data.errors"
                                    :key="val"
                                    v-model="dataForm.data[val.field]"
                                    @update-field="updateThisField"
                                    @clear-error="clearError"
                                />
                            </template>

                            <hr class="mb-2" />
                            <h4 class="card-title text-center">
                                Opciones de tarifas
                            </h4>
                            <br />

                            <template v-for="val in fieldsJson['other']">
                                <ComponentFormDefault
                                    v-if="val.include"
                                    :id="idClient"
                                    :idModel="idModel"
                                    :json="val"
                                    :errors="dataForm.data.errors"
                                    :key="val"
                                    v-model="dataForm.data[val.field]"
                                    @update-field="updateThisField"
                                    @clear-error="clearError"
                                />
                            </template>
                        </div>

                        <div class="form-group text-center">
                            <a
                                class="btn btn-secondary me-3"
                                href="javascript:void(0)"
                                @click="closeModal"
                                >Cerrar</a
                            >

                            <button
                                class="btn btn-primary"
                                type="submit"
                                :disabled="dataForm.data.errors.any()"
                            >
                                Guardar
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { reactive, ref, watch, onMounted, computed } from "vue";

import Form from "../../../../../helpers/Form";
import {
    requestEditedFieldsById,
    requestFieldsByModule,
    requestFieldsByModuleWithModuleRequested,
} from "../../../../../helpers/Request";
import ComponentFormDefault from "../../../../ComponentFormDefault";
import SelectComponent from "../../../../../shared/SelectComponent";
import NomenclaturaCajaSelect from "./NomenclaturaCajaSelect.vue";
import { changeBalance } from "../../info/comun_variable";

export default {
    name: "ClientCrudInternetService",
    props: {
        module: {
            type: String,
            default: null,
        },
        idClient: {
            type: String,
            default: null,
        },
        action: String,
        render: Number,
    },
    components: {
        ComponentFormDefault,
        SelectComponent,
        NomenclaturaCajaSelect,
    },
    setup(props, { emit }) {
        const disabledComponentInEdit = ref(false);
        const show = ref(false);
        const title = ref("Crear Servicio de Internet");
        const fieldsJson = ref({});
        const idModel = ref(null);

        const dataForm = reactive({
            data: new Form({}),
        });

        onMounted(() => {
            initComponent(props.action);
        });

        watch(
            () => props.action,
            (action, actionBefore) => {
                initComponent(action);
            }
        );

        watch(
            () => props.render,
            () => {
                initComponent(props.action);
            }
        );

        const initComponent = async (action) => {
            action == `crear/${props.idClient}`
                ? await getfieldsJson("ClientInternetService")
                : await getfieldsEditedInternetService(
                      "ClientInternetService",
                      props.action
                  );
        };

        const getfieldsEditedInternetService = async (model, action) => {
            let id = action.substr(7);
            idModel.value = id;
            fieldsJson.value = await requestEditedFieldsById(model, id);
            dataForm.data = new Form(fieldsJson.value);

            let val;
            val = _.groupBy(fieldsJson.value, "partition");
            val["init"] = _.mapKeys(val["init"], (v) => v.field);
            val["other"] = _.mapKeys(val["other"], (v) => v.field);
            fieldsJson.value = val;

            show.value = true;
            title.value = "Editar Servicio de Internet";
            disabledComponentInEdit.value = true;
        };

        const getfieldsJson = async (model) => {
            fieldsJson.value = await requestFieldsByModule(model);
            dataForm.data = new Form(fieldsJson.value);

            let val = _.groupBy(fieldsJson.value, "partition");
            val["init"] = _.mapKeys(val["init"], (v) => v.field);
            val["other"] = _.mapKeys(val["other"], (v) => v.field);
            fieldsJson.value = val;

            show.value = false;
            title.value = "Crear Servicio de Internet";
            disabledComponentInEdit.value = false;
        };

        const esAlta = computed(() => props.action == `crear/${props.idClient}`);

        // #1931: el Form solo envía los campos que declaró el JSON; registramos la caja elegida como uno más.
        const elegirCaja = ({ cajaId, puertoId }) => {
            const f = dataForm.data;
            const campos = { nomenclatura_caja_id: cajaId, nomenclatura_puerto_id: puertoId };
            Object.entries(campos).forEach(([campo, valor]) => {
                f.originalJson = { ...(f.originalJson || {}), [campo]: { type: "hidden" } };
                f.originalData = { ...f.originalData, [campo]: valor };
                f[campo] = valor;
            });
            f.errors.clear("nomenclatura_id");
        };

        const onSubmit = () => {
            dataForm.data
                .submit(
                    "post",
                    `/cliente/clientinternetservice/${props.action}`,
                    props.action
                )
                .then((response) => {
                    changeBalance.value = true;
                    toastr.success(
                        `Cliente ${
                            props.idClient ? "actualizado" : "creado"
                        } satisfactoriamente`,
                        "Cliente con Servicio de Internet"
                    );
                    // #2331: el servicio se guardó, pero el puerto no se pudo dar o el anterior sigue en el mapa.
                    if (response?.aviso_nomenclatura) {
                        toastr.warning(response.aviso_nomenclatura, "Nomenclatura", { timeOut: 10000 });
                    }
                    emit("cleanModal");
                });
        };

        const closeModal = () => {
            emit("cleanModal");
        };

        const updateThisField = ({ field, value }) => {
            field == "internet_id"
                ? getSelectedFieldsbyRequestedModule(value)
                : (dataForm.data[field] = value);
        };

        const getSelectedFieldsbyRequestedModule = async (id) => {
            fieldsJson.value = await requestFieldsByModuleWithModuleRequested(
                "ClientInternetService",
                "App\\Models\\Internet",
                id.value,
                props.idClient
            );
            dataForm.data = new Form(fieldsJson.value);

            let val;
            val = _.groupBy(fieldsJson.value, "partition");
            val["init"] = _.mapKeys(val["init"], (v) => v.field);
            val["other"] = _.mapKeys(val["other"], (v) => v.field);
            fieldsJson.value = val;

            show.value = true;
        };

        const clearError = ({ field }) => {
            dataForm.data.errors.clear(field);
        };

        return {
            fieldsJson,
            dataForm,
            onSubmit,
            esAlta,
            elegirCaja,
            updateThisField,
            clearError,
            show,
            closeModal,
            title,
            disabledComponentInEdit,
            idModel,
        };
    },
};
</script>

<style scoped></style>
