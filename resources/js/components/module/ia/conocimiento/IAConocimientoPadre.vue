<template>
    <div class="bp">
        <form class="ik-panel" @submit.prevent="guardar">
            <div class="ik-panel-cabeza">
                <div>
                    <h2 class="ik-panel-titulo">La IA padre</h2>
                    <p class="ik-chico ik-tenue bp-quieta">Lo que todas las hijas reciben primero, antes de su propia personalidad.</p>
                </div>
                <span v-if="padre.updated_at" class="ik-chico ik-tenue">Último cambio: {{ fecha(padre.updated_at) }}</span>
            </div>
            <div class="ik-panel-cuerpo">
                <div class="ik-seccion">
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="bp-nombre">Nombre</label>
                        <input id="bp-nombre" v-model.trim="f.nombre" class="ik-campo" maxlength="120" :readonly="!puedeEditar" required>
                    </div>
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="bp-identidad">Quién es</label>
                        <textarea id="bp-identidad" v-model="f.identidad" class="ik-campo" rows="4" maxlength="5000" :readonly="!puedeEditar"></textarea>
                        <p class="ik-ayuda">Qué es Meganet y qué son sus IAs. Corto: lo largo va en el Conocimiento.</p>
                    </div>
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="bp-reglas">Reglas para todas</label>
                        <textarea id="bp-reglas" v-model="f.reglas" class="ik-campo" rows="7" maxlength="8000" :readonly="!puedeEditar"></textarea>
                        <p class="ik-ayuda">Lo que ninguna IA puede hacer, sin importar dónde trabaje: inventar precios, compartir datos de un cliente con otro…</p>
                    </div>
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="bp-tono">Tono</label>
                        <textarea id="bp-tono" v-model="f.tono" class="ik-campo" rows="2" maxlength="2000" :readonly="!puedeEditar"></textarea>
                    </div>
                </div>

                <div class="ik-seccion">
                    <h3 class="ik-seccion-titulo">Cómo aprende</h3>
                    <p class="ik-seccion-desc">
                        Cada hora revisa los chats que ya terminaron. Lo que contestó una persona del equipo o lo que un empleado le corrigió a JARVIS entra solo,
                        marcado como «Aprendido» y se puede quitar. Lo que dice un cliente nunca entra solo: queda en Sugerencias.
                    </p>
                    <div class="ik-grupo">
                        <label class="ik-switch">
                            <input v-model="f.aprendizaje_automatico" type="checkbox" :disabled="!puedeEditar">
                            <span class="ik-switch-pista" aria-hidden="true"></span>
                            <span class="ik-switch-texto">Aprender sola de los chats<small>Apagado, solo se agrega conocimiento a mano o con Entrenar.</small></span>
                        </label>
                    </div>
                    <div class="ik-par">
                        <div class="ik-grupo">
                            <label class="ik-etiqueta" for="bp-chats">Chats que revisa por hora</label>
                            <input id="bp-chats" v-model.number="f.max_chats_por_hora" class="ik-campo ik-num" type="number" min="1" max="200" :readonly="!puedeEditar" :disabled="!f.aprendizaje_automatico">
                            <p class="ik-ayuda">Cada chat revisado es una consulta a la IA: más chats, más costo.</p>
                        </div>
                        <div class="ik-grupo">
                            <label class="ik-etiqueta" for="bp-tope">Conocimiento por mensaje (caracteres)</label>
                            <input id="bp-tope" v-model.number="f.max_caracteres_conocimiento" class="ik-campo ik-num" type="number" min="1000" max="40000" step="500" :readonly="!puedeEditar">
                            <p class="ik-ayuda">Cuánto de la base acompaña a cada mensaje. Solo va lo que tiene que ver con la pregunta.</p>
                        </div>
                    </div>
                </div>
            </div>
            <div v-if="puedeEditar" class="bp-pie">
                <span class="ik-chico ik-tenue">{{ cambiado ? 'Tienes cambios sin guardar.' : 'Todo guardado.' }}</span>
                <div class="ik-acciones">
                    <button v-if="cambiado" type="button" class="ik-boton" @click="deshacer">Deshacer</button>
                    <button type="submit" class="ik-boton ik-boton--primario" :disabled="!cambiado || guardando">
                        <i v-if="guardando" class="bi bi-arrow-repeat ik-girando" aria-hidden="true"></i>Guardar
                    </button>
                </div>
            </div>
        </form>

        <aside class="ik-panel bp-vista" aria-labelledby="bp-vista-titulo">
            <div class="ik-panel-cabeza">
                <h2 id="bp-vista-titulo" class="ik-panel-titulo">Así empieza cada hija</h2>
            </div>
            <div class="ik-panel-cuerpo">
                <pre class="ik-caja-texto bp-pre">{{ vista }}</pre>
                <p class="ik-ayuda">Después sigue «Tú eres…» con la personalidad de cada hija y el conocimiento que le toca. Mira cada una en Hijas → Ver lo que recibe.</p>
            </div>
        </aside>
    </div>
</template>

<script>
import { message } from '../../../../helpers/toastMsg.js';
import { api, errorDe, fecha } from './api.js';

const CAMPOS = ['nombre', 'identidad', 'reglas', 'tono', 'aprendizaje_automatico', 'max_chats_por_hora', 'max_caracteres_conocimiento'];
const copia = (p) => Object.fromEntries(CAMPOS.map(c => [c, p?.[c] ?? (c === 'aprendizaje_automatico' ? false : '')]));

export default {
    name: 'IAConocimientoPadre',
    props: {
        padre: { type: Object, required: true },
        puedeEditar: { type: Boolean, default: false },
        oscuro: { type: Boolean, default: false },
    },
    emits: ['guardado'],
    data() {
        return { f: copia(this.padre), guardando: false };
    },
    computed: {
        cambiado() {
            const o = copia(this.padre);
            return CAMPOS.some(c => String(this.f[c] ?? '') !== String(o[c] ?? ''));
        },
        vista() {
            const partes = [(this.f.identidad || '').trim()];
            if ((this.f.reglas || '').trim()) partes.push(`## Reglas para todas\n${this.f.reglas.trim()}`);
            if ((this.f.tono || '').trim()) partes.push(`## Tono\n${this.f.tono.trim()}`);
            return `# ${this.f.nombre || 'IA padre'}\n${partes.filter(Boolean).join('\n\n')}`;
        },
    },
    watch: {
        padre() { this.f = copia(this.padre); },
    },
    methods: {
        fecha,
        deshacer() { this.f = copia(this.padre); },
        async guardar() {
            this.guardando = true;
            try {
                const r = await api.post('/ia/conocimiento/padre', { ...this.f, aprendizaje_automatico: !!this.f.aprendizaje_automatico });
                message(r.message);
                this.$emit('guardado');
            } catch (e) {
                message(errorDe(e, 'No se pudo guardar la IA padre.'), 'error');
            } finally {
                this.guardando = false;
            }
        },
    },
};
</script>

<style scoped>
.bp { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); gap: 18px; align-items: start; container: bp / inline-size; }
.bp-quieta { margin: 2px 0 0; }
.bp-pie {
    position: sticky; bottom: 0; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;
    padding: 12px 18px; border-top: 1px solid var(--cp-borde); background: var(--cp-superficie); border-radius: 0 0 12px 12px;
}
.bp-vista { position: sticky; top: 16px; }
.bp-pre { max-height: 560px; }
@media (max-width: 1100px) {
    .bp { grid-template-columns: 1fr; }
    .bp-vista { position: static; }
}
</style>
