<template>
    <div class="bs">
        <div class="ik-aviso bs-estado" :class="{ 'ik-aviso--aviso': !aprendeSola }" role="status">
            <i :class="aprendeSola ? 'bi bi-arrow-repeat' : 'bi bi-pause-circle'" aria-hidden="true"></i>
            <p v-if="aprendeSola">
                Aprende sola cada hora, de hasta {{ datos.padre.max_chats_por_hora }} chats. En los últimos 7 días aprendió {{ plural(datos.resumen.aprendidas_7d, 'cosa', 'cosas') }}.
            </p>
            <p v-else-if="!datos.padre.aprendizaje_automatico">
                No está aprendiendo de los chats: está apagado en la IA padre. <button type="button" class="ik-enlace" @click="$emit('ir', 'padre')">Encenderlo</button>
            </p>
            <p v-else>
                No está aprendiendo: la sección «Aprender de los chats» no tiene una IA hija que funcione. <button type="button" class="ik-enlace" @click="$emit('ir', 'hijas')">Asignarla en Hijas</button>
            </p>
        </div>

        <section class="ik-panel">
            <div class="ik-panel-cabeza">
                <div class="ik-segmentos" role="group" aria-label="Qué ver">
                    <button v-for="s in SEGMENTOS" :key="s.clave" type="button" class="ik-segmento" :aria-pressed="estado === s.clave ? 'true' : 'false'" @click="ver(s.clave)">
                        {{ s.etiqueta }}<span v-if="s.clave === 'pendiente'" class="ik-segmento-n">{{ datos.resumen.sugerencias }}</span>
                    </button>
                </div>
                <p class="ik-chico ik-tenue bs-explica">{{ SEGMENTOS.find(s => s.clave === estado).ayuda }}</p>
            </div>

            <div v-if="cargando && !lista.length" class="ik-cargando"><span></span><span></span><span></span></div>
            <div v-else-if="error" class="bs-relleno"><div class="ik-aviso ik-aviso--alerta" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><p>{{ error }} <button type="button" class="ik-enlace" @click="cargar(pagina.actual)">Reintentar</button></p></div></div>
            <div v-else-if="!lista.length" class="ik-vacio">
                <i class="bi bi-lightbulb" aria-hidden="true"></i>
                <strong>{{ VACIOS[estado].titulo }}</strong>
                <p>{{ VACIOS[estado].texto }}</p>
            </div>
            <ul v-else class="bs-lista">
                <li v-for="s in lista" :key="s.id" class="bs-item">
                    <div class="bs-item-cabeza">
                        <span class="ik-pill" :class="TIPO_CLASE[s.tipo]">{{ s.tipo_etiqueta }}</span>
                        <span v-if="s.nivel" class="ik-pill ik-nivel" :class="`ik-nivel--${s.nivel}`">{{ nivelEtiqueta(s.nivel) }}</span>
                        <span class="ik-chico ik-tenue bs-de">
                            {{ cuando(s.fecha) }}<template v-if="s.hija"> · {{ s.hija }}</template>
                            <template v-if="s.chat"> · <a :href="`/ia/chats#${s.chat.id}`" class="bs-chat">{{ s.chat.canal }}{{ s.chat.titulo ? ': ' + s.chat.titulo : '' }}</a></template>
                        </span>
                    </div>

                    <!-- Revisando: se puede corregir antes de aprobar -->
                    <form v-if="editando && editando.id === s.id" class="bs-editar" @submit.prevent="aprobar(s)">
                        <div class="bs-editar-fila">
                            <input v-model.trim="editando.titulo" class="ik-campo ik-fuerte" maxlength="190" aria-label="Título" required data-autofoco>
                            <input v-model.trim="editando.tema" class="ik-campo" list="bs-temas" maxlength="80" aria-label="Tema" required>
                            <select v-model="editando.nivel" class="ik-campo" aria-label="Quién lo puede saber">
                                <option v-for="n in NIVELES" :key="n.clave" :value="n.clave">{{ n.etiqueta }}</option>
                            </select>
                        </div>
                        <textarea v-model="editando.contenido" class="ik-campo" rows="4" aria-label="Contenido" required
                                  :placeholder="s.tipo === 'pregunta_sin_respuesta' ? 'Escribe la respuesta: así la sabrán todas las IAs.' : ''"></textarea>
                        <datalist id="bs-temas"><option v-for="t in datos.temas" :key="t.tema" :value="t.tema"></option></datalist>
                        <div class="ik-acciones bs-editar-acciones">
                            <button type="button" class="ik-boton" @click="editando = null">Cancelar</button>
                            <button type="submit" class="ik-boton ik-boton--primario" :disabled="procesando === s.id || !editando.contenido.trim()">Aprobar y guardar</button>
                        </div>
                    </form>
                    <template v-else>
                        <p class="bs-titulo">{{ s.titulo }}</p>
                        <p v-if="s.contenido" class="bs-contenido ik-texto">{{ s.contenido }}</p>
                        <p v-if="s.motivo" class="ik-chico bs-motivo"><i class="bi bi-shield-exclamation" aria-hidden="true"></i> {{ s.motivo }}</p>
                        <div v-if="puedeEditar && s.estado === 'pendiente'" class="ik-acciones bs-acciones">
                            <button type="button" class="ik-boton ik-boton--chico ik-boton--primario" @click="revisar(s)">
                                {{ s.tipo === 'pregunta_sin_respuesta' ? 'Responder' : 'Revisar y aprobar' }}
                            </button>
                            <button type="button" class="ik-boton ik-boton--chico" :disabled="procesando === s.id" @click="rechazar(s)">Descartar</button>
                        </div>
                        <div v-else-if="puedeEditar && s.automatica && s.ficha_vigente" class="ik-acciones bs-acciones">
                            <button type="button" class="ik-boton ik-boton--chico ik-boton--peligro" :disabled="procesando === s.id" @click="deshacer(s)">Quitar de la base</button>
                        </div>
                        <p v-else-if="s.automatica && s.estado === 'rechazada'" class="ik-chico ik-tenue bs-nota">Se quitó de la base.</p>
                    </template>
                </li>
            </ul>

            <div v-if="pagina.ultima > 1" class="ik-paginacion">
                <span class="ik-num">Página {{ pagina.actual }} de {{ pagina.ultima }}</span>
                <div class="ik-paginacion-botones">
                    <button type="button" class="ik-boton ik-boton--chico" :disabled="pagina.actual <= 1 || cargando" @click="cargar(pagina.actual - 1)"><i class="bi bi-chevron-left" aria-hidden="true"></i>Anterior</button>
                    <button type="button" class="ik-boton ik-boton--chico" :disabled="pagina.actual >= pagina.ultima || cargando" @click="cargar(pagina.actual + 1)">Siguiente<i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                </div>
            </div>
        </section>
    </div>
