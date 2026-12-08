<template>
    <!-- Conmutador de la campaña (6-dic, pedido de Irving): al terminar el mensaje se le dicen al cliente
         sus opciones y, según la tecla, la llamada pasa a un grupo o a una extensión, oye las promociones
         o se cuelga. Lo que se dice se arma solo («Para hablar con un asesor, marque 1»). -->
    <div class="cc" :aria-busy="cargando">
        <p v-if="error" class="cp-error" role="alert">
            {{ error }} <button type="button" class="cc-enlace" @click="$emit('reintentar')">Reintentar</button>
        </p>

        <template v-if="!opciones.length">
            <p class="cc-vacio">Sin conmutador: el cliente escucha el mensaje y la llamada termina.</p>
            <button type="button" class="cc-boton" :disabled="cargando" @click="agregar">
                <i class="fa fa-plus" aria-hidden="true"></i> Agregar opciones
            </button>
        </template>

        <template v-else>
            <ol class="cc-lista">
                <li v-for="(o, i) in opciones" :key="o._k" class="cc-opcion" :class="{ 'cc-opcion--error': !!errorDe(o, i) }"
                    role="group" :aria-label="`Opción de la tecla ${o.tecla}`">
                    <div class="cc-fila">
                        <div class="cc-tecla">
                            <label :for="`${idBase}-tecla-${o._k}`" class="cc-mini">Tecla</label>
                            <select :id="`${idBase}-tecla-${o._k}`" class="cp-campo cc-tecla-campo" :value="o.tecla"
                                    @change="cambiar(i, { tecla: $event.target.value })">
                                <option v-for="t in teclasPara(o)" :key="t" :value="t">{{ t }}</option>
                            </select>
                        </div>
                        <div class="cc-accion">
                            <label :for="`${idBase}-accion-${o._k}`" class="cc-mini">Qué hace</label>
                            <select :id="`${idBase}-accion-${o._k}`" class="cp-campo" :value="o.accion"
                                    @change="cambiarAccion(i, $event.target.value)">
                                <option v-for="a in acciones" :key="a.id" :value="a.id">{{ a.label }}</option>
                            </select>
                        </div>
                        <div v-if="o.accion === 'grupo' || o.accion === 'extension'" class="cc-destino">
                            <label :for="`${idBase}-destino-${o._k}`" class="cc-mini">{{ o.accion === 'grupo' ? 'Grupo de timbrado' : 'Extensión' }}</label>
                            <select :id="`${idBase}-destino-${o._k}`" class="cp-campo" :value="o.destino || ''"
                                    :aria-invalid="!o.destino && mostrarFaltantes ? 'true' : 'false'"
                                    @change="cambiar(i, { destino: Number($event.target.value) || null })">
                                <option value="" disabled>{{ cargando ? 'Cargando…' : (destinos(o).length ? 'Elige…' : (o.accion === 'grupo' ? 'No hay grupos activos' : 'No hay extensiones activas')) }}</option>
                                <option v-if="o.destino && !destinos(o).some(d => d.id === o.destino)" :value="o.destino">
                                    {{ o.accion === 'grupo' ? 'Grupo' : 'Extensión' }} que ya no está activa
                                </option>
                                <option v-for="d in destinos(o)" :key="d.id" :value="d.id">{{ d.texto }}</option>
                            </select>
                        </div>
                        <button type="button" class="cc-quitar" :aria-label="`Quitar la opción de la tecla ${o.tecla}`" @click="quitar(i)">
                            <i class="fa fa-trash-alt" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="cc-frase">
                        <label :for="`${idBase}-frase-${o._k}`">Para</label>
                        <input :id="`${idBase}-frase-${o._k}`" class="cp-campo" :value="o.frase" maxlength="120"
                               :placeholder="fraseDe(null, o.accion)" :aria-label="`Lo que se dice de la tecla ${o.tecla}`"
                               @input="cambiar(i, { frase: $event.target.value })">
                        <span class="cc-marque">, marque {{ o.tecla }}</span>
                    </div>
                    <p v-if="errorDe(o, i)" class="cp-error cc-sin-margen">{{ errorDe(o, i) }}</p>
                    <p v-else-if="!o.destino && mostrarFaltantes && (o.accion === 'grupo' || o.accion === 'extension')" class="cp-error cc-sin-margen">
                        Elige {{ o.accion === 'grupo' ? 'el grupo de timbrado' : 'la extensión' }}.
                    </p>
                    <!-- Si nadie contesta: la extensión vuelve a las opciones; el grupo hace lo de su respaldo. -->
                    <p v-else-if="o.destino && (o.accion === 'grupo' || o.accion === 'extension')" class="cp-ayuda cc-sin-margen">
                        Si nadie contesta {{ siNadie(o) }}.
                    </p>
                </li>
            </ol>

            <button v-if="opciones.length < teclas.length" type="button" class="cc-boton" @click="agregar">
                <i class="fa fa-plus" aria-hidden="true"></i> Agregar opción
            </button>

            <div v-if="hayPromociones" class="cp-campo-grupo cc-promos">
                <label :for="`${idBase}-promos`" class="cp-etiqueta">
                    Lo que se lee en «Promociones» <span class="cp-opcional">· opcional</span>
                </label>
                <textarea :id="`${idBase}-promos`" class="cp-campo" rows="3" maxlength="2000" :value="promociones"
                          :aria-describedby="`${idBase}-promos-ayuda`" placeholder="Vacío = las promociones vigentes de la app de clientes"
                          @input="cambiarPromociones($event.target.value)"></textarea>
                <p v-if="errores['conmutador.promociones']" class="cp-error">{{ primero(errores['conmutador.promociones']) }}</p>
                <p :id="`${idBase}-promos-ayuda`" class="cp-ayuda">
                    <template v-if="promociones.trim()">Se lee este texto.</template>
                    <template v-else-if="titulosPromociones.length">
                        Vacío: se leen las vigentes de Configuración → Portal cliente → Promociones (hoy {{ titulosPromociones.length }}:
                        {{ titulosPromociones.map(t => `«${t}»`).join(', ') }}).
                    </template>
                    <template v-else>Hoy no hay promociones vigentes en la app de clientes: diría «Por ahora no tenemos promociones».</template>
                    <button type="button" class="cc-enlace" :disabled="!sonando && (!!generando || !puedeEscuchar)" @click="escuchar('promociones')">
                        {{ sonando === 'promociones' ? 'Detener' : 'Escuchar las promociones' }}
                    </button>
                </p>
            </div>

            <div class="cc-oye">
                <div class="cc-oye-cabeza">
                    <span class="cc-mini">Después del mensaje escucha</span>
                    <button type="button" class="cc-boton" :class="{ 'cc-boton--peligro': sonando === 'menu' }" :disabled="!sonando && (!textoMenu || !!generando || !puedeEscuchar)"
                            @click="escuchar('menu')">
                        <i class="fa" :class="sonando === 'menu' ? 'fa-stop' : (generando === 'menu' ? 'fa-spinner fa-spin' : 'fa-play')" aria-hidden="true"></i>
                        {{ sonando === 'menu' ? 'Detener' : (generando === 'menu' ? 'Generando…' : 'Escuchar') }}
                    </button>
                </div>
                <p class="cc-cita">{{ textoMenu }}</p>
                <p class="cp-ayuda cc-sin-margen">
                    Puede marcar mientras oye el mensaje. Si no marca, las opciones se repiten hasta tres veces y se despide.
                    <template v-if="hayDestino"> Quien contesta ve el número y el nombre del cliente.</template>
                </p>
            </div>
        </template>
    </div>
