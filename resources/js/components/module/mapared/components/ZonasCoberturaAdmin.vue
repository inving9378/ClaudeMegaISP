<template>
    <q-dialog :model-value="modelValue" @update:model-value="(v) => $emit('update:modelValue', v)">
        <q-card style="width: 980px; max-width: 96vw">
            <q-card-section class="row items-center q-pb-none">
                <div class="text-h6 col">Zonas de cobertura</div>
                <q-btn flat dense round icon="close" aria-label="Cerrar" v-close-popup />
            </q-card-section>
            <q-card-section class="text-caption text-grey-8 q-pb-none">
                {{ zonas.length }} zonas · {{ publicadas }} publicadas. Los borradores solo los ve quien administra; en el mapa salen con trazo punteado.
            </q-card-section>
            <q-card-section class="row q-gutter-sm q-pb-none">
                <q-btn dense unelevated color="primary" icon="add" label="Nueva zona" @click="nueva" />
                <q-btn dense outline color="primary" icon="merge_type" :disable="seleccion.length < 2" :label="`Unir seleccionadas (${seleccion.length})`" @click="unir" />
            </q-card-section>
            <q-card-section style="max-height: 58vh; overflow: auto">
                <q-inner-loading :showing="cargando" />
                <div v-if="error" class="text-negative q-mb-sm">{{ error }}</div>
                <q-markup-table flat dense separator="horizontal">
                    <thead>
                        <tr>
                            <th></th>
                            <th class="text-left">Nombre</th>
                            <th class="text-left">Estado</th>
                            <th class="text-left">Color</th>
                            <th class="text-left">Publicada</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="z in zonas" :key="z.id">
                            <td><q-checkbox v-model="seleccion" :val="z.id" dense :aria-label="`Seleccionar ${z.nombre}`" /></td>
                            <td class="text-left" style="min-width: 220px">
                                <q-input v-model="z.nombre" dense outlined maxlength="255" @change="guardar(z, { nombre: z.nombre })" />
                            </td>
                            <td class="text-left" style="min-width: 170px">
                                <q-select v-model="z.estado" :options="estados" emit-value map-options dense outlined @update:model-value="(v) => guardar(z, { estado: v })" />
                            </td>
                            <td class="text-left">
                                <input type="color" :value="z.color || colorDefecto" aria-label="Color de la zona" @change="(e) => { z.color = e.target.value.toUpperCase(); guardar(z, { color: z.color }); }" />
                            </td>
                            <td class="text-left">
                                <q-toggle v-model="z.publicada" dense @update:model-value="(v) => guardar(z, { publicada: v })" />
                            </td>
                            <td class="text-right" style="white-space: nowrap">
                                <q-btn flat dense round icon="center_focus_strong" title="Ver en el mapa" aria-label="Ver en el mapa" @click="verEnMapa(z)" />
                                <q-btn flat dense round icon="edit_location_alt" title="Ajustar contorno" aria-label="Ajustar contorno" @click="ajustar(z)" />
                            </td>
                        </tr>
                    </tbody>
                </q-markup-table>
            </q-card-section>
        </q-card>
    </q-dialog>

    <div v-if="editando" class="zonas-cobertura-edicion" role="toolbar" aria-label="Ajuste de contorno">
        <span>Ajusta el contorno de «{{ editando.nombre }}» arrastrando sus vértices.</span>
        <q-btn dense unelevated color="primary" label="Guardar contorno" :loading="guardandoContorno" @click="guardarContorno" />
        <q-btn dense flat label="Cancelar" @click="cancelarEdicion" />
    </div>
</template>

<script>
// #2529 (Z1): administración de zonas de cobertura dentro del mapa (permiso
// mapared.cobertura_declarada.manage, lo valida el servidor). API: helper/zonas-cobertura-request.js.
import L from "leaflet";
import { union as turfUnion, featureCollection } from "@turf/turf";
import {
    ESTADOS_ZONA, COLOR_ZONA_POR_DEFECTO, estiloZona, poligonoDesdeGeometria, poligonoDesdeLatLngs,
    latLngsDesdePoligono, cuadroAlrededor,
} from "../helper/capaZonaCobertura";
import {
    getZonasCobertura, getZonaCobertura, crearZonaCobertura, actualizarZonaCobertura, unirZonasCobertura,
} from "../helper/zonas-cobertura-request";

