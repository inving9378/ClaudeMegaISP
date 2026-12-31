<template>
    <div class="olt-campo">
        <span class="olt-campo__etiqueta" aria-hidden="true">{{ etiqueta }}</span>
        <q-select
            :model-value="modelValue"
            :options="opciones"
            :aria-label="etiqueta"
            :loading="cargando"
            :dark="darkMode"
            option-value="valor"
            option-label="etiqueta"
            emit-value
            map-options
            multiple
            outlined
            dense
            options-dense
            clearable
            behavior="menu"
            :popup-content-class="darkMode ? 'olt-ui olt-oscuro' : 'olt-ui'"
            @filter="abrir"
            @update:model-value="(v) => emits('update:modelValue', v ?? [])"
        >
            <template v-slot:selected>
                <span v-if="modelValue.length" class="ellipsis">{{ resumen }}</span>
                <span v-else class="olt-campo__vacio ellipsis">Cualquiera</span>
            </template>
            <template v-slot:option="{ itemProps, opt, selected }">
                <q-item v-bind="itemProps">
                    <q-item-section side>
                        <q-icon
                            :name="selected ? 'check_box' : 'check_box_outline_blank'"
                            :color="selected ? 'primary' : 'grey'"
                        />
                    </q-item-section>
                    <q-item-section>
                        <q-item-label>{{ opt.etiqueta }}</q-item-label>
                    </q-item-section>
                    <q-item-section side v-if="opt.total !== undefined">
                        <q-badge outline color="grey-7">{{ opt.total }}</q-badge>
                    </q-item-section>
                </q-item>
            </template>
            <template v-slot:no-option>
                <q-item><q-item-section class="text-grey">Sin opciones</q-item-section></q-item>
            </template>
        </q-select>
    </div>
</template>

<script setup>
import axios from "axios";
import { computed, onMounted, ref, watch } from "vue";
import { darkMode } from "../../../../hook/appConfig";

defineOptions({ name: "FiltroServidor" });

const props = defineProps({
    nombre: String,
    etiqueta: String,
    modelValue: { type: Array, default: () => [] },
    filtros: { type: Object, default: () => ({}) },
    // Listas cortas y fijas (estado, señal, modo): no se piden al servidor.
    fijas: Array,
});

const emits = defineEmits(["update:modelValue"]);

const remotas = ref([]);
const cargando = ref(false);
let cargadoCon = null;

const opciones = computed(() => props.fijas ?? remotas.value);

const resumen = computed(() => {
    const primera = opciones.value.find((o) => String(o.valor) === String(props.modelValue[0]));
    const texto = primera?.etiqueta ?? props.modelValue[0];
    return props.modelValue.length > 1 ? `${texto} +${props.modelValue.length - 1}` : texto;
});

// Los demás filtros acotan la lista; el propio no.
const contexto = () => {
    const { [props.nombre]: propio, ...resto } = props.filtros;
    return JSON.stringify(resto);
};

const cargar = async () => {
    const clave = contexto();
    if (clave === cargadoCon) return;
    cargando.value = true;
    try {
        const { data } = await axios.post(`/olts/servicio/onus/filtros/${props.nombre}`, {
            filtros: JSON.parse(clave),
        });
        remotas.value = data;
        cargadoCon = clave;
    } finally {
        cargando.value = false;
    }
};

// La lista se pide al abrirse, no al montar la pantalla.
const abrir = async (_texto, actualizar, abortar) => {
    if (props.fijas) return actualizar();
    try {
        await cargar();
        actualizar();
    } catch (e) {
        abortar();
    }
};

// Un filtro que llega puesto (desde el Dashboard) necesita sus opciones para mostrar el nombre.
const cargarSiHaceFalta = () => {
    if (!props.fijas && props.modelValue.length && !remotas.value.length) cargar().catch(() => {});
};
onMounted(cargarSiHaceFalta);
watch(() => props.modelValue, cargarSiHaceFalta);
</script>