</template>

<script>
// Lo mismo que arma el servidor (ConmutadorCampana::frase y ::textoMenu): lo que se oye aquí es lo que oye el cliente.
const FRASES = { grupo: 'hablar con un asesor', extension: 'hablar con un asesor', promociones: 'escuchar nuestras promociones', colgar: 'terminar la llamada' };
const TECLAS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];
const ACCIONES = [
    { id: 'grupo', label: 'Pasar a un grupo' },
    { id: 'extension', label: 'Pasar a una extensión' },
    { id: 'promociones', label: 'Escuchar las promociones' },
    { id: 'colgar', label: 'Colgar' },
];
let siguienteK = 1;

export function fraseDe(frase, accion) {
    const f = String(frase || '').replace(/\s+/g, ' ').trim().replace(/^para\s+/i, '').replace(/^[\s.,;:]+|[\s.,;:]+$/g, '');
    return f || FRASES[accion] || '';
}

export function textoMenu(opciones) {
    return [...(opciones || [])]
        .filter(o => TECLAS.includes(String(o.tecla)) && FRASES[o.accion])
        .sort((a, b) => TECLAS.indexOf(String(a.tecla)) - TECLAS.indexOf(String(b.tecla)))
        .map(o => `Para ${fraseDe(o.frase, o.accion)}, marque ${String(o.tecla) === '0' ? 'cero' : o.tecla}.`)
        .join(' ');
}

