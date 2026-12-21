<template>
    <!-- «Registro» de una llamada de prueba (21-dic, pedido del usuario): por qué falló, lo que se dijeron la central y
         el proveedor, y las líneas de los logs que son de esa llamada. Antes había que buscarlas en Logs de terceros. -->
    <campanas-dialogo :abierto="!!llamada" variante="cajon" :oscuro="darkMode" titulo="Registro de la llamada"
                      :descripcion="descripcion" @cerrar="$emit('cerrar')">
        <p v-if="error" class="cp-error" role="alert">{{ error }} <button type="button" class="sr-enlace" @click="cargar">Reintentar</button></p>
        <p v-else-if="!registro" class="cp-tenue" role="status"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Cargando el registro…</p>

        <template v-if="registro">
            <div v-if="registro.motivo" class="sr-motivo" role="status">
                <i class="fa fa-exclamation-triangle" aria-hidden="true"></i><p>{{ registro.motivo }}</p>
            </div>
            <p v-else-if="registro.por_guardar" class="sr-nota" role="status"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> {{ registro.en_curso ? 'El registro se completa solo al terminar la llamada.' : 'Guardando el registro…' }}</p>
            <p v-if="registro.linea" class="sr-linea"><strong>Línea:</strong> {{ registro.linea }}</p>

            <section class="sr-parte" aria-labelledby="sr-sip">
                <h3 id="sr-sip" class="sr-titulo">Conversación con el proveedor</h3>
                <p v-if="registro.sip_nota" class="sr-nota">{{ registro.sip_nota }}</p>
                <ol v-else class="sr-sip">
                    <li v-for="(m, i) in registro.sip" :key="i">
                        <details :open="i === clave">
                            <summary :class="{ 'sr-rechazo': esRechazo(m) }">
                                <span class="sr-hora cp-num">{{ m.hora }}</span>
                                <span class="sr-quien"><i class="fa" :class="m.sale ? 'fa-arrow-right' : 'fa-arrow-left'" aria-hidden="true"></i>{{ m.sale ? 'Central' : 'Proveedor' }}</span>
                                <span class="sr-linea1">{{ m.linea }}</span>
                            </summary>
                            <pre class="sr-texto" tabindex="0">{{ m.texto }}</pre>
                        </details>
                    </li>
                </ol>
            </section>

            <section class="sr-parte" aria-labelledby="sr-ast">
                <h3 id="sr-ast" class="sr-titulo">Log de Asterisk</h3>
                <pre v-if="registro.asterisk.lineas.length" class="sr-texto" tabindex="0">{{ registro.asterisk.lineas.join('\n') }}</pre>
                <p v-else class="sr-nota">{{ notaAsterisk }}</p>
                <details v-if="registro.asterisk.otras.length" class="sr-otras">
                    <summary>{{ registro.asterisk.otras.length === 1 ? '1 aviso de otra cosa' : `${registro.asterisk.otras.length} avisos de otras cosas` }} en ese momento</summary>
                    <pre class="sr-texto" tabindex="0">{{ registro.asterisk.otras.join('\n') }}</pre>
                </details>
            </section>

            <section class="sr-parte" aria-labelledby="sr-sis">
                <h3 id="sr-sis" class="sr-titulo">Log del sistema</h3>
                <pre v-if="registro.sistema.length" class="sr-texto" tabindex="0">{{ registro.sistema.join('\n') }}</pre>
                <p v-else class="sr-nota">El sistema no anotó nada de Campañas en ese momento.</p>
            </section>

            <section class="sr-parte" aria-labelledby="sr-ev">
                <h3 id="sr-ev" class="sr-titulo">Pasos de la llamada</h3>
                <ul v-if="registro.eventos.length" class="sr-eventos">
                    <li v-for="(e, i) in registro.eventos" :key="i"><span class="sr-hora cp-num">{{ e.hora }}</span><span><strong>{{ e.que }}</strong><template v-if="e.detalle"> · {{ e.detalle }}</template></span></li>
                </ul>
                <p v-else class="sr-nota">Todavía no se ha marcado.</p>
            </section>
        </template>

        <template #pie>
            <button type="button" class="sr-boton" @click="$emit('cerrar')">Cerrar</button>
            <button type="button" class="sr-boton sr-boton--primario" :disabled="!registro" @click="copiar">
                <i class="fa" :class="copiado ? 'fa-check' : 'fa-copy'" aria-hidden="true"></i>{{ copiado ? 'Copiado' : 'Copiar todo' }}
            </button>
        </template>
    </campanas-dialogo>