export default {
    name: "ZonasCoberturaAdmin",
    props: {
        modelValue: Boolean,
        // Devuelve la instancia de Leaflet del mapa (para ajustar contornos).
        obtenerMapa: { type: Function, required: true },
    },
    emits: ["update:modelValue", "cambio"],
    data: () => ({
        zonas: [],
        features: [],
        seleccion: [],
        cargando: false,
        error: "",
        estados: ESTADOS_ZONA.map(({ value, label }) => ({ value, label })),
        colorDefecto: COLOR_ZONA_POR_DEFECTO,
        editando: null,
        guardandoContorno: false,
    }),
    computed: {
        publicadas() {
            return this.zonas.filter((z) => z.publicada).length;
        },
    },
    mounted() {
        this.$watch("modelValue", (v) => v && this.cargar(), { immediate: true });
    },
    beforeUnmount() {
        this.quitarCapaEdicion();
    },
    methods: {
        avisar(type, message) {
            window.Quasar?.Notify?.create?.({ type, message, position: "top" });
        },
        async cargar() {
            this.cargando = true;
            this.error = "";
            const data = await getZonasCobertura();
            this.cargando = false;
            if (!data) {
                this.error = "No se pudieron cargar las zonas.";
                return;
            }
            this.features = data.features ?? [];
            this.zonas = this.features.map((f) => ({ ...f.properties }));
            this.seleccion = this.seleccion.filter((id) => this.zonas.some((z) => z.id === id));
        },
        async guardar(z, cambios) {
            try {
                await actualizarZonaCobertura(z.id, cambios);
                this.$emit("cambio");
            } catch (e) {
                this.avisar("negative", e?.response?.data?.message || "No se pudo guardar la zona.");
                this.cargar();
            }
        },
        async unir() {
            const ids = [...this.seleccion];
            const feats = this.features.filter((f) => ids.includes(f.properties.id));
            if (feats.length < 2) {
                return;
            }
            const unida = turfUnion(featureCollection(feats));
            const polygon = poligonoDesdeGeometria(unida?.geometry);
            if (!polygon) {
                this.avisar("negative", "No se pudo calcular la unión de las zonas.");
                return;
            }
            // La primera elegida conserva nombre, estado y color; las demás se retiran.
            const destino = this.zonas.find((z) => z.id === ids[0]);
            if (!window.confirm(`Se unirán ${ids.length} zonas en «${destino?.nombre}». ¿Continuar?`)) {
                return;
            }
            try {
                await unirZonasCobertura(ids, polygon);
                this.seleccion = [];
                this.avisar("positive", "Zonas unidas.");
                this.$emit("cambio");
                this.cargar();
            } catch (e) {
                this.avisar("negative", e?.response?.data?.message || "No se pudieron unir las zonas.");
            }
        },
        verEnMapa(z) {
            const mapa = this.obtenerMapa();
            const f = this.features.find((x) => x.properties.id === z.id);
            if (!mapa || !f) {
                return;
            }
            this.$emit("update:modelValue", false);
            const capa = L.geoJSON(f);
            mapa.fitBounds(capa.getBounds(), { maxZoom: 17 });
        },
        async ajustar(z) {
            const mapa = this.obtenerMapa();
            if (!mapa) {
                return;
            }
            const zona = await getZonaCobertura(z.id).catch(() => null);
            if (!zona) {
                this.avisar("negative", "No se pudo abrir la zona.");
                return;
            }
            this.empezarEdicion(mapa, zona.id, zona.nombre, latLngsDesdePoligono(zona.polygon), zona);
        },
        async nueva() {
            const mapa = this.obtenerMapa();
            if (!mapa) {
                return;
            }
            const c = mapa.getCenter();
            const polygon = cuadroAlrededor(c.lat, c.lng);
            try {
                const zona = await crearZonaCobertura({
                    nombre: "Zona nueva", polygon, estado: "con_servicio", color: COLOR_ZONA_POR_DEFECTO, publicada: false,
                });
                this.$emit("cambio");
                this.empezarEdicion(mapa, zona.id, zona.nombre, polygon, zona);
            } catch (e) {
                this.avisar("negative", e?.response?.data?.message || "No se pudo crear la zona.");
            }
        },
        empezarEdicion(mapa, id, nombre, latlngs, props) {
            this.quitarCapaEdicion();
            this.$emit("update:modelValue", false);
            const poly = L.polygon(latlngs, estiloZona({ ...props, publicada: true })).addTo(mapa);
            mapa.fitBounds(poly.getBounds(), { maxZoom: 18 });
            poly.editing?.enable();
            this._poly = poly;
            this.editando = { id, nombre };
        },
        async guardarContorno() {
            const polygon = poligonoDesdeLatLngs(this._poly?.getLatLngs());
            if (!polygon) {
                this.avisar("negative", "El contorno necesita al menos 3 puntos.");
                return;
            }
            this.guardandoContorno = true;
            try {
                await actualizarZonaCobertura(this.editando.id, { polygon });
                this.avisar("positive", "Contorno guardado.");
                this.cancelarEdicion();
                this.$emit("cambio");
                this.$emit("update:modelValue", true);
            } catch (e) {
                this.avisar("negative", e?.response?.data?.message || "No se pudo guardar el contorno.");
            } finally {
                this.guardandoContorno = false;
            }
        },
        cancelarEdicion() {
            this.quitarCapaEdicion();
            this.editando = null;
        },
        quitarCapaEdicion() {
            if (this._poly) {
                this._poly.editing?.disable();
                this._poly.remove();
                this._poly = null;
            }
        },
    },
};
</script>

<style scoped>
.zonas-cobertura-edicion {
    position: fixed;
    left: 50%;
    bottom: 24px;
    transform: translateX(-50%);
    z-index: 2000;
    display: flex;
    gap: 8px;
    align-items: center;
    padding: 8px 12px;
    background: #fff;
    border-radius: 6px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.25);
}
</style>
