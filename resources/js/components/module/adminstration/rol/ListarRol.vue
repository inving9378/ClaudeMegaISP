<template>
    <div class="q-pa-md roles-pagina" :class="{ 'roles-oscuro': darkMode }">
        <q-card>
            <q-card-section class="roles-cabecera">
                <div>
                    <div class="text-h6">Listado de roles</div>
                    <div class="roles-nota">
                        Abre un rol para ver y asignar sus permisos. Los roles del sistema no se renombran ni se borran.
                    </div>
                </div>
                <div class="roles-botones">
                    <!-- 7-dic-2026: solo lo ve quien puede correrlo (el servidor lo limita a super-administrator). -->
                    <button
                        v-if="puedeSincronizar"
                        type="button"
                        class="btn roles-btn-sec"
                        @click="openSyncModal"
                        title="Reparte a los roles los permisos que les falten (solo super-administrator)"
                    >
                        <i class="fas fa-sync-alt me-1" aria-hidden="true"></i> Sincronizar permisos
                    </button>
                    <button
                        v-if="hasPermission.data.canView('role_add_role')"
                        type="button"
                        class="btn roles-btn-agregar"
                        @click="openModal()"
                    >
                        <i class="fas fa-plus me-1" aria-hidden="true"></i> Agregar rol
                    </button>
                </div>
            </q-card-section>
            <q-table
                v-table-resizable
                row-key="id"
                v-model:pagination="pagination"
                ref="tableRef"
                no-data-label="No hay elementos para mostrar"
                :rows="roles"
                :columns="columns"
                :loading="loading"
                :dark="darkMode"
                :rows-per-page-label="'Elementos por página'"
                :rows-per-page-options="rowPerPageOptions"
                :pagination-label="(desde, hasta, total) => `${desde}-${hasta} de ${total}`"
                class="roles-tabla"
            >
                <template v-slot:top="props">
                    <div
                        class="d-flex justify-content-end align-items-center gap-3"
                    >
                        <q-btn
                            flat
                            round
                            dense
                            :icon="
                                props.inFullscreen
                                    ? 'fullscreen_exit'
                                    : 'fullscreen'
                            "
                            @click="props.toggleFullscreen"
                            class="q-ml-md"
                            :aria-label="props.inFullscreen ? 'Salir de pantalla completa' : 'Ver en pantalla completa'"
                            :title="props.inFullscreen ? 'Salir de pantalla completa' : 'Ver en pantalla completa'"
                        />
                        <!-- Campo propio: el q-input de Quasar se descuadra con el .row > * de Bootstrap. -->
                        <div class="roles-buscar">
                            <i class="fas fa-search" aria-hidden="true"></i>
                            <input
                                v-model="filter"
                                type="text"
                                placeholder="Buscar rol"
                                aria-label="Buscar rol"
                                autocomplete="off"
                            />
                        </div>
                    </div>
                </template>
                <!-- 7-dic-2026: el nombre abre los permisos (lo que más se hace aquí). -->
                <template v-slot:body-cell-name="props">
                    <q-td :props="props">
                        <a
                            v-if="puedePermisos(props.row)"
                            href="#"
                            class="roles-nombre"
                            title="Ver y asignar los permisos de este rol"
                            @click.prevent="openModalPermissions(props.row)"
                        >{{ props.row.name }}</a>
                        <span v-else class="roles-nombre roles-nombre-fijo" title="Este rol tiene todos los permisos siempre">{{ props.row.name }}</span>
                        <i
                            v-if="props.row.del_sistema"
                            class="fas fa-lock roles-candado"
                            title="Rol del sistema: sus permisos se editan, pero no se renombra ni se borra"
                            aria-label="Rol del sistema"
                        ></i>
                        <!-- 8-dic-2026: «Para qué es» del rol, si ya la escribieron. -->
                        <span v-if="props.row.descripcion" class="roles-desc">{{ props.row.descripcion }}</span>
                        <!-- En el teléfono las cifras van aquí, debajo del nombre. -->
                        <span class="roles-sub">
                            {{ props.row.permissions_count }} {{ props.row.permissions_count === 1 ? "permiso" : "permisos" }}
                            · {{ props.row.users_count }} {{ props.row.users_count === 1 ? "usuario" : "usuarios" }}
                        </span>
                    </q-td>
                </template>
                <template v-slot:body-cell-action="props">
                    <q-td :props="props">
                    <div class="roles-acciones">
                        <button
                            v-if="
                                hasPermission.data.canView(
                                    'role_permission_role'
                                )
                            "
                            type="button"
                            class="roles-btn-permisos"
                            :disabled="!puedePermisos(props.row)"
                            :title="puedePermisos(props.row) ? 'Ver y asignar los permisos de este rol' : 'Este rol tiene todos los permisos siempre'"
                            :aria-label="`Permisos de ${props.row.name}`"
                            @click="openModalPermissions(props.row)"
                        >
                            <i class="fas fa-key" aria-hidden="true"></i><span class="roles-btn-texto">Permisos</span>
                        </button>
                        <!-- 7-dic-2026: los roles del sistema no se renombran ni se borran (el candado junto al nombre lo
                             explica). 8-dic-2026: su lápiz solo edita «Para qué es». Un botón deshabilitado no muestra su
                             title: el motivo de no poder borrar va en el span que lo envuelve. -->
                        <span
                            v-if="hasPermission.data.canView('role_edit_role')"
                            :title="props.row.del_sistema ? 'Escribir para qué es' : 'Cambiar el nombre o para qué es'"
                        >
                            <button
                                type="button"
                                class="roles-icono"
                                :aria-label="props.row.del_sistema ? `Escribir para qué es ${props.row.name}` : `Editar ${props.row.name}`"
                                @click="openModal(props.row)"
                            >
                                <i class="fas fa-pen"></i>
                            </button>
                        </span>
                        <span
                            v-if="hasPermission.data.canView('role_delete_role') && !props.row.del_sistema"
                            :title="props.row.users_count ? 'Tiene usuarios: cámbialos de rol antes de borrarlo' : 'Eliminar el rol'"
                        >
                            <button
                                type="button"
                                class="roles-icono roles-icono-peligro"
                                :disabled="props.row.users_count > 0"
                                :aria-label="`Eliminar el rol ${props.row.name}`"
                                @click="remove(props.row)"
                            >
                                <i class="fas fa-trash-alt"></i>
                            </button>
                        </span>
                    </div>
                    </q-td>
                </template>
            </q-table>
        </q-card>
        <!-- ---------------------------------------------------------------------- -->
        <modal
            :show="showModal"
            :size="'md'"
            ocultar-cancelar
            atrapar-foco
            @update:show="showModal = $event"
            :title="modalTitle"
        >
            <template #body>
                <form id="form-rol" class="roles-form" @submit.prevent="saveRole">
                    <label for="rol-nombre" class="form-label">Nombre del rol</label>
                    <input
                        id="rol-nombre"
                        ref="inputNombre"
                        type="text"
                        class="form-control"
                        v-model="role.name"
                        :disabled="role.del_sistema"
                        :aria-describedby="role.del_sistema ? 'rol-nombre-nota' : null"
                        autocomplete="off"
                    />
                    <p v-if="role.del_sistema" id="rol-nombre-nota" class="roles-form-nota">
                        El sistema usa este nombre, así que no se cambia.
                    </p>
                    <label for="rol-descripcion" class="form-label mt-3">
                        Para qué es <span class="roles-form-opcional">(opcional)</span>
                    </label>
                    <textarea
                        id="rol-descripcion"
                        ref="inputDescripcion"
                        class="form-control"
                        rows="3"
                        maxlength="500"
                        v-model="role.descripcion"
                        placeholder="Por ejemplo: cobra en caja y da de alta clientes"
                        @keydown.ctrl.enter.prevent="saveRole"
                        @keydown.meta.enter.prevent="saveRole"
                    ></textarea>
                </form>
            </template>
            <template #footer>
                <button type="button" class="btn roles-btn-sec" @click="showModal = false">Cancelar</button>
                <button type="submit" form="form-rol" class="btn roles-btn-agregar" :disabled="guardandoRol">
                    {{ guardandoRol ? "Guardando…" : buttonTitle }}
                </button>
            </template>
        </modal>
        <!-- ---------------------------------------------------------------------- -->

        <!-- ---------------------------------------------------------------------- -->
        <PermissionRole
            :roleId="idRole"
            :roleName="roleName"
            :roleUsers="roleUsers"
            v-model:showModal="showModalPermissions"
        />
        <!-- ---------------------------------------------------------------------- -->

        <!-- Modal sincronizar permisos (solo super-administrator) -->
        <modal
            :show="showSyncModal"
            :size="'md'"
            ocultar-cancelar
            @update:show="showSyncModal = $event"
            title="Sincronizar permisos de los roles"
        >
            <template #body>
                <div v-if="syncLoading" class="text-center py-3">
                    <div class="spinner-border text-warning" role="status"></div>
                    <p class="mt-2 small">Sincronizando…</p>
                </div>
                <div v-else-if="syncResult">
                    <div class="alert mb-3" :class="syncResult.total > 0 ? 'alert-success' : 'alert-info'">
                        <i class="fas fa-check-circle me-1"></i> {{ syncResult.message }}
                    </div>
                    <table class="table table-sm table-bordered small mb-0">
                        <thead class="table-light"><tr><th>Rol / Categoría</th><th class="text-end">Asignados</th></tr></thead>
                        <tbody>
                            <tr><td>super-administrator</td><td class="text-end">{{ syncResult.report['super-administrator'] ?? 0 }}</td></tr>
                            <tr><td>DESARROLLADOR</td><td class="text-end">{{ syncResult.report['DESARROLLADOR'] ?? 0 }}</td></tr>
                            <tr><td>Otros roles (solo .view)</td><td class="text-end">{{ syncResult.report['others_view'] ?? 0 }}</td></tr>
                            <tr class="fw-bold"><td>Total</td><td class="text-end">{{ syncResult.total }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="small">
                    <p>Al sincronizar:</p>
                    <ul>
                        <li><code>super-administrator</code> y <code>DESARROLLADOR</code> reciben <strong>todos</strong> los permisos que les falten.</li>
                        <li><strong>Todos los demás roles</strong> reciben los permisos de <strong>ver</strong> que les falten.</li>
                        <li>Correrlo otra vez no repite nada.</li>
                    </ul>
                    <p class="mb-0 roles-sync-aviso">
                        Ojo: también reparte permisos de ver que se dejaron sin asignar a propósito. No se deshace solo.
                    </p>
                </div>
            </template>
            <template #footer>
                <button v-if="!syncResult" class="btn btn-warning" :disabled="syncLoading" @click="runSync">
                    <i class="fas fa-sync-alt me-1"></i> Ejecutar sincronización
                </button>
                <button class="btn btn-secondary ms-2" @click="closeSyncModal">Cerrar</button>
            </template>
        </modal>
        <!-- ---------------------------------------------------------------------- -->
    </div>
</template>

<script setup>
import { ref, reactive, onMounted, watch, nextTick } from "vue";
import {
    getAll,
    getById,
    create,
    update,
    deleteRol,
    syncRolesToBasePermissions,
} from "./helper/request.js";
import Swal from "sweetalert2";
import Modal from "../../../../shared/ModalSimple.vue";
import PermissionRole from "./PermissionRole.vue";
import Permission from "../../../../helpers/Permission";
import { allViewHasPermission } from "../../../../helpers/Request";
import { darkMode } from "../../../../hook/appConfig.js";

defineProps({
    // 7-dic-2026: la vista Blade dice si quien entra es super-administrator (el único que puede sincronizar).
    puedeSincronizar: {
        type: Boolean,
        default: false,
    },
});

const hasPermission = reactive({
    data: new Permission({}),
});

const columns = ref([
    {
        name: "name",
        required: true,
        label: "Rol",
        align: "start",
        field: "name",
        sortable: true,
        visible: true,
    },
    {
        name: "permissions_count",
        label: "Permisos",
        align: "right",
        classes: "roles-num roles-col-cifra",
        headerClasses: "roles-num roles-col-cifra",
        field: "permissions_count",
        sortable: true,
        visible: true,
    },
    {
        name: "users_count",
        label: "Usuarios",
        align: "right",
        classes: "roles-num roles-col-cifra",
        headerClasses: "roles-num roles-col-cifra",
        field: "users_count",
        sortable: true,
        visible: true,
    },
    {
        name: "action",
        label: "Acciones",
        align: "center",
        field: "action",
        sortable: false,
        visible: true,
    },
]);

const roles = ref([]);
const loading = ref(false);
const rowPerPageOptions = ref([5, 10, 15, 25, 50, 100, 0]);
const showModal = ref(false);
const modalTitle = ref("Agregar rol");
const buttonTitle = ref("Agregar");
const role = reactive({
    id: null,
    name: "",
    descripcion: "",
    del_sistema: false,
});
const guardandoRol = ref(false);
const inputNombre = ref(null);
const inputDescripcion = ref(null);

const showModalPermissions = ref(false);
// Al cerrar la ventana de permisos se vuelve a pedir la lista para que el conteo quede al día.
watch(showModalPermissions, (abierta, antes) => {
    if (antes && !abierta) getRoles();
});
const filter = ref("");

// ── Sincronización de permisos (solo super-administrator) ──────────────────
// El botón se muestra a quien puede gestionar permisos de rol.
// El endpoint valida hasRole('super-administrator') y rechaza con 403 si no aplica.
const showSyncModal = ref(false);
const syncLoading  = ref(false);
const syncResult   = ref(null);

const openSyncModal  = () => { syncResult.value = null; showSyncModal.value = true; };
const closeSyncModal = () => { showSyncModal.value = false; syncResult.value = null; };

const runSync = async () => {
    syncLoading.value = true;
    try {
        syncResult.value = await syncRolesToBasePermissions();
    } catch (e) {
        // 7-dic-2026: se muestra el motivo que da el servidor (por ejemplo, «No autorizado.»).
        const data = e?.response?.data || {};
        Swal.fire('Error', data.error || data.message || 'No se pudo completar la sincronización.', 'error');
        showSyncModal.value = false;
    } finally {
        syncLoading.value = false;
    }
};

// 7-dic-2026: sin rowsNumber, que es de la paginación en el servidor y hacía decir «1-0 of 0».
const pagination = ref({
    page: 1,
    rowsPerPage: 50,
});
const idRole = ref(0);
const roleName = ref("");
const roleUsers = ref(null);

onMounted(async () => {
    hasPermission.data = new Permission(await allViewHasPermission());
    getRoles();
});

const getRoles = async () => {
    try {
        loading.value = true;
        roles.value = await getAll();
        loading.value = false;
    } catch (error) {
        console.log(error);
        loading.value = false;
    }
};

// 8-dic-2026: recibe el renglón (o nada para uno nuevo). En un rol del sistema solo se escribe «Para qué es».
const openModal = async (row = null) => {
    if (row) {
        modalTitle.value = row.del_sistema ? `Para qué es ${row.name}` : `Editar ${row.name}`;
        buttonTitle.value = "Guardar";
        role.id = row.id;
        role.name = row.name;
        role.descripcion = row.descripcion || "";
        role.del_sistema = !!row.del_sistema;
        showModal.value = true;
        try {
            const response = await getById(row.id);
            role.name = response.name;
            role.descripcion = response.descripcion || "";
        } catch (error) {
            console.log(error);
        }
    } else {
        modalTitle.value = "Agregar rol";
        buttonTitle.value = "Agregar";
        role.id = null;
        role.name = "";
        role.descripcion = "";
        role.del_sistema = false;
        showModal.value = true;
    }
    await nextTick();
    (role.del_sistema ? inputDescripcion : inputNombre).value?.focus();
};

const openModalPermissions = async (row) => {
    idRole.value = row.id;
    roleName.value = row.name;
    roleUsers.value = Number.isFinite(row.users_count) ? row.users_count : null;
    showModalPermissions.value = true;
};

const saveRole = async () => {
    if (guardandoRol.value) return;
    guardandoRol.value = true;
    try {
        if (role.id) {
            await updateRole();
        } else {
            await createRole();
        }
    } finally {
        guardandoRol.value = false;
    }
};

// 8-dic-2026: aviso corto en la esquina que se cierra solo, en lugar de una ventana que hay que cerrar.
const avisoListo = (titulo) =>
    Swal.fire({
        toast: true,
        position: "top-end",
        icon: "success",
        titleText: titulo,
        showConfirmButton: false,
        timer: 3500,
        timerProgressBar: true,
    });
const datosRol = () => ({ name: role.name, descripcion: role.descripcion });

// 7-dic-2026: se muestra el motivo que da el servidor (nombre repetido, rol del sistema, tiene usuarios…).
const motivo = (error, porDefecto) => {
    const data = error?.response?.data || {};
    const primero = data.errors && Object.values(data.errors)[0];
    return (Array.isArray(primero) ? primero[0] : primero) || data.message || porDefecto;
};

const createRole = async () => {
    try {
        const response = await create(datosRol());
        showModal.value = false;
        getRoles();
        // 8-dic-2026: un rol nuevo no tiene permisos: se abre su ventana para elegirlos.
        if (response.id && hasPermission.data.canView("role_permission_role")) {
            avisoListo(`Rol ${role.name} creado. Ahora elige sus permisos.`);
            openModalPermissions({ id: response.id, name: role.name, users_count: 0 });
        } else {
            avisoListo(response.message || "Rol creado");
        }
    } catch (error) {
        console.log(error);
        showModal.value = true;
        Swal.fire(
            "¡Error!",
            motivo(error, "Hubo un error en el registro, verifica que el rol no esté registrado"),
            "error"
        );
    }
};

const updateRole = async () => {
    try {
        const response = await update(role.id, datosRol());
        showModal.value = false;
        getRoles();
        avisoListo(response.message || "Rol actualizado");
    } catch (error) {
        console.log(error);
        Swal.fire("¡Error!", motivo(error, "Hubo un error al actualizar el rol"), "error");
        showModal.value = true;
    }
};

// 8-dic-2026: dice qué rol se borra; el botón de borrar va en rojo y el de no hacerlo, en gris.
const remove = async (row) => {
    Swal.fire({
        titleText: `¿Eliminar el rol «${row.name}»?`,
        text: "No se puede deshacer.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonColor: "#c62828",
        cancelButtonColor: "#6c757d",
        confirmButtonText: "Sí, eliminarlo",
        cancelButtonText: "No, dejarlo",
        focusCancel: true,
    }).then(async (result) => {
        if (result.isConfirmed) {
            try {
                const response = await deleteRol(row.id);
                avisoListo(response.message || "Rol eliminado");
                getRoles();
            } catch (error) {
                console.log(error?.response?.data?.message);
                Swal.fire(
                    "¡Error!",
                    motivo(error, "Hubo un error al eliminar el rol"),
                    "error"
                );
            }
        }
    });
};

// 7-dic-2026: solo «super-administrator» tiene todo siempre. Antes esta regla también bloqueaba «Super Administrador»,
// que es otro rol con sus propios permisos (452 de 970 en dev), y no había forma de editarlos.
const puedePermisos = (row) => row.name !== "super-administrator";
</script>

<style scoped>
/* 7-dic-2026: lista de roles con los colores del sistema (paleta --mn-*) en claro y oscuro. */
/* 8-dic-2026: aire abajo para que las burbujas flotantes (JARVIS) no tapen los botones del último renglón. */
.roles-pagina {
    padding-bottom: 5.5rem !important;
}
.roles-cabecera {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 0.75rem;
}
.roles-botones {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}
/* Botón principal con el azul oscuro de la paleta: el texto blanco se lee (5.7:1). */
.btn.roles-btn-agregar {
    color: #fff;
    background: var(--mn-principal-activo, #1565c0);
    border-color: var(--mn-principal-activo, #1565c0);
    font-weight: 500;
}
.btn.roles-btn-agregar:hover {
    color: #fff;
    background: var(--mn-sobre-suave, #0c447c);
    border-color: var(--mn-sobre-suave, #0c447c);
}
.btn.roles-btn-sec {
    color: #343a40;
    background: #fff;
    border-color: #ced4da;
    font-weight: 500;
}
.btn.roles-btn-sec:hover {
    background: #f3f5f8;
}
.roles-oscuro .btn.roles-btn-sec {
    color: #e2e6ea;
    background: transparent;
    border-color: #4a504c;
}
.roles-oscuro .btn.roles-btn-sec:hover {
    background: #363a38;
}
.btn.roles-btn-agregar:focus-visible,
.btn.roles-btn-sec:focus-visible,
.roles-nombre:focus-visible {
    outline: 2px solid var(--mn-principal, #1e88e5);
    outline-offset: 2px;
    box-shadow: none;
}
.roles-sub {
    display: none;
}
/* Gris de los textos tenues: 5.6:1 sobre blanco y 5.2:1 sobre el gris del renglón al pasar el ratón. */
.roles-nota {
    margin-top: 0.125rem;
    font-size: 0.8125rem;
    color: #626779;
}
.roles-desc {
    display: block;
    max-width: 38rem;
    margin-top: 0.125rem;
    font-size: 0.75rem;
    line-height: 1.35;
    color: #626779;
    white-space: normal;
}
.roles-oscuro .roles-desc {
    color: #a6adb6;
}
.roles-form .form-label {
    font-weight: 500;
}
.roles-form-nota {
    margin: 0.375rem 0 0;
    font-size: 0.75rem;
    color: #626779;
}
.roles-form-opcional {
    font-weight: 400;
    color: #626779;
}
.roles-sync-aviso {
    padding: 0.5rem 0.75rem;
    border-radius: 4px;
    background: #fff4de;
    color: #8a5300;
}
.roles-buscar {
    position: relative;
    width: 16rem;
}
.roles-buscar i {
    position: absolute;
    left: 0.75rem;
    top: 50%;
    transform: translateY(-50%);
    font-size: 0.8rem;
    color: #626779;
    pointer-events: none;
}
.roles-buscar input {
    width: 100%;
    height: 2.375rem;
    padding: 0 0.75rem 0 2.1rem;
    font-size: 0.875rem;
    color: #343a40;
    background: #fff;
    border: 1px solid #ced4da;
    border-radius: 4px;
    transition: border-color 0.15s ease-out, box-shadow 0.15s ease-out;
}
.roles-buscar input::placeholder {
    color: #626779;
    opacity: 1;
}
.roles-buscar input:focus {
    outline: none;
    border-color: var(--mn-principal, #1e88e5);
    box-shadow: 0 0 0 3px rgba(var(--mn-principal-rgb, 30, 136, 229), 0.18);
}
.roles-oscuro .roles-buscar input {
    color: #e2e6ea;
    background: #363a38;
    border-color: #4a504c;
}
.roles-oscuro .roles-buscar input::placeholder,
.roles-oscuro .roles-buscar i {
    color: #a6adb6;
}
.roles-candado {
    margin-left: 0.5rem;
    font-size: 0.6875rem;
    color: #878d9c;
    vertical-align: 1px;
}
.roles-nombre {
    font-weight: 600;
    color: var(--mn-principal-texto, #1565c0);
}
.roles-nombre:hover {
    text-decoration: underline !important;
    text-underline-offset: 2px;
}
.roles-nombre-fijo,
.roles-nombre-fijo:hover {
    color: inherit;
    text-decoration: none !important;
}
:deep(.roles-num) {
    font-variant-numeric: tabular-nums;
    width: 7rem;
}
.roles-acciones {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 0.25rem;
}
.roles-btn-permisos {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    height: 1.875rem;
    padding: 0 0.75rem;
    margin-right: 0.25rem;
    border: 0;
    border-radius: 4px;
    background: var(--mn-principal-suave, #dceefc);
    color: var(--mn-sobre-suave, #0c447c);
    font-size: 0.8125rem;
    font-weight: 600;
    transition: background-color 0.15s ease-out;
}
.roles-btn-permisos i {
    font-size: 0.75rem;
}
.roles-btn-permisos:hover:not(:disabled) {
    background: var(--mn-200, #bbdefb);
}
.roles-icono {
    width: 1.875rem;
    height: 1.875rem;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: #626779;
    font-size: 0.8125rem;
    transition: background-color 0.15s ease-out, color 0.15s ease-out;
}
.roles-icono:hover:not(:disabled) {
    background: rgba(116, 120, 141, 0.12);
    color: var(--mn-principal-texto, #1565c0);
}
.roles-icono-peligro:hover:not(:disabled) {
    color: #e03e3e;
}
.roles-btn-permisos:disabled,
.roles-icono:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}
.roles-btn-permisos:focus-visible,
.roles-icono:focus-visible {
    outline: 2px solid var(--mn-principal, #1e88e5);
    outline-offset: 1px;
}
.roles-oscuro .roles-btn-permisos:hover:not(:disabled) {
    background: var(--mn-principal-activo, #0f58a8);
}
.roles-oscuro .roles-nota,
.roles-oscuro .roles-icono,
.roles-oscuro .roles-form-nota,
.roles-oscuro .roles-form-opcional {
    color: #a6adb6;
}
.roles-oscuro .roles-sync-aviso {
    background: rgba(255, 176, 32, 0.16);
    color: #ffc870;
}
/* Teléfono: las cifras pasan debajo del nombre y «Permisos» queda en icono, para que la tabla quepa sin desbordar. */
@media (max-width: 599.98px) {
    .roles-buscar {
        width: 100%;
    }
    .roles-tabla :deep(.roles-col-cifra) {
        display: none;
    }
    .roles-sub {
        display: block;
        margin-top: 0.125rem;
        font-size: 0.75rem;
        color: #626779;
        font-variant-numeric: tabular-nums;
    }
    .roles-oscuro .roles-sub {
        color: #a6adb6;
    }
    .roles-btn-texto {
        display: none;
    }
    .roles-btn-permisos {
        width: 2.25rem;
        height: 2.25rem;
        justify-content: center;
        padding: 0;
        margin-right: 0;
    }
    .roles-icono {
        width: 2.25rem;
        height: 2.25rem;
    }
}
</style>
