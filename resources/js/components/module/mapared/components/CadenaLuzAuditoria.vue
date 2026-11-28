<template>
    <q-dialog :model-value="modelValue" @update:model-value="(v) => $emit('update:modelValue', v)">
        <q-card style="width: 860px; max-width: 95vw">
            <q-card-section class="row items-center q-pb-none">
                <div class="text-h6 col">Cadena de luz por puerto PON</div>
                <q-btn flat dense round icon="close" aria-label="Cerrar" v-close-popup />
            </q-card-section>
            <q-card-section class="text-caption text-grey-8 q-pb-none">
                <template v-if="fecha">Calculada el {{ fecha }}. </template>
                <template v-if="totales">
                    {{ totales.completa }} llegan a clientes · {{ totales.parcial }} se cortan antes de un cliente · {{ totales.sin_salida }} sin salida (de {{ totales.total }}).
                    «Ramas sin cliente» puede ser capacidad libre (salidas de splitter, puertos de ODF) o un corte de datos.
                </template>
            </q-card-section>
            <q-card-section style="max-height: 60vh; overflow: auto">
                <q-inner-loading :showing="cargando" />
                <div v-if="error" class="text-negative">
                    {{ error }}
                    <div v-if="comando" class="text-caption text-grey-8">Corre: <code>{{ comando }}</code></div>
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
        comando: "",
        color: { completa: "positive", parcial: "orange", sin_salida: "negative" },
        rotulo: { completa: "llega a clientes", parcial: "se corta antes de un cliente", sin_salida: "sin salida" },
    }),
    mounted() {
        this.$watch("modelValue", (v) => v && this.cargar(), { immediate: true });
    },
    methods: {
        cajaCorte(f) {
            const c = (f.cortes || []).find((x) => x.caja_id);
            return c ? c.caja_id : null;
        },
        async cargar() {
            this.cargando = true;
            this.error = this.comando = "";
            try {
                const { data } = await window.axios.get("/mapa-red/api/luz/cadena-auditoria");
                if (data.disponible === false) {
                    this.filas = [];
                    this.totales = null;
                    this.error = data.message || "Aún no se ha corrido la auditoría.";
                    this.comando = data.comando || "";
                    return;
                }
                this.filas = data.filas || [];
                this.totales = data.totales || null;
                this.fecha = data.calculado_en ? new Date(data.calculado_en).toLocaleString() : "";
            } catch (e) {
                this.filas = [];
                this.totales = null;
                this.error = e.response?.data?.message || "No se pudo cargar la auditoría.";
                this.comando = e.response?.data?.comando || "";
            } finally {
                this.cargando = false;
            }
        },
    },
};
</script>
