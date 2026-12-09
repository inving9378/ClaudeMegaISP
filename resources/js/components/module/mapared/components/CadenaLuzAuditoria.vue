<template>
    <q-dialog :model-value="modelValue" @update:model-value="(v) => $emit('update:modelValue', v)">
        <q-card style="width: 860px; max-width: 95vw">
            <q-card-section class="row items-center q-pb-none">
                <div class="text-h6 col">Cadena de luz por puerto PON</div>
                <q-btn flat dense round icon="close" aria-label="Cerrar" v-close-popup />
            </q-card-section>
            <q-card-section class="row items-center q-gutter-sm q-pb-none">
                <div class="col text-caption text-grey-8">
                    <template v-if="fecha">Última corrida: {{ fecha }}.</template>
                    <template v-else-if="!enCurso">Todavía no hay una corrida guardada.</template>
                </div>
                <q-btn
                    unelevated
                    dense
                    no-caps
                    color="primary"
                    icon="play_arrow"
                    label="Correr auditoría ahora"
                    :loading="lanzando"
                    :disable="!!enCurso"
                    @click="correr"
                />
            </q-card-section>
            <q-card-section v-if="enCurso" class="q-pb-none">
                <div class="text-caption q-mb-xs">
                    Auditando en segundo plano: {{ enCurso.hechos }} de {{ enCurso.total }} puertos PON. Puedes cerrar esta ventana; el resultado
                    queda guardado.
                </div>
                <q-linear-progress :value="avance" color="primary" size="8px" rounded />
            </q-card-section>
            <q-card-section class="text-caption text-grey-8 q-pb-none">
                <template v-if="totales">
                    {{ totales.completa }} llegan a clientes · {{ totales.parcial }} se cortan antes de un cliente · {{ totales.sin_salida }} sin salida (de {{ totales.total }}).
                    «Ramas sin cliente» puede ser capacidad libre (salidas de splitter, puertos de ODF) o un corte de datos.
                </template>
            </q-card-section>
            <q-card-section style="max-height: 60vh; overflow: auto">
                <q-inner-loading :showing="cargando" />
                <div v-if="error" :class="sinCorrida ? 'text-grey-8' : 'text-negative'">
                    {{ error }}
                    <span v-if="sinCorrida && !enCurso">Usa «Correr auditoría ahora»; tarda unos minutos.</span>
                </div>
                <q-list v-else separator dense>
                    <q-item v-for="f in filas" :key="f.puerto_id">
                        <q-item-section>
                            <q-item-label>
                                {{ f.site || "Site" }} · {{ f.olt || "OLT" }} · tarjeta {{ f.tarjeta ?? "?" }} / puerto {{ f.puerto ?? "?" }}
                                <q-badge :color="color[f.estado]" class="q-ml-xs">{{ rotulo[f.estado] ?? f.estado }}</q-badge>
                                <q-badge v-if="f.truncado" color="orange" class="q-ml-xs">truncado</q-badge>
                            </q-item-label>
                            <q-item-label caption>
                                {{ f.cajas }} cajas · {{ f.clientes }} clientes · {{ f.tramos_sin_distancia }} tramos sin distancia ·
                                {{ f.splitters_sin_relacion }} splitters sin relación · {{ f.hojas_sin_cliente }} ramas sin cliente
                            </q-item-label>
                        </q-item-section>
                        <q-item-section side>
                            <div class="row q-gutter-xs">
                                <q-btn flat dense size="sm" icon="alt_route" label="Ver ruta" @click="$emit('ver-ruta', f.puerto_id)" />
                                <q-btn
                                    v-if="cajaCorte(f)"
                                    flat
                                    dense
                                    size="sm"
                                    icon="place"
                                    label="Ver dónde se corta"
                                    @click="$emit('ver-corte', cajaCorte(f))"
                                />
                            </div>
                        </q-item-section>
                    </q-item>
                </q-list>
            </q-card-section>
        </q-card>
    </q-dialog>
</template>

<script>
// #1655: último resultado guardado de mapared:cadena-luz-auditar (GET /mapa-red/api/luz/cadena-auditoria). Solo lectura.
// #2667: ya no pide correr un comando — «Correr auditoría ahora» la lanza en segundo plano y aquí se ve el avance.
export default {
    name: "CadenaLuzAuditoria",
    props: { modelValue: Boolean },
    emits: ["update:modelValue", "ver-ruta", "ver-corte"],
    data: () => ({
        filas: [],
        totales: null,
        fecha: "",
        cargando: false,
        error: "",
        sinCorrida: false,
        enCurso: null,
        lanzando: false,
        sondeo: null,
        color: { completa: "positive", parcial: "orange", sin_salida: "negative" },
        rotulo: { completa: "llega a clientes", parcial: "se corta antes de un cliente", sin_salida: "sin salida" },
    }),
    computed: {
        avance() {
            const e = this.enCurso;
            return e && e.total ? Math.min(1, e.hechos / e.total) : 0;
        },
    },
    mounted() {
        this.$watch("modelValue", (v) => (v ? this.cargar() : this.pararSondeo()), { immediate: true });
    },
    beforeUnmount() {
        this.pararSondeo();
    },
    methods: {
        pararSondeo() {
            if (this.sondeo) clearTimeout(this.sondeo);
            this.sondeo = null;
        },
        // Mientras corre, vuelve a preguntar el avance cada 4 s (solo con la ventana abierta).
        seguir() {
            this.pararSondeo();
            if (this.enCurso && this.modelValue) this.sondeo = setTimeout(() => this.cargar(true), 4000);
        },
        async correr() {
            this.lanzando = true;
            try {
                const { data } = await window.axios.post("/mapa-red/api/luz/cadena-auditoria/correr");
                this.enCurso = data.en_curso || { hechos: 0, total: 0 };
                this.$q?.notify?.({ type: "info", message: "Auditoría iniciada; tarda unos minutos." });
            } catch (e) {
                if (e.response?.status === 409) this.enCurso = e.response.data?.en_curso || this.enCurso;
                this.$q?.notify?.({ type: "warning", message: e.response?.data?.message || "No se pudo iniciar la auditoría." });
            } finally {
                this.lanzando = false;
                this.seguir();
            }
        },
        cajaCorte(f) {
            const c = (f.cortes || []).find((x) => x.caja_id);
            return c ? c.caja_id : null;
        },
        async cargar(silencioso = false) {
            const corria = !!this.enCurso;
            if (!silencioso) this.cargando = true;
            this.error = "";
            this.sinCorrida = false;
            try {
                const { data } = await window.axios.get("/mapa-red/api/luz/cadena-auditoria");
                this.enCurso = data.en_curso || null;
                if (corria && !this.enCurso) this.$q?.notify?.({ type: "positive", message: "Auditoría terminada." });
                if (data.disponible === false) {
                    this.filas = [];
                    this.totales = null;
                    this.fecha = "";
                    this.sinCorrida = true;
                    this.error = data.message || "Aún no se ha corrido la auditoría.";
                    return;
                }
                this.filas = data.filas || [];
                this.totales = data.totales || null;
                this.fecha = data.calculado_en ? new Date(data.calculado_en).toLocaleString() : "";
            } catch (e) {
                this.filas = [];
                this.totales = null;
                this.error = e.response?.data?.message || "No se pudo cargar la auditoría.";
            } finally {
                this.cargando = false;
                this.seguir();
            }
        },
    },
};
</script>