</template>

<script>
import { darkMode } from '../../../hook/appConfig.js';
import { message } from '../../../helpers/toastMsg.js';
import CampanasDialogo from './CampanasDialogo.vue';

export default {
    name: 'SandboxRegistro',
    components: { CampanasDialogo },
    props: {
        llamada: { type: Object, default: null },   // la de la lista; null = cerrado
        baseUrl: { type: String, required: true },
    },
    emits: ['cerrar'],
    setup() {
        return { darkMode };
    },
    data() {
        return { registro: null, error: '', copiado: false, temporizador: null, pedido: 0 };
    },
    computed: {
        descripcion() {
            const l = this.llamada;
            return l ? [l.contacto, l.campana, this.registro?.marcada].filter(Boolean).join(' · ') : '';
        },
        // La respuesta que dice por qué: se abre sola.
        clave() {
            const s = this.registro?.sip || [];
            for (let i = s.length - 1; i >= 0; i--) if (this.esRechazo(s[i])) return i;
            return -1;
        },
        notaAsterisk() {
            const a = this.registro.asterisk;
            if (!a.leido) return 'No se pudo leer el log de Asterisk.';
            if (!a.llega) return 'El log de Asterisk ya no llega hasta la hora de esta llamada.';
            return 'Asterisk no anotó nada de esta llamada. Es lo normal cuando quien la rechaza es el proveedor.';
        },
    },
    watch: {
        'llamada.id': {
            immediate: true,
            handler(id) {
                clearTimeout(this.temporizador);
                this.pedido++;
                this.registro = null;
                this.error = '';
                this.copiado = false;
                if (id) this.cargar();
            },
        },
    },
    beforeUnmount() {
        clearTimeout(this.temporizador);
        this.pedido++;
    },
    methods: {
        // 401 y 407 son la petición normal de contraseña, salvo que sea lo último que contestó.
        esRechazo(m) {
            const c = m.sale ? 0 : Number((/^SIP\/2\.0 (\d{3})/.exec(m.linea) || [])[1] || 0);
            if (c < 400) return false;
            if (c !== 401 && c !== 407) return true;
            const s = this.registro.sip;
            return !s.slice(s.indexOf(m) + 1).some(x => x.sale && x.linea.startsWith('INVITE '));
        },
        async cargar() {
            const id = this.llamada?.id;
            if (!id) return;
            clearTimeout(this.temporizador);
            const pedido = ++this.pedido;
            this.error = '';
            try {
                const { data } = await axios.get(`${this.baseUrl}/llamadas/${id}/registro`);
                if (pedido !== this.pedido) return;   // se cerró o se abrió otra
                this.registro = data.registro;
                if (data.registro.por_guardar) this.temporizador = setTimeout(() => this.cargar(), 4000);
            } catch (e) {
                if (pedido !== this.pedido) return;
                this.error = e?.response?.status === 404 ? 'Esa llamada de prueba ya no existe.' : 'No se pudo cargar el registro.';
            }
        },
        async copiar() {
            try {
                await navigator.clipboard.writeText(this.registro.texto);
                this.copiado = true;
                setTimeout(() => { this.copiado = false; }, 2500);
            } catch (e) {
                message('No se pudo copiar. Selecciona el texto y cópialo a mano.', 'error');
            }
        },
    },
};
</script>

