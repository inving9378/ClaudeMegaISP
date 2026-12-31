<template>
    <q-dialog v-model="open" persistent maximized-mobile>
        <q-card class="wr-setup-card">

            <!-- Header -->
            <q-card-section class="wr-setup-header">
                <div class="wr-setup-title">
                    <i class="fas fa-broadcast-tower me-2"></i>
                    Iniciar junta
                </div>
                <q-btn flat dense icon="fas fa-times" @click="$emit('cancel')" class="wr-setup-close" />
            </q-card-section>

            <q-card-section class="wr-setup-body">
                <div class="wr-setup-grid">

                    <!-- ── Col izquierda ─────────────────────────────────── -->
                    <div class="wr-setup-col">

                        <!-- Sección 1: Datos generales -->
                        <div class="wr-setup-section">
                            <div class="wr-setup-section-title">
                                <i class="fas fa-info-circle me-1"></i>Datos generales
                            </div>
                            <div class="wr-setup-field">
                                <label class="wr-setup-label">Nombre de la junta</label>
                                <input v-model="form.name" class="wr-setup-input" type="text" maxlength="120" />
                            </div>
                            <div class="wr-setup-field">
                                <label class="wr-setup-label">Tipo de junta</label>
                                <div class="wr-setup-type-btns">
                                    <button
                                        type="button"
                                        class="wr-setup-type-btn"
                                        :class="{ active: form.meeting_type === 'ordinaria' }"
                                        @click="form.meeting_type = 'ordinaria'"
                                    ><i class="fas fa-tasks me-1"></i>Ordinaria</button>
                                    <button
                                        type="button"
                                        class="wr-setup-type-btn"
                                        :class="{ active: form.meeting_type === 'acta' }"
                                        @click="form.meeting_type = 'acta'"
                                    ><i class="fas fa-file-alt me-1"></i>Acta</button>
                                </div>
                            </div>
                            <div class="wr-setup-field-row">
                                <div class="wr-setup-field">
                                    <label class="wr-setup-label">Fecha y hora</label>
                                    <input v-model="form.scheduled_at" class="wr-setup-input" type="datetime-local" />
                                </div>
                                <div class="wr-setup-field">
                                    <label class="wr-setup-label">Duración estimada</label>
                                    <div class="wr-setup-duration">{{ totalMinutes }} min</div>
                                </div>
                            </div>
                        </div>

                        <!-- Sección 4: Configuración -->
                        <div class="wr-setup-section">
                            <div class="wr-setup-section-title">
                                <i class="fas fa-cog me-1"></i>Configuración
                            </div>
                            <div class="wr-setup-toggle-row">
                                <label class="wr-setup-toggle-label">Sugerencias IA del moderador</label>
                                <q-toggle v-model="form.settings.ai_suggestions" color="primary" dense />
                            </div>
                            <div class="wr-setup-toggle-row">
                                <label class="wr-setup-toggle-label">Sonidos de alerta</label>
                                <q-toggle v-model="form.settings.sound_alerts" color="amber" dense />
                            </div>
                            <div class="wr-setup-toggle-row">
                                <label class="wr-setup-toggle-label">Enviar minutas por WhatsApp al cerrar</label>
                                <q-toggle v-model="form.settings.send_minutes_whatsapp" color="green" dense />
                            </div>
                        </div>

                    </div>

                    <!-- ── Col derecha ───────────────────────────────────── -->
                    <div class="wr-setup-col">

                        <!-- Sección 2: Asistentes -->
                        <div class="wr-setup-section">
                            <div class="wr-setup-section-title">
                                <i class="fas fa-users me-1"></i>Asistentes ({{ presentCount }}/{{ users.length }})
                            </div>
                            <div v-if="loadingUsers" class="wr-setup-loading">Cargando...</div>
                            <div v-else class="wr-attendee-list">
                                <div v-for="u in users" :key="u.id" class="wr-attendee-row">
                                    <div class="wr-attendee-info">
                                        <div class="wr-attendee-avatar">{{ u.name[0] }}</div>
                                        <span class="wr-attendee-name">{{ u.name }}</span>
                                    </div>
                                    <q-toggle
                                        v-model="form.attendees[u.id]"
                                        color="green"
                                        dense
                                    />
                                </div>
                            </div>
                        </div>

                    </div>

                </div>

                <!-- ── Sección 3: Agenda editable (full width) ─────────── -->
                <div class="wr-setup-section mt-3">
                    <div class="wr-setup-section-title">
                        <i class="fas fa-tasks me-1"></i>Agenda
                        <span class="wr-setup-section-hint">{{ activeSections }} secciones activas</span>
                    </div>
                    <div class="wr-agenda-table">
                        <div class="wr-agenda-header">
                            <span></span>
                            <span>Sección</span>
                            <span>Presentador</span>
                            <span>Min</span>
                            <span>Incluir</span>
                        </div>
                        <div
                            v-for="(sec, idx) in form.sections"
                            :key="sec.key"
                            class="wr-agenda-row"
                            :class="{ 'wr-agenda-row-disabled': !sec.active }"
                        >
                            <!-- Botones de reorden -->
                            <div class="wr-agenda-order-btns">
                                <button type="button" class="wr-agenda-order-btn"
                                    :disabled="idx === 0"
                                    @click="moveSection(idx, -1)" title="Subir">
                                    <i class="fas fa-chevron-up"></i>
                                </button>
                                <button type="button" class="wr-agenda-order-btn"
                                    :disabled="idx === form.sections.length - 1"
                                    @click="moveSection(idx, 1)" title="Bajar">
                                    <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                            <div class="wr-agenda-name">
                                <i :class="`fas ${sec.icon} me-1`" :style="{ color: sec.color }"></i>
                                {{ sec.label }}
                            </div>
                            <select v-model="sec.presenter_id" class="wr-setup-select" :disabled="!sec.active">
                                <option :value="null">— Sin asignar —</option>
                                <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                            </select>
                            <input
                                v-model.number="sec.time_minutes"
                                type="number" min="1" max="60"
                                class="wr-setup-input-sm"
                                :disabled="!sec.active"
                            />
                            <q-toggle v-model="sec.active" color="primary" dense />
                        </div>
                    </div>
                </div>

            </q-card-section>

            <!-- Footer -->
            <div v-if="startError" class="wr-setup-error">
                <i class="fas fa-exclamation-triangle me-1"></i>{{ startError }}
            </div>
            <q-card-actions class="wr-setup-footer">
                <q-btn flat label="Cancelar" @click="$emit('cancel')" class="wr-setup-btn-cancel" />
                <q-btn
                    unelevated
                    label="Iniciar junta"
                    icon="fas fa-broadcast-tower"
                    :loading="loading"
                    :disable="activeSections === 0"
                    @click="submit"
                    class="wr-setup-btn-start"
                />
            </q-card-actions>

        </q-card>
    </q-dialog>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import axios from 'axios';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'started', 'cancel']);

