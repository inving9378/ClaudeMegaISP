<template>
    <!-- #2305 — pestaña «Información» de caja de empalme y caja de servicio: la misma estructura que la del site. -->
    <div class="si-pagina si-pagina--dialogo" v-if="f">
        <div class="si-columnas">
            <div class="si-principal">
                <!-- 1. Identidad -->
                <q-card flat bordered class="si-identidad">
                    <q-card-section class="si-identidad__fila">
                        <q-avatar size="40px" class="si-identidad__icono"
                            :style="{ background: f.color || '#5bc0de', color: f.icon_color || '#fff' }" icon="inventory_2" />
                        <div class="si-identidad__texto">
                            <div class="text-h6">{{ f.name || "Caja sin nombre" }}</div>
                            <div class="q-gutter-xs">
                                <q-chip dense outline color="primary">{{ tipoTexto }}</q-chip>
                            </div>
                        </div>
                    </q-card-section>
                </q-card>

                <q-card flat bordered class="q-mt-md">
                    <q-card-section>
                        <!-- 2. Identificación -->
                        <div class="si-titulo">Identificación</div>
                        <q-form ref="form" greedy>
                            <div class="si-campos">
                                <q-input v-model="f.name" label="Nombre" outlined dense
                                    :readonly="!hasEdit" :rules="[(v) => !!v || 'Requerido']" />
                                <q-input :model-value="tipoTexto" label="Tipo de caja" outlined dense
                                    readonly />
                                <q-input v-model="f.description" class="si-campos__todo" type="textarea" :rows="3"
                                    label="Descripción" outlined dense :readonly="!hasEdit" />
                            </div>

                            <!-- 3. Ubicación (solo lectura: la caja se mueve desde el mapa, que ajusta sus cables) -->
                            <div class="si-titulo q-mt-lg">Ubicación</div>
                            <div class="si-campos">
                                <q-input :model-value="punto.lat ?? '—'" label="Latitud" outlined dense readonly />
                                <q-input :model-value="punto.lng ?? '—'" label="Longitud" outlined dense readonly />
                            </div>
                            <div class="text-caption text-grey-7 q-mt-xs">Para moverla, arrástrala en el mapa.</div>

                            <!-- 4. Apariencia en el mapa -->
                            <apariencia-mapa v-model:color="f.color" v-model:icon-color="f.icon_color" :has-edit="hasEdit"
                                :subtitulo="subtituloApariencia" icono="circle" :colores-fondo="COLORES_FONDO_CAJA" />
                        </q-form>
                    </q-card-section>
                </q-card>
            </div>

            <!-- 5. Panel lateral -->
            <div class="si-lateral">
                <q-card flat bordered>
                    <q-card-section class="q-pb-none"><div class="si-titulo">Vista previa del mapa</div></q-card-section>
                    <mapa-punto :lat="punto.lat" :lng="punto.lng" />
                </q-card>
                <q-card flat bordered class="q-mt-md" v-if="conectado">
                    <q-card-section>
                        <div class="si-titulo">Lo conectado</div>
                        <div class="si-conectado" v-for="c in conectado" :key="c.etiqueta">
                            <span>{{ c.etiqueta }}</span>
                            <strong>{{ c.valor }}</strong>
                        </div>
                    </q-card-section>
                </q-card>
            </div>
        </div>

        <barra-guardar v-if="hasEdit" pegada :hay-cambios="hayCambios" :guardando="guardando" @descartar="descartar"
            @guardar="guardar" />
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import AparienciaMapa from "../formulario/AparienciaMapa.vue";
import BarraGuardar from "../formulario/BarraGuardar.vue";
import MapaPunto from "../formulario/MapaPunto.vue";
import { COLORES_FONDO_CAJA } from "../formulario/muestras";
import { cambiosDeCaja, cambiosLocales, fichaDeCaja, fotoDeCaja, puntoDeCaja, resumenConectado } from "../../helper/cajaFormulario";
import { estiloMarcadorCaja, tipoDeCaja } from "../../helper/cajaServicio";
import { saveObject } from "../../helper/request";
import { errorValidation, message } from "../../../../../helpers/toastMsg";