<style scoped>
.sr-motivo {
    display: flex; gap: 11px; align-items: flex-start; margin: 0 0 14px; padding: 12px 15px; border-radius: 10px;
    background: #fee2e2; color: #991b1b; font-size: 14px; line-height: 1.5;
}
.sr-motivo p { margin: 0; overflow-wrap: anywhere; }
.sr-motivo i { margin-top: 4px; }
.cd-dark .sr-motivo { background: rgba(239, 68, 68, .18); color: #fca5a5; }
.sr-linea { margin: 0 0 4px; font-size: 13px; line-height: 1.5; color: var(--cp-tenue); overflow-wrap: anywhere; }
.sr-linea strong { color: var(--cp-tinta); font-weight: 600; }
.sr-parte { margin-top: 20px; }
.sr-titulo { margin: 0 0 8px; font-size: 14px; font-weight: 600; color: var(--cp-tinta); }
.sr-nota { margin: 0; font-size: 13px; line-height: 1.5; color: var(--cp-tenue); max-width: 70ch; }

.sr-sip, .sr-eventos { list-style: none; margin: 0; padding: 0; border: 1px solid var(--cp-borde); border-radius: 10px; overflow: hidden; }
.sr-sip li + li, .sr-eventos li + li { border-top: 1px solid var(--cp-borde); }
.sr-sip summary { display: grid; grid-template-columns: 64px 98px minmax(0, 1fr); gap: 10px; align-items: baseline; padding: 9px 14px; font-size: 13px; cursor: pointer; list-style: none; }
.sr-sip summary::-webkit-details-marker { display: none; }
.sr-sip summary:hover { background: var(--cp-hover); }
.sr-sip summary:focus-visible, .sr-otras summary:focus-visible, .sr-texto:focus-visible { outline: 2px solid var(--cp-acento); outline-offset: -2px; }
.sr-hora { color: var(--cp-tenue); font-size: 12.5px; white-space: nowrap; }
.sr-quien { display: inline-flex; align-items: baseline; gap: 7px; color: var(--cp-tenue); white-space: nowrap; }
.sr-quien i { font-size: 11px; }
.sr-linea1 { color: var(--cp-tinta); font-weight: 500; overflow-wrap: anywhere; }
.sr-rechazo .sr-linea1, .sr-rechazo .sr-quien { color: var(--cp-alerta); font-weight: 600; }
.sr-texto {
    margin: 0; padding: 11px 14px; max-height: 340px; overflow: auto; border: 1px solid var(--cp-borde); border-radius: 10px;
    background: var(--cp-cabecera); color: var(--cp-tinta); font-size: 12px; line-height: 1.55; white-space: pre-wrap; overflow-wrap: anywhere;
}
.sr-sip .sr-texto { border: 0; border-top: 1px solid var(--cp-borde); border-radius: 0; }
.sr-otras { margin-top: 10px; }
.sr-otras summary { width: fit-content; font-size: 13px; color: var(--cp-acento); font-weight: 500; cursor: pointer; }
.sr-otras .sr-texto { margin-top: 8px; }
.sr-eventos li { display: grid; grid-template-columns: 64px minmax(0, 1fr); gap: 10px; align-items: baseline; padding: 9px 14px; font-size: 13px; line-height: 1.45; color: var(--cp-tinta); overflow-wrap: anywhere; }

.sr-boton {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 36px; padding: 7px 15px; border-radius: 8px;
    border: 1px solid var(--cp-borde-campo); background: var(--cp-superficie); color: var(--cp-tinta); font-size: 13px; font-weight: 500; cursor: pointer;
}
.sr-boton:hover:not(:disabled) { border-color: var(--cp-acento); color: var(--cp-acento); }
.sr-boton--primario, .sr-boton--primario:hover:not(:disabled) { background: var(--cp-acento); border-color: var(--cp-acento); color: var(--cp-acento-texto); font-weight: 600; }
.sr-boton:disabled { opacity: .5; cursor: default; }
.sr-enlace { border: 0; background: none; padding: 0; color: var(--cp-acento); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
@media (max-width: 767px) {
    .sr-boton, .sr-sip summary { min-height: 44px; }
    .sr-sip summary { grid-template-columns: 60px minmax(0, 1fr); }
    .sr-linea1 { grid-column: 1 / -1; }
}
</style>
