<template>
    <!-- La lista de una campaña fija (4-dic, pedido de Irving): clientes elegidos uno por uno, con el
         estado que tengan. Se buscan por nombre, número o teléfono, o se pega una lista de números
         de cliente (una columna de Excel). -->
    <div class="cf" :aria-busy="cargando">
        <div class="cp-campo-grupo">
            <label :for="`${idBase}-buscar`" class="cp-etiqueta">Agregar clientes</label>
            <div class="cf-buscar">
                <i class="fa fa-search" aria-hidden="true"></i>
                <input :id="`${idBase}-buscar`" v-model="buscar" type="search" class="cp-campo" autocomplete="off" spellcheck="false"
                       :disabled="cargando" placeholder="Nombre, número de cliente o teléfono"
                       :aria-describedby="`${idBase}-buscar-ayuda`" @input="buscarLuego" @paste="alPegar"
                       @keydown.enter.prevent="buscarYa">
            </div>
            <p :id="`${idBase}-buscar-ayuda`" class="cp-ayuda">
                Para varios a la vez, pega sus números de cliente (una columna de Excel, o separados por coma).
            </p>
        </div>

        <div v-if="buscar.trim()" class="cf-resultados" aria-live="polite">
            <p v-if="buscando && !resultados.length" class="cf-estado-busqueda">Buscando…</p>
            <p v-else-if="errorBusqueda" class="cp-error cf-estado-busqueda">
                {{ errorBusqueda }} <button type="button" class="cf-enlace" @click="buscarYa">Reintentar</button>
            </p>
            <p v-else-if="corta" class="cf-estado-busqueda">Escribe al menos 2 letras o 4 dígitos.</p>
            <p v-else-if="!resultados.length" class="cf-estado-busqueda">Ningún cliente coincide con «{{ buscar.trim() }}».</p>
            <template v-else>
                <div class="cf-res-cabeza">
                    <span>{{ resultados.length === 1 ? '1 encontrado' : `${n(resultados.length)} encontrados` }}<template v-if="resultados.length >= 20 && !esLista"> · los primeros 20</template></span>
                    <button v-if="nuevos.length > 1" type="button" class="cf-boton" @click="agregar(nuevos)">
                        <i class="fa fa-plus" aria-hidden="true"></i> Agregar los {{ n(nuevos.length) }}
                    </button>
                </div>
                <ul class="cf-filas cf-filas--resultados" :class="{ 'cf-cargando': buscando }">
                    <li v-for="c in resultados" :key="c.id" class="cf-fila">
                        <div class="cf-quien">
                            <span class="cf-nombre">{{ c.nombre || 'Sin nombre' }}</span>
                            <span class="cf-datos">
                                <span class="cp-num">n.º {{ c.id }}</span>
                                <span class="cp-num" :class="{ 'cf-sin-tel': !c.telefono }">{{ c.telefono ? telefono(c.telefono) : 'sin teléfono' }}</span>
                                <span v-if="c.telefono2" class="cp-num">{{ telefono(c.telefono2) }} (tel. 2)</span>
                                <span class="cf-estado">{{ c.estado }}</span>
                            </span>
                        </div>
                        <span v-if="enLista[c.id]" class="cf-ya"><i class="fa fa-check" aria-hidden="true"></i> En la lista</span>
                        <button v-else type="button" class="cf-boton" :aria-label="`Agregar a ${c.nombre || 'cliente ' + c.id}`" @click="agregar([c])">
                            <i class="fa fa-plus" aria-hidden="true"></i> Agregar
                        </button>
                    </li>
                </ul>
                <p v-if="noEncontrados.length" class="cf-nota">
                    No existen: {{ noEncontrados.slice(0, 12).join(', ') }}<template v-if="noEncontrados.length > 12"> y {{ n(noEncontrados.length - 12) }} más</template>.
                </p>
            </template>
        </div>

        <section class="cf-lista" :aria-labelledby="`${idBase}-lista-titulo`">
            <div class="cf-lista-cabeza">
                <h3 :id="`${idBase}-lista-titulo`" class="cf-lista-titulo">
                    <strong class="cp-num">{{ n(modelValue.length) }}</strong>
                    {{ modelValue.length === 1 ? 'cliente en la lista' : 'clientes en la lista' }}
                </h3>
                <button v-if="modelValue.length > 1" type="button" class="cf-enlace" @click="vaciar">Quitar todos</button>
            </div>
            <p v-if="sinTelefono" class="cf-nota">
                {{ n(sinTelefono) }} {{ sinTelefono === 1 ? 'no tiene' : 'no tienen' }} ningún teléfono de 10 dígitos en su ficha: no se les llama.
            </p>

            <p v-if="cargando" class="cf-vacia">Cargando la lista…</p>
            <p v-else-if="!modelValue.length" class="cf-vacia">
                Todavía no hay nadie. Busca un cliente arriba o pega una lista de números de cliente.
            </p>
            <template v-else>
                <label v-if="modelValue.length > 8" class="cf-filtro">
                    <span class="visually-hidden">Buscar en la lista</span>
                    <i class="fa fa-filter" aria-hidden="true"></i>
                    <input v-model="filtro" type="search" class="cp-campo" placeholder="Buscar en la lista" autocomplete="off">
                </label>
                <ul class="cf-filas">
                    <li v-for="c in visibles" :key="c.id" class="cf-fila">
                        <div class="cf-quien">
                            <span class="cf-nombre">{{ c.nombre || 'Sin nombre' }}</span>
                            <span class="cf-datos">
                                <span class="cp-num">n.º {{ c.id }}</span>
                                <span class="cp-num" :class="{ 'cf-sin-tel': !c.telefono }">{{ c.telefono ? telefono(c.telefono) : 'sin teléfono' }}</span>
                                <span v-if="c.telefono2" class="cp-num">{{ telefono(c.telefono2) }} (tel. 2)</span>
                                <span class="cf-estado">{{ c.estado }}</span>
                            </span>
                        </div>
                        <button type="button" class="cf-quitar" :aria-label="`Quitar a ${c.nombre || 'cliente ' + c.id} de la lista`" title="Quitar de la lista"
                                @click="quitar(c.id)">
                            <i class="fa fa-times" aria-hidden="true"></i>
                        </button>
                    </li>
                </ul>
                <p v-if="filtro.trim() && !filtrados.length" class="cf-vacia">Nadie de la lista coincide.</p>
                <button v-if="filtrados.length > limite" type="button" class="cf-enlace cf-mas" @click="limite += 50">
                    Ver {{ n(Math.min(50, filtrados.length - limite)) }} más de {{ n(filtrados.length - limite) }}
                </button>
            </template>
        </section>
    </div>
