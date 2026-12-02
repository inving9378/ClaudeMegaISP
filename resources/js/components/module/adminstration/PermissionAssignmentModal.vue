<template>
    <modal
        :show="props.showModal"
        :size="'lg'"
        @update:show="updateShow"
        :title="'Modificar permisos de ' + props.entityName"
    >
        <template #body>
            <!-- Reforma de permisos B3: badge informativo + botón agregar/quitar todos -->
            <div
                class="d-flex justify-content-between align-items-center flex-wrap mb-2"
            >
                <span class="badge bg-info text-dark">
                    <i class="fas fa-user-shield me-1"></i>Asignación solo por rol
                </span>
                <button
                    class="btn btn-primary btn-sm"
                    @click="addAll = !addAll"
                >
                    {{ textButtonAll }}
                </button>
            </div>
            <div
                v-if="props.entityType === 'role' && catalogFailed"
                class="alert alert-warning py-2 small mb-2"
            >
                No se pudo cargar la pestaña «Otros / Sin categorizar». Puedes guardar lo
                demás: los permisos de esa pestaña se quedan como están.
            </div>

            <!-- 2-dic-2026 (Irving): tres secciones: el sistema web, el portal del colaborador y la app de campo. -->
            <div class="btn-group w-100 mb-3 perm-secciones" role="group" aria-label="Sección de permisos">
                <button type="button" class="btn" :class="seccion === 'web' ? 'btn-primary' : 'btn-outline-primary'" @click="seccion = 'web'">
                    <i class="fas fa-desktop me-1"></i>Sistema web <span class="badge bg-light text-dark ms-1">{{ panelCount }}</span>
                </button>
                <button type="button" class="btn" :class="seccion === 'portal' ? 'btn-primary' : 'btn-outline-primary'" @click="seccion = 'portal'">
                    <i class="fas fa-users me-1"></i>Portal del colaborador <span class="badge bg-light text-dark ms-1">{{ portalCount }}</span>
                </button>
                <button type="button" class="btn" :class="seccion === 'app' ? 'btn-primary' : 'btn-outline-primary'" @click="seccion = 'app'">
                    <i class="fas fa-mobile-alt me-1"></i>App de campo (APK) <span class="badge bg-light text-dark ms-1">{{ appCount }}</span>
                </button>
            </div>
            <div class="row g-3 perm-two-col">
                <!-- ===================== SECCIÓN: SISTEMA WEB ===================== -->
                <div v-show="seccion === 'web'" class="col-12 perm-col">
                    <h5 class="perm-col-title">
                        <i class="fas fa-desktop me-2"></i>Sistema web, por módulo
                    </h5>
                    <div class="row p-2">
                        <div class="col-md-3">
                            <div
                                class="nav flex-column nav-pills"
                                role="tablist"
                                id="v-pills-tab"
                                aria-orientation="vertical"
                                data-spa-skip
                            >
                                <a
                                    v-for="tab in tabsWeb"
                                    :key="tab.ref"
                                    :class="[
                                        'nav-link mb-2',
                                        { active: tab.active },
                                    ]"
                                    data-bs-toggle="pill"
                                    :href="`#v-pills-${tab.ref}`"
                                    role="tab"
                                >
                                    {{ tab.title }}
                                </a>
                            </div>
                        </div>
                        <div class="col-md-9">
                            <div
                                class="tab-content text-muted mt-4 mt-md-0"
                                id="v-pills-tabContent"
                            >
                                <div
                                    v-for="tab in tabsWeb"
                                    :key="tab.ref"
                                    :class="[
                                        'tab-pane fade',
                                        { 'show active': tab.active },
                                    ]"
                                    :id="`v-pills-${tab.ref}`"
                                    role="tabpanel"
                                >
                                    <h4 class="text-center">{{ tab.title }}</h4>

                                    <div
                                        class="accordion"
                                        :id="`accordion-${tab.ref}`"
                                    >
                                        <div
                                            v-for="(accordion, index) in accordions[
                                                tab.ref
                                            ]"
                                            :key="index"
                                            class="accordion-item"
                                        >
                                            <h2
                                                class="accordion-header"
                                                :id="`heading-${tab.ref}-${index}`"
                                            >
                                                <button
                                                    class="accordion-button"
                                                    type="button"
                                                    data-bs-toggle="collapse"
                                                    :data-bs-target="`#collapse-${tab.ref}-${index}`"
                                                    aria-expanded="true"
                                                    :aria-controls="`collapse-${tab.ref}-${index}`"
                                                >
                                                    {{ accordion.title }}
                                                </button>
                                            </h2>
                                            <div
                                                :id="`collapse-${tab.ref}-${index}`"
                                                class="accordion-collapse collapse show"
                                                :aria-labelledby="`heading-${tab.ref}-${index}`"
                                                :data-bs-parent="`#accordion-${tab.ref}`"
                                            >
                                                <div class="accordion-body">
                                                    <template
                                                        v-if="
                                                            tab.ref ===
                                                            'promotions'
                                                        "
                                                    >
                                                        <div
                                                            class="form-check form-switch form-switch-md mx-3 mb-3"
                                                            v-for="perm in allPromotions.filter(
                                                                (p) =>
                                                                    p.code ===
                                                                    accordion.filter
                                                            )"
                                                            :key="perm.id"
                                                        >
                                                            <input
                                                                class="form-check-input"
                                                                type="checkbox"
                                                                :id="`flexSwitchCheckDefault-${perm.id}`"
                                                                v-model="perm.value"
                                                            />
                                                            <label
                                                                class="form-check-label"
                                                                :for="`flexSwitchCheckDefault-${perm.id}`"
                                                            >
                                                                {{
                                                                    perm
                                                                        .promotionable
                                                                        .name
                                                                }}
                                                            </label>
                                                        </div>
                                                    </template>
                                                    <template v-else>
                                                        <div
                                                            class="form-check form-switch form-switch-md mb-3"
                                                            :class="perm.depend ? 'perm-child' : 'mx-3'"
                                                            v-for="perm in fieldsJson[
                                                                tab.ref
                                                            ].filter(
                                                                (p) =>
                                                                    (p.field ===
                                                                        accordion.filter ||
                                                                        p.depend ===
                                                                            accordion.filter) &&
                                                                    contextOf(
                                                                        p.field
                                                                    ) !==
                                                                        'portal'
                                                            )"
                                                            :key="perm.field"
                                                            :title="perm.description || ''"
                                                        >
                                                            <input
                                                                class="form-check-input"
                                                                type="checkbox"
                                                                :id="`flexSwitchCheckDefault-${perm.field}`"
                                                                v-model="perm.value"
                                                            />
                                                            <label
                                                                class="form-check-label"
                                                                :for="`flexSwitchCheckDefault-${perm.field}`"
                                                            >
                                                                {{ perm.label }}
                                                            </label>
                                                            <div
                                                                v-if="perm.description"
                                                                class="small text-muted perm-description"
                                                            >
                                                                {{ perm.description }}
                                                            </div>
                                                            <select
                                                                v-if="isRoleScopeable(perm.field)"
                                                                v-model="perm.scope"
                                                                class="form-select form-select-sm perm-scope-select ms-2"
                                                                :aria-label="`Alcance de ${perm.label}`"
                                                            >
                                                                <option value="todos">
                                                                    Todos
                                                                </option>
                                                                <option value="propios">
                                                                    Propios
                                                                </option>
                                                            </select>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ===================== SECCIÓN: PORTAL DEL COLABORADOR ===================== -->
                <div v-show="seccion === 'portal'" class="col-12 perm-col">
                    <h5 class="perm-col-title">
                        <i class="fas fa-users me-2"></i>Portal del colaborador
                    </h5>
                    <p class="text-muted small mb-2">
                        Lo que cada persona ve de sí misma en «Mi espacio» (su ficha, asistencia, documentos, pagos…).
                    </p>
                    <div
                        v-if="!portalGroups.length"
                        class="text-muted small p-2"
                    >
                        Sin permisos de portal en el catálogo.
                    </div>
                    <div
                        v-for="grp in portalGroups"
                        :key="grp.title"
                        class="mb-3"
                    >
                        <div
                            class="fw-bold small text-uppercase text-muted mb-1"
                        >
                            {{ grp.title }}
                        </div>
                        <div
                            class="form-check form-switch form-switch-md mx-2 mb-2"
                            v-for="perm in grp.perms"
                            :key="perm.field"
                        >
                            <input
                                class="form-check-input"
                                type="checkbox"
                                :id="`portal-${perm.field}`"
                                v-model="perm.value"
                            />
                            <label
                                class="form-check-label"
                                :for="`portal-${perm.field}`"
                            >
                                {{ perm.label }}
                            </label>
                            <div v-if="perm.description" class="small text-muted perm-description">
                                {{ perm.description }}
                            </div>
                        </div>
                    </div>
                </div>
                <!-- ===================== SECCIÓN: APP DE CAMPO (APK) ===================== -->
                <div v-show="seccion === 'app'" class="col-12 perm-col">
                    <h5 class="perm-col-title">
                        <i class="fas fa-mobile-alt me-2"></i>App de campo (APK)
                    </h5>
                    <p class="text-muted small mb-2">
                        Qué puede hacer en la app de campo. Lo que ya le da su puesto (técnico, planta externa) no hace
                        falta marcarlo aquí: esto solo suma.
                    </p>
                    <div
                        class="form-check form-switch form-switch-md mx-2 mb-3"
                        v-for="perm in (fieldsJson.app || [])"
                        :key="`app-${perm.field}`"
                    >
                        <input
                            class="form-check-input"
                            type="checkbox"
                            :id="`app-${perm.field}`"
                            v-model="perm.value"
                        />
                        <label class="form-check-label" :for="`app-${perm.field}`">
                            {{ perm.label }}
                        </label>
                    </div>
                </div>
            </div>
        </template>
        <template #footer>
            <div class="me-auto small text-muted perm-counter">
                <strong>{{ panelCount }}</strong> web ·
                <strong>{{ portalCount }}</strong> portal ·
                <strong>{{ appCount }}</strong> app
            </div>
            <button
                class="btn btn-primary"
                :disabled="!canSave || saving"
                @click="updatePermissions"
            >
                {{ canSave ? "Guardar" : "Cargando…" }}
            </button>
        </template>
    </modal>
