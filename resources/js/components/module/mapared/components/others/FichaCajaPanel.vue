<template>
    <q-expansion-item
        dense
        dense-toggle
        icon="inventory_2"
        label="Ficha de la caja"
        class="ficha-caja"
        @before-show="cargar"
    >
        <div v-if="cargando" class="text-caption text-grey q-pa-sm">Cargando…</div>
        <div v-else-if="error" class="text-caption text-negative q-pa-sm">
            {{ error }}
            <q-btn flat dense no-caps size="sm" label="Reintentar" @click="cargar(true)" />
        </div>
        <div v-else-if="ficha" class="q-pa-sm ficha-caja__cuerpo">
            <div>
                <b>Tipo:</b> {{ etiquetaTipo }} · <b>Nivel:</b> {{ ficha.nivel }}
            </div>
            <div v-if="ficha.nivel === 'sin determinar'" class="text-caption text-grey">
                {{ ficha.splitters?.[0]?.razon || "Sin camino conocido hasta un puerto PON." }}
            </div>

            <div class="ficha-caja__titulo">Splitters</div>
            <div v-if="!ficha.splitters?.length" class="text-caption text-grey">Sin splitters</div>
            <div v-for="s in ficha.splitters" :key="s.device_id">
                {{ s.relacion || "?" }} · nivel {{ s.nivel }}
            </div>

            <div class="ficha-caja__titulo">Bandejas</div>
            <div>{{ ficha.bandejas?.length ?? 0 }}</div>

            <div class="ficha-caja__titulo">Hilos de entrada</div>
            <div v-if="!ficha.hilos_entrada?.length" class="text-caption text-grey">Ninguno</div>
            <div v-for="h in ficha.hilos_entrada" :key="'e' + h.hilo_id">
                <span class="ficha-caja__punto" :style="{ background: hex(h.color) }"></span>
                {{ textoHilo(h) }}
            </div>

            <div class="ficha-caja__titulo">Hilos de salida</div>
            <div v-if="!ficha.hilos_salida?.length" class="text-caption text-grey">Ninguno</div>
            <div v-for="h in ficha.hilos_salida" :key="'s' + h.hilo_id">
                <span class="ficha-caja__punto" :style="{ background: hex(h.color) }"></span>
                {{ textoHilo(h) }}
            </div>

            <div class="ficha-caja__titulo">Alimentada por</div>
            <div v-if="!ficha.alimentada_por?.length" class="text-caption text-grey">
                Sin puerto PON conocido
            </div>
            <div v-for="p in ficha.alimentada_por" :key="p.puerto_id">
                {{ p.etiqueta || "Puerto PON " + p.puerto_id }}
            </div>
            <div v-if="ficha.truncado" class="text-caption text-warning">
                Resultado parcial (la cadena es muy extensa).
            </div>

            <div class="ficha-caja__titulo">Potencia esperada aquí</div>
            <div v-if="cargandoPotencia" class="text-caption text-grey">Calculando…</div>
            <div v-else-if="errorPotencia" class="text-caption text-negative">{{ errorPotencia }}</div>
            <div v-else-if="!potencia" class="text-caption text-grey">
                Sin cálculo disponible (la caja no tiene camino hasta un puerto PON).
            </div>
            <template v-else>
                <div v-if="potencia.exacta">
                    {{ potencia.bajada.potencia_dbm }} dBm · margen {{ potencia.bajada.margen_db }} dB
                </div>
                <div v-else>
                    Cota (mejor caso): ≤ {{ potencia.bajada.potencia_max_dbm }} dBm · margen ≤
                    {{ potencia.bajada.margen_max_db }} dB
                    <div v-for="(sup, i) in potencia.supuestos" :key="i" class="text-caption text-grey">
                        {{ sup }}
                    </div>
                </div>
                <div class="text-caption text-grey">
                    Bajada {{ potencia.bajada.longitud_onda_nm }} nm — esperado (topología + catálogo), no medido.
                </div>
            </template>

            <q-expansion-item
                dense
                dense-toggle
                class="q-mt-sm"
                label="Esperada vs medida (ONU)"
                @before-show="cargarEvm"
            >
                <div v-if="cargandoEvm" class="text-caption text-grey">Cargando…</div>
                <div v-else-if="errorEvm" class="text-caption text-negative">{{ errorEvm }}</div>
                <template v-else-if="evm">
                    <div>
                        {{ evm.resumen.ok }} ok · {{ evm.resumen.desvio }} desvío · {{ evm.resumen.sin_dato }} sin dato
                    </div>
                    <div v-if="!evm.filas.length" class="text-caption text-grey">
                        La caja no tiene puertos de cliente.
                    </div>
                    <table v-else class="ficha-caja__tabla ficha-caja__tabla--evm">
                        <thead>
                            <tr><th>Puerto</th><th>Cliente</th><th>Esperada</th><th>Medida</th><th>Téc.</th><th>Dif.</th><th>Estado</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="f in evm.filas" :key="f.puerto_id">
                                <td>{{ f.puerto }}</td>
                                <td>{{ f.cliente }}</td>
                                <td>{{ f.esperada_dbm ?? "—" }}</td>
                                <td>{{ f.real_dbm ?? "—" }}</td>
                                <td>{{ f.medida_tecnico_dbm ?? "—" }}</td>
                                <td>{{ f.diferencia_db ?? "—" }}</td>
                                <td class="ficha-caja__estado" :title="f.motivo_texto || null">
                                    {{ f.estado === "sin_dato" ? "sin dato" : f.estado }}
                                    <div v-if="f.motivo_texto" class="text-caption text-grey ficha-caja__motivo">{{ motivoCorto(f.motivo_texto) }}</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="text-caption text-grey">
                        medida = última lectura de la ONU sincronizada por el módulo OLTs.
                    </div>
                </template>
            </q-expansion-item>

            <q-expansion-item
                dense
                dense-toggle
                class="q-mt-sm"
                label="Mediciones del técnico"
                @before-show="cargarMediciones"
            >
                <div v-if="cargandoMed" class="text-caption text-grey">Cargando…</div>
                <div v-else-if="errorMed" class="text-caption text-negative">{{ errorMed }}</div>
                <template v-else>
                    <div v-if="!mediciones.length" class="text-caption text-grey">Sin mediciones registradas.</div>
                    <table v-else class="ficha-caja__tabla">
                        <thead>
                            <tr><th>Fecha</th><th>Puerto</th><th>dBm</th><th>nm</th><th>Estado</th><th v-if="puedeMarcar">Quién</th><th v-if="puedeMarcar"></th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in mediciones" :key="m.id" :class="{ 'ficha-caja__dudosa': m.dudosa }">
                                <td>{{ m.medido_at }}</td>
                                <td>{{ m.puerto ?? "Caja" }}</td>
                                <td>{{ m.dbm }}</td>
                                <td>{{ m.longitud_onda }}</td>
                                <td>
                                    {{ m.fuera_de_rango ? "fuera de rango" : m.estado === "sin_esperada" ? "sin esperada" : m.estado }}
                                    <span v-if="m.diferencia_db != null"> ({{ m.diferencia_db }} dB)</span>
                                    <!-- #1660: marca del supervisor; la medición no se borra -->
                                    <q-badge v-if="m.dudosa" color="orange" class="q-ml-xs" :title="`${m.dudosa_motivo || ''}${m.dudosa_por ? ' · ' + m.dudosa_por : ''}`">dudosa</q-badge>
                                </td>
                                <td v-if="puedeMarcar">{{ m.usuario }}</td>
                                <td v-if="puedeMarcar">
                                    <q-btn v-if="!m.dudosa" flat dense size="xs" color="warning" label="Dudosa" @click="pedirMotivo(m)" />
                                    <q-btn v-else flat dense size="xs" color="grey-8" label="Quitar" @click="marcarDudosa(m, false)" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </template>
                <div v-if="marcandoId" class="row q-gutter-xs items-center q-mt-xs">
                    <q-input v-model="motivoDudosa" dense outlined maxlength="255" label="¿Por qué es dudosa?" style="min-width: 200px" />
                    <q-btn dense no-caps color="warning" label="Marcar" :disable="!motivoDudosa.trim()" @click="marcarDudosa({ id: marcandoId }, true)" />
                    <q-btn dense flat no-caps label="Cancelar" @click="marcandoId = null" />
                </div>
                <!-- #1660: registrar pide el permiso PROPIO de mediciones (no el de editar el mapa); lo dice el servidor. -->
                <template v-if="puedeRegistrar">
                <div class="ficha-caja__titulo">Registrar medición</div>
                <div class="row q-gutter-xs items-center">
                    <q-select v-model="form.puerto_id" :options="opcionesPuerto" emit-value map-options dense outlined
                        label="Puerto" style="min-width: 110px" @focus="cargarPuertos" />
                    <q-input v-model.number="form.dbm" type="number" step="0.01" dense outlined label="dBm" style="width: 80px" />
                    <q-select v-model="form.longitud_onda" :options="[1490, 1550, 1310]" dense outlined label="nm" style="width: 80px" />
                </div>
                <q-input v-model="form.nota" dense outlined label="Nota (opcional)" maxlength="255" class="q-mt-xs" />
                <div v-if="errorForm" class="text-caption text-negative">{{ errorForm }}</div>
                <q-btn class="q-mt-xs" no-caps dense color="primary" label="Registrar" :loading="guardando"
                    :disable="form.dbm === null || form.dbm === ''" @click="registrarMedicion" />
                </template>
                <div v-else-if="cargadoMed" class="text-caption text-grey q-mt-xs">Para registrar mediciones hace falta el permiso «registrar mediciones de potencia».</div>
            </q-expansion-item>

            <q-btn
                class="q-mt-sm"
                no-caps
                outline
                dense
                color="primary"
                icon="alt_route"
                label="Ver ruta de luz"
                @click="verRutaLuz"
            />
        </div>
    </q-expansion-item>
