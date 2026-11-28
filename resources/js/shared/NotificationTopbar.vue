<template>
    <q-card flat v-if="Object.keys(data).length > 0">
        <q-item>
            <q-item-section>
                <q-item-label class="text-bold">Notificaciones</q-item-label>
            </q-item-section>
            <q-item-section avatar>
                Pendiente ({{ resumen }})
            </q-item-section>
        </q-item>
        <q-separator />
        <q-card-section style="max-height: 50vh" class="scroll q-pa-none">
            <q-list>
                <q-item
                    v-for="n in data"
                    :key="`notification-${n.id}`"
                    class="notification-item"
                    clickable
                    @click="onClick(n)"
                >
                    <q-item-section avatar top>
                        <img
                            src="/assets/images/users/avatar-3.jpg"
                            class="rounded-circle avatar-sm"
                            alt="user-pic"
                        />
                    </q-item-section>
                    <q-item-section class="q-mx-md">
                        <q-item-label class="text-bold">
                            {{ user(n) ?? "Sistema MegaNet" }}
                        </q-item-label>
                        <q-item-label class="q-pb-xs">
                            {{ text(n) }}
                        </q-item-label>
                        <q-item-label caption>
                            <i class="mdi mdi-clock-outline"></i>
                            <span>{{ n.created_at }}</span>
                        </q-item-label>
                    </q-item-section>
                    <q-item-section avatar>
                        <q-btn
                            round
                            color="primary"
                            size="xs"
                            flat
                            icon="fa fa-eye-slash"
                            :href="`/read-notification/${n.id}`"
                        >
                            <q-tooltip> Marcar como leída </q-tooltip>
                        </q-btn>
                    </q-item-section>
                </q-item>
            </q-list>
        </q-card-section>
        <q-separator />
        <q-card-actions class="no-gutter-x q-pa-xs">
            <q-btn
                no-caps
                label="Marcar todo como leído"
                color="primary"
                style="width: 100% !important"
                href="/read-all-notifications"
            />
        </q-card-actions>
    </q-card>
</template>

<script setup>
import { computed, onMounted, ref, watch } from "vue";

defineOptions({
    name: "NotificationTopbar",
});

const props = defineProps({
    notifications: String,
    total: { type: Number, default: 0 },
});

const data = ref([]);

// "50 de 685" cuando la lista viene recortada; si caben todos, solo el número.
const resumen = computed(() => {
    const visibles = Object.keys(data.value).length;
    return props.total > visibles ? `${visibles} de ${props.total}` : `${visibles}`;
});

const parseNotifications = (raw) => {
    try {
        data.value = JSON.parse(raw) || [];
    } catch (e) {
        data.value = [];
    }
};

onMounted(() => {
    parseNotifications(props.notifications);
});

// #9990615 — el padre (NotificationBell) refresca la lista por polling; sin este watch
// el componente solo pintaría lo que llegó en el montaje inicial.
watch(() => props.notifications, (val) => {
    parseNotifications(val);
});

const user = (data) => {
    return _.isEmpty(data.reported_by)
        ? _.isEmpty(data.model.created_by)
            ? null
            : data.model.created_by
        : data.reported_by;
};

const text = (data) => {
    return _.isEmpty(data.topic) ? data.model.title : data.topic;
};

const onClick = (n) => {
    if (n.type !== "App\\Notifications\\StandardNotification") {
        location.href = `/tickets/notifica/${n.id}`;
    } else if (!_.isEmpty(n.model.base_url)) {
        location.href = `${n.model.base_url}${n.id}`;
    }
};
</script>
<style scoped>
.notification-iten > .q-focus-helper {
    width: auto !important;
}
</style>