</template>

<script setup>
/**
 * Modal compartido de asignación de permisos (#114).
 *
 * Dedup de PermissionUser.vue + PermissionRole.vue. Parametrizado por
 * entityType ('user' | 'role'). El BACKEND queda intacto: cada tipo usa su
 * propio endpoint load/save (user=permisos directos; role=cascade multi-rol),
 * con payloads idénticos a los modales originales. Las promociones son solo
 * para 'user'.
 *
 * Reforma de permisos B3: la vista se divide en DOS COLUMNAS por `context`
 * (Panel administrador | Portal colaborador). La lógica de carga/guardado NO
 * cambia — solo la presentación: los checkboxes de ambas columnas se enlazan a
 * los MISMOS objetos de fieldsJson, así que preparePermissionsData los recoge
 * igual. El split se hace por el `context` que devuelve el catálogo.
 */
import { watch, ref, computed, onMounted } from "vue";
import {
    fieldsJson as importedFieldsJson,
    accordions,
    extraModuleTabs,
    buildModuleTabs,
    MODULOS_NUEVOS,
    moduloDePermiso,
} from "./rol/helper/constants.js";
import {
    getPermissionsCatalog,
    getPermissionsForRole,
    updatePermissionByRole,
} from "./rol/helper/request";
import {
    getPermissionsForUser,
    updatePermissionByUser,
} from "./user/helper/request";
import Swal from "sweetalert2";
import Modal from "../../../shared/ModalSimple.vue";

