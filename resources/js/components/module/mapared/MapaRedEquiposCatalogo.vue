<template>
    <div class="q-pa-md" :class="darkMode ? 'bg-grey-10 text-white' : 'bg-white'">
        <div class="text-h6 q-mb-sm">Catálogo de equipos</div>
        <q-tabs v-model="tab" dense align="left" active-color="primary" indicator-color="primary" class="q-mb-md">
            <q-tab name="modelos" label="Modelos" />
            <q-tab name="marcas" label="Marcas" />
        </q-tabs>

        <q-tab-panels v-model="tab" animated :class="darkMode ? 'bg-grey-10 text-white' : 'bg-white'">
            <q-tab-panel name="modelos">
                <div class="row items-center q-mb-sm q-gutter-sm">
                    <q-btn color="primary" icon="add" label="Nuevo modelo" no-caps @click="abrirModelo()" />
                    <q-toggle v-model="soloActivos" label="Solo activos" />
                </div>
                <q-table :rows="modelosVisibles" :columns="colModelos" row-key="id" flat bordered :dark="darkMode"
                    :loading="cargando" :pagination="{ rowsPerPage: 15 }">
                    <template v-slot:body-cell-activo="p">
                        <q-td :props="p"><q-badge :color="p.row.activo ? 'positive' : 'grey'" :label="p.row.activo ? 'Activo' : 'Inactivo'" /></q-td>
                    </template>
                    <template v-slot:body-cell-acciones="p">
                        <q-td :props="p" class="text-right">
                            <q-btn flat dense round icon="edit" @click="abrirModelo(p.row)" />
                            <q-btn flat dense round :icon="p.row.activo ? 'visibility_off' : 'visibility'"
                                :title="p.row.activo ? 'Desactivar' : 'Activar'" @click="alternarModelo(p.row)" />
                        </q-td>
                    </template>
                </q-table>
            </q-tab-panel>

            <q-tab-panel name="marcas">
                <div class="q-mb-sm"><q-btn color="primary" icon="add" label="Nueva marca" no-caps @click="abrirMarca()" /></div>
                <q-table :rows="marcas" :columns="colMarcas" row-key="id" flat bordered :dark="darkMode" :loading="cargando">
                    <template v-slot:body-cell-activa="p">
                        <q-td :props="p"><q-badge :color="p.row.activa ? 'positive' : 'grey'" :label="p.row.activa ? 'Activa' : 'Inactiva'" /></q-td>
                    </template>
                    <template v-slot:body-cell-acciones="p">
                        <q-td :props="p" class="text-right">
                            <q-btn flat dense round icon="edit" @click="abrirMarca(p.row)" />
                            <q-btn flat dense round :icon="p.row.activa ? 'visibility_off' : 'visibility'"
                                :title="p.row.activa ? 'Desactivar' : 'Activar'" @click="alternarMarca(p.row)" />
                        </q-td>
                    </template>
                </q-table>
            </q-tab-panel>
        </q-tab-panels>

        <q-dialog v-model="dlgMarca">
            <q-card style="min-width: 360px">
                <q-card-section class="text-subtitle1">{{ fMarca.id ? "Editar marca" : "Nueva marca" }}</q-card-section>
                <q-card-section>
                    <q-input v-model="fMarca.nombre" label="Nombre" outlined dense autofocus />
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat label="Cancelar" no-caps v-close-popup />
                    <q-btn color="primary" label="Guardar" no-caps :loading="guardando" @click="guardarMarca" />
                </q-card-actions>
            </q-card>
        </q-dialog>

        <q-dialog v-model="dlgModelo">
            <q-card style="min-width: 720px; max-width: 95vw">
                <q-card-section class="text-subtitle1">{{ fModelo.id ? "Editar modelo" : "Nuevo modelo" }}</q-card-section>
                <q-card-section class="q-gutter-sm" style="max-height: 70vh; overflow: auto">
                    <div class="row q-col-gutter-sm">
                        <q-input class="col-12 col-sm-6" v-model="fModelo.nombre" label="Nombre" outlined dense />
                        <q-select class="col-6 col-sm-3" v-model="fModelo.marca_id" :options="marcas" option-value="id"
                            option-label="nombre" emit-value map-options clearable label="Marca" outlined dense />
                        <q-select class="col-6 col-sm-3" v-model="fModelo.tipo" :options="tipos" label="Tipo" outlined dense />
                        <q-input class="col-6 col-sm-3" v-model.number="fModelo.alto_u" type="number" min="1" max="42" label="Alto (U)" outlined dense />
                        <q-toggle class="col-6 col-sm-3" v-model="fModelo.activo" label="Activo" />
                    </div>

                    <div class="text-subtitle2 q-mt-md">Plantilla de puertos</div>
                    <div v-for="(g, i) in fModelo.plantillas" :key="i" class="row q-col-gutter-xs items-center">
                        <q-input class="col-3" v-model="g.grupo" label="Grupo" outlined dense />
                        <q-input class="col-2" v-model.number="g.cantidad" type="number" min="1" label="Cantidad" outlined dense />
                        <q-input class="col-1" v-model.number="g.fila" type="number" min="1" label="Fila" outlined dense />
                        <q-select class="col-2" v-model="g.vista" :options="['frente', 'atras']" label="Vista" outlined dense />
                        <q-select class="col-3" v-model="g.conector_defecto" :options="conectores" label="Conector" outlined dense />
                        <q-btn class="col-1" flat dense round color="negative" icon="close" @click="fModelo.plantillas.splice(i, 1)" />
                    </div>
                    <q-btn flat no-caps color="primary" icon="add" label="Agregar grupo de puertos" @click="agregarGrupo" />
                    <div class="text-caption text-grey">Los cambios de plantilla aplican solo a equipos que se agreguen desde ahora.</div>

                    <div class="text-subtitle2 q-mt-md">Imágenes</div>
                    <div v-if="!fModelo.id" class="text-caption text-grey">Guarda el modelo primero para subir sus imágenes.</div>
                    <div v-else class="row q-col-gutter-md">
                        <div v-for="lado in ['frontal', 'trasera']" :key="lado" class="col-6">
                            <div class="text-caption">{{ lado === "frontal" ? "Frente" : "Parte trasera" }}</div>
                            <img v-if="fModelo['imagen_' + lado]" :src="fModelo['imagen_' + lado]" style="max-width: 100%; max-height: 90px" />
                            <q-file dense outlined accept=".png,.jpg,.jpeg,.webp" label="Subir imagen" max-file-size="4194304"
                                @update:model-value="(f) => subirImagen(lado, f)" />
                        </div>
                    </div>
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat label="Cancelar" no-caps v-close-popup />
                    <q-btn color="primary" label="Guardar" no-caps :loading="guardando" @click="guardarModelo" />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </div>
