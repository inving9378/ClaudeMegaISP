<template>
    <div v-if="show" class="modal-backdrop fade show"></div>
    <div
        class="modal fade"
        :class="{ show: show, 'd-block': show }"
        :id="modalId"
        tabindex="-1"
        role="dialog"
        :aria-labelledby="`${modalId}-label`"
        :aria-hidden="show ? 'false' : 'true'"
        :aria-modal="show ? 'true' : null"
        ref="modalEl"
        @keydown.tab="atrapar"
    >
        <div class="modal-dialog" :class="`modal-${size}`">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" :id="`${modalId}-label`">
                        {{ title }}
                    </h5>
                    <button
                        type="button"
                        class="btn-close"
                        @click="closeModal"
                        aria-label="Cerrar"
                    ></button>
                </div>
                <div class="modal-body">
                    <slot name="body" />
                </div>
                <div class="modal-footer">
                    <button
                        v-if="!ocultarCancelar"
                        type="button"
                        class="btn btn-secondary"
                        @click="closeModal"
                    >
                        Cancelar
                    </button>
                    <slot name="footer" />
                </div>
            </div>

            <slot name="loading" />
        </div>
    </div>
</template>

<script setup>
import { defineProps, defineEmits, ref, watch, onUnmounted } from "vue";

const modalId = ref('modal-' + Math.random().toString(36).slice(2, 11));

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: "<<Titulo>>",
    },
    size: {
        type: String,
        default: "md",
    },
    // 7-dic-2026: opcionales; las ventanas que no los pasan quedan igual.
    // ocultarCancelar: la ventana pone su propio «Cancelar» en el footer.
    ocultarCancelar: {
        type: Boolean,
        default: false,
    },
    // atraparFoco: Tab no sale de la ventana y, al cerrar, el foco vuelve a donde estaba.
    // No se activa en todas: un q-select abre su menú fuera de la ventana.
    atraparFoco: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["update:show"]);

const closeModal = () => {
    emit("update:show", false);
};

const modalEl = ref(null);
let focoPrevio = null;
const ENFOCABLES = 'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
const atrapar = (ev) => {
    if (!props.atraparFoco || !modalEl.value) return;
    const lista = [...modalEl.value.querySelectorAll(ENFOCABLES)].filter((el) => el.offsetParent !== null);
    if (!lista.length) return;
    const primero = lista[0];
    const ultimo = lista[lista.length - 1];
    if (ev.shiftKey && document.activeElement === primero) {
        ev.preventDefault();
        ultimo.focus();
    } else if (!ev.shiftKey && document.activeElement === ultimo) {
        ev.preventDefault();
        primero.focus();
    }
};

// Bloquear scroll del body mientras el modal está abierto (equivalente a body.modal-open de Bootstrap JS)
const lockBody = () => {
    const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
    document.body.classList.add('modal-open');
    if (scrollbarWidth > 0) {
        document.body.style.paddingRight = scrollbarWidth + 'px';
    }
};
const unlockBody = () => {
    // Solo desbloquear si no hay otro modal abierto
    const otherModals = document.querySelectorAll('.modal.show.d-block');
    if (otherModals.length <= 1) {
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('padding-right');
    }
};

watch(() => props.show, (val) => {
    val ? lockBody() : unlockBody();
    if (!props.atraparFoco) return;
    if (val) {
        focoPrevio = document.activeElement;
    } else if (focoPrevio && document.contains(focoPrevio)) {
        focoPrevio.focus();
        focoPrevio = null;
    }
}, { immediate: true });

onUnmounted(() => unlockBody());
</script>

<style scoped>
.modal-backdrop {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background-color: rgba(0, 0, 0, 0.5); /* estándar Bootstrap */
    z-index: 1040;                         /* debajo del modal (Bootstrap modal=1055) */
}
/* 7-dic-2026: la × y los botones de la ventana muestran el foco del teclado (una regla global lo quitaba). */
.btn-close:focus-visible,
.modal-footer .btn:focus-visible {
    outline: 2px solid var(--mn-principal, #1e88e5) !important;
    outline-offset: 2px;
}
</style>