const props = defineProps({
    entityType: {
        type: String,
        required: true, // 'user' | 'role'
    },
    entityId: {
        type: Number,
        default: 0,
    },
    entityName: {
        type: String,
        required: true,
    },
    showModal: {
        type: Boolean,
        required: true,
    },
});

const emit = defineEmits(["update:showModal"]);

// Las promociones existen solo para usuarios (idéntico a PermissionUser original).
const hasPromotions = computed(() => props.entityType === "user");

const baseTabs = [
    { ref: "dashboard", active: true, title: "Dashboard" },
    { ref: "plan", active: false, title: "Planes" },
    { ref: "crm", active: false, title: "Clientes potenciales" },
    { ref: "client", active: false, title: "Clientes" },
    { ref: "seller", active: false, title: "Vendedores" },
    { ref: "ticket", active: false, title: "Tickets" },
    { ref: "finance", active: false, title: "Finanzas" },
    { ref: "maps", active: false, title: "Mapas" },
    { ref: "olts", active: false, title: "OLTs" },
    { ref: "scheduling", active: false, title: "Actividades Programadas" },
    { ref: "network", active: false, title: "Gestión de red" },
    { ref: "inventory", active: false, title: "Inventario" },
    { ref: "administration", active: false, title: "Administración" },
    { ref: "configuration", active: false, title: "Configuración" },
    { ref: "message", active: false, title: "Mensajes" },
];

