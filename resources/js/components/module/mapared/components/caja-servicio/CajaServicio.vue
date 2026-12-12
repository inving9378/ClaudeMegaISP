<template>
    <q-dialog v-model="dialog" persistent full-width full-height @before-show="alAbrir" @hide="emits('hide')">
        <q-layout view="hHh lpR fFf" container class="bg-white caja-servicio" style="height: 560px">
            <q-header>
                <q-toolbar class="caja-cabecera">
                    <span :class="['caja-insignia', `caja-insignia--${tipo.insignia.forma}`]" :title="tipo.etiqueta">{{ tipo.insignia.texto }}</span>
                    <q-toolbar-title class="caja-titulo">{{ titulo }}</q-toolbar-title>
                    <q-select
                        v-model="tipoClave"
                        :options="opcionesTipo"
                        emit-value
                        map-options
                        dense
                        outlined
                        dark
                        options-dense
                        :disable="!hasEdit"
                        style="min-width: 150px"
                        @update:model-value="(v) => emits('tipo-cambiado', v)"
                    />
                    <q-btn no-caps flat dense icon="mdi-account-arrow-right" label="Desde cliente" @click="emits('desde-cliente')" />
                    <q-btn no-caps flat dense icon="link" label="Empalmes" @click="emits('empalmes')" />
                    <q-btn icon="close" flat round dense @click="dialog = false" />
                </q-toolbar>

                <q-toolbar class="text-primary bg-grey-3 q-gutter-xs caja-barra">
                    <q-btn round dense color="primary" icon="menu"><q-tooltip>Menú</q-tooltip></q-btn>
                    <q-btn round dense color="primary" icon="mdi-sync" @click="cargarModelo"><q-tooltip>Releer OLT</q-tooltip></q-btn>
                    <q-btn round dense color="primary" icon="mdi-router-wireless"><q-tooltip>ONU</q-tooltip></q-btn>
                    <q-btn round dense color="primary" icon="mdi-account-multiple" @click="pestana = 'zona'"><q-tooltip>Clientes</q-tooltip></q-btn>
                    <q-btn round dense color="primary" icon="mdi-format-list-bulleted" @click="pestana = 'informacion'"><q-tooltip>Lista</q-tooltip></q-btn>
                    <q-chip dense color="blue-1" text-color="primary" class="caja-chip-potencia">{{ chipPotencia }}</q-chip>
                    <q-space />
                    <q-btn v-if="volverUrl" no-caps dense color="primary" icon="arrow_back" label="Volver a la ficha del cliente" @click="volver" />
                </q-toolbar>

                <q-tabs v-model="pestana" dense align="left" inline-label mobile-arrows outside-arrows class="bg-white text-primary caja-pestanas" active-color="primary">
                    <q-tab v-for="p in pestanas" :key="p.clave" :name="p.clave" :label="p.etiqueta" no-caps />
                    <q-tab v-if="puedeVerPresupuesto" name="presupuesto" label="Presupuesto" no-caps />
                    <q-btn flat dense round icon="add" class="q-ml-xs" :disable="!hasEdit || !vista" @click="emits('agregar-charola')"><q-tooltip>Agregar charola</q-tooltip></q-btn>
                </q-tabs>
            </q-header>

            <q-page-container>
                <q-page padding>
                    <div v-if="cargando" class="text-grey-7">Cargando…</div>
                    <div v-else-if="!vista" class="caja-sin-modelo text-grey-8">
                        <q-icon name="mdi-information-outline" /> {{ MODELO_NO_DISPONIBLE }}
                    </div>
                    <q-tab-panels v-else v-model="pestana" animated>
                        <q-tab-panel name="diagrama" class="q-pa-none"><caja-tab-diagrama :vista="vista" /></q-tab-panel>
                        <q-tab-panel name="informacion" class="q-pa-none"><caja-tab-informacion :vista="vista" :tipo="tipo" :caja-id="object?.id" /></q-tab-panel>
                        <q-tab-panel name="zona" class="q-pa-none">
                            <caja-tab-zona :vista="vista" :cliente-resaltado="clienteId" />
                        </q-tab-panel>
                        <q-tab-panel v-if="puedeVerPresupuesto" name="presupuesto" class="q-pa-none">
                            <presupuesto-site :layer-id="object?.id" />
                        </q-tab-panel>
                        <q-tab-panel v-for="p in pestanas.filter((x) => x.charola)" :key="p.clave" :name="p.clave" class="q-pa-none">
                            <caja-tab-charola :vista="vista" :charola="p.charola" />
                        </q-tab-panel>
                    </q-tab-panels>
                </q-page>
            </q-page-container>
        </q-layout>
    </q-dialog>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import axios from "axios";
