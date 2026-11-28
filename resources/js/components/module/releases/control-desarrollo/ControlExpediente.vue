<template>
  <div>
    <button type="button" class="btn btn-sm btn-outline-secondary mb-3" @click="$emit('volver')">
      <i class="bi bi-arrow-left me-1"></i> Volver a la lista
    </button>

    <p v-if="error" class="text-danger small">
      <i class="bi bi-exclamation-triangle me-1"></i>{{ error }}
      <button type="button" class="btn btn-sm btn-link" @click="cargar">Reintentar</button>
    </p>
    <p v-if="!datos && !error" class="small cd-muted">Cargando expediente…</p>

    <template v-if="datos">
      <section class="cd-caja">
        <h2 class="h5 fw-bold mb-1">{{ c.nombre }}</h2>
        <p v-if="c.desaparecido_at" class="small mb-2">
          <i class="bi bi-exclamation-triangle me-1"></i>Ya no está en las fuentes desde {{ fechaHora(c.desaparecido_at) }}.
        </p>
        <h3 class="cd-titulo">Identificación</h3>
        <dl class="cd-datos">
          <div><dt>Id estable</dt><dd>{{ c.clave }}</dd></div>
          <div><dt>Tipo</dt><dd>{{ TIPO[c.tipo] || c.tipo }}</dd></div>
          <div><dt>Área</dt><dd>{{ c.area || 'Sin información' }}</dd></div>
          <div><dt>Componente padre</dt><dd>{{ c.padre ? c.padre.nombre : 'Sin información' }}</dd></div>
          <div><dt>Responsable técnico</dt><dd>{{ c.responsable_tecnico || 'Sin información' }}</dd></div>
          <div><dt>Responsable de negocio</dt><dd>{{ c.responsable_negocio || 'Sin información' }}</dd></div>
          <div><dt>Fecha de inicio</dt><dd>{{ c.fecha_inicio || 'Sin información' }}</dd></div>
          <div><dt>Fecha objetivo</dt><dd>{{ c.fecha_objetivo || 'Sin información' }}</dd></div>
          <div><dt>Entornos</dt><dd>{{ c.entornos && c.entornos.length ? c.entornos.join(', ') : 'Sin información' }}</dd></div>
          <div><dt>Descubierto</dt><dd>{{ fechaHora(c.descubierto_at) }}</dd></div>
        </dl>
      </section>

      <section class="cd-caja">
        <h3 class="cd-titulo">Estados</h3>
        <dl class="cd-datos">
          <div>
            <dt>Clasificación</dt>
            <dd><i class="bi me-1" :class="CLASIFICACION[c.clasificacion]?.icono"></i>{{ CLASIFICACION[c.clasificacion]?.texto }}</dd>
          </div>
          <div><dt>Desarrollo</dt><dd>{{ estado(c.estado_desarrollo) }}</dd></div>
          <div><dt>Operación</dt><dd>{{ estado(c.estado_operativo) }}</dd></div>
          <div><dt>Auditoría</dt><dd>{{ estado(c.estado_auditoria) }}</dd></div>
          <div><dt>Criticidad</dt><dd>{{ estado(c.criticidad) }}</dd></div>
          <div><dt>Revisado por una persona</dt><dd>{{ c.revisado_at ? `${c.revisado_por || 'Sin información'} · ${fechaHora(c.revisado_at)}` : 'Todavía no' }}</dd></div>
        </dl>
      </section>

      <section v-if="datos.puede.revisar" class="cd-caja">
        <h3 class="cd-titulo">Revisar clasificación</h3>
        <form class="d-flex flex-wrap gap-2 align-items-start" @submit.prevent="clasificar">
          <select v-model="nueva" class="form-select form-select-sm w-auto cd-control" aria-label="Nueva clasificación" required>
            <option value="" disabled>— nueva clasificación —</option>
            <option v-for="(o, clave) in CLASIFICACION" :key="clave" :value="clave" :disabled="clave === c.clasificacion">{{ o.texto }}</option>
          </select>
          <input v-model="motivo" class="form-control form-control-sm flex-grow-1 w-auto cd-control" maxlength="500"
                 placeholder="Motivo (obligatorio)" aria-label="Motivo" />
          <button type="submit" class="btn btn-sm btn-primary" :disabled="guardando || !nueva || motivo.trim().length < 3">
            {{ guardando ? 'Guardando…' : 'Guardar' }}
          </button>
        </form>
      </section>

      <section class="cd-caja">
        <h3 class="cd-titulo">Dependencias</h3>
        <p class="small cd-muted mb-0"><i class="bi bi-hourglass me-1"></i>Sin información: se completa en una fase posterior.</p>
      </section>
      <control-prioridad :id="id" @cambio="refrescar" />
      <control-calidad :id="id" @cambio="refrescar" />
      <control-seguimiento :id="id" @cambio="refrescar" />

      <section class="cd-caja">
        <h3 class="cd-titulo">Items de la Hoja de Ruta</h3>
        <div class="d-flex flex-wrap gap-2 mb-2" role="group" aria-label="Estado del vínculo">
          <button v-for="(texto, clave) in VINCULO" :key="clave" type="button" class="btn btn-sm"
                  :class="filtro === clave ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="filtro === clave" @click="verItems(clave, 1)">
            {{ texto }} ({{ datos.vinculos[clave] }})
          </button>
        </div>
        <p v-if="cargandoItems" class="small cd-muted mb-0">Cargando…</p>
        <p v-else-if="!items.length" class="small cd-muted mb-0">No hay items en esta lista.</p>
        <div v-else class="table-responsive">
          <table class="cd-tabla">
            <thead><tr><th>Item</th><th>Título</th><th>Estado del item</th><th v-if="datos.puede.revisar"></th></tr></thead>
            <tbody>
              <tr v-for="i in items" :key="i.id">
                <td><a :href="`/roadmap/item/${i.id}`" target="_blank" rel="noopener">#{{ i.id }}</a></td>
                <td>{{ i.title }}</td>
                <td>{{ (i.estado_aprobacion || i.status || "sin información").replace(/_/g, " ") }}</td>
                <td v-if="datos.puede.revisar" class="text-end text-nowrap">
                  <button v-if="i.vinculo !== 'confirmado'" type="button" class="btn btn-sm btn-outline-success me-1" :disabled="guardando" @click="vincular(i.id, 'confirmado')">
                    <i class="bi bi-link-45deg me-1"></i>Vincular
                  </button>
                  <button v-if="i.vinculo !== 'rechazado'" type="button" class="btn btn-sm btn-outline-secondary" :disabled="guardando" @click="vincular(i.id, 'rechazado')">
                    <i class="bi bi-x-lg me-1"></i>Desvincular
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="pagItems.paginas > 1" class="d-flex gap-2 align-items-center justify-content-end mt-2">
          <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="pagItems.pagina <= 1" @click="verItems(filtro, pagItems.pagina - 1)">Anterior</button>
          <span class="small cd-muted">Página {{ pagItems.pagina }} de {{ pagItems.paginas }}</span>
          <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="pagItems.pagina >= pagItems.paginas" @click="verItems(filtro, pagItems.pagina + 1)">Siguiente</button>
        </div>

        <div v-if="datos.puede.revisar" class="mt-3">
          <form class="d-flex flex-wrap gap-2" @submit.prevent="buscarItems">
            <input v-model="texto" class="form-control form-control-sm w-auto flex-grow-1 cd-control" maxlength="120"
                   placeholder="Agregar un item: número o al menos 3 letras del título" aria-label="Buscar item para vincular" />
            <button type="submit" class="btn btn-sm btn-outline-primary" :disabled="!texto.trim()"><i class="bi bi-search me-1"></i>Buscar</button>
          </form>
          <p v-if="encontrados && !encontrados.length" class="small cd-muted mt-2 mb-0">Sin resultados.</p>
          <ul v-else-if="encontrados" class="list-unstyled small mt-2 mb-0">
            <li v-for="i in encontrados" :key="i.id" class="d-flex gap-2 align-items-center py-1">
              <button type="button" class="btn btn-sm btn-outline-success" :disabled="guardando" @click="vincular(i.id, 'confirmado')">Vincular</button>
              <span>#{{ i.id }} · {{ i.title }}</span>
            </li>
          </ul>
        </div>
      </section>

      <section v-if="datos.tecnico" class="cd-caja">
        <h3 class="cd-titulo">Detalle técnico</h3>
        <dl class="cd-datos">
          <div><dt>Origen</dt><dd>{{ datos.tecnico.origen }}</dd></div>
          <div><dt>Ruta</dt><dd>{{ datos.tecnico.ruta || 'Sin información' }}</dd></div>
          <div v-for="(v, k) in datos.tecnico.datos_descubiertos || {}" :key="k"><dt>{{ k }}</dt><dd>{{ valor(v) }}</dd></div>
        </dl>
      </section>

      <section class="cd-caja">
        <h3 class="cd-titulo">Historial</h3>
        <p v-if="!datos.historial.length" class="small cd-muted mb-0">Sin cambios registrados.</p>
        <ul v-else class="list-unstyled small mb-0">
          <li v-for="h in datos.historial" :key="h.id" class="py-1">
            <span class="cd-muted">{{ fechaHora(h.fecha) }} · {{ h.usuario || (h.origen === 'descubrimiento' ? 'Descubrimiento automático' : 'Sin información') }}</span>
            — {{ resumen(h) }}
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>