// Orden idéntico a los originales: user inserta "promotions" entre message y releases.
const tabs = ref([
    ...baseTabs,
    ...(hasPromotions.value
        ? [{ ref: "promotions", active: false, title: "Promociones" }]
        : []),
    { ref: "releases", active: false, title: "Actualizaciones" },
    ...extraModuleTabs.map((t) => ({ ...t, active: false })),
]);

const fieldsJson = ref(importedFieldsJson);

// 2-dic-2026: sección visible (web | portal | app) y las pestañas de la web (la de la app va en su sección).
const seccion = ref("web");
const tabsWeb = computed(() => tabs.value.filter((t) => t.ref !== "app"));
const permissions = ref([]);
const allPromotions = ref([]);
const avaiablesPromotions = ref([]);

// Reforma B3: mapa nombre_permiso => 'panel' | 'portal' (del catálogo).
const contextByName = ref({});
const contextOf = (name) =>
    contextByName.value[name] === "portal" ? "portal" : "panel";

// Item #866 (Fase C): mapa nombre_permiso => criterio_propios para los permisos
// declarados en `permission_scopes` (#851 Fase A). Solo estos muestran el selector
// Propios/Todos, y solo en el editor de ROL (el alcance se persiste por rol, #865).
const scopeableByName = ref({});
const isRoleScopeable = (name) =>
    props.entityType === "role" &&
    Object.prototype.hasOwnProperty.call(scopeableByName.value, name);

// Alcance vigente del rol cargado (nombre_permiso => 'propios'); ausente = 'todos'.
const roleScopes = ref({});

// Fija perm.scope ('propios'/'todos') en cada field scopeable de fieldsJson, a
// partir de roleScopes. Se llama tras cargar el catálogo y tras cargar el rol
// (el orden de resolución de ambas peticiones no está garantizado).
const applyScopes = () => {
    if (props.entityType !== "role") return;
    for (const tab in fieldsJson.value) {
        fieldsJson.value[tab].forEach((field) => {
            if (
                Object.prototype.hasOwnProperty.call(
                    scopeableByName.value,
                    field.field
                )
            ) {
                field.scope = roleScopes.value[field.field]
                    ? "propios"
                    : "todos";
            }
        });
    }
};

// Columna derecha: permisos de context 'portal', agrupados por prefijo de módulo.
const portalGroups = computed(() => {
    const groups = {};
    for (const tab in fieldsJson.value) {
        fieldsJson.value[tab].forEach((f) => {
            if (contextOf(f.field) !== "portal") return;
            const prefix = f.field.includes(".")
                ? f.field.split(".")[0]
                : f.field.split("_")[0];
            const titulo = moduloDePermiso(f.field);
            (groups[titulo] = groups[titulo] || []).push(f);
        });
    }
    return Object.keys(groups)
        .sort()
        .map((k) => ({ title: k, perms: groups[k] }));
});

// Contadores del footer ("X admin · Y colaborador"): permisos ACTIVOS por contexto.
const countChecked = (ctx) => {
    let n = 0;
    for (const tab in fieldsJson.value) {
        if (ctx === "panel" && tab === "app") continue; // la app tiene su sección
        fieldsJson.value[tab].forEach((f) => {
            if (f.value && contextOf(f.field) === ctx) n++;
        });
    }
    return n;
};
const panelCount = computed(() => countChecked("panel"));
const portalCount = computed(() => countChecked("portal"));
const appCount = computed(() => (fieldsJson.value.app || []).filter((f) => f.value).length);

// 2026-11-02: los permisos se vuelven a pedir cada vez que se abre la ventana (antes solo al
// cambiar de rol, y reabrir el mismo mostraba lo de la vez anterior). Hasta tenerlos no se
// puede guardar: con la carga a medias, las casillas no reflejan el rol y guardar le quitaría
// lo que no salió marcado.
const loadedFor = ref(0);
const saving = ref(false);
const catalogFailed = ref(false);
const canSave = computed(
    () => !!props.entityId && loadedFor.value === props.entityId
);
let loadSeq = 0;

