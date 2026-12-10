<template>
    <div class="be">
        <!-- Un entrenamiento puede ser documentación o un módulo del sistema (Irving, 10-dic). -->
        <div v-if="!propuestas" class="be-modo">
            <span class="ik-chico ik-tenue" id="be-modo-etiqueta">Le vas a enseñar</span>
            <div class="ik-segmentos" role="group" aria-labelledby="be-modo-etiqueta">
                <button type="button" class="ik-segmento" :aria-pressed="modo === 'documento' ? 'true' : 'false'" @click="modo = 'documento'"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Documentación</button>
                <button type="button" class="ik-segmento" :aria-pressed="modo === 'modulo' ? 'true' : 'false'" @click="modo = 'modulo'"><i class="bi bi-boxes" aria-hidden="true"></i>Un módulo del sistema</button>
            </div>
        </div>

        <div v-if="!datos.puede_entrenar && modo === 'documento' && !propuestas" class="ik-aviso ik-aviso--aviso be-aviso" role="status">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <p>La sección «Entrenar la base de conocimiento» no tiene una IA hija que funcione, así que todavía no se puede leer un documento.
                <button type="button" class="ik-enlace" @click="$emit('ir', 'hijas')">Asígnala en Hijas</button>. Mientras, puedes agregar fichas a mano en Conocimiento.</p>
        </div>

        <template v-if="modo === 'modulo' && !propuestas">
            <p class="ik-chico ik-tenue be-modulo-ayuda">Las IAs leen los registros del módulo en vivo: aquí dices qué tan delicado es, qué IAs lo consultan y lo que el equipo quiere que sepan de él.</p>
            <ia-conocimiento-modulos elegir :puede-editar="puedeEditar" :puede-hijas="puedeHijas" :oscuro="oscuro" @cambio="$emit('guardado')" />
        </template>

        <!-- Paso 1: el material -->
        <form v-else-if="!propuestas" class="ik-panel" @submit.prevent="leer">
            <div class="ik-panel-cabeza">
                <div>
                    <h2 class="ik-panel-titulo">Entrenar en un tema</h2>
                    <p class="ik-chico ik-tenue be-quieta">Pega un texto o sube un documento. La IA lo parte en fichas y tú las revisas antes de guardarlas: no se guarda nada solo.</p>
                </div>
            </div>
            <div class="ik-panel-cuerpo">
                <div class="be-material">
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="be-texto">Texto</label>
                        <textarea id="be-texto" v-model="texto" class="ik-campo be-texto" rows="12" :maxlength="60000"
                                  placeholder="Por ejemplo: la política de reconexión, los pasos para cambiar de plan, las preguntas frecuentes de facturación…" :disabled="!puedeEditar"></textarea>
                        <p class="ik-ayuda ik-num">{{ texto.length.toLocaleString('es-MX') }} de 60,000 caracteres.</p>
                    </div>
                    <div class="ik-grupo">
                        <span class="ik-etiqueta" id="be-archivo-etiqueta">Documento <span class="ik-opcional">(opcional)</span></span>
                        <label class="be-soltar" :class="{ 'be-soltar--encima': encima, 'be-soltar--con': archivo }" @dragover.prevent="encima = true" @dragleave="encima = false" @drop.prevent="soltar">
                            <input ref="archivo" class="ik-sr" type="file" :accept="aceptar" aria-labelledby="be-archivo-etiqueta" :disabled="!puedeEditar" @change="elegir">
                            <i :class="archivo ? 'bi bi-file-earmark-check' : 'bi bi-cloud-arrow-up'" aria-hidden="true"></i>
                            <span v-if="archivo"><strong>{{ archivo.name }}</strong><small>{{ tamano(archivo.size) }} · <button type="button" class="ik-enlace" @click.prevent="quitarArchivo">quitar</button></small></span>
                            <span v-else><strong>Arrástralo aquí o elígelo</strong><small>PDF, Word, Excel o texto · hasta 20 MB</small></span>
                        </label>
                        <p class="ik-ayuda">Si es un PDF escaneado (una foto), pega mejor el texto.</p>
                    </div>
                </div>
                <div class="be-opciones">
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="be-tema">Tema <span class="ik-opcional">(opcional)</span></label>
                        <input id="be-tema" v-model.trim="tema" class="ik-campo" list="be-temas" maxlength="80" placeholder="La IA lo decide" :disabled="!puedeEditar">
                        <datalist id="be-temas"><option v-for="t in datos.temas" :key="t.tema" :value="t.tema"></option></datalist>
                    </div>
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="be-nivel">Quién lo puede saber</label>
                        <select id="be-nivel" v-model="nivel" class="ik-campo" :disabled="!puedeEditar">
                            <option value="">Que la IA lo decida por ficha</option>
                            <option v-for="n in NIVELES" :key="n.clave" :value="n.clave">{{ n.etiqueta }} — {{ n.ayuda }}</option>
                        </select>
                    </div>
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="be-fuente">De dónde viene <span class="ik-opcional">(opcional)</span></label>
                        <input id="be-fuente" v-model.trim="fuente" class="ik-campo" maxlength="150" :placeholder="archivo ? archivo.name : 'Manual de cobranza 2026'" :disabled="!puedeEditar">
                    </div>
                </div>
                <div v-if="error" class="ik-aviso ik-aviso--alerta be-error" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><p>{{ error }}</p></div>
            </div>
            <div class="be-pie">
                <span class="ik-chico ik-tenue">{{ leyendo ? 'Leyendo… con documentos largos tarda hasta un par de minutos.' : '' }}</span>
                <button type="submit" class="ik-boton ik-boton--primario" :disabled="!puedeEditar || !datos.puede_entrenar || leyendo || (!texto.trim() && !archivo)">
                    <i :class="leyendo ? 'bi bi-arrow-repeat ik-girando' : 'bi bi-magic'" aria-hidden="true"></i>{{ leyendo ? 'Leyendo…' : 'Leer y proponer fichas' }}
                </button>
            </div>
        </form>

        <!-- Paso 2: revisar -->
        <section v-else class="ik-panel">
            <div class="ik-panel-cabeza">
                <div>
                    <h2 class="ik-panel-titulo">Revisa las fichas propuestas</h2>
                    <p class="ik-chico ik-tenue be-quieta">Corrige lo que haga falta y quita la marca de las que no quieras. Se guardan como «Entrenamiento»{{ fuenteFinal ? ` · ${fuenteFinal}` : '' }}.</p>
                </div>
                <span class="ik-pill ik-pill--acento ik-num">{{ incluidas.length }} de {{ propuestas.length }}</span>
            </div>
            <ol class="be-propuestas">
                <li v-for="(p, i) in propuestas" :key="i" class="be-propuesta" :class="{ 'be-propuesta--fuera': !p.incluir }">
                    <label class="ik-check be-incluir">
                        <input v-model="p.incluir" type="checkbox">
                        <span class="ik-sr">Guardar la ficha {{ i + 1 }}</span>
                    </label>
                    <div class="be-propuesta-campos">
                        <div class="be-propuesta-fila">
                            <input v-model.trim="p.titulo" class="ik-campo be-propuesta-titulo" :aria-label="`Título de la ficha ${i + 1}`" maxlength="190" :disabled="!p.incluir">
                            <input v-model.trim="p.tema" class="ik-campo be-propuesta-tema" list="be-temas" :aria-label="`Tema de la ficha ${i + 1}`" maxlength="80" :disabled="!p.incluir">
                            <select v-model="p.nivel" class="ik-campo be-propuesta-nivel" :aria-label="`Nivel de la ficha ${i + 1}`" :disabled="!p.incluir">
                                <option v-for="n in NIVELES" :key="n.clave" :value="n.clave">{{ n.etiqueta }}</option>
                            </select>
                        </div>
                        <textarea v-model="p.contenido" class="ik-campo be-propuesta-contenido" :rows="Math.min(10, Math.max(3, Math.ceil(p.contenido.length / 110)))" :aria-label="`Contenido de la ficha ${i + 1}`" :disabled="!p.incluir"></textarea>
                    </div>
                </li>
            </ol>
            <div class="be-pie">
                <button type="button" class="ik-boton" :disabled="guardando" @click="volver"><i class="bi bi-arrow-left" aria-hidden="true"></i>Volver al texto</button>
                <button type="button" class="ik-boton ik-boton--primario" :disabled="!incluidas.length || guardando || incompletas" @click="guardar">
                    <i v-if="guardando" class="bi bi-arrow-repeat ik-girando" aria-hidden="true"></i>Guardar {{ plural(incluidas.length, 'ficha', 'fichas') }}
                </button>
            </div>
        </section>
    </div>