</template>

<script setup>
// #1648: ficha de caja (#1629) y potencia esperada (#1636) en el panel lateral. Solo lectura;
// se carga al abrir la sección. Sin nombres de clientes (la API no los devuelve).
import { computed, ref, watch } from "vue";
import { resolverColor } from "../../../../../helpers/coloresFibra";

const props = defineProps({ cajaId: { type: Number, required: true } });

const ficha = ref(null);
const potencia = ref(null);
const cargando = ref(false);
const cargandoPotencia = ref(false);
const error = ref("");
const evm = ref(null);
const cargandoEvm = ref(false);
const errorEvm = ref("");
const errorPotencia = ref("");
let cargadaPara = null;
let solicitud = 0;

const TIPOS = { nap: "Caja de servicio", mufa_empalme: "Caja de empalme", site: "Sitio", otro: "Otro" };
const etiquetaTipo = computed(() => TIPOS[ficha.value?.tipo] ?? ficha.value?.tipo ?? "—");

// Motivo corto para la tabla; el texto completo va en el tooltip (title) de la celda.
const motivoCorto = (t) => (/no está ligado a un puerto/i.test(t) ? "Sin puerto" : t);

const hex = (c) => resolverColor(c)?.hex ?? "#9e9e9e";
const nombreColor = (c) => resolverColor(c)?.nombre ?? c;
const textoHilo = (h) =>
    [h.tubo ? `tubo ${h.tubo}` : null, h.numero != null ? `hilo ${h.numero}` : null, nombreColor(h.color)]
        .filter(Boolean)
        .join(" · ") || `hilo ${h.hilo_id}`;