</template>

<script>
import Swal from 'sweetalert2';
import { message } from '../../../../helpers/toastMsg.js';
import { api, cuando, errorDe, NIVELES, nivelEtiqueta, plural } from './api.js';

const SEGMENTOS = [
    { clave: 'pendiente', etiqueta: 'Por revisar', ayuda: 'Lo que dijeron los clientes, lo que la IA no supo y lo que trae datos personales. Nada de esto lo saben las IAs hasta que lo apruebes.' },
    { clave: 'aprendidas', etiqueta: 'Aprendió sola', ayuda: 'Lo que contestó el equipo o le corrigieron a JARVIS. Ya lo saben las IAs; si algo está mal, quítalo.' },
    { clave: 'aplicada', etiqueta: 'Aprobadas', ayuda: 'Lo que ya entró a la base.' },
    { clave: 'rechazada', etiqueta: 'Descartadas', ayuda: 'Lo que se descartó o se quitó.' },
];
const VACIOS = {
    pendiente: { titulo: 'Nada por revisar', texto: 'Cuando la IA saque algo de un chat que necesite tu visto bueno, aparece aquí.' },
    aprendidas: { titulo: 'Todavía no aprende nada sola', texto: 'Aprende de los chats donde contestó una persona del equipo o le corrigieron a JARVIS.' },
    aplicada: { titulo: 'Sin aprobadas', texto: 'Lo que apruebes en «Por revisar» queda aquí.' },
    rechazada: { titulo: 'Sin descartadas', texto: 'Lo que descartes queda aquí.' },
};
const TIPO_CLASE = { respuesta_persona: 'ik-pill--ok', correccion: 'ik-pill--ok', pregunta_sin_respuesta: 'ik-pill--aviso', dato_cliente: 'ik-pill--acento', entrenamiento: '' };

