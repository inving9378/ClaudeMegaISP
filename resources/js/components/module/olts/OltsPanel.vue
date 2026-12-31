<template>
    <q-tabs
        v-model="tab"
        dense
        no-caps
        inline-label
        class="olt-ui bg-grey-3 text-grey-7"
        :class="{ 'olt-oscuro': darkMode }"
        active-color="primary"
        indicator-color="primary"
        align="justify"
        content-class="no-gutter-x width-auto"
        @update:model-value="
            (tab) => {
                currentOlt = null;
                filters = {};
                setActiveTab('tab-olt-panel', tab);
            }
        "
    >
        <q-tab name="dashboard" label="Dashboard" />
        <q-tab name="unconfigured" label="ONUs desconfiguradas" />
        <q-tab name="configured" label="ONUs configuradas" />
        <q-tab name="graphic" label="Gráficos" />
        <q-tab name="diagnostics" label="Diagnósticos" />
        <q-tab name="settings" label="Configuración" />
    </q-tabs>

    <q-separator />

    <q-tab-panels v-model="tab" animated>
        <q-tab-panel
            name="dashboard"
            :class="dashboardNuevo ? ['olt-ui', 'olt-panel', { 'olt-oscuro': darkMode }] : null"
        >
            <component
                :is="dashboardNuevo ? TableroOlt : DashboardPanel"
                @change-tab="onChangeTab"
                @change-olt="(o) => (currentOlt = o)"
            />
        </q-tab-panel>
        <q-tab-panel
            name="unconfigured"
            :class="desconfiguradasNuevas ? ['olt-ui', 'olt-panel', { 'olt-oscuro': darkMode }] : null"
        >
            <olt-unconfigured-onus
                :olt="currentOlt"
                :has-permission="hasPermission"
                :copia-local="desconfiguradasNuevas"
            />
        </q-tab-panel>
        <q-tab-panel
            name="configured"
            :class="onusNuevas ? ['olt-ui', 'olt-panel', { 'olt-oscuro': darkMode }] : null"
        >
            <onus-configuradas
                v-if="onusNuevas"
                :default-filters="filters"
                :has-permission="hasPermission"
            />
            <olt-onus
                v-else
                :default-filters="filters"
                :has-permission="hasPermission"
            />
        </q-tab-panel>
        <q-tab-panel name="graphic" :class="['olt-ui', 'olt-panel', { 'olt-oscuro': darkMode }]">
            <graficos-olt v-if="tab === 'graphic'" />
        </q-tab-panel>
        <q-tab-panel
            name="diagnostics"
            :class="diagnosticosNuevos ? ['olt-ui', 'olt-panel', { 'olt-oscuro': darkMode }] : null"
        >
            <onus-configuradas
                v-if="diagnosticosNuevos"
                diagnostico
                :default-filters="filters"
                :has-permission="hasPermission"
            />
            <olt-diagnostics
                v-else
                :default-filters="filters"
                :has-permission="hasPermission"
            />
        </q-tab-panel>
        <q-tab-panel
            name="settings"
            style="padding: 0"
            :class="configuracionNueva ? ['olt-ui', 'olt-panel', { 'olt-oscuro': darkMode }] : null"
        >
            <settings-panel
                :has-permission="hasPermission"
                :nuevo="configuracionNueva"
            />
        </q-tab-panel>
    </q-tab-panels>
</template>

<script setup>
import { onMounted, reactive, ref, watch } from "vue";
import DashboardPanel from "./components/dashboard/DashboardPanel.vue";
import TableroOlt from "./tablero/TableroOlt.vue";
import GraficosOlt from "./tablero/GraficosOlt.vue";
import OltUnconfiguredOnus from "./components/OltUnconfiguredOnus.vue";
import OltOnus from "./components/OltOnus.vue";
import OnusConfiguradas from "./onus/OnusConfiguradas.vue";
import OltDiagnostics from "./components/OltDiagnostics.vue";
import SettingsPanel from "./components/settings/SettingsPanel.vue";
import { darkMode, setActiveTab } from "../../../hook/appConfig";
import "./ui/tema.css";
import Permission from "../../../helpers/Permission";
import { allViewHasPermission } from "../../../helpers/Request";

defineOptions({
    name: "OltsPanel",
});

defineProps({
    // config('olts.pantalla_onus_nueva'): en false vuelve la pantalla anterior.
    onusNuevas: { type: Boolean, default: true },
    // config('olts.dashboard_nuevo'): en false vuelve el Dashboard anterior.
    dashboardNuevo: { type: Boolean, default: true },
    // config('olts.diagnosticos_nuevos'): en false vuelve la pestaña Diagnósticos anterior.
    diagnosticosNuevos: { type: Boolean, default: true },
    // config('olts.desconfiguradas_nuevas'): en false vuelve la lectura anterior de ONUs desconfiguradas.
    desconfiguradasNuevas: { type: Boolean, default: true },
    // config('olts.configuracion_nueva'): en false vuelve la Configuración anterior.
    configuracionNueva: { type: Boolean, default: true },
});

const hasPermission = reactive({
    data: new Permission({}),
});

const tab = ref(localStorage.getItem("tab-olt-panel") || "dashboard");
const filters = ref({});
const currentOlt = ref(null);

const onChangeTab = (t, f) => {
    filters.value = f ?? {};
    if (currentOlt.value) {
        filters.value["olt_id"] = currentOlt.value;
    }
    tab.value = t;
};

onMounted(async () => {
    hasPermission.data = new Permission(await allViewHasPermission());
});

watch(currentOlt, (n) => {
    if (n) {
        filters.value["olt_id"] = n;
    } else {
        delete filters.value["olt_id"];
    }
});
</script>