const cargar = async (forzar = false) => {
    if (forzar !== true && cargadaPara === props.cajaId) return;
    const mia = ++solicitud;
    cargadaPara = props.cajaId;
    cargando.value = true;
    cargandoPotencia.value = true;
    error.value = errorPotencia.value = "";
    ficha.value = potencia.value = null;

    axios
        .get(`/mapa-red/api/cajas/${props.cajaId}/ficha`)
        .then((r) => {
            if (mia === solicitud) ficha.value = r.data;
        })
        .catch(() => {
            if (mia === solicitud) error.value = "No se pudo cargar la ficha de la caja.";
        })
        .finally(() => {
            if (mia === solicitud) cargando.value = false;
        });

    axios
        .get(`/mapa-red/api/ruta-luz/caja/${props.cajaId}`, { params: { potencia: 1 } })
        .then((r) => {
            if (mia !== solicitud) return;
            // Nodo de esta misma caja (el último del camino de cada PON): se toma el primero con valor.
            const nodos = (r.data?.puertos_pon ?? []).flatMap((p) => p.potencia ?? []);
            potencia.value = nodos.find((n) => n.caja_id === props.cajaId) ?? nodos[nodos.length - 1] ?? null;
        })
        .catch(() => {
            if (mia === solicitud) errorPotencia.value = "No se pudo calcular la potencia esperada.";
        })
        .finally(() => {
            if (mia === solicitud) cargandoPotencia.value = false;
        });
};

// #1651: esperada vs medida por puerto de cliente; se pide al abrir la sección.
const cargarEvm = () => {
    const id = props.cajaId;
    cargandoEvm.value = true;
    errorEvm.value = "";
    axios
        .get(`/mapa-red/api/luz/esperada-vs-real/caja/${id}`)
        .then((r) => {
            if (id === props.cajaId) evm.value = r.data;
        })
        .catch(() => {
            errorEvm.value = "No se pudo cargar la comparación esperada vs medida.";
        })
        .finally(() => {
            cargandoEvm.value = false;
        });
};

