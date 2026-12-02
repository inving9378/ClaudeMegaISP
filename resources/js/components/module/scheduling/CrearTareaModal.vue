<template>
    <div
        class="modal fade"
        id="crearTareaModal"
        ref="modalEl"
        data-bs-backdrop="static"
        data-keyboard="false"
        tabindex="-1"
    >
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-light">
                    <div>
                        <h5 class="modal-title mb-0">Crear tarea desde solicitud</h5>
                        <small class="text-muted">
                            Origen: Ticket #{{ ticket.id }} — {{ ticket.topic }}
                        </small>
                    </div>
                    <button
                        type="button"
                        class="btn-close"
                        :disabled="saving"
                        @click="close"
                    ></button>
                </div>

                <div class="modal-body">
                    <!-- Banner informativo del ticket -->
                    <div
                        class="alert alert-light border mb-3"
                        style="border-left: 4px solid #185fa5"
                    >
                        <div class="row small">
                            <div class="col-md-6">
                                <strong>Cliente:</strong> {{ ticket.reporter || ('Lead #' + ticket.customer_lead) }}
                            </div>
                            <div class="col-md-3">
                                <strong>Teléfono:</strong> {{ ticket.phone || '—' }}
                            </div>
                            <div class="col-md-3">
                                <strong>Estado:</strong> {{ ticket.estado || '—' }}
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <!-- Título -->
                        <div class="col-12">
                            <label class="form-label">
                                Título de la tarea
                                <span class="text-danger">*</span>
                            </label>
                            <input
                                v-model="form.title"
                                type="text"
                                class="form-control"
                                :class="{ 'is-invalid': errors.title }"
                                placeholder="Descripción breve del trabajo a realizar"
                            />
                            <div v-if="errors.title" class="invalid-feedback">{{ errors.title }}</div>
                        </div>

                        <!-- Proyecto -->
                        <div class="col-md-6">
                            <label class="form-label">
                                Proyecto
                                <span class="text-danger">*</span>
                            </label>
                            <select
                                v-model="form.project_id"
                                class="form-select"
                                :class="{ 'is-invalid': errors.project_id }"
                                :disabled="loadingOptions"
                            >
                                <option value="">
                                    {{ loadingOptions ? 'Cargando...' : 'Seleccionar proyecto...' }}
                                </option>
                                <option
                                    v-for="p in projects"
                                    :key="p.id"
                                    :value="p.id"
                                >{{ p.text }}</option>
                            </select>
                            <div v-if="errors.project_id" class="invalid-feedback">{{ errors.project_id }}</div>
                        </div>

                        <!-- Asignado a -->
                        <div class="col-md-6">
                            <label class="form-label">
                                Asignado a
                                <span class="text-danger">*</span>
                                <small v-if="loadingUsers" class="text-muted ms-1">
                                    <i class="fa fa-spinner fa-spin"></i> filtrando...
                                </small>
                            </label>
                            <select
                                v-model="form.assigned_to"
                                class="form-select"
                                :class="{ 'is-invalid': errors.assigned_to }"
                                :disabled="loadingOptions || loadingUsers"
                            >
                                <option value="">
                                    {{ (loadingOptions || loadingUsers) ? 'Cargando...' : 'Seleccionar técnico...' }}
                                </option>
                                <!-- 30-nov-2026: primero los de los equipos del proyecto; abajo los demás, para asignar a cualquiera. -->
                                <template v-if="usersFuera.length">
                                    <optgroup label="Del equipo del proyecto">
                                        <option v-for="u in usersEquipo" :key="u.id" :value="u.id">{{ u.name || u.text }}</option>
                                    </optgroup>
                                    <optgroup label="Otras personas">
                                        <option v-for="u in usersFuera" :key="u.id" :value="u.id">{{ u.name || u.text }}</option>
                                    </optgroup>
                                </template>
                                <template v-else>
                                    <option
                                        v-for="u in users"
                                        :key="u.id"
                                        :value="u.id"
                                    >{{ u.name || u.text }}</option>
                                </template>
                            </select>
                            <small
                                v-if="!loadingUsers && users.length === 0 && form.project_id"
                                class="text-warning"
                            >Sin equipos configurados — asignar manualmente tras guardar.</small>
                            <div v-if="errors.assigned_to" class="invalid-feedback">{{ errors.assigned_to }}</div>
                        </div>

                        <!-- Tipo de tarea -->
                        <div class="col-md-4">
                            <label class="form-label">Tipo</label>
                            <select v-model="form.tipo" class="form-select">
                                <option value="interna">Interna (escritorio)</option>
                                <option value="campo">Campo (visita a sitio)</option>
                            </select>
                        </div>

                        <!-- Estado -->
                        <div class="col-md-4">
                            <label class="form-label">Estado inicial</label>
                            <select v-model="form.status" class="form-select">
                                <option value="ToDo">Por hacer</option>
                                <option value="InProgress">En curso</option>
                            </select>
                        </div>

                        <!-- Prioridad -->
                        <div class="col-md-4">
                            <label class="form-label">Prioridad</label>
                            <select v-model="form.priority" class="form-select">
                                <option value="Alta">Alta</option>
                                <option value="Media">Media</option>
                                <option value="Baja">Baja</option>
                            </select>
                        </div>

                        <!-- Fecha programada -->
                        <div class="col-md-6">
                            <label class="form-label">Fecha programada</label>
                            <input
                                v-model="form.start_date"
                                type="date"
                                class="form-control"
                            />
                        </div>

                        <!-- Hora -->
                        <div class="col-md-6">
                            <label class="form-label">Hora</label>
                            <select v-model="form.start_time" class="form-select">
                                <option value="">Sin hora</option>
                                <option v-for="h in opcionesHora" :key="h.valor" :value="h.valor" :disabled="h.ocupada">{{ h.texto }}</option>
                            </select>
                            <small v-if="horaOcupada" class="text-danger">
                                <i class="fa fa-exclamation-circle me-1"></i>A esa hora ya tiene la orden {{ horaOcupada }}.
                            </small>
                        </div>

                        <!-- Descripción -->
                        <div class="col-12">
                            <label class="form-label">Descripción / instrucciones</label>
                            <textarea
                                v-model="form.description"
                                class="form-control"
                                rows="3"
                                placeholder="Detalle del trabajo a realizar..."
                            ></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button
                        type="button"
                        class="btn btn-secondary"
                        :disabled="saving"
                        @click="close"
                    >Cancelar</button>
                    <button
                        type="button"
                        class="btn btn-primary"
                        :disabled="!canSave || saving"
                        @click="save"
                    >
                        <span v-if="saving">
                            <i class="fa fa-spinner fa-spin me-1"></i> Guardando...
                        </span>
                        <span v-else>
                            <i class="fa fa-check me-1"></i> Crear tarea
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { ref, reactive, computed, watch, onMounted, nextTick } from "vue";

