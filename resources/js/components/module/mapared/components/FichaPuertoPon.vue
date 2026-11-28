<template>
    <div class="ficha-puerto-pon">
        <div v-if="cargando" class="text-caption text-grey q-pa-sm">
            <q-spinner size="16px" color="primary" /> Cargando puerto…
        </div>
        <div v-else-if="error" class="text-negative q-pa-sm">{{ error }}</div>
        <template v-else-if="datos">
            <div class="text-subtitle2 q-mb-sm">{{ textoResumen }}</div>
            <q-btn
                v-if="puertoId"
                dense
                no-caps
                outline
                color="primary"
                icon="alt_route"
                label="Ver ruta de luz"
                class="q-mb-sm"
                @click="$emit('ver-ruta-luz', puertoId)"
            />
            <div v-if="!cajasOrdenadas.length" class="text-grey q-pa-sm">
                Sin cajas conectadas.
            </div>
            <q-list v-else dense separator>
                <q-item
                    v-for="caja in cajasOrdenadas"
                    :key="caja.id"
                    clickable
                    @click="$emit('centrar-caja', caja)"
                >
                    <q-item-section avatar>
                        <q-icon name="circle" :color="COLORES[caja.semaforo] || 'grey'" size="14px" />
                    </q-item-section>
                    <q-item-section>
                        <q-item-label>{{ caja.nombre }}</q-item-label>
                        <q-item-label caption>
                            {{ caja.num_clientes }} cliente(s) · {{ ETIQUETAS[caja.semaforo] || 'Sin lecturas' }}
                        </q-item-label>
                    </q-item-section>
                    <q-item-section side>
                        <q-btn
                            flat
                            dense
                            round
                            icon="highlight"
                            title="Encender lámpara"
                            @click.stop="$emit('encender-lampara', caja.id)"
                        />
                    </q-item-section>
                </q-item>
            </q-list>
        </template>
    </div>
</template>

<script>
const ORDEN = { rojo: 0, amarillo: 1, verde: 2 };
const COLORES = { rojo: "negative", amarillo: "warning", verde: "positive", gris: "grey" };
const ETIQUETAS = { rojo: "Problema", amarillo: "Aviso", verde: "Bien", gris: "Sin lecturas" };

export default {
    name: "FichaPuertoPon",
    props: { puertoId: { type: [Number, String], required: true } },
    emits: ["centrar-caja", "encender-lampara", "ver-ruta-luz"],
    data() {
        return { datos: null, cargando: false, error: "", COLORES, ETIQUETAS };
    },
    computed: {
        cajasOrdenadas() {
            const rango = (s) => (s in ORDEN ? ORDEN[s] : 3);
            return [...(this.datos?.cajas || [])].sort(
                (a, b) => rango(a.semaforo) - rango(b.semaforo) || (b.num_clientes || 0) - (a.num_clientes || 0)
            );
        },
        textoResumen() {
            const d = this.datos;
            if (!d) return "";
            const r = d.resumen || {};
            const lugar = `${d.puerto?.nombre || "Puerto"}${d.olt ? " de " + d.olt : ""}`;
            let t = `${lugar}: ${r.num_cajas || 0} cajas, ${r.num_clientes || 0} clientes`;
            if (r.clientes_alarma) t += `, ${r.clientes_alarma} con señal baja`;
            return t;
        },
    },
    watch: { puertoId: { immediate: true, handler: "cargar" } },
    methods: {
        async cargar() {
            if (!this.puertoId) return;
            this.cargando = true;
            this.error = "";
            try {
                const { data } = await window.axios.get(`/mapa-red/api/puertos-pon/${this.puertoId}`);
                this.datos = data;
            } catch (e) {
                this.datos = null;
                this.error = "No se pudo cargar el puerto.";
            } finally {
                this.cargando = false;
            }
        },
    },
};
</script>
