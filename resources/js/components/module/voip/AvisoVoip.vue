<template>
    <!-- Solo existe mientras hay algo que decir: una caja vacía en esa esquina tapaba los clics de la
         burbuja del mini-teléfono de MegaVoz. -->
    <Transition name="voip-aviso">
        <div v-if="aviso" class="voip-aviso" :class="`is-${aviso.tipo}`"
             :role="aviso.tipo === 'error' ? 'alert' : 'status'" @mouseenter="esperar" @mouseleave="contar">
            <i :class="icono" aria-hidden="true"></i>
            <div class="voip-aviso-texto">
                <strong>{{ aviso.texto }}</strong>
                <small v-if="aviso.detalle">{{ aviso.detalle }}</small>
            </div>
            <button type="button" aria-label="Cerrar aviso" @click="$emit('cerrar')">
                <i class="fa fa-times" aria-hidden="true"></i>
            </button>
        </div>
    </Transition>
</template>

<script>
// Aviso de las pantallas de VoIP. No usa las clases de Bootstrap a propósito: toastr pinta de negro todo lo que
// se llame «.toast», y «text-bg-success/danger» no existen en el Bootstrap del tema (5.0.2). Con las dos cosas el
// aviso salía negro con letra casi negra (24-dic).
const ICONOS = { success: 'fa fa-check-circle', warning: 'fa fa-exclamation-triangle', error: 'fa fa-times-circle' };
// El error se queda hasta que lo cierren: hay que alcanzar a leerlo.
const DURA_MS = { success: 5000, warning: 9000 };

export default {
    name: 'AvisoVoip',

    props: {
        // { texto, tipo: 'success' | 'warning' | 'error', detalle }
        aviso: { type: Object, default: null },
    },

    emits: ['cerrar'],

    computed: {
        icono() { return ICONOS[this.aviso?.tipo] ?? ICONOS.success; },
    },

    watch: {
        aviso() { this.contar(); },
    },

    beforeUnmount() { this.esperar(); },

    methods: {
        contar() {
            this.esperar();
            const ms = DURA_MS[this.aviso?.tipo];
            if (ms) this.reloj = setTimeout(() => this.$emit('cerrar'), ms);
        },
        esperar() { clearTimeout(this.reloj); },
    },
};
</script>

<style>
/* Arriba de los botones redondos de la esquina (teléfono, ayuda, IA), que llegan a 84px del borde. */
.voip-aviso {
    position: fixed; right: 16px; bottom: calc(96px + env(safe-area-inset-bottom, 0px)); z-index: 11000;
    display: flex; align-items: flex-start; gap: 12px;
    width: max-content; max-width: min(420px, calc(100vw - 32px)); padding: 12px 8px 12px 16px;
    border-radius: 12px; box-shadow: 0 8px 24px rgba(0, 0, 0, .24);
    background: #15803d; font-size: 14px; line-height: 1.45;
}
.voip-aviso.is-warning { background: #b45309; }
.voip-aviso.is-error   { background: #b91c1c; }
/* Con el menú de abajo (celular) hay además un botón de buscar, que llega a 128px. */
@media (max-width: 992px) { .voip-aviso { bottom: calc(140px + env(safe-area-inset-bottom, 0px)); } }
/* El color va en cada pieza: el modo oscuro pinta iconos y textos por su cuenta. */
.voip-aviso, .voip-aviso i, .voip-aviso strong, .voip-aviso small { color: #fff; }
.voip-aviso > i { margin-top: 2px; font-size: 16px; }
.voip-aviso-texto { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.voip-aviso-texto > strong { display: block; font-weight: 600; }
.voip-aviso-texto > small { display: block; max-height: 9em; margin-top: 2px; overflow-y: auto; font-size: 13px; }
.voip-aviso > button {
    flex: none; display: grid; place-items: center; width: 32px; height: 32px; margin: -6px 0;
    padding: 0; border: 0; border-radius: 8px; background: none;
}
.voip-aviso > button:hover { background: rgba(255, 255, 255, .16); }
.voip-aviso > button:focus-visible { outline: 2px solid #fff; outline-offset: -2px; }

.voip-aviso-enter-active { transition: transform .2s cubic-bezier(.16, 1, .3, 1), opacity .2s; }
.voip-aviso-leave-active { transition: opacity .15s; }
.voip-aviso-enter-from { opacity: 0; transform: translateY(8px); }
.voip-aviso-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) {
    .voip-aviso-enter-active, .voip-aviso-leave-active { transition: none; }
}
</style>
