<template>
    <div class="dropdown d-inline-block">
        <button type="button" class="btn header-item noti-icon position-relative"
            id="page-header-notifications-dropdown" data-bs-toggle="dropdown" aria-haspopup="true"
            aria-expanded="false">
            <i data-feather="bell" class="icon-lg"></i>
            <span v-if="count > 0"
                class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger hdr-badge hdr-badge-corner">
                {{ count }}
            </span>
        </button>
        <div v-if="count > 0" class="dropdown-menu dropdown-menu-lg dropdown-menu-end p-0"
            aria-labelledby="page-header-notifications-dropdown">
            <notification-topbar :notifications="notificationsJson" :total="count"></notification-topbar>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";

defineOptions({ name: "NotificationBell" });

// #9990615 — auto-refresco por polling, sin recargar la página.
const INTERVALO_MS = 30000;
const ENDPOINT = "/notifications/count";

const props = defineProps({
    // Lista inicial ya renderizada por el servidor (JSON string), para no esperar
    // al primer poll y no duplicar la carga que ya hizo el controlador.
    initial: { type: String, default: "[]" },
    // Total de avisos sin leer; la lista solo trae los más recientes (#2073).
    initialTotal: { type: [String, Number], default: 0 },
});

const notifications = ref([]);
const total = ref(0);
const count = computed(() => Math.max(total.value, notifications.value.length));
const notificationsJson = computed(() => JSON.stringify(notifications.value));

let timer = null;

const parseInitial = () => {
    try {
        const parsed = JSON.parse(props.initial);
        notifications.value = Array.isArray(parsed) ? parsed : Object.values(parsed || {});
    } catch (e) {
        notifications.value = [];
    }
    total.value = Number(props.initialTotal) || 0;
};

async function poll() {
    try {
        const { data } = await window.axios.get(ENDPOINT);
        notifications.value = data.notifications || [];
        total.value = Number(data.count) || 0;
    } catch (e) {
        // Silencioso: la campana nunca debe romper el header.
    }
}

function iniciarPolling() {
    if (timer) return;
    timer = setInterval(poll, INTERVALO_MS);
}

function detenerPolling() {
    if (timer) {
        clearInterval(timer);
        timer = null;
    }
}

function onVisibilityChange() {
    if (document.hidden) {
        detenerPolling();
    } else {
        poll();
        iniciarPolling();
    }
}

onMounted(() => {
    parseInitial();
    // Páginas que no traen los avisos del servidor (p. ej. Talento): pedirlos ya, sin esperar 30 s.
    if (!notifications.value.length) poll();
    iniciarPolling();
    document.addEventListener("visibilitychange", onVisibilityChange);
});

onUnmounted(() => {
    detenerPolling();
    document.removeEventListener("visibilitychange", onVisibilityChange);
});
</script>