<script>
import { ref, computed, onMounted } from "vue";
import axios from "axios";
import ControlCalidad from "./ControlCalidad.vue";
import ControlPrioridad from "./ControlPrioridad.vue";
import ControlSeguimiento from "./ControlSeguimiento.vue";
import { BASE, CLASIFICACION, MOTIVO, SOLICITUD, TIPO, VINCULO, estado, fechaHora, mensajeError } from "./controlTextos.js";

export default {
    name: "ControlExpediente",
    components: { ControlCalidad, ControlPrioridad, ControlSeguimiento },
    props: { id: { type: Number, required: true } },
    emits: ["volver"],
    setup(props) {
        const datos = ref(null);
        const error = ref("");
        const nueva = ref("");
        const motivo = ref("");
        const guardando = ref(false);
        const filtro = ref("confirmado");
        const items = ref([]);
        const pagItems = ref({ pagina: 1, paginas: 1 });
        const cargandoItems = ref(false);
        const texto = ref("");
        const encontrados = ref(null);
        let turnoItems = 0;

        const c = computed(() => datos.value?.componente);

        async function pedirExpediente() {
            const { data } = await axios.get(`${BASE}/componentes/${props.id}`);
            datos.value = data;
        }

        async function verItems(estadoVinculo, pagina) {
            const mio = ++turnoItems;
            filtro.value = estadoVinculo;
            cargandoItems.value = true;
            try {
                const { data } = await axios.get(`${BASE}/componentes/${props.id}/items`, { params: { estado: estadoVinculo, page: pagina } });
                if (mio !== turnoItems) return;
                items.value = data.items;
                pagItems.value = data.paginacion;
                // Al desvincular el último de una página, se retrocede.
                if (pagina > data.paginacion.paginas) verItems(estadoVinculo, data.paginacion.paginas);
            } catch (e) {
                if (mio !== turnoItems) return;
                items.value = [];
                error.value = mensajeError(e, "No se pudieron cargar los items.");
            } finally {
                if (mio === turnoItems) cargandoItems.value = false;
            }
        }

        async function cargar() {
            error.value = "";
            try {
                await pedirExpediente();
                // Si aún no hay confirmados, se abren las sugerencias, que es lo que toca revisar.
                const v = datos.value.vinculos;
                await verItems(!v.confirmado && v.sugerido ? "sugerido" : "confirmado", 1);
            } catch (e) {
                error.value = mensajeError(e, "No se pudo cargar el expediente.");
            }
        }

        async function escribir(accion, porDefecto) {
            guardando.value = true;
            error.value = "";
            try {
                await accion();
                await pedirExpediente();
            } catch (e) {
                error.value = mensajeError(e, porDefecto);
            } finally {
                guardando.value = false;
            }
        }

        const clasificar = () => escribir(async () => {
            await axios.post(`${BASE}/inventario/componentes/${props.id}/clasificacion`, { clasificacion: nueva.value, motivo: motivo.value.trim() });
            nueva.value = "";
            motivo.value = "";
        }, "No se pudo guardar la clasificación.");

        const vincular = (itemId, estadoVinculo) => escribir(async () => {
            await axios.post(`${BASE}/inventario/componentes/${props.id}/items`, { item_id: itemId, estado: estadoVinculo });
            if (encontrados.value) encontrados.value = encontrados.value.filter((i) => i.id !== itemId);
            await verItems(filtro.value, pagItems.value.pagina);
        }, "No se pudo cambiar el vínculo.");

        // Certificar y revalidar dejan renglón en el historial.
        const refrescar = () => pedirExpediente().catch((e) => {
            error.value = mensajeError(e, "No se pudo actualizar el expediente.");
        });

        async function buscarItems() {
            error.value = "";
            try {
                const { data } = await axios.get(`${BASE}/inventario/items-buscar`, { params: { q: texto.value.trim() } });
                encontrados.value = data.items;
            } catch (e) {
                error.value = mensajeError(e, "No se pudo buscar.");
            }
        }

        const valor = (v) => {
            if (v === null || v === undefined || (Array.isArray(v) && !v.length)) return "Sin información";
            if (typeof v === "boolean") return v ? "Sí" : "No";
            return Array.isArray(v) ? v.join(", ") : String(v);
        };

        const nombreClasificacion = (v) => CLASIFICACION[v]?.texto || v;
        const resumen = (h) => {
            const x = h.cambios || {};
            if (h.evento === "clasificado") {
                return `Clasificación: ${nombreClasificacion(x.clasificacion?.[0])} → ${nombreClasificacion(x.clasificacion?.[1])}. Motivo: ${x.motivo}`;
            }
            if (h.evento === "vinculo") {
                return `${x.vinculo?.[1] === "confirmado" ? "Se vinculó" : "Se desvinculó"} el item #${x.roadmap_item_id}`;
            }
            if (h.evento === "hallazgo" || h.evento === "deuda") {
                const tarea = x.roadmap_item_id ? ` Tarea #${x.roadmap_item_id}.` : "";
                const motivo = x.motivo ? ` Motivo: ${x.motivo}` : "";
                return `${h.evento === "deuda" ? "Deuda" : "Hallazgo"} #${x.registro_id}: ${(x.accion || "").replace(/_/g, " ")}.${tarea}${motivo}`;
            }
            if (h.evento === "solicitud") return `Se solicitó ${(SOLICITUD[x.solicitud] || x.solicitud).toLowerCase()}. Motivo: ${x.motivo}`;
            if (h.evento === "certificado") return `Se certificó la versión ${x.version?.[1]}`;
            if (h.evento === "pendiente_revalidacion") {
                const version = x.version ? ` Versión nueva: ${x.version[1]}.` : "";
                return `${MOTIVO[x.motivo] || x.motivo}: ${x.detalle}.${version} Certificaciones pendientes: ${(x.certificaciones || []).length}`;
            }
            if (h.evento === "prioridad") {
                return `Prioridad: ${x.prioridad || "sin información"}${x.ajuste ? ` (ajuste a ${x.ajuste})` : ""}. Motivo: ${x.motivo}`;
            }
            if (h.evento === "etapa") return `Área del plan: ${x.etapa?.[0] || "sin confirmar"} → ${x.etapa?.[1] || "sin confirmar"}`;
            if (h.evento === "creado") return "Alta en el inventario como candidato";
            if (h.evento === "desaparecido") return "Dejó de aparecer en las fuentes";
            if (h.evento === "reaparecido") return "Volvió a aparecer en las fuentes";
            const campos = Object.keys(x);
            return campos.length ? `Se actualizó: ${campos.join(", ")}` : "Se actualizaron datos técnicos";
        };

        onMounted(cargar);

        return {
            datos, c, error, nueva, motivo, guardando, filtro, items, pagItems, cargandoItems, texto, encontrados,
            cargar, refrescar, verItems, clasificar, vincular, buscarItems, valor, resumen, fechaHora, estado,
            CLASIFICACION, TIPO, VINCULO,
        };
    },
};
</script>
