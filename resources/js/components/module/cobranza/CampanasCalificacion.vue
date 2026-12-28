<template>
    <!-- «A quién se le llama» de una campaña «Calificación de atención» (25-dic, pedido de Romelio): no hay lista;
         entra quien habló con alguien de Mostrador, a las horas elegidas. -->
    <div class="cal" :aria-busy="cargando">
        <p class="cal-regla">
            A cada cliente que llamó y habló con alguien de <strong>Mostrador</strong>, el sistema le llama
            <strong class="cp-num">{{ textoHoras(modelValue.horas) }}</strong> después para que califique a quien lo atendió.
        </p>

        <div class="cp-campo-grupo">
            <label :for="`${idBase}-horas`" class="cp-etiqueta">Cuántas horas después de la llamada</label>
            <div class="cal-horas">
                <button v-for="h in ATAJOS" :key="h" type="button" class="cal-atajo cp-num" :aria-pressed="Number(modelValue.horas) === h ? 'true' : 'false'"
                        :aria-label="textoHoras(h)" @click="cambiar('horas', h)">{{ h }}</button>
                <div class="cal-unidad">
                    <input :id="`${idBase}-horas`" :value="modelValue.horas" type="number" inputmode="numeric" min="1" max="72" class="cp-campo"
                           :aria-invalid="!!error('horas')" :aria-describedby="`${idBase}-horas-ayuda`" @input="escribir('horas', $event)">
                    <span aria-hidden="true">horas</span>
                </div>
            </div>
            <p v-if="error('horas')" class="cp-error">{{ error('horas') }}</p>
            <p :id="`${idBase}-horas-ayuda`" class="cp-ayuda">Si se cumplen fuera del horario, la llamada sale en cuanto abre.</p>
        </div>

        <div class="cp-par">
            <div class="cp-campo-grupo">
                <label :for="`${idBase}-dias`" class="cp-etiqueta">No repetirle al mismo cliente en</label>
                <div class="cal-unidad">
                    <input :id="`${idBase}-dias`" :value="modelValue.dias_sin_repetir" type="number" inputmode="numeric" min="0" max="90" class="cp-campo"
                           :aria-invalid="!!error('dias_sin_repetir')" :aria-describedby="`${idBase}-dias-ayuda`" @input="escribir('dias_sin_repetir', $event)">
                    <span aria-hidden="true">días</span>
                </div>
                <p v-if="error('dias_sin_repetir')" class="cp-error">{{ error('dias_sin_repetir') }}</p>
                <p :id="`${idBase}-dias-ayuda`" class="cp-ayuda">Con 0 se le pregunta por cada llamada.</p>
            </div>
            <div class="cp-campo-grupo">
                <label :for="`${idBase}-segundos`" class="cp-etiqueta">No contar llamadas de menos de</label>
                <div class="cal-unidad">
                    <input :id="`${idBase}-segundos`" :value="modelValue.segundos_minimos" type="number" inputmode="numeric" min="0" max="600" class="cp-campo"
                           :aria-invalid="!!error('segundos_minimos')" :aria-describedby="`${idBase}-segundos-ayuda`" @input="escribir('segundos_minimos', $event)">
                    <span aria-hidden="true">seg.</span>
                </div>
                <p v-if="error('segundos_minimos')" class="cp-error">{{ error('segundos_minimos') }}</p>
                <p :id="`${idBase}-segundos-ayuda`" class="cp-ayuda">Para dejar fuera las que se cortan.</p>
            </div>
        </div>

        <div class="cal-datos" aria-live="polite">
            <p v-if="fallo" class="cp-error cal-junto">
                {{ fallo }} <button type="button" class="cal-enlace" @click="cargar">Reintentar</button>
            </p>
            <p v-else-if="!datos" class="cp-tenue cal-junto">Contando llamadas…</p>
            <p v-else-if="!datos.disponible" class="cal-aviso">
                El módulo Talento está apagado: ahí están las personas de Mostrador y sus calificaciones.
            </p>
            <template v-else>
                <p v-if="datos.activa" class="cal-aviso">
                    Ya está activa «{{ datos.activa.nombre }}». Solo puede haber una: para usar esta, pon aquella en pausa.
                </p>
                <template v-if="datos.vista">
                    <p class="cal-total">
                        <strong class="cp-num">{{ n(datos.vista.entran) }}</strong>
                        {{ datos.vista.entran === 1 ? 'cliente habría recibido' : 'clientes habrían recibido' }} la llamada en los últimos {{ datos.vista.dias }} días
                    </p>
                    <p v-if="descartadas.length" class="cp-ayuda cal-porque">Las demás que contestaron no entran:</p>
                    <ul v-if="descartadas.length" class="cal-fuera">
                        <li v-for="d in descartadas" :key="d.id"><span class="cp-num">{{ n(d.n) }}</span> {{ d.texto }}</li>
                    </ul>
                </template>
                <p v-else class="cp-tenue cal-junto">La central no contestó: no se pudo contar cuántas llamadas entrarían.</p>

                <div class="cal-personas">
                    <span class="cp-etiqueta">Personas de Mostrador</span>
                    <p v-if="!datos.personas.length" class="cal-aviso">
                        Nadie tiene el puesto de Mostrador con su ficha activa en Talento: no habría a quién calificar.
                    </p>
                    <ul v-else>
                        <li v-for="(p, i) in datos.personas" :key="i" :class="{ 'cal-sin': !p.extension }">
                            <i class="fa" :class="p.extension ? 'fa-check' : 'fa-exclamation-triangle'" aria-hidden="true"></i>
                            <span>{{ p.nombre }}<span v-if="!p.extension" class="cp-tenue"> · sin extensión: sus llamadas no se reconocen</span></span>
                        </li>
                    </ul>
                </div>
            </template>
        </div>
    </div>