import CajaTabDiagrama from "./CajaTabDiagrama.vue";
import CajaTabInformacion from "./CajaTabInformacion.vue";
import CajaTabZona from "./CajaTabZona.vue";
import CajaTabCharola from "./CajaTabCharola.vue";
import PresupuestoSite from "./presupuesto/PresupuestoSite.vue";
import store from "../../../../../store";
import { PERMISOS_PRESUPUESTO } from "../../helper/presupuestoCaja";
import {
    MODELO_NO_DISPONIBLE,
    TIPOS_CAJA,
    construirPestanas,
    nomenclatura,
    textoChipPotencia,
    tipoDeCaja,
    tituloVentana,
    urlModeloCaja,
} from "../../helper/cajaServicio";

defineOptions({ name: "CajaServicio" });

const props = defineProps({
    show: { type: Boolean, default: false },
    // Marcador (mapared_layers) de la caja: service_box / junction_box.
    object: { type: Object, default: null },
    hasEdit: { type: Boolean, default: false },
    // Contrato de vista ya resuelto (p. ej. la fixture en memoria); si falta se pide al GET de S1.
    modelo: { type: Object, default: null },
    // Con cliente: abre en «Zona y clientes» con ese cliente resaltado.
    clienteId: { type: [Number, String], default: null },
    volverUrl: { type: String, default: null },
});
const emits = defineEmits(["hide", "tipo-cambiado", "desde-cliente", "empalmes", "agregar-charola"]);

const dialog = ref(false);
const cargando = ref(false);
const vista = ref(null);
const pestana = ref("diagrama");
const tipoClave = ref("primer_nivel");

const opcionesTipo = Object.values(TIPOS_CAJA).map((t) => ({ label: t.etiqueta, value: t.clave }));
const tipo = computed(() => TIPOS_CAJA[tipoClave.value] ?? tipoDeCaja(props.object));
const codigo = computed(() => {
    const c = vista.value?.caja;
    if (c?.codigo) return c.codigo;
    if (c) return nomenclatura(c);
    return props.object?.data?.name ?? props.object?.name ?? "";
});
const titulo = computed(() => tituloVentana(tipo.value, codigo.value));
const puedeVerPresupuesto = computed(() => !!props.object?.id && store.getters.hasPermission(PERMISOS_PRESUPUESTO.ver));
const pestanas = computed(() => construirPestanas(vista.value?.charolas ?? []));
const chipPotencia = computed(() => textoChipPotencia(vista.value?.caja?.potencia_entrada_dbm));

const cargarModelo = async () => {
    if (props.modelo) {
        vista.value = props.modelo;
        return;
    }
    vista.value = null;
    if (!props.object?.id) return;
    cargando.value = true;
    try {
        vista.value = (await axios.get(urlModeloCaja(props.object.id))).data;
    } catch (e) {
        vista.value = null; // 404 mientras S1 no esté en main: no se inventa nada
    } finally {
        cargando.value = false;
    }
};

