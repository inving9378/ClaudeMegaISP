<template>
    <div>
        <div class="d-flex justify-content-between">
            <div><h6>CONFIGURACIÓN DE FACTURACIÓN</h6></div>
            <div>
                <h3>
                    <i class="bx bxs-save cursor-pointer" @click="onSubmit"></i>
                </h3>
            </div>
        </div>

        <hr class="mb-2" />
        <template v-for="val in fieldsJson">
            <ComponentFormDefault
                v-if="val.include"
                :id="id"
                :json="val"
                :errors="dataForm.data.errors"
                :key="val"
                v-model="dataForm.data[val.field]"
                @update-field="updateThisField"
                @clear-error="clearError"
            />
        </template>

        <hr class="mb-2" />
        <div class="mb-3" id="promo-sin-cobro">
            <h6>MESES SIN COBRO (PROMOCIÓN)</h6>
            <div v-if="promo.puede_editar" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Meses que le quedan (0 a 6)</label>
                    <input type="number" min="0" max="6" class="form-control" v-model.number="promo.meses" />
                </div>
                <div class="col-md-6">
                    <label class="form-label">Motivo {{ promo.meses > 0 ? "(obligatorio)" : "" }}</label>
                    <input type="text" maxlength="255" class="form-control" v-model="promo.motivo" placeholder="Ej. Promoción 3x6" />
                </div>
                <div class="col-md-3">
                    <button type="button" class="btn btn-primary" :disabled="promo.guardando" @click="guardarPromo">Guardar meses sin cobro</button>
                </div>
                <div v-if="promo.error" class="text-danger small mt-1">{{ promo.error }}</div>
            </div>
            <div v-else class="text-muted">
                {{ promo.meses > 0 ? promo.meses + " mes(es) sin cobro — " + (promo.motivo || "sin motivo") : "Sin meses sin cobro." }}
            </div>
        </div>

        <div v-if="typeOfBillingId == 1">
            <hr class="mb-2" />
            <div class="row">
                <button
                    type="button"
                    class="btn btn-success waves-effect waves-light"
                    :onClick="toogleMiniCalendar"
                >
                    <i
                        class="fas fa-calendar-check font-size-16 align-middle me-2"
                    ></i>
                    {{ showMiniCalendar ? "Ocultar" : "Mostrar" }} Calendario
                </button>
            </div>
            <div class="row">
                <Minifullcalend
                    :data="dataForm.data"
                    :showMiniCalendar="showMiniCalendar"
                ></Minifullcalend>
            </div>
        </div>
    </div>
</template>

<script>
import Minifullcalend from "./components/Minifullcalend";
import ComponentFormDefault from "../../../ComponentFormDefault";
import { onMounted, reactive, ref, watch } from "vue";
import Form from "../../../../helpers/Form";
import { requestFieldsByModuleIdRelation } from "../../../../helpers/Request";