export default {
    name: 'IAConocimientoSugerencias',
    props: {
        datos: { type: Object, required: true },
        puedeEditar: { type: Boolean, default: false },
        oscuro: { type: Boolean, default: false },
    },
    emits: ['ir', 'cambio'],
    setup() {
        return { SEGMENTOS, VACIOS, TIPO_CLASE, NIVELES, plural };
    },
    data() {
        return { estado: 'pendiente', lista: [], pagina: { actual: 1, ultima: 1 }, cargando: false, error: '', editando: null, procesando: null };
    },
    computed: {
        aprendeSola() {
            return !!(this.datos.padre.aprendizaje_automatico && this.datos.puede_aprender);
        },
    },
    mounted() {
        this.cargar(1);
    },
    methods: {
        cuando, nivelEtiqueta,
        ver(estado) {
            this.estado = estado;
            this.editando = null;
            this.cargar(1);
        },
        async cargar(p = 1) {
            this.cargando = true;
            this.error = '';
            try {
                const r = await api.get('/ia/conocimiento/sugerencias', { estado: this.estado, page: p });
                this.lista = r.data;
                this.pagina = { actual: r.current_page, ultima: r.last_page };
            } catch (e) {
                this.error = errorDe(e, 'No se pudieron cargar las sugerencias.');
            } finally {
                this.cargando = false;
            }
        },
        revisar(s) {
            this.editando = { id: s.id, tema: s.tema || 'general', titulo: s.titulo, contenido: s.contenido || '', nivel: s.nivel || 'clientes' };
        },
        async aprobar(s) {
            this.procesando = s.id;
            try {
                const r = await api.post(`/ia/conocimiento/sugerencias/${s.id}/aprobar`, this.editando);
                message(r.message);
                this.editando = null;
                await this.cargar(this.pagina.actual);
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo aprobar.'), 'error');
            } finally {
                this.procesando = null;
            }
        },
        async rechazar(s) {
            this.procesando = s.id;
            try {
                const r = await api.post(`/ia/conocimiento/sugerencias/${s.id}/rechazar`);
                message(r.message);
                await this.cargar(this.pagina.actual);
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo descartar.'), 'error');
            } finally {
                this.procesando = null;
            }
        },
        async deshacer(s) {
            const r = await Swal.fire({
                icon: 'warning', title: `¿Quitar «${s.titulo}»?`, text: 'Las IAs dejan de saberlo. La ficha queda en su historial por si la quieres regresar.',
                showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#b42318', reverseButtons: true, focusCancel: true,
            });
            if (!r.isConfirmed) return;
            this.procesando = s.id;
            try {
                const res = await api.post(`/ia/conocimiento/sugerencias/${s.id}/deshacer`);
                message(res.message);
                await this.cargar(this.pagina.actual);
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo quitar.'), 'error');
            } finally {
                this.procesando = null;
            }
        },
    },
};
</script>

<style scoped>
.bs-estado { margin-bottom: 16px; }
.bs-explica { margin: 0; flex: 1 1 320px; max-width: 72ch; }
.bs-relleno { padding: 18px; }
.bs-lista { list-style: none; margin: 0; padding: 0; }
.bs-item { padding: 14px 18px; border-bottom: 1px solid var(--cp-borde); }
.bs-item:last-child { border-bottom: 0; }
.bs-item-cabeza { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.bs-de { margin-left: auto; }
.bs-chat { color: var(--cp-acento); text-underline-offset: 3px; }
.bs-titulo { margin: 8px 0 0; font-weight: 600; font-size: 14px; }
.bs-contenido { margin: 4px 0 0; color: var(--cp-tinta); max-width: 80ch; }
.bs-motivo { margin: 8px 0 0; color: var(--ik-aviso); }
.bs-acciones { margin-top: 10px; }
.bs-nota { margin: 8px 0 0; }
.bs-editar { display: grid; gap: 8px; margin-top: 10px; }
.bs-editar-fila { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 200px) minmax(0, 150px); gap: 8px; }
.bs-editar-acciones { justify-content: flex-end; }
@media (max-width: 720px) {
    .bs-editar-fila { grid-template-columns: 1fr; }
    .bs-de { margin-left: 0; width: 100%; }
}
</style>