const alAbrir = async () => {
    tipoClave.value = (props.modelo?.caja?.tipo && TIPOS_CAJA[props.modelo.caja.tipo] ? props.modelo.caja.tipo : tipoDeCaja(props.object).clave);
    pestana.value = props.clienteId ? "zona" : "diagrama"; // Diagrama predeterminada
    await cargarModelo();
};

const volver = () => {
    dialog.value = false;
    // Solo rutas internas («/clientes/…»): nunca otro dominio («//x», «https:») ni «javascript:».
    if (props.volverUrl && /^\/(?!\/)/.test(props.volverUrl)) window.location.href = props.volverUrl;
};

watch(
    () => props.show,
    (n) => {
        dialog.value = !!n;
    }
);
</script>

<style>
/* El Bootstrap 5 global del admin (`.row > * { width:100%; padding de gutter }`) estira los internos de Quasar que usan
   `.row` (toolbar, pestañas, select, botones): la cabecera mostraba solo el selector y una sola pestaña. Mismo arreglo
   que PortalClienteApariencia.vue, prefijado por .caja-servicio (no toca nada fuera de esta ventana). */
.caja-servicio .row { --bs-gutter-x: 0; --bs-gutter-y: 0; }
.caja-servicio .row > * { width: auto; max-width: none; }
.caja-servicio .q-field__native,
.caja-servicio .q-field__input { width: 100%; }
.caja-servicio .q-tab { padding: 0 16px; }
.caja-servicio .row > .q-btn { padding: 4px 16px; }
.caja-servicio .row > .q-btn--dense { padding: 0.285em; }
.caja-servicio .row > .q-btn--round { padding: 0; }
.caja-servicio .q-field__prepend { padding-right: 12px; }
.caja-servicio .q-field__append { padding-left: 12px; }
.caja-servicio .caja-insignia { flex: none; min-width: 30px; }
/* Teléfono: la cabecera y la barra envuelven, el título pasa a su propia línea y los botones quedan solo con ícono,
   para que «cerrar» siempre se vea (q-toolbar trae no-wrap con !important). */