defineOptions({ name: "CajaInformacionForm" });

const props = defineProps({
    object: Object,
    hasEdit: Boolean,
});
const emits = defineEmits(["updated"]);

const f = ref(null);
const original = ref("");
const form = ref(null);
const guardando = ref(false);
const conectado = ref(null);

const hayCambios = computed(() => !!f.value && fotoDeCaja(f.value) !== original.value);
const tipoTexto = computed(() => `Caja de ${tipoDeCaja(props.object).etiqueta}`);
const punto = computed(() => puntoDeCaja(props.object));
// Con tipo guardado, el mapa pinta la caja con el color de su tipo (helper/cajaServicio.js).
const subtituloApariencia = computed(() =>
    estiloMarcadorCaja(props.object?.data?.tipo_caja)
        ? "En el mapa esta caja se pinta con el color de su tipo; estos colores quedan guardados."
        : "Colores con los que se ve esta caja"
);

const cargar = async () => {
    f.value = fichaDeCaja(props.object);
    original.value = fotoDeCaja(f.value);
    // Lo que los controles reescriban al montarse (mismo valor, otro formato) no cuenta como cambio.
    await nextTick();
    original.value = fotoDeCaja(f.value);
};

// Resumen de lo conectado: sale del GET que ya usa el panel lateral del mapa; sin permiso o sin datos, no se muestra.
const cargarConectado = async () => {
    const id = props.object?.id;
    conectado.value = null;
    if (!id) return;
    try {
        const { data } = await axios.get(`/mapa-red/api/layers/${id}/resumen`);
        if (props.object?.id === id) conectado.value = resumenConectado(data);
    } catch (e) {
        conectado.value = null;
    }
};

watch(
    () => props.object?.id,
    (id) => {
        if (!id) return;
        cargar();
        cargarConectado();
    }
);

const descartar = () => cargar();

const guardar = async () => {
    if (!props.hasEdit || !hayCambios.value || guardando.value) return;
    if (!(await form.value.validate())) {
        errorValidation();
        return;
    }
    const objeto = props.object;
    const cambios = cambiosDeCaja(objeto, f.value);
    guardando.value = true;
    const guardado = await saveObject({ ...objeto, ...cambios });
    guardando.value = false;
    if (!guardado) {
        message("Ha ocurrido un error interno. Consulte al administrador", "error");
        return;
    }
    // El objeto del mapa se actualiza en el lugar para que al volver a abrir la caja se vea lo guardado.
    Object.assign(objeto, cambiosLocales(objeto, cambios));
    original.value = fotoDeCaja(f.value);
    emits("updated", guardado);
    message(`Caja de ${objeto.dialog === "junction_box" ? "empalme" : "servicio"} modificada correctamente`);
};

// Aviso al salir con cambios sin guardar (cerrar pestaña / recargar).
const antesDeSalir = (e) => {
    if (hayCambios.value) {
        e.preventDefault();
        e.returnValue = "";
    }
};

onMounted(() => {
    cargar();
    cargarConectado();
    window.addEventListener("beforeunload", antesDeSalir);
});
onBeforeUnmount(() => {
    window.removeEventListener("beforeunload", antesDeSalir);
});
</script>

<style src="../formulario/formulario.css"></style>
<style scoped>
/* Sin .row/.col (Bootstrap estira a los hijos de Quasar). */
.si-campos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 16px; row-gap: 4px; align-items: start; }
.si-campos__todo { grid-column: 1 / -1; }
.si-conectado { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; }
@media (max-width: 700px) {
    .si-campos { grid-template-columns: minmax(0, 1fr); }
}
</style>