</template>

<script>
const plano = t => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

export default {
    name: 'CampanasFijos',
    props: {
        // [{ id, nombre, telefono, estado }] en el orden en que se agregaron (lo último arriba).
        modelValue: { type: Array, default: () => [] },
        baseUrl:    { type: String, required: true },
        idBase:     { type: String, required: true },
        cargando:   { type: Boolean, default: false },
    },
    emits: ['update:modelValue'],
    data() {
        return {
            buscar: '', filtro: '', limite: 50,
            resultados: [], noEncontrados: [], esLista: false,
            buscando: false, errorBusqueda: '', temporizador: null, pedido: 0,
        };
    },
    computed: {
        enLista() {
            const m = {};
            for (const c of this.modelValue) m[c.id] = true;
            return m;
        },
        nuevos() {
            return this.resultados.filter(c => !this.enLista[c.id]);
        },
        sinTelefono() {
            return this.modelValue.reduce((t, c) => t + (c.telefono ? 0 : 1), 0);
        },
        corta() {
            const t = this.buscar.trim();
            return !this.esLista && !/^\d+$/.test(t) && t.replace(/\D/g, '').length < 4 && plano(t).replace(/[^a-z]/g, '').length < 2;
        },
        filtrados() {
            const q = plano(this.filtro.trim());
            if (!q) return this.modelValue;
            const d = this.filtro.replace(/\D/g, '');
            return this.modelValue.filter(c => plano(c.nombre).includes(q) || (d && `${c.id} ${c.telefono || ''}`.includes(d)));
        },
        visibles() {
            return this.filtrados.slice(0, this.limite);
        },
    },
    watch: {
        filtro() { this.limite = 50; },
    },
    beforeUnmount() {
        clearTimeout(this.temporizador);
    },
    methods: {
        n(x) { return Number(x || 0).toLocaleString('es-MX'); },
        telefono(t) {
            const d = String(t || '').replace(/\D/g, '');
            return d.length === 10 ? `${d.slice(0, 2)} ${d.slice(2, 6)} ${d.slice(6)}` : t;
        },
        // Una columna de Excel pegada en un campo de una línea pierde los renglones: se convierte en
        // números separados por coma (así el servidor la toma como lista y no como un teléfono).
        alPegar(e) {
            const texto = (e.clipboardData || window.clipboardData)?.getData('text') || '';
            const partes = texto.split(/[\s,;]+/).filter(Boolean);
            if (partes.length > 1 && /[\n\r,;\t]/.test(texto.trim()) && partes.every(p => /^\d+$/.test(p))) {
                e.preventDefault();
                this.buscar = partes.join(', ');
                this.buscarYa();
            }
        },
        buscarLuego() {
            clearTimeout(this.temporizador);
            this.temporizador = setTimeout(() => this.buscarYa(), 300);
        },
        async buscarYa() {
            clearTimeout(this.temporizador);
            const texto = this.buscar.trim();
            const partes = texto.split(/[\s,;]+/).filter(Boolean);
            this.esLista = /[,;]/.test(texto) && partes.length > 1 && partes.every(p => /^\d+$/.test(p));
            this.errorBusqueda = '';
            const pedido = ++this.pedido;
            if (!texto || this.corta) {
                this.resultados = [];
                this.noEncontrados = [];
                this.buscando = false;
                return;
            }
            this.buscando = true;
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/clientes`, { params: { buscar: texto } });
                if (pedido !== this.pedido) return;
                this.resultados = data.clientes || [];
                const hallados = new Set(this.resultados.map(c => String(c.id)));
                this.noEncontrados = this.esLista ? [...new Set(partes)].filter(p => !hallados.has(String(Number(p)))) : [];
            } catch (e) {
                if (pedido === this.pedido) this.errorBusqueda = e.response?.data?.error || 'No se pudo buscar. Inténtalo otra vez.';
            } finally {
                if (pedido === this.pedido) this.buscando = false;
            }
        },
        agregar(clientes) {
            const nuevos = clientes.filter(c => !this.enLista[c.id])
                .map(c => ({ id: c.id, nombre: c.nombre, telefono: c.telefono, estado: c.estado }));
            if (nuevos.length) this.$emit('update:modelValue', [...nuevos, ...this.modelValue]);
            // Con una lista pegada ya no hay nada más que hacer con la búsqueda.
            if (this.esLista) {
                this.buscar = '';
                this.resultados = [];
                this.noEncontrados = [];
            }
        },
        quitar(id) {
            this.$emit('update:modelValue', this.modelValue.filter(c => c.id !== id));
        },
        vaciar() {
            this.filtro = '';
            this.$emit('update:modelValue', []);
        },
    },
};
</script>

<style scoped>
.cf { display: grid; gap: 12px; }
.cf .cp-campo-grupo { margin-bottom: 0; }
.cf-buscar, .cf-filtro { position: relative; display: block; margin: 0; }
.cf-buscar i, .cf-filtro i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: var(--cp-tenue); font-size: 12.5px; pointer-events: none; }
.cf .cf-buscar .cp-campo, .cf .cf-filtro .cp-campo { padding-left: 32px; }

.cf-resultados { border: 1px solid var(--cp-borde); border-radius: 10px; background: var(--cp-superficie); overflow: hidden; }
.cf-estado-busqueda { margin: 0; padding: 12px 14px; font-size: 13px; color: var(--cp-tenue); }
.cf-res-cabeza {
    display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 8px 12px;
    border-bottom: 1px solid var(--cp-borde); background: var(--cp-cabecera); font-size: 12.5px; color: var(--cp-tenue);
}
.cf-filas { list-style: none; margin: 0; padding: 0; }
.cf-filas--resultados { max-height: 264px; overflow-y: auto; }
.cf-cargando { opacity: .6; }
.cf-fila { display: flex; align-items: center; gap: 10px; padding: 8px 12px; border-bottom: 1px solid var(--cp-borde); }
.cf-fila:last-child { border-bottom: 0; }
.cf-quien { display: grid; min-width: 0; flex: 1 1 auto; }
.cf-nombre { font-size: 13.5px; font-weight: 600; color: var(--cp-tinta); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cf-datos { display: flex; flex-wrap: wrap; gap: 2px 10px; font-size: 12.5px; color: var(--cp-tenue); }
.cf-sin-tel { color: var(--cp-alerta); }
.cf-estado::before { content: '·'; margin-right: 10px; margin-left: -4px; }
.cf-ya { flex: none; font-size: 12.5px; font-weight: 500; color: var(--cp-tenue); white-space: nowrap; }
.cf-ya i { font-size: 11px; margin-right: 2px; }
.cf-boton {
    flex: none; display: inline-flex; align-items: center; gap: 6px; min-height: 30px; padding: 4px 11px; border-radius: 8px;
    border: 1px solid var(--cp-borde-campo); background: var(--cp-superficie); color: var(--cp-tinta);
    font-size: 12.5px; font-weight: 500; white-space: nowrap; cursor: pointer; transition: border-color .15s, color .15s;
}
.cf-boton i { font-size: 11px; }
.cf-boton:hover { border-color: var(--cp-acento); color: var(--cp-acento); }
.cf-nota { margin: 0; padding: 0 12px 10px; font-size: 12.5px; line-height: 1.45; color: var(--cp-tenue); }
.cf-resultados .cf-nota { padding-top: 8px; border-top: 1px solid var(--cp-borde); }

.cf-lista { display: grid; gap: 8px; }
.cf-lista-cabeza { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
.cf-lista-titulo { margin: 0; font-size: 13.5px; font-weight: 400; color: var(--cp-tinta); }
.cf-lista-titulo strong { font-size: 1.25rem; font-weight: 700; letter-spacing: -.01em; margin-right: 2px; }
.cf-lista > .cf-nota { padding: 0; }
.cf-lista .cf-filas { border: 1px solid var(--cp-borde); border-radius: 10px; background: var(--cp-superficie); max-height: 360px; overflow-y: auto; }
.cf-vacia {
    margin: 0; padding: 14px; border: 1px dashed var(--cp-borde-campo); border-radius: 10px;
    font-size: 13px; line-height: 1.45; color: var(--cp-tenue); text-align: center;
}
.cf-quitar {
    flex: none; width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center;
    border: 0; border-radius: 8px; background: transparent; color: var(--cp-tenue); cursor: pointer; transition: background .15s, color .15s;
}
.cf-quitar:hover { background: rgba(180, 35, 24, .1); color: var(--cp-alerta); }
.cf-enlace { border: 0; background: none; padding: 0; color: var(--cp-acento); font-size: 12.5px; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
.cf-mas { justify-self: start; }

@media (max-width: 767px) {
    .cf-boton, .cf-quitar { min-height: 44px; }
    .cf-quitar { width: 44px; }
}
</style>
