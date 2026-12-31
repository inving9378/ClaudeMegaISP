// #3432: primero, para que window.Quasar sea la copia de app.js antes de que corra cualquier otro módulo.
import Quasar from "./quasarGlobal";
require("./bootstrap");

// Fix 2026-06-04: el bundle viejo del tema Minia controlaba .right-bar-enabled.
// Al eliminarlo, la clase puede quedar atascada en body activando un overlay z-index 9998.
document.addEventListener('DOMContentLoaded', () => {
    document.body.classList.remove('right-bar-enabled');
});

import { createApp } from "vue";
import store from "./store";
import { componentesRaiz, registrarGlobales } from "./registro";
import { HelpFloat, IaChatFloat, JarvisBurbuja, MegaVozTelefono } from "./registro/flotantes";
import hasPermission from "./directives/hasPermission";
import QTableResizable from "./directives/QTableResizable";

import Datatable from "./components/base/shared/Datatable";

import Message from "./shared/Message";
import Breadcrumb from "./components/base/shared/Breadcrumb";

//Topbar
import NotificationTopbar from "./shared/NotificationTopbar";
import NotificationBell from "./shared/NotificationBell";
import ConciliacionBell from "./shared/ConciliacionBell";
import TorreCompuertas from "./shared/TorreCompuertas";
import ModeVisualBody from "./shared/ModeVisualBody";

//utils
import MessageResponse from "./components/base/utils/MessageResponse";

// #3431: las gráficas ya no van en app.js; <apexchart> sigue global y baja su archivo al usarse.
import { Apexchart } from "./helpers/graficas";

//Importar componentes quasar
import {
    QBtn,
    QInput,
    QDialog,
    QCard,
    QSpace,
    QCardSection,
    Dialog,
    QImg,
    QFile,
    QAvatar,
    QBtnGroup,
    QEditor,
    QIcon,
    QItem,
    QItemSection,
    QList,
    QBtnDropdown,
    QTable,
    QSelect,
    QTd,
    QTr,
    QTh,
    QPagination,
    QCheckbox,
    QRating,
    QBadge,
    QItemLabel,
    QToggle,
    QPage,
    QLayout,
    QPageContainer,
    QSeparator,
    QHeader,
    QBar,
    QMenu,
    QTab,
    QTabs,
    QTabPanel,
    QTabPanels,
    QOptionGroup,
    QBtnToggle,
    QColor,
    QPopupProxy,
    QScrollArea,
    QToolbar,
    QToolbarTitle,
    QTooltip,
    QForm,
    QCardActions,
    QExpansionItem,
    QChip,
    QDate,
    QInnerLoading,
    QSpinnerFacebook,
    QTree,
    QSplitter,
    QSlider,
    QVirtualScroll,
    useQuasar,
    Screen,
    QBanner,
    QDrawer,
    QFooter,
    QPageSticky,
    QPageScroller,
    LocalStorage,
    QField,
    QLinearProgress,
    QSkeleton,
    QMarkupTable,
    QRadio,
    QSpinner,
    QSpinnerIos,
    QStepper,
    QStep,
    QUploader,
    QPopupEdit,
    ClosePopup,
} from "./../../public/plugins/quasar/js/quasar.umd.prod";

// Documentation
import DocumentationTreeMenu from "./components/module/adminstration/documentation/DocumentationTreeMenu.vue";

import * as adjuntoIngreso from "./components/module/inventory/ficha_articulo/helper/adjuntoIngreso.js"; // #2619