// Para la ficha de la campaña: «1 · Grupo Cobranza · 2 · Promociones · 0 · Colgar».
export function resumenConmutador(c, datos = null) {
    const ops = c && Array.isArray(c.opciones) ? c.opciones : [];
    if (!ops.length) return '';
    const nombre = o => {
        if (o.accion === 'grupo') {
            const g = datos?.grupos?.find(x => x.id === Number(o.destino));
            return g ? `grupo «${g.nombre}»` : 'un grupo de timbrado';
        }
        if (o.accion === 'extension') {
            const e = datos?.extensiones?.find(x => x.id === Number(o.destino));
            return e ? `extensión ${e.numero}${e.nombre ? ` (${e.nombre})` : ''}` : 'una extensión';
        }
        return o.accion === 'promociones' ? 'promociones' : 'colgar';
    };
    return [...ops].sort((a, b) => TECLAS.indexOf(String(a.tecla)) - TECLAS.indexOf(String(b.tecla)))
        .map(o => `${o.tecla}: ${nombre(o)}`).join(' · ');
}

export default {
    name: 'CampanasConmutador',
    props: {
        // { opciones: [{ tecla, accion, destino, frase }], promociones } o null.
        modelValue: { type: Object, default: null },
        // Lo que manda /campanas/conmutador: grupos, extensiones y promociones de la app.
        datos:      { type: Object, default: null },
        cargando:   { type: Boolean, default: false },
        error:      { type: String, default: '' },
        errores:    { type: Object, default: () => ({}) },
        idBase:     { type: String, default: 'cc' },
        // Qué se está generando o sonando en el reproductor de la página: 'menu', 'promociones' o ''.
        generando:  { type: String, default: '' },
        sonando:    { type: String, default: '' },
        // Al intentar guardar o seguir: que se vea qué falta.
        mostrarFaltantes: { type: Boolean, default: false },
        // Sin voz asignada no se puede escuchar (el aviso ya sale en «Voz de la llamada»).
        puedeEscuchar:    { type: Boolean, default: true },
    },
    emits: ['update:modelValue', 'escuchar', 'detener', 'reintentar'],
    setup() {
        return { teclas: TECLAS, acciones: ACCIONES, fraseDe };
    },
    computed: {
        // Cada opción con su llave (_k) para la lista; las que llegan guardadas, con su lugar.
        opciones() {
            return (this.modelValue?.opciones || []).map((o, i) => (o._k ? o : { ...o, _k: `g${i}` }));
        },
        promociones() {
            return String(this.modelValue?.promociones || '');
        },
        textoMenu() {
            return textoMenu(this.opciones);
        },
        hayPromociones() {
            return this.opciones.some(o => o.accion === 'promociones');
        },
        hayDestino() {
            return this.opciones.some(o => o.accion === 'grupo' || o.accion === 'extension');
        },
        titulosPromociones() {
            return this.datos?.promociones?.titulos || [];
        },
        textoPromociones() {
            return this.promociones.trim() || this.datos?.promociones?.texto || 'Por ahora no tenemos promociones.';
        },
    },
    methods: {
        emitir(opciones, promociones = this.promociones) {
            this.$emit('update:modelValue', opciones.length ? { opciones, promociones } : null);
        },
        agregar() {
            const usadas = this.opciones.map(o => o.tecla);
            const tecla = TECLAS.find(t => !usadas.includes(t));
            if (!tecla) return;
            // La primera, a un grupo (lo más común: «para hablar con un asesor, marque 1»).
            const usadasAcciones = this.opciones.map(o => o.accion);
            const accion = !usadasAcciones.length ? 'grupo' : (!usadasAcciones.includes('promociones') ? 'promociones' : 'colgar');
            const grupo = accion === 'grupo' && this.datos?.grupos?.length === 1 ? this.datos.grupos[0].id : null;
            this.emitir([...this.opciones, { tecla, accion, destino: grupo, frase: '', _k: siguienteK++ }]);
        },
        quitar(i) {
            this.emitir(this.opciones.filter((_, j) => j !== i));
        },
        cambiar(i, cambio) {
            this.emitir(this.opciones.map((o, j) => (j === i ? { ...o, ...cambio } : o)));
        },
        cambiarAccion(i, accion) {
            const o = this.opciones[i];
            // Lo escrito se queda si se escribió para esta opción; si era el texto de siempre, el de la nueva acción.
            const frase = fraseDe(o.frase, o.accion) === FRASES[o.accion] ? '' : o.frase;
            const lista = accion === 'grupo' ? this.datos?.grupos : (accion === 'extension' ? this.datos?.extensiones : null);
            const destino = (o.accion === accion) ? o.destino : (lista?.length === 1 ? lista[0].id : null);
            this.cambiar(i, { accion, destino, frase });
        },
        cambiarPromociones(texto) {
            this.emitir(this.opciones, texto);
        },
        teclasPara(o) {
            const otras = this.opciones.filter(x => x !== o).map(x => x.tecla);
            return TECLAS.filter(t => t === o.tecla || !otras.includes(t));
        },
        destinos(o) {
            if (o.accion === 'grupo') {
                return (this.datos?.grupos || []).map(g => ({
                    id: g.id,
                    texto: `${g.nombre} · ${g.miembros === 1 ? '1 extensión' : `${g.miembros} extensiones`}${g.es_cola ? ' · cola' : ''}`,
                }));
            }
            return (this.datos?.extensiones || []).map(e => ({ id: e.id, texto: e.nombre ? `${e.numero} · ${e.nombre}` : e.numero }));
        },
        // Lo que pasa si nadie contesta: la extensión, aviso y vuelve a las opciones; el grupo, su respaldo.
        siNadie(o) {
            if (o.accion === 'extension') return 'en 30 segundos, se le avisa y vuelve a las opciones';
            const g = this.datos?.grupos?.find(x => x.id === Number(o.destino));
            return g && g.si_nadie ? `en el grupo, ${g.si_nadie} (como una llamada que entra; se cambia en VoIP → Grupos)` : 'en el grupo, hace lo que tenga configurado en VoIP → Grupos';
        },
        errorDe(o, i) {
            const e = this.errores;
            return this.primero(e[`conmutador.tecla.${o.tecla}`] || e[`conmutador.opciones.${i}.tecla`] || e[`conmutador.opciones.${i}.accion`]
                || e[`conmutador.opciones.${i}.destino`] || e[`conmutador.opciones.${i}.frase`]);
        },
        primero(e) {
            return Array.isArray(e) ? e[0] : (e || '');
        },
        escuchar(que) {
            if (this.sonando === que) {
                this.$emit('detener');
                return;
            }
            this.$emit('escuchar', { que, texto: que === 'menu' ? this.textoMenu : this.textoPromociones });
        },
    },
};
</script>