export default {
    name: "ClientBillingConfiguration",
    props: {
        id: String,
        typeOfBilling: String,
    },
    components: { ComponentFormDefault, Minifullcalend },
    setup(props) {
        const fieldsJson = ref({});
        const dataForm = reactive({
            data: new Form({}),
        });
        const showMiniCalendar = ref(true);

        const typeOfBillingId = ref(null);

        const promo = reactive({ meses: 0, motivo: "", puede_editar: false, guardando: false, error: "" });

        const cargarPromo = async (idClient) => {
            try {
                const { data } = await axios.get(`/cliente/billing/promo-sin-cobro/${idClient}`);
                promo.meses = data.meses;
                promo.motivo = data.motivo || "";
                promo.puede_editar = data.puede_editar;
            } catch (e) {}
        };

        const guardarPromo = async () => {
            promo.error = "";
            promo.guardando = true;
            try {
                const { data } = await axios.post(`/cliente/billing/promo-sin-cobro/${props.id}/guardar`, {
                    meses: promo.meses === "" || promo.meses === null ? 0 : promo.meses,
                    motivo: promo.motivo,
                });
                promo.meses = data.meses;
                promo.motivo = data.motivo || "";
                toastr.success("Meses sin cobro actualizados", "FACTURACIÓN");
            } catch (e) {
                const err = e.response?.data?.errors;
                promo.error = err ? Object.values(err).flat().join(" ") : "No se pudo guardar.";
            } finally {
                promo.guardando = false;
            }
        };

        onMounted(async () => {
            let idClient = await getIdByAction();
            await getTypeOfBillingById(idClient);
            if (idClient) await cargarPromo(idClient);
        });

        const initComponent = async (typeOfBilling, idClient) => {
            typeOfBilling == 1
                ? await getfieldsJsonRelation(
                      "ClientBillingConfigurationRecurrent",
                      "Client",
                      idClient,
                      "billing_configuration"
                  )
                : await getfieldsJsonRelation(
                      "ClientBillingConfigurationCustom",
                      "Client",
                      idClient,
                      "billing_configuration"
                  );
        };

        // El id del cliente llega del padre (ficha); la URL (/cliente/editar/{id}) solo es respaldo,
        // y solo si es un número: con la navegación SPA, location todavía es la página anterior.
        const getIdByAction = async () => {
            if (Number(props.id) > 0) return String(props.id);
            const id = new URL(location.href).pathname.split("/cliente/editar/")[1];
            return /^\d+$/.test(id ?? "") ? id : null;
        };

        const getTypeOfBillingById = async (id) => {
            await axios["post"](
                `/cliente/billing/get-type-of-billing-by-client-id/${id}`
            ).then((response) => {
                initComponent(response.data, id);
                typeOfBillingId.value = response.data;
            });
        };

        const getfieldsJsonRelation = async (
            module,
            parent_module,
            id,
            relation
        ) => {
            fieldsJson.value = await requestFieldsByModuleIdRelation(
                module,
                parent_module,
                id,
                relation
            );
            dataForm.data = new Form(fieldsJson.value);
        };

        // #1345 (D): si cambia el día de cobro y el cliente tiene saldo o meses adelantados,
        // se muestran las fechas que quedarían y se pide confirmar antes de guardar.
        const confirmarCambioDia = async () => {
            const dia = Number(dataForm.data?.billing_date);
            if (!(dia >= 1 && dia <= 31)) return true;
            try {
                const { data } = await axios.get(
                    `/cliente/billing/vista-previa-dia-cobro/${props.id}`,
                    { params: { billing_date: dia } }
                );
                if (!data.avisar) return true;
                const f = (x) => String(x).substring(0, 10).split("-").reverse().join("/");
                return window.confirm(
                    `Este cliente tiene saldo o meses pagados por adelantado.\n` +
                        `Al cambiar el día de cobro a ${dia}, su fecha de pago quedará el ${f(data.fecha_pago)} ` +
                        `y su corte el ${f(data.fecha_corte)}` +
                        (data.se_aplica ? "." : " (el ajuste automático está apagado: solo cambia el día).") +
                        `\n\n¿Guardar el cambio?`
                );
            } catch (e) {
                return true;
            }
        };

        const onSubmit = async () => {
            if (!(await confirmarCambioDia())) return;
            //TODO: Eliminar esta linea cuando se revise por que lo mandan null si arriba se le asigna el valor
            /* dataForm.data.originalData.type_billing_id = null; */
            dataForm.data
                .submit(
                    "post",
                    `/cliente/billing/update-billing-configuration/${props.id}`,
                    "update"
                )
                .then((response) =>
                    toastr.success(
                        "CONFIGURACIÓN DE FACTURACIÓN actualizado satisfactoriamente",
                        "FACTURACIÓN"
                    )
                );
        };

        const updateThisField = ({ field, value }) => {
            dataForm.data[field] = value;
        };

        const clearError = ({ field }) => {
            dataForm.data.errors.clear(field);
        };

        const toogleMiniCalendar = () => {
            showMiniCalendar.value = !showMiniCalendar.value;
        };

        return {
            fieldsJson,
            dataForm,
            onSubmit,
            clearError,
            updateThisField,
            showMiniCalendar,
            toogleMiniCalendar,
            typeOfBillingId,
            promo,
            guardarPromo,
        };
    },
};
</script>

<style scoped></style>