</template>

<script setup>
// #1405 (M-S3 F3) — administración del catálogo de equipos del Mapa de Red.
// Consume la API de #1399 (/mapa-red/api/equipos-catalogo?todos=1). Solo desactivación lógica.
import { ref, computed, onMounted } from "vue";
import { useQuasar } from "../../../../../public/plugins/quasar/js/quasar.umd.prod";
import { darkMode } from "../../../hook/appConfig";

const $q = useQuasar();
const base = "/mapa-red/api/equipos-catalogo";
const tab = ref("modelos");
const cargando = ref(false);
const guardando = ref(false);
const soloActivos = ref(false);
const marcas = ref([]);
const modelos = ref([]);
const tipos = ref([]);
const conectores = ref(["sc_apc", "sc_upc", "lc_apc", "lc_upc"]);

const colModelos = [
    { name: "nombre", label: "Modelo", field: "nombre", align: "left", sortable: true },
    { name: "marca", label: "Marca", field: (r) => nombreMarca(r.marca_id), align: "left", sortable: true },
    { name: "tipo", label: "Tipo", field: "tipo", align: "left", sortable: true },
    { name: "alto_u", label: "Alto (U)", field: "alto_u", align: "right" },
    { name: "total_puertos", label: "Puertos", field: "total_puertos", align: "right" },
    { name: "activo", label: "Estado", field: "activo", align: "left" },
    { name: "acciones", label: "", field: "acciones", align: "right" },
];
const colMarcas = [
    { name: "nombre", label: "Marca", field: "nombre", align: "left", sortable: true },
    { name: "activa", label: "Estado", field: "activa", align: "left" },
    { name: "acciones", label: "", field: "acciones", align: "right" },
];

const nombreMarca = (id) => marcas.value.find((m) => m.id === id)?.nombre || "—";
const modelosVisibles = computed(() => (soloActivos.value ? modelos.value.filter((m) => m.activo) : modelos.value));