</template>

<script>
// De una sola persona o de varias: lo que no entró se dice con su porqué, para no pensar que faltan llamadas.
const FUERA = {
    no_es_mostrador: ['la contestó alguien que no es de Mostrador', 'las contestó alguien que no es de Mostrador'],
    no_es_cliente:   ['de un número que no es de ningún cliente', 'de números que no son de ningún cliente'],
    corta:           ['fue muy corta', 'fueron muy cortas'],
    repetido:        ['es de un cliente al que ya se le preguntó', 'son de clientes a los que ya se les preguntó'],
};

export default {
    name: 'CampanasCalificacion',
    props: {
        modelValue: { type: Object, required: true },
        baseUrl:    { type: String, required: true },
        idBase:     { type: String, required: true },
        campanaId:  { type: Number, default: null },
        errores:    { type: Object, default: () => ({}) },
    },
    emits: ['update:modelValue', 'datos'],
    setup() {
        return { ATAJOS: [1, 2, 4, 24] };
    },
    data() {
        return { datos: null, cargando: false, fallo: '', espera: null, pedido: 0 };
    },
    computed: {
        descartadas() {
            const d = (this.datos && this.datos.vista && this.datos.vista.descartadas) || {};
            return Object.keys(FUERA).filter(id => d[id] > 0).map(id => ({ id, n: d[id], texto: FUERA[id][d[id] === 1 ? 0 : 1] }));
        },
    },
    watch: {
        // Las horas no cambian la cuenta (todas las llamadas las cumplen); lo demás sí.
        'modelValue.dias_sin_repetir'() { this.cargarLuego(); },
        'modelValue.segundos_minimos'() { this.cargarLuego(); },
    },
    mounted() { this.cargar(); },
    beforeUnmount() {
        clearTimeout(this.espera);
        this.pedido = -1;
    },
    methods: {
        n(x) { return Number(x || 0).toLocaleString('es-MX'); },
        textoHoras(h) {
            const k = Number(h);
            return k > 0 ? `${k} ${k === 1 ? 'hora' : 'horas'}` : 'unas horas';
        },
        error(campo) {
            const e = this.errores[`calificacion.${campo}`];
            return Array.isArray(e) ? e[0] : (e || '');
        },
        cambiar(campo, valor) {
            this.$emit('update:modelValue', { ...this.modelValue, [campo]: valor });
        },
        // Vacío mientras se borra para escribir otro: no se convierte en 0.
        escribir(campo, e) {
            this.cambiar(campo, e.target.value === '' ? '' : Number(e.target.value));
        },
        cargarLuego() {
            clearTimeout(this.espera);
            this.espera = setTimeout(() => this.cargar(), 400);
        },
        async cargar() {
            const pedido = ++this.pedido;
            this.cargando = true;
            const c = this.modelValue;
            const params = {};
            for (const campo of ['horas', 'dias_sin_repetir', 'segundos_minimos']) if (c[campo] !== '' && c[campo] != null) params[campo] = Math.round(c[campo]);
            if (this.campanaId) params.campana = this.campanaId;
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/calificacion`, { params });
                if (pedido !== this.pedido) return;
                this.datos = data;
                this.fallo = '';
                this.$emit('datos', data);
            } catch (e) {
                if (pedido !== this.pedido) return;
                this.fallo = e.response?.status === 403 ? 'No tienes permiso para ver esto.' : 'No se pudieron contar las llamadas.';
            } finally {
                if (pedido === this.pedido) this.cargando = false;
            }
        },
    },
};
</script>

<style scoped>
.cal-regla { margin: 0 0 16px; font-size: 14px; line-height: 1.5; color: var(--cp-tinta); text-wrap: pretty; }
.cal-horas { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.cal-atajo {
    min-width: 44px; height: 40px; padding: 0 12px; border: 1px solid var(--cp-borde-campo); border-radius: 8px;
    background: transparent; color: var(--cp-tinta); font-size: 14px; font-weight: 600; cursor: pointer;
}
.cal-atajo:hover { border-color: var(--cp-tinta); }
.cal-atajo[aria-pressed="true"] { background: var(--cp-acento-suave); border-color: var(--cp-acento); color: var(--cp-acento); }
.cal-unidad { position: relative; flex: 1 1 120px; min-width: 110px; }
.cal-unidad .cp-campo { padding-right: 58px; }
.cal-unidad > span { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 13px; color: var(--cp-tenue); pointer-events: none; }
.cal-unidad input { appearance: textfield; -moz-appearance: textfield; }
.cal-unidad input::-webkit-inner-spin-button, .cal-unidad input::-webkit-outer-spin-button { appearance: none; margin: 0; }
.cal-datos { margin-top: 4px; padding-top: 16px; border-top: 1px solid var(--cp-borde); }
.cal-junto { margin: 0; }
/* Los avisos y enlaces de CobranzaCampanas.vue son de su propio estilo (scoped): aquí no llegan. */
.cal-enlace { border: 0; background: none; padding: 0; color: var(--cp-acento); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
.cal-aviso { margin: 0 0 12px; padding: 9px 12px; border: 1px solid var(--cp-borde-campo); border-radius: 8px; background: var(--cp-cabecera); color: var(--cp-tinta); font-size: 13px; line-height: 1.45; }
.cal-total { margin: 0; font-size: 14px; color: var(--cp-tinta); }
.cal-total strong { font-size: 20px; margin-right: 4px; }
.cal-porque { margin: 10px 0 0; }
.cal-fuera { list-style: none; margin: 2px 0 0; padding: 0; font-size: 13px; color: var(--cp-tenue); }
.cal-fuera li { padding: 2px 0; }
.cal-fuera .cp-num { display: inline-block; min-width: 1.6em; font-weight: 600; color: var(--cp-tinta); }
.cal-personas { margin-top: 16px; }
.cal-personas ul { list-style: none; margin: 0; padding: 0; font-size: 13.5px; color: var(--cp-tinta); }
.cal-personas li { display: flex; gap: 8px; align-items: baseline; padding: 3px 0; }
.cal-personas li i { flex: none; width: 14px; font-size: 11px; color: var(--cp-acento); }
.cal-personas li.cal-sin i { color: var(--cp-alerta); }
</style>