const getPermissions = async () => {
    const seq = ++loadSeq;
    loadedFor.value = 0;
    try {
        if (props.entityType === "user") {
            const response = await getPermissionsForUser(props.entityId);
            if (seq !== loadSeq) return;
            permissions.value = response.permissions;
            allPromotions.value = response.all_promotions;
            avaiablesPromotions.value = response.avaiables_promotions;
        } else {
            const response = await getPermissionsForRole(props.entityId);
            if (seq !== loadSeq) return;
            permissions.value = response.permissions;
            roleScopes.value = response.scopes || {};
        }
        applyPermissions();
        applyScopes();
        loadedFor.value = props.entityId;
    } catch (error) {
        console.log(error);
    }
};

watch(
    () => [props.showModal, props.entityId],
    ([show, id]) => {
        if (show && id) {
            getPermissions();
            if (catalogFailed.value) loadCatalog();
        }
    },
    { immediate: true }
);

/**
 * Recorre los campos una sola vez (versión robusta del PermissionUser original):
 * fija value=true/false según el Set de permisos. Para roles el resultado es
 * idéntico (checked sii el permiso está en la lista). Promociones solo en user.
 */
const applyPermissions = () => {
    const permSet = new Set(permissions.value);
    for (const tab in fieldsJson.value) {
        fieldsJson.value[tab].forEach((field) => {
            field.value = permSet.has(field.field);
        });
    }
    if (hasPromotions.value) {
        const avaiables = avaiablesPromotions.value.map((p) => p.id);
        allPromotions.value.forEach((p) => {
            p.value = avaiables.includes(p.id);
        });
    }
};

// Pestaña dinámica "Otros": expone cualquier permiso de BD no curado (item #71)
const loadCatalog = async () => {
    const { permissions: catalog, contexts, descriptions, scopeable, failed } =
        await getPermissionsCatalog();
    catalogFailed.value = !!failed;
    if (failed) return;
    contextByName.value = contexts || {};
    scopeableByName.value = scopeable || {};
    // 2-dic-2026: los permisos no curados van a su módulo (pestaña existente o nueva); «Otros», solo lo que no tiene.
    const porModulo = buildModuleTabs(catalog, descriptions, contexts);
    const nuevas = [];
    for (const [ref, { fields, accordions: accs }] of Object.entries(porModulo)) {
        const existente = ref !== "otros" && !MODULOS_NUEVOS[ref] && fieldsJson.value[ref];
        if (existente) {
            // Se suman sin repetir (el catálogo se vuelve a cargar al abrir otra vez la ventana).
            const ya = new Set(fieldsJson.value[ref].map((f) => f.field));
            fieldsJson.value[ref].push(...fields.filter((f) => !ya.has(f.field)));
            const acc = accordions.value[ref] || (accordions.value[ref] = []);
            accs.forEach((a) => { if (!acc.some((x) => x.filter === a.filter)) acc.push(a); });
            continue;
        }
        fieldsJson.value[ref] = fields;
        accordions.value[ref] = accs;
        if (!tabs.value.some((t) => t.ref === ref)) {
            nuevas.push({ ref, active: false, title: ref === "otros" ? "Otros / Sin categorizar" : MODULOS_NUEVOS[ref] || ref });
        }
    }
    nuevas.sort((a, b) => (a.ref === "otros") - (b.ref === "otros") || a.title.localeCompare(b.title, "es"));
    tabs.value.push(...nuevas);
    if (permissions.value.length) applyPermissions();
    applyScopes();
};

onMounted(loadCatalog);

const preparePermissionsData = () => {
    let permissionsData = [];
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => {
            if (field.value) {
                permissionsData.push(field.field);
            }
        });
    }
    return permissionsData;
};

// Item #866 (Fase C): nombre_permiso => 'propios' solo para los que el admin
// eligió así. El backend asume 'todos' para cualquier permiso ausente aquí.
const prepareScopesData = () => {
    const scopesData = {};
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => {
            if (field.scope === "propios") {
                scopesData[field.field] = "propios";
            }
        });
    }
    return scopesData;
};

// Todos los permisos que muestra la ventana: el servidor solo quita de estos
// (PermissionController::update), así lo que no llegó a cargarse se queda como está.
const prepareShownData = () => {
    const shown = [];
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => shown.push(field.field));
    }
    return shown;
};