// Mapeo ticket.priority (INT) → task.priority (string)
// Tickets: 1=Urgente, 2=Alta, 3=Normal, 4=Baja (ver AssignedTicket.vue)
// Tareas: Alta / Media / Baja
const TICKET_TO_TASK_PRIORITY = { 1: "Alta", 2: "Alta", 3: "Media", 4: "Baja" };
// 18-nov-2026: la hora va en punto o a la media, igual que las órdenes de Talento (ChoqueAgendaOrdenes).
const MEDIAS_HORAS = Array.from({ length: 27 }, (_, i) => {
    const min = 7 * 60 + i * 30;
    const h = Math.floor(min / 60);
    const m = String(min % 60).padStart(2, "0");
    return { valor: `${String(h).padStart(2, "0")}:${m}`, texto: `${h % 12 === 0 ? 12 : h % 12}:${m} ${h < 12 ? "a.m." : "p.m."}` };
});

export default {
    name: "CrearTareaModal",
    props: {
        modelValue: { type: Boolean, default: false },
        ticket: { type: Object, default: () => ({}) },
        threads: { type: Array, default: () => [] },
    },
    emits: ["update:modelValue", "created"],
    setup(props, { emit }) {
        const modalEl = ref(null);
        const projects = ref([]);
        const users = ref([]);
        // 30-nov-2026: con proyecto elegido llegan todos; `en_equipo` dice quién es de sus equipos.
        const usersEquipo = computed(() => users.value.filter((u) => u.en_equipo !== false));
        const usersFuera = computed(() => users.value.filter((u) => u.en_equipo === false));
        const saving = ref(false);
        const loadingOptions = ref(true);
        const loadingUsers = ref(false);
        const errors = reactive({});
        // 23-nov-2026: horas que ya tiene ocupadas quien recibe la tarea ese día ("HH:mm" → "#1720 Instalación a las 10:00").
        const ocupadas = ref({});

        const form = reactive({
            title: "",
            description: "",
            project_id: "",
            assigned_to: "",
            tipo: "interna",
            status: "ToDo",
            priority: "Media",
            start_date: "",
            start_time: "",
            ticket_id: null,
            client_main_information_id: null,
            template_verification: null,
            estimated_time: null,
        });

        async function resolveClientKey(clientId) {
            if (!clientId) return;
            try {
                const { data } = await axios.post(`/tickets/get-data-client/${clientId}`);
                const cmi = data?.client_main_information;
                const id = Array.isArray(cmi) ? cmi[0]?.id : cmi?.id;
                if (id && form.ticket_id) form.client_main_information_id = id;
            } catch (e) {
                // sin llave: la tarea se crea sin cliente, como antes
            }
        }

        function fillFromTicket() {
            const t = props.ticket;
            form.title = `[Ticket #${t.id}] ${t.topic || ""}`;

            // Descripción: mensaje del primer thread (lo que escribió el cliente),
            // o texto genérico de fallback si el thread está vacío.
            const firstMsg = props.threads?.[0]?.message;
            form.description = firstMsg
                ? `${firstMsg}\n\n— Generada desde Ticket #${t.id}`
                : `Generada desde solicitud de soporte.\n\nReferencia: Ticket #${t.id}`;

            form.ticket_id = t.id ? parseInt(t.id) : null;
            // customer_lead es clients.id; la tarea guarda client_main_information.id
            form.client_main_information_id = null;
            resolveClientKey(t.customer_lead);

            // Mapeo correcto: tickets.priority INT → tasks.priority string
            // 1=Urgente→Alta, 2=Alta→Alta, 3=Normal→Media, 4=Baja→Baja
            form.priority = TICKET_TO_TASK_PRIORITY[t.priority] || "Media";

            // Heurística tipo: campo si el topic menciona trabajo físico
            const topic = (t.topic || "").toLowerCase();
            form.tipo = /instal|rotur|visita|campo|fibra|cableado/.test(topic)
                ? "campo"
                : "interna";

            // Heredar asignado del ticket si existe
            if (t.assigned_to) {
                form.assigned_to = String(t.assigned_to);
            }

            // Limpiar errores al pre-llenar
            Object.keys(errors).forEach((k) => delete errors[k]);
        }

        async function loadOptions() {
            loadingOptions.value = true;
            try {
                const [pRes, uRes] = await Promise.all([
                    axios.post("/get-options-select", {
                        model: "App\\Models\\Project",
                        id: "id",
                        text: "title",
                    }),
                    axios.post("/get-options-select", {
                        model: "App\\Models\\User",
                        id: "id",
                        text: "name",
                        scope: "notClientRole",
                        solo_activos: true,
                    }),
                ]);
                projects.value = Object.entries(pRes.data).map(([id, text]) => ({
                    id,
                    text,
                }));
                users.value = Object.entries(uRes.data).map(([id, text]) => ({
                    id,
                    text,
                }));
            } catch (e) {
                console.error("CrearTareaModal: error cargando opciones", e);
            } finally {
                loadingOptions.value = false;
            }
        }

        function close() {
            if (!saving.value) {
                window.bootstrap.Modal.getInstance(document.getElementById('crearTareaModal'))?.hide();
            }
        }

        watch(
            () => props.modelValue,
            async (open) => {
                if (open) {
                    fillFromTicket();
                    await nextTick();
                    window.bootstrap.Modal.getOrCreateInstance(document.getElementById('crearTareaModal')).show();
                } else {
                    window.bootstrap.Modal.getInstance(document.getElementById('crearTareaModal'))?.hide();
                }
            }
        );

        // Filtrar "Asignar a" según los equipos del proyecto elegido.
        // Fallback: si el proyecto no tiene equipos → muestra todos (notClientRole).
        watch(
            () => form.project_id,
            async (newId, oldId) => {
                if (!newId || newId === oldId) return;
                loadingUsers.value = true;
                try {
                    const { data } = await axios.get(
                        `/scheduling/project/${newId}/users`
                    );
                    users.value = data;
                    // Si el asignado actual ya no está en la lista, limpiar
                    if (
                        form.assigned_to &&
                        !data.find((u) => String(u.id) === String(form.assigned_to))
                    ) {
                        form.assigned_to = "";
                    }
                } catch (e) {
                    console.error("CrearTareaModal: error filtrando usuarios", e);
                    // Dejar la lista actual como fallback
                } finally {
                    loadingUsers.value = false;
                }
            }
        );

        onMounted(() => {
            $("#crearTareaModal").on("hidden.bs.modal", () => {
                emit("update:modelValue", false);
            });
            loadOptions();
        });

        // Como «Nueva orden»: las horas ocupadas se ven y no se pueden elegir.
        watch(
            () => [form.assigned_to, form.start_date],
            async ([userId, fecha]) => {
                ocupadas.value = {};
                if (!userId || !fecha) return;
                try {
                    const { data } = await axios.get("/scheduling/task/horario", { params: { user_id: userId, fecha } });
                    if (String(form.assigned_to) !== String(userId) || form.start_date !== fecha) return;
                    ocupadas.value = Object.fromEntries((data.franjas || []).filter((f) => f.ocupada).map((f) => [f.hora, f.por]));
                } catch (e) {
                    // sin horario: al guardar el servidor sigue revisando el choque
                }
            }
        );

        const opcionesHora = computed(() =>
            MEDIAS_HORAS.map((h) => ({
                ...h,
                ocupada: !!ocupadas.value[h.valor] && h.valor !== form.start_time,
                texto: h.texto + (ocupadas.value[h.valor] ? " · ocupada" : ""),
            }))
        );
        const horaOcupada = computed(() => (form.start_time ? ocupadas.value[form.start_time] || null : null));

        const canSave = computed(
            () =>
                form.title.trim().length > 2 &&
                form.project_id !== "" &&
                form.assigned_to !== ""
        );

        async function save() {
            if (!canSave.value || saving.value) return;

            // Limpiar errores
            Object.keys(errors).forEach((k) => delete errors[k]);
            saving.value = true;

            try {
                const payload = {
                    ...form,
                    assigned_to: form.assigned_to ? [form.assigned_to] : [],
                };
                const { data } = await axios.post("/scheduling/task/add", payload);
                window.bootstrap.Modal.getInstance(document.getElementById('crearTareaModal'))?.hide();
                emit("created", data);
            } catch (e) {
                if (e.response?.status === 422) {
                    const errs = e.response.data.errors || {};
                    Object.assign(errors, errs);
                    // Mostrar el primer error como mensaje
                    const first = Object.values(errs)[0];
                    if (first) toastr.error(Array.isArray(first) ? first[0] : first);
                } else {
                    toastr.error(
                        e.response?.data?.message || e.message || "Error al crear la tarea"
                    );
                }
            } finally {
                saving.value = false;
            }
        }

        return {
            usersEquipo,
            usersFuera,
            opcionesHora,
            horaOcupada,
            modalEl,
            projects,
            users,
            saving,
            loadingOptions,
            loadingUsers,
            errors,
            form,
            canSave,
            save,
            close,
        };
    },
};
</script>
