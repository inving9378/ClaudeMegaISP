<template>
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <h4 class="card-title">Voz</h4>
                    <form
                        method="POST"
                        @submit.prevent="onSubmit"
                        @change="dataForm.data.errors.clear($event.target.name)"
                        @keydown="
                            dataForm.data.errors.clear($event.target.name)
                        "
                    >
                        <hr class="mb-5"/>

                        <template v-for="val in fieldsJson">
                            <ComponentFormDefault
                                v-if="val.include"
                                :id="idForm"
                                :json="val"
                                :errors="dataForm.data.errors"
                                :key="val"
                                v-model="dataForm.data[val.field]"
                                @update-field="updateThisField"
                                @clear-error="clearError"
                            />
                        </template>

                        <div class="form-group text-center">
                            <a class="btn btn-secondary me-2" href="/voz">
                                Atras
                            </a>
                            <button
                                class="btn btn-primary"
                                type="submit"
                                :disabled="dataForm.data.errors.any()"
                            >
                                {{ submitButtonAction }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <!-- end card -->
        </div>
        <!-- end col -->
    </div>
</template>

<script>
import { prepararDuplicado, accionPlan, idPlan } from "../../../helpers/duplicarPlan";
import {onMounted} from "vue";
import {
    getfieldsJson,
    updateThisField,
    fieldsJson,
    dataForm,
    clearError,
    getfieldsEdited,
} from "../../../hook/crudHook";
import ComponentFormDefault from "../../ComponentFormDefault";
import { changeFieldDiscountValueOrFixedDiscountValueDisableAndSetValue, ifEnablePromotionValidateIfDiscountValueOrDiscountValueFixedNotNull } from "../../../helpers/validationForm";

export default {
    name: "VozCrud",
    props: {
        action: String,
        id: {
            type: String,
            default: null,
        },
        duplicar: Boolean,
    },
    components: {
        ComponentFormDefault,
    },
    setup(props) {
        const idForm = idPlan(props.id, props.duplicar);
        const accion = accionPlan(props.action, props.duplicar);
        let submitButtonAction = props.id && !props.duplicar
            ? "Salvar Plan de Voz"
            : "Crear Plan de Voz";

        onMounted(async () => {
            props.id
                ? await getfieldsEdited("Voise", props.id)
                : await getfieldsJson("Voise");
            if (props.id && props.duplicar) prepararDuplicado(dataForm.data);
        });

        const updateThisField = ({ field, value }) => {
            if (
                changeFieldDiscountValueOrFixedDiscountValueDisableAndSetValue(
                    field,
                    value,
                    dataForm
                )
            );
            dataForm.data[field] = value;
        };


        const onSubmit = () => {
            ifEnablePromotionValidateIfDiscountValueOrDiscountValueFixedNotNull(
                dataForm
            );
            if (dataForm.data.errors.any()) {
                return;
            }
            dataForm.data
                .submit(
                    "post",
                    `/${"Voz".toLowerCase()}/${accion}`,
                    accion
                )
                .then((response) => location.href = '/voz/success/' + idForm ?? null);
        };

        return {
            fieldsJson,
            dataForm,
            onSubmit,
            updateThisField,
            clearError,
            submitButtonAction,
            idForm,
        };
    },
};
</script>

<style scoped></style>