// #1656: mediciones de potencia del técnico (lista + alta). El servidor decide el permiso de escritura.
const mediciones = ref([]);
const cargandoMed = ref(false);
const errorMed = ref("");
const errorForm = ref("");
const guardando = ref(false);
const form = ref({ puerto_id: null, dbm: null, longitud_onda: 1490, nota: "" });
// #1660: lo que el usuario puede hacer lo dice el servidor con la lista (técnico: las suyas; supervisor: todas).
const puedeRegistrar = ref(false);
const puedeMarcar = ref(false);
const cargadoMed = ref(false);
const marcandoId = ref(null);
const motivoDudosa = ref("");
const aplicarMed = (d) => {
    mediciones.value = d.mediciones ?? [];
    puedeRegistrar.value = !!d.puede_registrar;
    puedeMarcar.value = !!d.puede_marcar_dudosa;
    cargadoMed.value = true;
};
const pedirMotivo = (m) => {
    marcandoId.value = m.id;
    motivoDudosa.value = "";
};
const marcarDudosa = (m, dudosa) => {
    const id = props.cajaId;
    axios
        .post(`/mapa-red/api/mediciones/${m.id}/dudosa`, { dudosa, motivo: dudosa ? motivoDudosa.value.trim() : null })
        .then((r) => {
            if (id !== props.cajaId) return;
            aplicarMed(r.data);
            marcandoId.value = null;
            cargarEvm(); // una dudosa deja de contar en «Esperada vs medida»
        })
        .catch((e) => {
            errorForm.value = e.response?.data?.message || "No se pudo cambiar la marca.";
        });
};
const opcionesPuerto = computed(() => [
    { label: "Caja (sin puerto)", value: null },
    ...(evm.value?.filas ?? []).map((f) => ({ label: f.puerto, value: f.puerto_id })),
]);
const cargarPuertos = () => {
    if (!evm.value && !cargandoEvm.value) cargarEvm();
};
const cargarMediciones = () => {
    const id = props.cajaId;
    cargandoMed.value = true;
    errorMed.value = "";
    axios
        .get(`/mapa-red/api/cajas/${id}/mediciones`)
        .then((r) => {
            if (id === props.cajaId) aplicarMed(r.data);
        })
        .catch(() => {
            errorMed.value = "No se pudieron cargar las mediciones.";
        })
        .finally(() => {
            cargandoMed.value = false;
        });
};
const registrarMedicion = () => {
    const id = props.cajaId;
    guardando.value = true;
    errorForm.value = "";
    axios
        .post(`/mapa-red/api/cajas/${id}/mediciones`, { ...form.value, nota: form.value.nota || null })
        .then((r) => {
            if (id !== props.cajaId) return;
            aplicarMed(r.data);
            form.value = { puerto_id: null, dbm: null, longitud_onda: 1490, nota: "" };
            cargarEvm(); // refresca «Esperada vs medida»
        })
        .catch((e) => {
            errorForm.value =
                e.response?.status === 403
                    ? "No tienes permiso para registrar mediciones de potencia."
                    : e.response?.data?.message || "No se pudo registrar la medición.";
        })
        .finally(() => {
            guardando.value = false;
        });
};

// Cambio de caja con la sección ya abierta: se descarta lo cargado y se vuelve a pedir al reabrir.
watch(
    () => props.cajaId,
    () => {
        solicitud++;
        cargadaPara = null;
        ficha.value = potencia.value = evm.value = null;
        mediciones.value = [];
        cargadoMed.value = puedeRegistrar.value = puedeMarcar.value = false;
        marcandoId.value = null;
        errorMed.value = errorForm.value = "";
        error.value = errorPotencia.value = errorEvm.value = "";
        cargando.value = cargandoPotencia.value = false;
    }
);

const verRutaLuz = () =>
    window.dispatchEvent(new CustomEvent("mapared:ruta-luz", { detail: { tipo: "caja", id: props.cajaId } }));
</script>

<style scoped>
.ficha-caja__cuerpo {
    font-size: 13px;
}
.ficha-caja__titulo {
    margin-top: 8px;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #9e9e9e;
}
.ficha-caja__punto {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    border: 1px solid rgba(128, 128, 128, 0.5);
    margin-right: 4px;
}
.ficha-caja__tabla {
    width: 100%;
    font-size: 11px;
    border-collapse: collapse;
}
.ficha-caja__tabla th,
.ficha-caja__tabla td {
    padding: 2px 4px;
    text-align: left;
    vertical-align: top;
}
.ficha-caja__tabla--evm td,
.ficha-caja__tabla--evm th {
    white-space: nowrap;
}
.ficha-caja__tabla--evm td.ficha-caja__estado {
    white-space: normal;
    min-width: 80px;
}
.ficha-caja__motivo {
    max-width: 110px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.ficha-caja__dudosa td {
    background: #fff8e1;
}
</style>