const avisar = (message, type = "positive") => $q.notify({ message, type });
const errorDe = (e) =>
    e?.response?.data?.message || Object.values(e?.response?.data?.errors || {})[0]?.[0] || "No se pudo completar la acción.";

const cargar = async () => {
    cargando.value = true;
    try {
        const { data } = await axios.get(base, { params: { todos: 1 } });
        marcas.value = data.marcas;
        modelos.value = data.modelos;
        tipos.value = data.tipos;
        if (data.conectores?.length) conectores.value = data.conectores.map((c) => c.clave);
    } catch (e) {
        avisar(errorDe(e), "negative");
    } finally {
        cargando.value = false;
    }
};

// Marcas
const dlgMarca = ref(false);
const fMarca = ref({});
const abrirMarca = (m = null) => {
    fMarca.value = m ? { ...m } : { nombre: "", activa: true };
    dlgMarca.value = true;
};
const guardarMarca = async () => {
    guardando.value = true;
    try {
        const { id, nombre, activa } = fMarca.value;
        const payload = { nombre, activa };
        if (id) await axios.put(`${base}/marcas/${id}`, payload);
        else await axios.post(`${base}/marcas`, payload);
        dlgMarca.value = false;
        await cargar();
        avisar("Marca guardada");
    } catch (e) {
        avisar(errorDe(e), "negative");
    } finally {
        guardando.value = false;
    }
};
const alternarMarca = async (m) => {
    try {
        await axios.put(`${base}/marcas/${m.id}`, { activa: !m.activa });
        await cargar();
    } catch (e) {
        avisar(errorDe(e), "negative");
    }
};

// Modelos
const dlgModelo = ref(false);
const fModelo = ref({ plantillas: [] });
const grupoNuevo = () => ({ grupo: "PON", cantidad: 1, fila: 1, vista: "frente", conector_defecto: "sc_apc" });
const agregarGrupo = () => fModelo.value.plantillas.push(grupoNuevo());
const abrirModelo = (m = null) => {
    fModelo.value = m
        ? { ...m, plantillas: (m.plantillas || []).map((p) => ({ ...p })) }
        : { nombre: "", marca_id: null, tipo: tipos.value[0] || "otro", alto_u: 1, activo: true, plantillas: [] };
    dlgModelo.value = true;
};
const guardarModelo = async () => {
    guardando.value = true;
    try {
        const f = fModelo.value;
        const payload = {
            marca_id: f.marca_id || null, tipo: f.tipo, nombre: f.nombre, alto_u: f.alto_u, activo: !!f.activo,
            plantillas: (f.plantillas || []).map((p) => ({
                grupo: p.grupo, cantidad: p.cantidad, fila: p.fila || 1, vista: p.vista || "frente",
                conector_defecto: p.conector_defecto,
                ...(p.pos_x != null ? { pos_x: p.pos_x } : {}), ...(p.pos_y != null ? { pos_y: p.pos_y } : {}),
                ...(p.separacion != null ? { separacion: p.separacion } : {}),
                ...(p.numeracion_inicio != null ? { numeracion_inicio: p.numeracion_inicio } : {}),
            })),
        };
        if (f.id) await axios.put(`${base}/modelos/${f.id}`, payload);
        else {
            const { data } = await axios.post(`${base}/modelos`, payload);
            fModelo.value.id = data.id; // queda abierto para poder subir imágenes
        }
        await cargar();
        avisar("Modelo guardado");
        if (f.id) dlgModelo.value = false;
    } catch (e) {
        avisar(errorDe(e), "negative");
    } finally {
        guardando.value = false;
    }
};
const alternarModelo = async (m) => {
    try {
        await axios.put(`${base}/modelos/${m.id}`, { activo: !m.activo });
        await cargar();
    } catch (e) {
        avisar(errorDe(e), "negative");
    }
};
const subirImagen = async (lado, archivo) => {
    if (!archivo) return;
    const fd = new FormData();
    fd.append("lado", lado);
    fd.append("imagen", archivo);
    try {
        const { data } = await axios.post(`${base}/modelos/${fModelo.value.id}/imagen`, fd);
        fModelo.value["imagen_" + lado] = data["imagen_" + lado];
        await cargar();
        avisar("Imagen subida");
    } catch (e) {
        avisar(errorDe(e), "negative");
    }
};

onMounted(cargar);
</script>