const open = computed({
    get: () => props.modelValue,
    set: v => emit('update:modelValue', v),
});

// ── Estado ───────────────────────────────────────────────────────────────────
const users       = ref([]);
const loadingUsers = ref(false);
const loading     = ref(false);
const startError  = ref('');

const now = new Date();
const defaultScheduled = new Date(now.getTime() - now.getTimezoneOffset() * 60000)
    .toISOString().slice(0, 16);

const SECTION_META = {
    resumen:     { label: 'Resumen ejecutivo',     icon: 'fa-bullseye',    color: '#534AB7' },
    finanzas:    { label: 'Finanzas',              icon: 'fa-coins',            color: '#1D9E75' },
    operaciones: { label: 'Operaciones',           icon: 'fa-tools',           color: '#BA7517' },
    ventas:      { label: 'Ventas y Embajadores',  icon: 'fa-arrow-up',     color: '#185FA5' },
    red:         { label: 'Red e Infraestructura', icon: 'fa-network-wired',         color: '#1D9E75' },
    marketing:   { label: 'Marketing',             icon: 'fa-whatsapp',  color: '#D4537E' },
    talento:     { label: 'Talento',               icon: 'fa-users',           color: '#EF9F27' },
};

const DEFAULT_TIMES = { resumen: 7, finanzas: 10, operaciones: 12, ventas: 10, red: 8, marketing: 5, talento: 8 };

const form = ref({
    name:         '',
    meeting_type: 'ordinaria',
    scheduled_at: defaultScheduled,
    attendees:    {},
    sections: Object.entries(SECTION_META).map(([key, meta]) => ({
        key,
        ...meta,
        time_minutes: DEFAULT_TIMES[key] ?? 5,
        presenter_id: null,
        active: true,
    })),
    settings: {
        ai_suggestions:        true,
        sound_alerts:          false,
        send_minutes_whatsapp: true,
    },
});