</template>

<script>
import { message } from '../../../../helpers/toastMsg.js';
import { api, errorDe, NIVELES, plural } from './api.js';
import IAConocimientoModulos from './IAConocimientoModulos.vue';

export default {
    name: 'IAConocimientoEntrenar',
    components: { 'ia-conocimiento-modulos': IAConocimientoModulos },
    props: {
        datos: { type: Object, required: true },
        puedeEditar: { type: Boolean, default: false },
        puedeHijas: { type: Boolean, default: false },
        oscuro: { type: Boolean, default: false },
    },
    emits: ['ir', 'guardado'],
    setup() {
        return { NIVELES, plural };
    },
    data() {
        return { modo: 'documento', texto: '', archivo: null, tema: '', nivel: '', fuente: '', encima: false, leyendo: false, error: '', propuestas: null, guardando: false };
    },
    computed: {
        aceptar() {
            return (this.datos.extensiones || []).map(e => `.${e}`).join(',');
        },
        incluidas() {
            return (this.propuestas || []).filter(p => p.incluir);
        },
        incompletas() {
            return this.incluidas.some(p => !p.titulo || !p.tema || !p.contenido.trim());
        },
        fuenteFinal() {
            return this.fuente || this.archivo?.name || '';
        },
    },
    methods: {
        tamano(b) {
            return b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`;
        },
        elegir(e) {
            this.ponerArchivo(e.target.files?.[0] || null);
        },
        soltar(e) {
            this.encima = false;
            if (this.puedeEditar) this.ponerArchivo(e.dataTransfer.files?.[0] || null);
        },
        ponerArchivo(a) {
            this.error = '';
            if (!a) return;
            const ext = a.name.split('.').pop().toLowerCase();
            if (!(this.datos.extensiones || []).includes(ext)) {
                this.error = 'Ese tipo de archivo no lo puedo leer. Usa PDF, Word, Excel o texto.';
                return;
            }
            if (a.size > 20 * 1048576) {
                this.error = 'El archivo pesa más de 20 MB.';
                return;
            }
            this.archivo = a;
        },
        quitarArchivo() {
            this.archivo = null;
            if (this.$refs.archivo) this.$refs.archivo.value = '';
        },
        async leer() {
            this.leyendo = true;
            this.error = '';
            try {
                const datos = new FormData();
                datos.append('texto', this.texto);
                if (this.archivo) datos.append('archivo', this.archivo);
                if (this.tema) datos.append('tema', this.tema);
                if (this.nivel) datos.append('nivel', this.nivel);
                const r = await api.post('/ia/conocimiento/entrenar', datos, { timeout: 240000 });
                this.propuestas = r.data.fichas.map(f => ({ ...f, incluir: true }));
            } catch (e) {
                this.error = errorDe(e, 'No se pudo leer el texto. Intenta de nuevo.');
            } finally {
                this.leyendo = false;
            }
        },
        volver() {
            this.propuestas = null;
        },
        async guardar() {
            this.guardando = true;
            try {
                const r = await api.post('/ia/conocimiento/entrenar/guardar', {
                    fichas: this.incluidas.map(({ tema, titulo, contenido, nivel }) => ({ tema, titulo, contenido, nivel })),
                    fuente: this.fuenteFinal || null,
                });
                message(r.message);
                Object.assign(this.$data, { texto: '', archivo: null, tema: '', nivel: '', fuente: '', propuestas: null });
                this.$emit('guardado');
            } catch (e) {
                message(errorDe(e, 'No se pudieron guardar las fichas.'), 'error');
            } finally {
                this.guardando = false;
            }
        },
    },
};
</script>

<style scoped>
.be { container: be / inline-size; }
.be-aviso { margin-bottom: 16px; }
.be-modo { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
.be-modulo-ayuda { margin: 0 0 12px; max-width: 80ch; }
.be-quieta { margin: 2px 0 0; max-width: 80ch; }
.be-material { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); gap: 0 18px; }
.be-texto { min-height: 260px; }
.be-material > .ik-grupo:last-child { margin-bottom: 16px; }
.be-soltar {
    display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; min-height: 180px; padding: 18px;
    border: 1.5px dashed var(--cp-borde-campo); border-radius: 10px; text-align: center; cursor: pointer; color: var(--cp-tenue);
    transition: border-color .15s, background .15s;
}
.be-soltar > i { font-size: 26px; }
.be-soltar strong { display: block; color: var(--cp-tinta); font-weight: 600; overflow-wrap: anywhere; }
.be-soltar small { display: block; font-size: 12.5px; margin-top: 2px; }
.be-soltar:hover, .be-soltar--encima { border-color: var(--cp-acento); background: var(--cp-acento-suave); }
.be-soltar:focus-within { box-shadow: 0 0 0 2px var(--cp-superficie), 0 0 0 4px var(--cp-acento); }
.be-soltar--con { border-style: solid; border-color: var(--cp-acento); }
.be-soltar--con > i { color: var(--cp-acento); }
.be-opciones { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 14px; margin-top: 4px; }
.be-error { margin-top: 12px; }
.be-pie { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px 18px; border-top: 1px solid var(--cp-borde); }

.be-propuestas { list-style: none; margin: 0; padding: 0; }
.be-propuesta { display: flex; gap: 12px; padding: 14px 18px; border-bottom: 1px solid var(--cp-borde); }
.be-propuesta:last-child { border-bottom: 0; }
.be-incluir { padding-top: 9px; }
.be-propuesta-campos { flex: 1; min-width: 0; display: grid; gap: 8px; }
.be-propuesta-fila { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 200px) minmax(0, 150px); gap: 8px; }
.be-propuesta-titulo { font-weight: 600; }
.be-propuesta-contenido { min-height: 72px; }
.be-propuesta--fuera .be-propuesta-campos { opacity: .5; }

@container be (max-width: 820px) {
    .be-material, .be-opciones { grid-template-columns: 1fr; }
    .be-propuesta-fila { grid-template-columns: 1fr 1fr; }
    .be-propuesta-titulo { grid-column: 1 / -1; }
}
</style>