const escapeHtml = (text) =>
    String(text).replace(
        /[&<>"']/g,
        (c) =>
            ({
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                '"': "&quot;",
                "'": "&#39;",
            }[c])
    );

// 2026-11-02: antes de quitarle permisos al rol se dice cuáles y se pide confirmarlo.
const confirmRemovals = async (checkedNames, shownNames) => {
    const checked = new Set(checkedNames);
    const shown = new Set(shownNames);
    const removed = permissions.value.filter(
        (name) => shown.has(name) && !checked.has(name)
    );
    if (!removed.length) return true;

    const labels = {};
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => {
            labels[field.field] = field.label || field.field;
        });
    }
    const items = removed
        .map(
            (name) =>
                `<li>${escapeHtml(labels[name] || name)} <small class="text-muted">(${escapeHtml(name)})</small></li>`
        )
        .join("");

    const result = await Swal.fire({
        icon: "warning",
        title:
            removed.length === 1
                ? "Se va a quitar 1 permiso"
                : `Se van a quitar ${removed.length} permisos`,
        html:
            `<p>Al guardar, el rol ${escapeHtml(props.entityName)} deja de tener:</p>` +
            `<ul style="text-align:left;max-height:260px;overflow:auto">${items}</ul>`,
        showCancelButton: true,
        confirmButtonText: "Sí, quitarlos",
        cancelButtonText: "Cancelar",
    });
    return result.isConfirmed;
};

const textButtonAll = ref("Agregar Todos");
const addAll = ref(false);

watch(addAll, (n) => {
    textButtonAll.value = n ? "Quitar Todos" : "Agregar Todos";
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => {
            field.value = n;
        });
    }
    if (hasPromotions.value) {
        allPromotions.value.forEach((p) => {
            p.value = n;
        });
    }
});

const updatePermissions = async () => {
    if (!canSave.value || saving.value) return;
    const permissionsToUpdate = preparePermissionsData();

    let response;
    if (props.entityType === "user") {
        saving.value = true;
        try {
            response = await updatePermissionByUser(props.entityId, {
                permissions: permissionsToUpdate,
                promotions: allPromotions.value
                    .filter((p) => p.value)
                    .map((p) => p.id),
            });
        } finally {
            saving.value = false;
        }
    } else {
        const shown = prepareShownData();
        if (!(await confirmRemovals(permissionsToUpdate, shown))) return;
        saving.value = true;
        try {
            response = await updatePermissionByRole(props.entityId, {
                permissions: permissionsToUpdate,
                scopes: prepareScopesData(),
                shown,
                loaded: permissions.value,
            });
        } finally {
            saving.value = false;
        }
    }

    if (response.status == 200) {
        Swal.fire("¡Actualizado!", response.message, "success");
        emit("update:showModal", false);
    } else {
        Swal.fire(
            "¡Error!",
            response.message || "Hubo un error al actualizar los permisos",
            "error"
        );
    }
};

const updateShow = (newValue) => {
    emit("update:showModal", newValue);
};
</script>

<style scoped>
.form-check-input {
    margin-right: 0.5rem;
}
.perm-col-title {
    font-weight: 600;
    padding-bottom: 0.4rem;
    margin-bottom: 0.6rem;
    border-bottom: 2px solid var(--bs-border-color, #e5e7eb);
}
.perm-col-portal {
    border-left: 1px solid var(--bs-border-color, #e5e7eb);
}
/* En pantallas angostas (< lg) las columnas se apilan: Panel arriba, Portal abajo,
   y el separador pasa a ser superior en vez de lateral. */
@media (max-width: 991.98px) {
    .perm-col-portal {
        border-left: none;
        border-top: 1px solid var(--bs-border-color, #e5e7eb);
        padding-top: 0.75rem;
        margin-top: 0.5rem;
    }
}
.perm-counter strong {
    color: var(--bs-body-color, inherit);
}
/* #538 — jerarquía visual: cualquier permiso con `depend` (~380 en constants.js) se
   indenta y marca como sub-permiso de su ancla dentro del mismo accordion, en vez de
   verse como lista plana. Puramente visual: no toca fieldsJson ni el guardado. */
.perm-child {
    margin-left: 2.25rem;
    margin-right: 0.75rem;
    padding-left: 0.6rem;
    border-left: 2px solid var(--bs-border-color, #e5e7eb);
}
/* Item #860 — subtítulo de description bajo el checkbox, solo en la pestaña
   dinámica "Otros" (únicos campos que traen `description` poblado). */
.perm-description {
    margin-left: 1.6rem;
    line-height: 1.2;
}
/* #866 — selector chico Propios/Todos junto al checkbox de un permiso scopeable. */
.perm-scope-select {
    width: auto;
    display: inline-block;
    padding-top: 0.1rem;
    padding-bottom: 0.1rem;
}
</style>