// ── Computeds ────────────────────────────────────────────────────────────────
const activeSections = computed(() => form.value.sections.filter(s => s.active).length);
const totalMinutes   = computed(() => form.value.sections.filter(s => s.active).reduce((s, sec) => s + (sec.time_minutes || 0), 0));
const presentCount   = computed(() => Object.values(form.value.attendees).filter(Boolean).length);

// ── Carga de datos ───────────────────────────────────────────────────────────
async function loadUsers() {
    loadingUsers.value = true;
    try {
        const { data } = await axios.get('/warroom/api/users');
        users.value = data;
        const attendees = {};
        data.forEach(u => { attendees[u.id] = true; });
        form.value.attendees = attendees;
    } catch {
        // fallback silencioso
    } finally {
        loadingUsers.value = false;
    }
}

// ── Reordenar secciones ──────────────────────────────────────────────────────
function moveSection(idx, dir) {
    const arr = form.value.sections;
    const target = idx + dir;
    if (target < 0 || target >= arr.length) return;
    [arr[idx], arr[target]] = [arr[target], arr[idx]];
}

// Regenerar nombre de junta con fecha al abrir
watch(() => props.modelValue, v => {
    if (v) {
        const d = new Date();
        form.value.name = `Junta operativa ${d.getDate()}/${d.getMonth() + 1}`;
        if (!users.value.length) loadUsers();
    }
});

onMounted(() => {
    const d = new Date();
    form.value.name = `Junta operativa ${d.getDate()}/${d.getMonth() + 1}`;
});

// ── Submit ───────────────────────────────────────────────────────────────────
async function submit() {
    loading.value = true;
    startError.value = '';
    try {
        const payload = {
            name:         form.value.name,
            meeting_type: form.value.meeting_type,
            scheduled_at: form.value.scheduled_at,
            settings:     form.value.settings,
            attendee_ids: Object.entries(form.value.attendees)
                .filter(([, present]) => present)
                .map(([id]) => parseInt(id)),
            sections: form.value.sections
                .filter(s => s.active)
                .map((s, i) => ({
                    key:          s.key,
                    time_minutes: s.time_minutes,
                    presenter_id: s.presenter_id,
                    order:        i + 1,
                })),
        };
        const { data } = await axios.post('/warroom/api/meetings/start', payload);
        if (!data?.id) {
            throw new Error('Respuesta inesperada del servidor (sin ID)');
        }
        emit('started', data);
        open.value = false;
    } catch (err) {
        const msg = err?.response?.data?.message ?? err?.response?.data?.error ?? err.message ?? 'Error desconocido';
        startError.value = msg;
        console.error('[WarRoom] Error al iniciar junta:', err);
    } finally {
        loading.value = false;
    }
}
</script>

<style>
/* ── Setup dialog ─────────────────────────────────────────────────────────── */
.wr-setup-card {
    background: #0f0f1a;
    color: #e8e8f0;
    border: 1px solid rgba(255,255,255,0.08);
    max-width: 860px;
    width: 100%;
    border-radius: 10px;
}

.wr-setup-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid rgba(255,255,255,0.08);
    padding: 14px 20px;
}

.wr-setup-title {
    font-size: 16px;
    font-weight: 600;
    color: #fff;
    display: flex;
    align-items: center;
}