@media (max-width: 599px) {
    /* .row.no-wrap de Quasar es !important con la misma especificidad: hace falta una clase más. */
    .caja-servicio .caja-cabecera.row,
    .caja-servicio .caja-barra.row { flex-wrap: wrap !important; row-gap: 4px; }
    .caja-servicio .caja-cabecera .caja-titulo { order: 10; flex: 1 1 100%; white-space: normal; font-size: 15px; line-height: 1.25; }
    .caja-servicio .caja-cabecera .q-btn .block { display: none !important; } /* .block de Quasar es !important */
}
.caja-cabecera { background: #1565c0; color: #fff; }
.caja-insignia { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; margin-right: 10px; color: #fff; font-weight: 700; flex: none; }
.caja-insignia--cuadro { background: #757575; border-radius: 6px; }
.caja-insignia--circulo { background: #1E88E5; border-radius: 50%; }
.caja-insignia--hexagono { background: #2e7d32; clip-path: polygon(25% 3%, 75% 3%, 100% 50%, 75% 97%, 25% 97%, 0 50%); }
.caja-barra { flex-wrap: nowrap; overflow-x: auto; }
.caja-sin-modelo { padding: 24px; }
.caja-servicio .q-tabs__content { overflow-x: auto; }
/* #2140 — tema oscuro: la ventana usa los mismos tokens que la anterior (#2031). El claro no cambia. */
[data-layout-mode="dark"] .caja-servicio.bg-white,
[data-layout-mode="dark"] .caja-servicio .caja-pestanas,
[data-layout-mode="dark"] .caja-servicio .q-tab-panels,
[data-layout-mode="dark"] .caja-servicio .q-table__container { background: var(--bg-surface) !important; color: var(--text-primary) !important; }
[data-layout-mode="dark"] .caja-servicio .caja-barra.bg-grey-3,
[data-layout-mode="dark"] .caja-servicio .caja-chip-potencia { background: var(--bg-hover) !important; }
[data-layout-mode="dark"] .caja-servicio .caja-chip-potencia { color: var(--text-primary) !important; }
[data-layout-mode="dark"] .caja-servicio .caja-pestanas .q-tab { color: var(--text-secondary); }
[data-layout-mode="dark"] .caja-servicio .caja-pestanas .q-tab--active { color: var(--text-primary); background: var(--bg-hover); }
[data-layout-mode="dark"] .caja-servicio .caja-pestanas .q-tab__indicator { color: var(--text-primary); height: 3px; }
[data-layout-mode="dark"] .caja-servicio .text-grey-7,
[data-layout-mode="dark"] .caja-servicio .text-grey-8 { color: var(--text-secondary) !important; }
/* Botones sin relleno: el azul de marca se pierde sobre el fondo oscuro. */
[data-layout-mode="dark"] .caja-servicio .q-btn--outline.text-primary,
[data-layout-mode="dark"] .caja-servicio .q-btn--flat.text-primary,
[data-layout-mode="dark"] .caja-servicio .q-page a { color: var(--info) !important; }
[data-layout-mode="dark"] .caja-servicio .caja-info-tabla th,
[data-layout-mode="dark"] .caja-servicio .caja-info-tabla td { color: var(--text-primary); border-bottom-color: var(--border-default); }
[data-layout-mode="dark"] .caja-servicio .caja-info-tabla td.text-grey-7 { color: var(--text-secondary) !important; }
[data-layout-mode="dark"] .caja-servicio .q-table th,
[data-layout-mode="dark"] .caja-servicio .q-table td { color: var(--text-primary); }
[data-layout-mode="dark"] .caja-servicio .zona-tarjeta { background: var(--bg-hover); color: var(--text-primary); }
[data-layout-mode="dark"] .caja-servicio .caja-cliente-resaltado,
[data-layout-mode="dark"] .caja-servicio .caja-cliente-resaltado td { background: #4a3d00; color: #fff; }
/* El lienzo de la charola sigue como papel claro (igual que el plano): los hilos negros o cafés se perderían en oscuro. */
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo { background-color: #fff; }
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo *:not(#_) { color: #212529 !important; } /* #_ gana a la regla global de span en oscuro */
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo .tarjeta-entrada,
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo .hueco-splitter,
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo .hueco-cliente { background-color: #fff !important; }
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo .tarjeta-entrada .cab { background-color: #eceff1 !important; }
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo .tarjeta-entrada .buffer { background-color: #fafafa !important; }
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo .tarjeta-entrada .hilo { background-color: transparent !important; }
[data-layout-mode="dark"] .caja-servicio .caja-tab-charola .lienzo .tarjeta-entrada .estado.e-corte:not(#_) { color: #c62828 !important; }
/* Campos del Presupuesto y de los diálogos de la charola (estos van fuera de la ventana: clase propia). */
[data-layout-mode="dark"] .caja-servicio .q-page .q-field__label,
[data-layout-mode="dark"] .caja-servicio .q-page .q-field__messages,
[data-layout-mode="dark"] .caja-servicio .q-page .q-field__native,
[data-layout-mode="dark"] .caja-servicio .q-page .q-field__input,
[data-layout-mode="dark"] .caja-servicio-dlg .q-field__label,
[data-layout-mode="dark"] .caja-servicio-dlg .q-field__native,
[data-layout-mode="dark"] .caja-servicio-dlg .q-field__input,
[data-layout-mode="dark"] .caja-servicio-dlg .q-field__append { color: var(--text-secondary) !important; }
[data-layout-mode="dark"] .caja-servicio .q-page .q-field--outlined .q-field__control:before,
[data-layout-mode="dark"] .caja-servicio-dlg .q-field--outlined .q-field__control:before { border-color: rgba(255, 255, 255, 0.35); }
[data-layout-mode="dark"] .caja-servicio-dlg .text-negative { color: var(--danger) !important; }
</style>
