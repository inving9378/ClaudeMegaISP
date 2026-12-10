<template>
    <div class="bh">
        <div v-if="sinIA.length" class="ik-aviso ik-aviso--aviso bh-sin-ia" role="status">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <details class="bh-sin-ia-texto" :open="sinIA.length <= 3">
                <summary><strong>{{ plural(sinIA.length, 'sección no tiene', 'secciones no tienen') }} IA hija: no funciona{{ sinIA.length === 1 ? '' : 'n' }}.</strong>
                    <span class="bh-sin-ia-ver">Ver cuál{{ sinIA.length === 1 ? '' : 'es' }} y asignarles una</span></summary>
                <ul class="bh-sin-ia-lista">
                    <li v-for="s in sinIA" :key="s.clave">
                        <span><span class="ik-tenue">{{ s.grupo }} ·</span> {{ s.nombre }}</span>
                        <select v-if="puedeEditar" class="ik-campo bh-asignar-rapido" :aria-label="`Asignar ${s.nombre}`" :disabled="asignando === s.clave" @change="asignar(s.clave, $event.target.value)">
                            <option value="">Asignar a…</option>
                            <option v-for="h in info.hijas" :key="h.id" :value="h.id">{{ h.nombre }}</option>
                        </select>
                    </li>
                </ul>
            </details>
        </div>

        <div class="bh-cuerpo">
            <!-- Lista -->
            <nav class="ik-panel bh-lista" aria-label="IAs hijas">
                <div class="ik-panel-cabeza bh-lista-cabeza">
                    <h2 class="ik-panel-titulo">IAs hijas <span class="ik-tenue ik-num">{{ info.hijas.length }}</span></h2>
                    <button v-if="puedeEditar" type="button" class="ik-boton ik-boton--chico" @click="nueva"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nueva</button>
                </div>
                <ul class="bh-items">
                    <li v-for="h in info.hijas" :key="h.id">
                        <button type="button" class="bh-item" :aria-current="sel && sel.id === h.id ? 'true' : null" @click="seleccionar(h.id)">
                            <span class="bh-item-fila">
                                <span class="bh-item-nombre">{{ h.nombre }}</span>
                                <span class="ik-escalera" :title="`Sabe hasta: ${nivelEtiqueta(h.nivel)}`" aria-hidden="true">
                                    <span v-for="k in 4" :key="k" :class="{ 'ik-ve': k <= nivelIndice(h.nivel) + 1 }"></span>
                                </span>
                            </span>
                            <span class="bh-item-fila bh-item-meta">
                                <span>{{ info.canales[h.canal] || h.canal }} · {{ plural(h.secciones.length, 'sección', 'secciones') }}</span>
                                <span v-if="!h.activa" class="ik-pill">Apagada</span>
                                <span v-else-if="h.usar_conocimiento" class="ik-pill ik-pill--acento">Usa la base</span>
                            </span>
                        </button>
                    </li>
                </ul>
            </nav>

            <!-- Detalle -->
            <section v-if="sel" class="ik-panel bh-detalle" :aria-label="sel.id ? sel.nombre : 'Nueva IA'">
                <form id="bh-form" @submit.prevent="guardar">
                    <div class="ik-panel-cabeza">
                        <div class="bh-detalle-titulo">
                            <h2 class="ik-panel-titulo">{{ sel.id ? sel.nombre : 'Nueva IA hija' }}</h2>
                            <p v-if="sel.id" class="ik-chico ik-tenue bh-quieta">
                                {{ sel.de_fabrica ? 'De fábrica' : 'Creada aquí' }}<template v-if="sel.integracion"> · {{ sel.integracion }}{{ sel.modelo ? ' · ' + sel.modelo : '' }}</template>
                            </p>
                        </div>
                        <div class="bh-interruptores">
                            <label class="ik-switch">
                                <input v-model="f.activa" type="checkbox" :disabled="!puedeEditar">
                                <span class="ik-switch-pista" aria-hidden="true"></span>
                                <span class="ik-switch-texto">Encendida</span>
                            </label>
                        </div>
                    </div>

                    <div class="ik-panel-cuerpo">
                        <!-- Base de conocimiento -->
                        <div class="bh-base" :class="{ 'bh-base--on': f.usar_conocimiento }">
                            <label class="ik-switch">
                                <input v-model="f.usar_conocimiento" type="checkbox" :disabled="!puedeEditar">
                                <span class="ik-switch-pista" aria-hidden="true"></span>
                                <span class="ik-switch-texto"><strong>Usar la base de conocimiento</strong>
                                    <small v-if="f.usar_conocimiento">Recibe lo de la IA padre, su personalidad y lo que sabe hasta su nivel, en cada mensaje.</small>
                                    <small v-else>Apagado, sigue exactamente como antes, con sus instrucciones de siempre. Pruébala abajo antes de encenderlo.</small>
                                </span>
                            </label>
                        </div>

                        <div class="ik-seccion">
                            <div class="ik-par">
                                <div class="ik-grupo">
                                    <label class="ik-etiqueta" for="bh-nombre">Nombre</label>
                                    <input id="bh-nombre" v-model.trim="f.nombre" class="ik-campo" maxlength="120" required :readonly="!puedeEditar">
                                </div>
                                <div class="ik-grupo">
                                    <label class="ik-etiqueta" for="bh-canal">Por dónde trabaja</label>
                                    <select id="bh-canal" v-model="f.canal" class="ik-campo" :disabled="!puedeEditar">
                                        <option v-for="(etiqueta, clave) in info.canales" :key="clave" :value="clave">{{ etiqueta }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="ik-grupo">
                                <label class="ik-etiqueta" for="bh-desc">Para qué es <span class="ik-opcional">(opcional)</span></label>
                                <input id="bh-desc" v-model.trim="f.descripcion" class="ik-campo" maxlength="500" :readonly="!puedeEditar">
                            </div>
                        </div>

                        <div class="ik-seccion">
                            <h3 class="ik-seccion-titulo">Proveedor y modelo</h3>
                            <p class="ik-seccion-desc">Con qué IA piensa. Las integraciones se dan de alta en Integraciones.</p>
                            <div class="ik-par">
                                <div class="ik-grupo">
                                    <label class="ik-etiqueta" for="bh-integ">Integración</label>
                                    <select id="bh-integ" v-model="f.api_integration_id" class="ik-campo" :disabled="!puedeEditar" @change="alCambiarIntegracion">
                                        <option :value="null">Sin proveedor</option>
                                        <option v-for="i in info.integraciones" :key="i.id" :value="i.id" :disabled="!i.activa">{{ i.nombre }} ({{ i.proveedor }}){{ i.activa ? '' : ' · inactiva' }}</option>
                                    </select>
                                </div>
                                <div class="ik-grupo">
                                    <label class="ik-etiqueta" for="bh-modelo">Modelo</label>
                                    <input id="bh-modelo" v-model.trim="f.modelo" class="ik-campo" list="bh-modelos" maxlength="120" :disabled="!f.api_integration_id" :readonly="!puedeEditar">
                                    <datalist id="bh-modelos"><option v-for="m in modelosDe(f.api_integration_id)" :key="m" :value="m"></option></datalist>
                                </div>
                            </div>
                            <template v-if="vozOido || vozHabla">
                                <div class="ik-par">
                                    <div class="ik-grupo">
                                        <label class="ik-etiqueta" for="bh-integ-voz">Integración de voz</label>
                                        <select id="bh-integ-voz" v-model="f.voz_api_integration_id" class="ik-campo" :disabled="!puedeEditar">
                                            <option :value="null">La misma de arriba</option>
                                            <option v-for="i in info.integraciones.filter(x => x.voz)" :key="i.id" :value="i.id" :disabled="!i.activa">{{ i.nombre }} ({{ i.proveedor }})</option>
                                        </select>
                                        <p class="ik-ayuda">Escuchar y hablar solo lo hace OpenAI.</p>
                                    </div>
                                    <div>
                                        <div v-if="vozOido" class="ik-grupo">
                                            <label class="ik-etiqueta" for="bh-oido">Modelo para escuchar</label>
                                            <input id="bh-oido" v-model.trim="f.modelo_oido" class="ik-campo" list="bh-oidos" :placeholder="vozOido.modelos ? vozOido.modelos[0] : ''" :readonly="!puedeEditar">
                                            <datalist id="bh-oidos"><option v-for="m in vozOido.modelos || []" :key="m" :value="m"></option></datalist>
                                        </div>
                                        <div v-if="vozHabla" class="ik-grupo">
                                            <label class="ik-etiqueta" for="bh-habla">Modelo para hablar</label>
                                            <input id="bh-habla" v-model.trim="f.modelo_voz" class="ik-campo" list="bh-hablas" :placeholder="vozHabla.modelos ? vozHabla.modelos[0] : ''" :readonly="!puedeEditar">
                                            <datalist id="bh-hablas"><option v-for="m in vozHabla.modelos || []" :key="m" :value="m"></option></datalist>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="ik-seccion">
                            <h3 class="ik-seccion-titulo">Cómo es</h3>
                            <p class="ik-seccion-desc">Solo cuenta con «Usar la base de conocimiento» encendido. Lo de todas las IAs va en la IA padre.</p>
                            <div class="ik-grupo">
                                <label class="ik-etiqueta" for="bh-personalidad">Personalidad</label>
                                <textarea id="bh-personalidad" v-model="f.personalidad" class="ik-campo" rows="2" maxlength="3000" :readonly="!puedeEditar" placeholder="Amable y cercana; usa el nombre del cliente cuando lo sabe."></textarea>
                            </div>
                            <div class="ik-grupo">
                                <label class="ik-etiqueta" for="bh-instrucciones">Su trabajo y sus límites</label>
                                <textarea id="bh-instrucciones" v-model="f.instrucciones" class="ik-campo bh-instrucciones" rows="8" maxlength="20000" :readonly="!puedeEditar"></textarea>
                            </div>
                        </div>

                        <fieldset class="ik-seccion bh-niveles">
                            <legend class="ik-seccion-titulo">Hasta dónde sabe</legend>
                            <p class="ik-seccion-desc">Ve las fichas de su nivel y de los de abajo. JARVIS, además, baja a Interno con quien no tiene permiso de ver todo.</p>
                            <div class="bh-escalones">
                                <label v-for="(n, i) in NIVELES" :key="n.clave" class="bh-escalon" :class="{ 'bh-escalon--activo': f.nivel === n.clave, 'bh-escalon--incluido': i <= nivelIndice(f.nivel) }">
                                    <input v-model="f.nivel" type="radio" name="bh-nivel" :value="n.clave" :disabled="!puedeEditar">
                                    <span class="bh-escalon-barra" :class="`bh-escalon-barra--${n.clave}`" :style="{ height: `${8 + i * 7}px` }" aria-hidden="true"></span>
                                    <strong>{{ n.etiqueta }}</strong>
                                </label>
                            </div>
                            <p class="ik-ayuda">{{ NIVELES[nivelIndice(f.nivel)].ayuda }}</p>
                        </fieldset>

                        <fieldset class="ik-seccion bh-modulos">
                            <legend class="ik-seccion-titulo">Módulos que puede consultar</legend>
                            <p v-if="f.canal === 'interno' || (sel.conversa === false && f.canal === sel.canal)" class="ik-seccion-desc">No conversa con nadie (sus secciones no son pláticas), así que no consulta módulos.</p>
                            <template v-else>
                                <p class="ik-seccion-desc">
                                    <template v-if="externa">Habla con gente de fuera: solo lee los módulos que tienen lectura para clientes y, de los datos de clientes, solo los del cliente con el que habla.</template>
                                    <template v-else>Los consulta por las pantallas del sistema, siempre con los permisos de quien la usa.</template>
                                    Nunca uno de nivel más alto que el suyo. Cada módulo se ajusta en <a class="ik-enlace" href="#modulos">Módulos</a>.
                                </p>
                                <label v-if="!externa" class="ik-switch bh-mod-todos">
                                    <input type="checkbox" :checked="f.modulos === '*'" :disabled="!puedeEditar" @change="todosLosModulos($event.target.checked)">
                                    <span class="ik-switch-pista" aria-hidden="true"></span>
                                    <span class="ik-switch-texto">Todos los módulos
                                        <small>También los que se instalen después. Solo así puede hacer consultas libres a la base de datos.</small></span>
                                </label>
                                <template v-if="f.modulos !== '*'">
                                    <div v-if="modulosParaHija.length" class="bh-mod-lista">
                                        <label v-for="m in modulosParaHija" :key="m.slug" class="ik-check bh-mod" :class="{ 'bh-mod--no': motivoModulo(m) }">
                                            <input v-model="f.modulos" type="checkbox" :value="m.slug" :disabled="!puedeEditar">
                                            <span>
                                                {{ m.nombre }} <span class="ik-pill ik-nivel bh-mod-nivel" :class="`ik-nivel--${m.nivel}`">{{ nivelEtiqueta(m.nivel) }}</span>
                                                <small v-if="motivoModulo(m)" class="bh-mod-nota">{{ motivoModulo(m) }}</small>
                                            </span>
                                        </label>
                                    </div>
                                    <p v-else class="ik-chico ik-tenue">Todavía no hay módulos con lectura para las IAs que hablan con clientes.</p>
                                    <p class="ik-ayuda ik-num">{{ plural(f.modulos.length, 'módulo marcado', 'módulos marcados') }}<template v-if="consultables < f.modulos.length"> · consulta {{ consultables }}</template>.</p>
                                </template>
                            </template>
                        </fieldset>

                        <div class="ik-seccion">
                            <h3 class="ik-seccion-titulo">Qué puede hacer</h3>
                            <p v-if="!sel.id" class="ik-seccion-desc">Primero guárdala y asígnale secciones: lo que puede hacer depende de ellas.</p>
                            <p v-else-if="!sel.catalogo.length" class="ik-seccion-desc">Sus secciones no tienen nada que encender o apagar.</p>
                            <template v-else>
                                <p class="ik-seccion-desc">
                                    Lo que se apague aquí no lo hace, aunque se lo pidan.
                                    <template v-if="sel.secciones.includes('asistente.chat_flotante')"> JARVIS, además, nunca pasa de los permisos de quien lo usa.</template>
                                </p>
                                <details v-for="g in gruposCatalogo" :key="g.grupo" class="bh-caps" :open="g.items.length <= 8">
                                    <summary class="bh-caps-cabeza">
                                        <span class="ik-fuerte">{{ g.grupo }}</span>
                                        <span class="ik-chico ik-tenue ik-num">{{ encendidas(g) }} de {{ g.items.length }} encendidas</span>
                                        <span v-if="puedeEditar" class="bh-caps-todo">
                                            <button type="button" class="ik-enlace ik-chico" @click.prevent="marcarGrupo(g, true)">Todo</button>
                                            <button type="button" class="ik-enlace ik-chico" @click.prevent="marcarGrupo(g, false)">Nada</button>
                                        </span>
                                    </summary>
                                    <div class="bh-caps-lista">
                                        <label v-for="c in g.items" :key="c.clave" class="ik-check bh-cap">
                                            <input v-model="f.capacidades" type="checkbox" :value="c.clave" :disabled="!puedeEditar">
                                            <span>{{ c.etiqueta }}<small v-if="c.detalle" class="bh-cap-detalle">{{ c.detalle }}</small></span>
                                        </label>
                                    </div>
                                </details>
                            </template>
                        </div>
                    </div>
                </form>

                <div v-if="sel.id" class="ik-panel-cuerpo bh-extra">
                    <div class="ik-seccion">
                        <h3 class="ik-seccion-titulo">Secciones que atiende</h3>
                        <p class="ik-seccion-desc">Cada parte del sistema que usa IA tiene una sola hija. Una sección sin hija no funciona.</p>
                        <ul v-if="seccionesDe(sel).length" class="bh-secciones">
                            <li v-for="s in seccionesDe(sel)" :key="s.clave" class="bh-seccion">
                                <span class="bh-seccion-nombre">
                                    <span class="ik-tenue">{{ s.grupo }} ·</span> {{ s.nombre }}
                                    <span v-if="s.conversa" class="ik-pill bh-seccion-pill" title="Sus pláticas van a Chats de las IAs"><i class="bi bi-chat-dots" aria-hidden="true"></i>Conversa</span>
                                </span>
                                <span v-if="s.funciona" class="ik-pill ik-pill--ok"><i class="bi bi-check-lg" aria-hidden="true"></i>Funciona</span>
                                <span v-else class="ik-pill ik-pill--alerta" title="Revisa proveedor y modelo"><i class="bi bi-x-lg" aria-hidden="true"></i>No funciona</span>
                                <button v-if="puedeEditar" type="button" class="ik-icono ik-icono--peligro" :aria-label="`Quitar ${s.nombre}`" title="Quitar de esta IA" :disabled="asignando === s.clave" @click="quitarSeccion(s)">
                                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                                </button>
                            </li>
                        </ul>
                        <p v-else class="ik-chico ik-tenue">Todavía no atiende ninguna.</p>
                        <div v-if="puedeEditar" class="bh-agregar">
                            <label class="ik-sr" for="bh-agregar">Sección para agregar</label>
                            <select id="bh-agregar" v-model="seccionNueva" class="ik-campo">
                                <option value="">Agregar una sección…</option>
                                <optgroup v-for="(lista, grupo) in seccionesParaAgregar" :key="grupo" :label="grupo">
                                    <option v-for="s in lista" :key="s.clave" :value="s.clave">{{ s.nombre }} — {{ s.ia_hija_id ? 'ahora: ' + nombreHija(s.ia_hija_id) : 'sin IA' }}</option>
                                </optgroup>
                            </select>
                            <button type="button" class="ik-boton" :disabled="!seccionNueva || asignando" @click="asignar(seccionNueva, sel.id)">Asignar</button>
                        </div>
                    </div>

                    <div class="ik-seccion">
                        <h3 class="ik-seccion-titulo">Probarla</h3>
                        <p class="ik-seccion-desc">Contesta como si ya usara la base de conocimiento, con lo guardado (guarda antes tus cambios). No se envía a nadie.</p>
                        <div class="ik-grupo">
                            <label class="ik-etiqueta" for="bh-prueba">Mensaje de prueba</label>
                            <textarea id="bh-prueba" v-model="prueba.mensaje" class="ik-campo" rows="2" maxlength="2000" placeholder="Hola, ¿cuánto cuesta el plan de 100 megas?"></textarea>
                        </div>
                        <div class="ik-acciones">
                            <button type="button" class="ik-boton ik-boton--primario" :disabled="!prueba.mensaje.trim() || prueba.cargando || cambiado" @click="probar">
                                <i :class="prueba.cargando ? 'bi bi-arrow-repeat ik-girando' : 'bi bi-send'" aria-hidden="true"></i>Probar
                            </button>
                            <button type="button" class="ik-boton" :disabled="vista.cargando || cambiado" @click="verVista">
                                <i :class="vista.cargando ? 'bi bi-arrow-repeat ik-girando' : 'bi bi-eye'" aria-hidden="true"></i>Ver lo que recibe
                            </button>
                            <span v-if="cambiado" class="ik-chico ik-tenue">Guarda tus cambios para probarlos.</span>
                        </div>
                        <div v-if="prueba.error" class="ik-aviso ik-aviso--alerta bh-resultado" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><p>{{ prueba.error }}</p></div>
                        <div v-if="prueba.respuesta" class="bh-resultado" aria-live="polite">
                            <div class="bh-burbuja">
                                <span class="bh-burbuja-quien">{{ sel.nombre }} <span class="ik-tenue">· {{ prueba.respuesta.modelo }}</span></span>
                                <div class="ik-texto">{{ prueba.respuesta.respuesta }}</div>
                            </div>
                            <p class="ik-ayuda">
                                Usó {{ plural(prueba.respuesta.fichas.length, 'ficha', 'fichas') }}<template v-if="prueba.respuesta.fichas.length">:
                                    {{ prueba.respuesta.fichas.map(x => x.titulo).join(' · ') }}</template>.
                            </p>
                        </div>
                        <div v-if="vista.texto" class="bh-resultado">
                            <p class="ik-ayuda bh-vista-meta">{{ vista.caracteres.toLocaleString('es-MX') }} caracteres · ve hasta {{ nivelEtiqueta(vista.nivel) }}<template v-if="prueba.mensaje.trim()"> · fichas para «{{ prueba.mensaje.trim().slice(0, 60) }}»</template></p>
                            <pre class="ik-caja-texto">{{ vista.texto }}</pre>
                            <template v-if="vista.datos">
                                <p class="ik-ayuda bh-vista-meta">Y en vivo, de sus módulos (sin ningún cliente: así llega cuando no sabe con quién habla):</p>
                                <pre class="ik-caja-texto">{{ vista.datos }}</pre>
                            </template>
                        </div>
                    </div>
                </div>

                <div v-if="puedeEditar" class="bh-pie">
                    <button v-if="sel.id && !sel.de_fabrica" type="button" class="ik-boton ik-boton--peligro" :disabled="sel.secciones.length > 0" :title="sel.secciones.length ? 'Primero pasa sus secciones a otra IA' : ''" @click="borrar">Borrar</button>
                    <span class="ik-chico ik-tenue bh-pie-estado">{{ cambiado ? 'Tienes cambios sin guardar.' : (sel.id ? 'Todo guardado.' : '') }}</span>
                    <button v-if="cambiado && sel.id" type="button" class="ik-boton" @click="deshacer">Deshacer</button>
                    <button v-if="!sel.id" type="button" class="ik-boton" @click="cancelarNueva">Cancelar</button>
                    <button type="submit" form="bh-form" class="ik-boton ik-boton--primario" :disabled="(!cambiado && sel.id) || guardando">
                        <i v-if="guardando" class="bi bi-arrow-repeat ik-girando" aria-hidden="true"></i>{{ sel.id ? 'Guardar cambios' : 'Crear IA' }}
                    </button>
                </div>
            </section>
            <div v-else class="ik-panel ik-vacio bh-detalle">
                <i class="bi bi-people" aria-hidden="true"></i>
                <strong>Elige una IA</strong>
                <p>Cada parte del sistema que usa IA tiene una hija: aquí se cambia su proveedor, cómo es y lo que puede hacer.</p>
            </div>
        </div>
    </div>
</template>

<script>
import Swal from 'sweetalert2';
import { message } from '../../../../helpers/toastMsg.js';
import { api, errorDe, NIVELES, nivelIndice, nivelEtiqueta, plural } from './api.js';

const CAMPOS = ['nombre', 'descripcion', 'canal', 'nivel', 'personalidad', 'instrucciones', 'usar_conocimiento', 'activa',
    'api_integration_id', 'modelo', 'voz_api_integration_id', 'modelo_oido', 'modelo_voz'];

const formDe = (h) => {
    const f = Object.fromEntries(CAMPOS.map(c => [c, h[c] ?? (['usar_conocimiento', 'activa'].includes(c) ? false : (c.endsWith('_id') ? null : ''))]));
    const todas = (h.catalogo || []).map(c => c.clave);
    f.capacidades = Array.isArray(h.capacidades) ? h.capacidades.filter(c => todas.includes(c)) : todas;
    f.modulos = h.modulos === '*' ? '*' : [...(h.modulos || [])].sort();
    return f;
};
const nuevaHija = () => ({
    id: null, nombre: '', descripcion: '', canal: 'interno', nivel: 'publico', personalidad: '', instrucciones: '', usar_conocimiento: false,
    activa: true, de_fabrica: false, api_integration_id: null, modelo: '', voz_api_integration_id: null, modelo_oido: '', modelo_voz: '',
    capacidades: null, catalogo: [], secciones: [], modulos: [],
});

export default {
    name: 'IAConocimientoHijas',
    props: {
        info: { type: Object, required: true },
        puedeEditar: { type: Boolean, default: false },
        oscuro: { type: Boolean, default: false },
        inicial: { type: Number, default: null },
    },
    emits: ['cambio'],
    setup() {
        return { NIVELES, nivelIndice, nivelEtiqueta, plural };
    },
    data() {
        return {
            sel: null,
            f: null,
            original: '',
            guardando: false,
            asignando: null,
            seccionNueva: '',
            prueba: { mensaje: '', cargando: false, respuesta: null, error: '' },
            vista: { texto: '', caracteres: 0, nivel: '', cargando: false },
        };
    },
    computed: {
        sinIA() {
            return this.info.secciones.filter(s => !s.ia_hija_id);
        },
        cambiado() {
            return !!this.f && JSON.stringify(this.f) !== this.original;
        },
        gruposCatalogo() {
            const grupos = {};
            for (const c of this.sel?.catalogo || []) (grupos[c.grupo] ??= []).push(c);
            return Object.entries(grupos).map(([grupo, items]) => ({ grupo, items }));
        },
        externa() {
            return ['whatsapp', 'voz'].includes(this.f?.canal);
        },
        /** Los módulos que se le pueden marcar: a las que hablan con gente de fuera, solo los que tienen lectura. */
        modulosParaHija() {
            return (this.info.modulos || []).filter(m => !this.externa || m.lectura)
                .slice().sort((a, b) => nivelIndice(a.nivel) - nivelIndice(b.nivel) || a.nombre.localeCompare(b.nombre));
        },
        consultables() {
            if (this.f?.modulos === '*') return null;
            return this.modulosParaHija.filter(m => this.f.modulos.includes(m.slug) && !this.motivoModulo(m)).length;
        },
        vozOido() {
            return this.seccionesDe(this.sel).find(s => s.voz && s.oido) || null;
        },
        vozHabla() {
            return this.seccionesDe(this.sel).find(s => s.voz && !s.oido) || null;
        },
        seccionesParaAgregar() {
            const r = {};
            for (const s of this.info.secciones) {
                if (this.sel && s.ia_hija_id === this.sel.id) continue;
                (r[s.grupo] ??= []).push(s);
            }
            return r;
        },
    },
    watch: {
        'f.canal'(canal) {
            // «Todos» no aplica a las que hablan con gente de fuera: se quedan los que tienen lectura.
            if (this.f && this.f.modulos === '*' && ['whatsapp', 'voz'].includes(canal)) {
                this.f.modulos = (this.info.modulos || []).filter(m => m.lectura).map(m => m.slug).sort();
            }
        },
        info() {
            // Recarga después de guardar o asignar: se queda en la misma, sin pisar lo que se está editando.
            if (!this.sel?.id) return;
            const h = this.info.hijas.find(x => x.id === this.sel.id);
            if (!h) { this.sel = null; this.f = null; return; }
            const sucio = this.cambiado;
            this.sel = h;
            if (!sucio) this.cargarForm(h);
        },
    },
    mounted() {
        const id = this.inicial || this.info.hijas.find(h => h.secciones.includes('asistente.chat_flotante'))?.id || this.info.hijas[0]?.id;
        if (id) this.seleccionar(id, true);
    },
    methods: {
        cargarForm(h) {
            this.f = formDe(h);
            this.original = JSON.stringify(this.f);
        },
        async seleccionar(id, sinPreguntar = false) {
            if (this.sel?.id === id) return;
            if (!sinPreguntar && this.cambiado) {
                const r = await Swal.fire({
                    icon: 'question', title: '¿Dejar los cambios sin guardar?', text: `Los cambios de «${this.sel.nombre || 'la IA nueva'}» se pierden.`,
                    showCancelButton: true, confirmButtonText: 'Dejarlos', cancelButtonText: 'Seguir editando', reverseButtons: true, focusCancel: true,
                });
                if (!r.isConfirmed) return;
            }
            const h = this.info.hijas.find(x => x.id === id);
            if (!h) return;
            this.sel = h;
            this.cargarForm(h);
            this.prueba = { mensaje: this.prueba.mensaje, cargando: false, respuesta: null, error: '' };
            this.vista = { texto: '', caracteres: 0, nivel: '', cargando: false };
            this.seccionNueva = '';
            history.replaceState(null, '', `#hijas/${id}`);
        },
        nueva() {
            this.sel = nuevaHija();
            this.cargarForm(this.sel);
            this.original = '';
        },
        cancelarNueva() {
            const primera = this.info.hijas[0];
            this.sel = null;
            this.f = null;
            if (primera) this.seleccionar(primera.id, true);
        },
        deshacer() {
            this.cargarForm(this.sel);
        },
        seccionesDe(h) {
            if (!h) return [];
            return this.info.secciones.filter(s => h.secciones.includes(s.clave));
        },
        nombreHija(id) {
            return this.info.hijas.find(h => h.id === id)?.nombre ?? '—';
        },
        modelosDe(id) {
            return this.info.integraciones.find(i => i.id === id)?.modelos ?? [];
        },
        alCambiarIntegracion() {
            const sugeridos = this.modelosDe(this.f.api_integration_id);
            if (!this.f.api_integration_id) { this.f.modelo = ''; return; }
            if (!this.f.modelo || !sugeridos.includes(this.f.modelo)) this.f.modelo = sugeridos[0] ?? '';
        },
        todosLosModulos(si) {
            this.f.modulos = si ? '*' : this.modulosParaHija.map(m => m.slug).sort();
        },
        /** Por qué no lo consulta aunque lo tenga marcado, o ''. */
        motivoModulo(m) {
            if (!m.incluido) return 'Está fuera de la base.';
            if (nivelIndice(m.nivel) > nivelIndice(this.f.nivel)) return 'Arriba de su nivel: no lo consulta.';
            return '';
        },
        encendidas(g) {
            return g.items.filter(c => this.f.capacidades.includes(c.clave)).length;
        },
        marcarGrupo(g, si) {
            const claves = g.items.map(c => c.clave);
            const resto = this.f.capacidades.filter(c => !claves.includes(c));
            this.f.capacidades = si ? [...resto, ...claves] : resto;
        },
        async guardar() {
            if (this.f.api_integration_id && !this.f.modelo) {
                message('Escribe el modelo que va a usar.', 'error');
                document.getElementById('bh-modelo')?.focus();
                return;
            }
            this.guardando = true;
            const nueva = !this.sel.id;
            try {
                const datos = { ...this.f, capacidades: this.sel.catalogo.length ? this.f.capacidades : null };
                // Los módulos solo si se tocaron: sin tocarlos, una hija de fábrica sigue con los de fábrica.
                if (JSON.stringify(this.f.modulos) === JSON.stringify(JSON.parse(this.original || '{}').modulos)) delete datos.modulos;
                const r = await api.post(nueva ? '/ia/conocimiento/hijas' : `/ia/conocimiento/hijas/${this.sel.id}`, datos);
                message(r.message);
                this.original = JSON.stringify(this.f);
                if (nueva) this.sel = r.data;
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo guardar la IA.'), 'error');
            } finally {
                this.guardando = false;
            }
        },
        async borrar() {
            const r = await Swal.fire({
                icon: 'warning', title: `¿Borrar «${this.sel.nombre}»?`, text: 'No atiende ninguna sección. No se puede deshacer.',
                showCancelButton: true, confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar', confirmButtonColor: '#b42318', reverseButtons: true, focusCancel: true,
            });
            if (!r.isConfirmed) return;
            try {
                const res = await api.borrar(`/ia/conocimiento/hijas/${this.sel.id}`);
                message(res.message);
                this.sel = null;
                this.f = null;
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo borrar la IA.'), 'error');
            }
        },
        async asignar(clave, hijaId) {
            if (!clave) return;
            const s = this.info.secciones.find(x => x.clave === clave);
            if (s?.ia_hija_id && Number(hijaId) !== s.ia_hija_id) {
                const r = await Swal.fire({
                    icon: 'question', title: `¿Pasar «${s.nombre}» a otra IA?`,
                    text: `Hoy la atiende ${this.nombreHija(s.ia_hija_id)}. Desde su siguiente mensaje la atiende ${this.nombreHija(Number(hijaId))}, con su proveedor y modelo.`,
                    showCancelButton: true, confirmButtonText: 'Pasarla', cancelButtonText: 'Cancelar', reverseButtons: true, focusCancel: true,
                });
                if (!r.isConfirmed) return;
            }
            this.asignando = clave;
            try {
                const r = await api.post('/ia/conocimiento/secciones', { clave, ia_hija_id: Number(hijaId) || null });
                message(r.funciona === false ? `${r.message} Ojo: todavía no funciona, revisa su proveedor y modelo.` : r.message, r.funciona === false ? 'warning' : 'success');
                this.seccionNueva = '';
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo asignar la sección.'), 'error');
            } finally {
                this.asignando = null;
            }
        },
        async quitarSeccion(s) {
            const r = await Swal.fire({
                icon: 'warning', title: `¿Dejar «${s.nombre}» sin IA?`, text: 'Deja de funcionar hasta que le asignes otra.',
                showCancelButton: true, confirmButtonText: 'Dejarla sin IA', cancelButtonText: 'Cancelar', confirmButtonColor: '#b42318', reverseButtons: true, focusCancel: true,
            });
            if (!r.isConfirmed) return;
            this.asignando = s.clave;
            try {
                const res = await api.post('/ia/conocimiento/secciones', { clave: s.clave, ia_hija_id: null });
                message(res.message, 'warning');
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo quitar la sección.'), 'error');
            } finally {
                this.asignando = null;
            }
        },
        async probar() {
            this.prueba = { ...this.prueba, cargando: true, respuesta: null, error: '' };
            try {
                const r = await api.post(`/ia/conocimiento/hijas/${this.sel.id}/probar`, { mensaje: this.prueba.mensaje });
                this.prueba.respuesta = r.data;
            } catch (e) {
                this.prueba.error = errorDe(e, 'No se pudo probar.');
            } finally {
                this.prueba.cargando = false;
            }
        },
        async verVista() {
            this.vista.cargando = true;
            try {
                const r = await api.post(`/ia/conocimiento/hijas/${this.sel.id}/vista-previa`, { consulta: this.prueba.mensaje });
                this.vista = { ...r.data, cargando: false };
            } catch (e) {
                this.vista.cargando = false;
                message(errorDe(e, 'No se pudo armar la vista previa.'), 'error');
            }
        },
    },
};
</script>

<style scoped>
.bh { container: bh / inline-size; }
.bh-sin-ia { margin-bottom: 16px; }
.bh-sin-ia-texto { min-width: 0; flex: 1; }
.bh-sin-ia-texto summary { cursor: pointer; list-style: none; }
.bh-sin-ia-texto summary::-webkit-details-marker { display: none; }
.bh-sin-ia-ver { margin-left: 6px; color: var(--cp-acento); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; white-space: nowrap; }
.bh-sin-ia-texto[open] .bh-sin-ia-ver { display: none; }
.bh-sin-ia-lista { list-style: none; margin: 10px 0 0; padding: 0; display: grid; gap: 6px; }
.bh-sin-ia-lista li { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.bh-asignar-rapido { width: auto; min-width: 200px; min-height: 30px; padding-top: 4px; padding-bottom: 4px; font-size: 12.5px; }

.bh-cuerpo { display: grid; grid-template-columns: minmax(230px, 280px) minmax(0, 1fr); gap: 18px; align-items: start; }
.bh-lista { position: sticky; top: 16px; overflow: hidden; }
.bh-lista-cabeza { padding: 12px 14px; }
.bh-items { list-style: none; margin: 0; padding: 6px; max-height: calc(100vh - 220px); overflow-y: auto; }
.bh-item {
    display: block; width: 100%; text-align: left; border: 0; background: none; padding: 9px 10px; border-radius: 8px; cursor: pointer; font: inherit; color: var(--cp-tinta);
}
.bh-item:hover { background: var(--cp-hover); }
.bh-item[aria-current="true"] { background: var(--cp-acento-suave); }
.bh-item[aria-current="true"] .bh-item-nombre { color: var(--cp-acento); }
.bh-item-fila { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.bh-item-nombre { font-weight: 600; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bh-item-meta { margin-top: 3px; font-size: 12px; color: var(--cp-tenue); }
.bh-item-meta > span:first-child { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.bh-detalle { min-width: 0; }
.bh-detalle-titulo { min-width: 0; }
.bh-quieta { margin: 2px 0 0; }
.bh-base { padding: 12px 14px; border-radius: 10px; border: 1px solid var(--cp-borde); background: var(--cp-cabecera); margin-bottom: 20px; transition: background .2s, border-color .2s; }
.bh-base--on { border-color: var(--cp-acento); background: var(--cp-acento-suave); }
.bh-instrucciones { min-height: 180px; }

.bh-niveles { border: 0; margin: 0; padding: 0; min-width: 0; }
.ik-seccion.bh-niveles { padding-top: 20px; }
.bh-niveles legend { float: left; width: 100%; }
.bh-niveles .ik-seccion-desc { clear: both; }
.bh-escalones { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; align-items: end; }
.bh-escalon {
    display: flex; flex-direction: column; align-items: flex-start; gap: 6px; padding: 10px 12px; border-radius: 10px; cursor: pointer;
    border: 1px solid var(--cp-borde); transition: border-color .15s, background .15s;
}
.bh-escalon input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.bh-escalon:hover { border-color: var(--cp-borde-campo); }
.bh-escalon:focus-within { box-shadow: 0 0 0 2px var(--cp-superficie), 0 0 0 4px var(--cp-acento); }
.bh-escalon-barra { display: block; width: 100%; border-radius: 4px; background: var(--cp-barra); transition: background .2s; }
.bh-escalon--incluido .bh-escalon-barra--publico { background: var(--ik-n1); }
.bh-escalon--incluido .bh-escalon-barra--clientes { background: var(--ik-n2); }
.bh-escalon--incluido .bh-escalon-barra--interno { background: var(--ik-n3); }
.bh-escalon--incluido .bh-escalon-barra--confidencial { background: var(--ik-n4); }
.bh-escalon strong { font-size: 13px; font-weight: 500; color: var(--cp-tenue); }
.bh-escalon--incluido strong { color: var(--cp-tinta); }
.bh-escalon--activo { border-color: var(--cp-acento); }
.bh-escalon--activo strong { font-weight: 700; }

.bh-caps { border: 1px solid var(--cp-borde); border-radius: 10px; }
.bh-caps + .bh-caps { margin-top: 10px; }
.bh-caps-cabeza { display: flex; align-items: baseline; gap: 10px; padding: 10px 12px; cursor: pointer; list-style: none; }
.bh-caps-cabeza::-webkit-details-marker { display: none; }
.bh-caps-cabeza::before { content: "\F285"; font-family: bootstrap-icons; font-size: 11px; color: var(--cp-tenue); transition: transform .15s; align-self: center; }
.bh-caps[open] > .bh-caps-cabeza::before { transform: rotate(90deg); }
.bh-caps-todo { display: inline-flex; gap: 10px; margin-left: auto; }
.bh-caps-lista { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 10px 20px; padding: 2px 12px 12px; }
.bh-cap { font-size: 13px; }
.bh-mod-todos { margin-bottom: 12px; }
.bh-mod-lista {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px 20px; max-height: 320px; overflow-y: auto;
    padding: 10px 12px; border: 1px solid var(--cp-borde); border-radius: 10px;
}
.bh-mod { font-size: 13px; }
.bh-mod-nivel { margin-left: 4px; font-size: 11px; padding: 0 6px; }
.bh-mod-nota { display: block; color: var(--ik-aviso); font-size: 12px; margin-top: 1px; }
.bh-mod--no > span { color: var(--cp-tenue); }
.bh-cap-detalle { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; margin-top: 1px; font-size: 12px; color: var(--cp-tenue); line-height: 1.4; }

.bh-extra { border-top: 1px solid var(--cp-borde); }
.bh-secciones { list-style: none; margin: 0 0 12px; padding: 0; border: 1px solid var(--cp-borde); border-radius: 10px; }
.bh-seccion { display: flex; align-items: center; gap: 10px; padding: 8px 8px 8px 12px; }
.bh-seccion + .bh-seccion { border-top: 1px solid var(--cp-borde); }
.bh-seccion-nombre { flex: 1; min-width: 0; }
.bh-seccion-pill { margin-left: 6px; font-weight: 500; }
.bh-agregar { display: flex; gap: 8px; }
.bh-agregar .ik-campo { flex: 1; min-width: 0; }

.bh-resultado { margin-top: 14px; }
.bh-burbuja { padding: 12px 14px; border-radius: 12px 12px 12px 4px; background: var(--cp-acento-suave); max-width: 72ch; }
.bh-burbuja-quien { display: block; font-size: 12px; font-weight: 600; margin-bottom: 4px; color: var(--cp-acento); }
.bh-vista-meta { margin: 0 0 6px; }

.bh-pie {
    position: sticky; bottom: 0; z-index: 2; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    padding: 12px 18px; border-top: 1px solid var(--cp-borde); background: var(--cp-superficie); border-radius: 0 0 12px 12px;
}
.bh-pie-estado { margin-left: auto; }

@container bh (max-width: 860px) {
    .bh-cuerpo { grid-template-columns: 1fr; }
    .bh-lista { position: static; }
    .bh-items { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); max-height: none; }
}
@container bh (max-width: 560px) {
    .bh-escalones { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .bh-agregar { flex-direction: column; }
}
</style>