.wr-setup-close { color: #9999b0; }

.wr-setup-body {
    padding: 16px 20px;
    max-height: calc(100vh - 160px);
    overflow-y: auto;
}

.wr-setup-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.wr-setup-section {
    background: rgba(255,255,255,0.03);
    border: 1px solid rgba(255,255,255,0.07);
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 12px;
}

.wr-setup-section-title {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #9999b0;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 4px;
}

.wr-setup-section-hint {
    margin-left: auto;
    font-size: 10px;
    color: var(--mn-principal-texto);
    text-transform: none;
    letter-spacing: 0;
}

.wr-setup-field { display: flex; flex-direction: column; gap: 4px; margin-bottom: 10px; }
.wr-setup-field-row { display: flex; gap: 10px; }
.wr-setup-field-row .wr-setup-field { flex: 1; }
.wr-setup-label { font-size: 11px; color: #9999b0; }

.wr-setup-input {
    background: rgba(255,255,255,0.06);
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: 5px;
    color: #e8e8f0;
    font-size: 13px;
    padding: 6px 10px;
    width: 100%;
    outline: none;
}

.wr-setup-input:focus { border-color: var(--mn-principal); }
.wr-setup-input-sm {
    background: rgba(255,255,255,0.06);
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: 5px;
    color: #e8e8f0;
    font-size: 12px;
    padding: 4px 8px;
    width: 60px;
    text-align: center;
    outline: none;
}

.wr-setup-select {
    background: rgba(255,255,255,0.06);
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: 5px;
    color: #e8e8f0;
    font-size: 12px;
    padding: 4px 6px;
    flex: 1;
    outline: none;
}

.wr-setup-duration {
    font-size: 20px;
    font-weight: 600;
    color: var(--mn-principal-texto);
    padding-top: 4px;
}

/* Toggles */
.wr-setup-toggle-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 5px 0;
    border-bottom: 1px solid rgba(255,255,255,0.04);
}
.wr-setup-toggle-row:last-child { border-bottom: none; }
.wr-setup-toggle-label { font-size: 12px; color: #e8e8f0; }

/* Attendees */
.wr-attendee-list { display: flex; flex-direction: column; gap: 3px; }
.wr-attendee-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 4px 0;
    border-bottom: 1px solid rgba(255,255,255,0.04);
}
.wr-attendee-row:last-child { border-bottom: none; }
.wr-attendee-info { display: flex; align-items: center; gap: 8px; }
.wr-attendee-avatar {
    width: 26px; height: 26px;
    border-radius: 50%;
    background: rgba(var(--mn-principal-rgb), 0.3);
    color: var(--mn-300);
    font-size: 12px;
    font-weight: 600;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.wr-attendee-name { font-size: 12px; color: #e8e8f0; }

/* Agenda */
.wr-agenda-table { display: flex; flex-direction: column; gap: 4px; }
.wr-agenda-header {
    display: grid;
    grid-template-columns: 36px 2fr 2fr 70px 54px;
    gap: 8px;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #6b6b85;
    padding: 0 4px;
}
.wr-agenda-row {
    display: grid;
    grid-template-columns: 36px 2fr 2fr 70px 54px;
    gap: 8px;
    align-items: center;
    padding: 4px 4px;
    border-radius: 5px;
    transition: background 0.12s;
}
.wr-agenda-row:hover { background: rgba(255,255,255,0.03); }
.wr-agenda-row-disabled { opacity: 0.4; }
.wr-agenda-name { font-size: 12px; color: #e8e8f0; display: flex; align-items: center; }

/* Botones de reorden de la agenda */
.wr-agenda-order-btns {
    display: flex;
    flex-direction: column;
    gap: 1px;
}
.wr-agenda-order-btn {
    background: none;
    border: none;
    color: #6b6b85;
    padding: 1px 3px;
    cursor: pointer;
    font-size: 11px;
    border-radius: 3px;
    line-height: 1;
    transition: color 0.12s, background 0.12s;
}
.wr-agenda-order-btn:hover:not(:disabled) { color: var(--mn-100); background: rgba(var(--mn-principal-rgb), 0.2); }
.wr-agenda-order-btn:disabled { opacity: 0.2; cursor: default; }

/* Error */
.wr-setup-error {
    background: rgba(220, 53, 69, 0.15);
    border: 1px solid rgba(220, 53, 69, 0.4);
    color: #ff7b8a;
    font-size: 12px;
    padding: 8px 20px;
    margin: 0 20px 8px;
    border-radius: 6px;
}

/* Footer */
.wr-setup-footer {
    border-top: 1px solid rgba(255,255,255,0.08);
    padding: 12px 20px;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}
.wr-setup-btn-cancel { color: #9999b0; }
.wr-setup-btn-start {
    background: var(--mn-principal) !important;
    color: #fff !important;
    font-weight: 500;
    border-radius: 6px;
}

.wr-setup-loading { font-size: 12px; color: #6b6b85; padding: 8px 0; }

/* Tipo de junta */
.wr-setup-type-btns { display: flex; gap: 6px; }
.wr-setup-type-btn {
    flex: 1;
    background: rgba(255,255,255,0.05);
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: 6px;
    color: #9999b0;
    font-size: 12px;
    padding: 6px 10px;
    cursor: pointer;
    transition: all 0.15s;
    display: flex; align-items: center; justify-content: center;
}
.wr-setup-type-btn.active {
    background: rgba(var(--mn-principal-rgb), 0.25);
    border-color: var(--mn-principal);
    color: var(--mn-100);
}
</style>