<style scoped>
.cc-vacio { margin: 0 0 10px; font-size: 13px; color: var(--cp-tenue); }
.cc-lista { list-style: none; margin: 0 0 10px; padding: 0; display: grid; gap: 8px; }
.cc-opcion { padding: 10px 12px; border: 1px solid var(--cp-borde); border-radius: 10px; background: var(--cp-superficie); }
.cc-opcion--error { border-color: var(--cp-alerta); }
.cc-fila { display: grid; grid-template-columns: 74px minmax(0, 1fr) minmax(0, 1fr) 34px; gap: 10px; align-items: end; }
.cc-fila:not(:has(.cc-destino)) { grid-template-columns: 74px minmax(0, 2fr) 34px; }
.cc-mini { display: block; margin-bottom: 4px; font-size: 12px; font-weight: 600; color: var(--cp-tenue); }
.cc-tecla-campo { font-weight: 700; font-variant-numeric: tabular-nums; }
.cc-quitar {
    width: 34px; height: 36px; border-radius: 8px; border: 1px solid var(--cp-borde-campo); background: var(--cp-superficie);
    color: var(--cp-tenue); display: inline-flex; align-items: center; justify-content: center; cursor: pointer;
}
.cc-quitar:hover { color: var(--cp-alerta); border-color: var(--cp-alerta); }
.cc-frase { display: flex; align-items: center; gap: 8px; margin-top: 8px; font-size: 13px; color: var(--cp-tinta); }
.cc-frase label { margin: 0; font-weight: 500; }
.cc-frase .cp-campo { flex: 1 1 auto; min-width: 0; }
.cc-marque { flex: none; white-space: nowrap; color: var(--cp-tenue); }
.cc-sin-margen { margin-bottom: 0; }
.cc-boton {
    display: inline-flex; align-items: center; gap: 6px; min-height: 32px; padding: 5px 12px; border-radius: 8px; cursor: pointer;
    border: 1px solid var(--cp-borde-campo); background: var(--cp-superficie); color: var(--cp-tinta); font-size: 13px; font-weight: 500;
}
.cc-boton:hover:not(:disabled) { border-color: var(--cp-acento); color: var(--cp-acento); }
.cc-boton:disabled { opacity: .55; cursor: default; }
.cc-boton--peligro { border-color: var(--cp-alerta); color: var(--cp-alerta); }
.cc-enlace { border: 0; background: none; padding: 0; margin-left: 4px; color: var(--cp-acento); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; font-size: inherit; }
.cc-enlace:disabled { opacity: .55; cursor: default; }
.cc-promos { margin: 14px 0 0; }
.cc-oye { margin-top: 14px; padding: 12px 14px; border-radius: 10px; background: var(--cp-acento-suave); }
.cc-oye-cabeza { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 6px; }
.cc-oye-cabeza .cc-mini { margin: 0; }
.cc-cita { margin: 0 0 6px; font-size: 13.5px; line-height: 1.5; color: var(--cp-tinta); }
@media (max-width: 599px) {
    .cc-fila, .cc-fila:not(:has(.cc-destino)) { grid-template-columns: 74px minmax(0, 1fr) 34px; }
    .cc-destino { grid-column: 1 / -1; grid-row: 2; }
}
</style>