function createMainApp() {
const app = createApp({
    components: {
        NotificationTopbar,
        ModeVisualBody,
        Datatable,
        Message,
        Breadcrumb,
        'help-float': HelpFloat,
        MessageResponse,
        DocumentationTreeMenu,
        // Pantallas de cada módulo: resources/js/registro/ (se descargan bajo demanda).
        ...componentesRaiz,
    },
});

app.use(Quasar, {
    components: [
        QBtn,
        QInput,
        QDialog,
        QCard,
        QSpace,
        QCardSection,
        QImg,
        QFile,
        QAvatar,
        QBtnGroup,
        QEditor,
        QIcon,
        QItem,
        QItemSection,
        QList,
        QBtnDropdown,
        QTable,
        QSelect,
        QTd,
        QTr,
        QTh,
        QPagination,
        QCheckbox,
        QRating,
        QBadge,
        QItemLabel,
        QToggle,
        QPage,
        QLayout,
        QPageContainer,
        QSeparator,
        QHeader,
        QBar,
        QMenu,
        QTab,
        QTabs,
        QTabPanel,
        QTabPanels,
        QOptionGroup,
        QBtnToggle,
        QColor,
        QPopupProxy,
        // #1331 — la capacidad del rack se edita con q-popup-edit; sin registrarlo, su slot se dibuja
        // sin scope y el render del site truena (pantalla oscurecida que no se quita).
        QPopupEdit,
        QScrollArea,
        QToolbar,
        QToolbarTitle,
        QTooltip,
        QForm,
        QCardActions,
        QExpansionItem,
        QChip,
        QDate,
        QInnerLoading,
        QSpinnerFacebook,
        QTree,
        QSplitter,
        QSlider,
        QVirtualScroll,
        Dialog,
        useQuasar,
        Screen,
        QBanner,
        QDrawer,
        QFooter,
        QPageSticky,
        QPageScroller,
        LocalStorage,
        QField,
        QLinearProgress,
        QSkeleton,
        QMarkupTable,
        QRadio,
        QSpinner,
        QSpinnerIos,
        QStepper,
        QStep,
        QUploader,
    ],
});
app.directive("hasPermission", hasPermission);
app.directive("close-popup", ClosePopup);
app.directive("table-resizable", QTableResizable);

// Globales de cada módulo (resources/js/registro/, export `globales`): los usa otro componente por
// dentro, no la página. Las pestañas de las fichas de cliente y de CRM (roadmap #5, item #963) TIENEN
// que ser globales: ClientCrud/CrmCrud las resuelven con <component :is> y consultan
// appContext.components para montar solo las que existen; el nombre debe coincidir EXACTO con
// `client_tab.component` / `crm_tab` del module.json.
registrarGlobales(app);
require("./components/module/marketing/registrar").default(app); // Marketing IA: kit + pantallas nuevas (Fase 0+)
app.component("apexchart", Apexchart);

app.use(store);
app.mount("#init-vue");
window.__megaVueApp = app;
return app;
}

window.createMainApp = createMainApp;
// #2619: la pantalla Blade «Registrar ingreso» de proveedor reusa las reglas del archivo de #2605 (tipo, 10 MB, texto de error, icono).
window.InvAdjuntoIngreso = adjuntoIngreso;

store
    .dispatch("fetchPermissions")
    .then(() => {
        createMainApp();
        // #2575: aviso de "Vue ya montó #init-vue" para los scripts de vista en
        // @push('scripts-spa'), que en carga directa corren antes del montaje.
        window.__vueMontado = true;
        document.dispatchEvent(new Event('megaisp:vue-montado'));

        const topbarEl = document.querySelector('#topbar-vue-root');
        if (topbarEl) {
            const topbarApp = createApp({});
            topbarApp.use(Quasar, {
                components: [
                    QCard, QCardSection, QCardActions,
                    QBtn, QIcon,
                    QItem, QItemSection, QItemLabel,
                    QList, QSeparator, QTooltip, QBadge,
                ],
            });
            topbarApp.use(store);
            topbarApp.directive('hasPermission', hasPermission);
            topbarApp.component('notification-topbar', NotificationTopbar);
            topbarApp.component('notification-bell', NotificationBell);
            topbarApp.component('conciliacion-bell', ConciliacionBell);
            topbarApp.component('torre-compuertas', TorreCompuertas);
            topbarApp.component('mode-visual-body', ModeVisualBody);
            topbarApp.component('documentation-tree-menu', DocumentationTreeMenu);
            topbarApp.mount('#topbar-vue-root');
        }

        const helpFloatEl = document.querySelector('#help-float-root');
        if (helpFloatEl) {
            const helpFloatApp = createApp({});
            helpFloatApp.use(store);
            helpFloatApp.component('help-float', HelpFloat);
            helpFloatApp.mount('#help-float-root');
        }

        const iaChatFloatEl = document.querySelector('#ia-chat-float-root');
        if (iaChatFloatEl) {
            const iaChatFloatApp = createApp({});
            iaChatFloatApp.use(store);
            iaChatFloatApp.component('ia-chat-float', IaChatFloat);
            iaChatFloatApp.mount('#ia-chat-float-root');
        }

        // #651 — LA CARA DE JARVIS. App propia y montaje propio, igual que la burbuja anterior:
        // vive fuera de #init-vue para estar en todas las pantallas, incluidas las que no montan
        // la SPA. No comparte nada con `ia-chat-float` — son dos cosas distintas y una está apagada.
        const jarvisEl = document.querySelector('#jarvis-burbuja-root');
        if (jarvisEl) {
            const jarvisApp = createApp({});
            jarvisApp.component('jarvis-burbuja', JarvisBurbuja);
            jarvisApp.mount('#jarvis-burbuja-root');
        }

        // MegaVoz Fase 2 — mini-teléfono WebRTC. App propia y montaje propio, fuera
        // de #init-vue, mismo patrón que jarvis-burbuja: sobrevive a spa-nav para
        // que una llamada activa no se corte al navegar a otra pantalla.
        const telefonoEl = document.querySelector('#megavoz-telefono-root');
        if (telefonoEl) {
            const telefonoApp = createApp({});
            telefonoApp.component('megavoz-telefono', MegaVozTelefono);
            telefonoApp.mount('#megavoz-telefono-root');
        }
    })
    .catch((error) => {
        console.error("Error:", error);
    });

import './spa-nav';
