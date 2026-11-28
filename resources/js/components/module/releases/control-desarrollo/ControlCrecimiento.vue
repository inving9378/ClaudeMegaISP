<template>
  <!-- #2207 — control de crecimiento. Plegado: no pide nada hasta que se abre. Solo avisa. -->
  <details class="cd-caja" @toggle="alAbrir">
    <summary class="cd-titulo mb-0">Control de crecimiento</summary>

    <p v-if="error" class="text-danger small mt-2"><i class="bi bi-exclamation-triangle me-1"></i>{{ error }}</p>
    <p v-if="!d" class="small cd-muted mt-2 mb-0">
      <button v-if="error" type="button" class="btn btn-sm btn-link p-0" @click="cargar">Reintentar</button>
      <span v-else>Cargando…</span>
    </p>

    <template v-else>
      <div class="d-flex gap-2 align-items-center my-2">
        <label class="small cd-muted mb-0" for="cd-dias">Periodo</label>
        <select id="cd-dias" v-model.number="dias" class="form-select form-select-sm w-auto cd-control" @change="cargar">
          <option :value="7">7 días</option><option :value="30">30 días</option><option :value="90">90 días</option>
        </select>
      </div>

      <dl class="cd-datos">
        <div><dt>Tareas nuevas</dt><dd>{{ d.tareas.nuevas }}</dd></div>
        <div>
          <dt>Tareas terminadas</dt>
          <dd>{{ d.tareas.terminadas }}<div v-if="d.tareas.terminadas_sin_fecha" class="cd-muted">{{ d.tareas.terminadas_sin_fecha }} terminadas sin fecha de cierre (cualquier periodo)</div></dd>
        </div>
        <div><dt>Abiertas</dt><dd>{{ d.tareas.abiertas }}</dd></div>
        <div><dt>En curso</dt><dd>{{ d.tareas.en_curso }}</dd></div>
        <div v-for="(texto, clave) in EDADES" :key="clave"><dt>{{ texto }}</dt><dd>{{ d.tareas.antiguedad[clave] }}</dd></div>
        <div><dt>Hallazgos abiertos</dt><dd>{{ d.propuestas.hallazgos_abiertos }}</dd></div>
        <div><dt>Deuda abierta</dt><dd>{{ d.propuestas.deudas_abiertas }}</dd></div>
        <div><dt>Componentes con actividad</dt><dd>{{ d.componentes.con_actividad }} de {{ d.componentes.total }}</dd></div>
        <div><dt>Sin actividad en el periodo</dt><dd>{{ d.componentes.sin_actividad }}</dd></div>
        <div><dt>Sin información (sin tareas ligadas)</dt><dd>{{ d.componentes.sin_informacion }}</dd></div>
      </dl>

      <details v-if="d.componentes.lista_sin_actividad.length" class="small mt-2">
        <summary>Componentes sin actividad</summary>
        <ul class="mb-0">
          <li v-for="x in d.componentes.lista_sin_actividad" :key="x.id">
            <button type="button" class="btn btn-sm btn-link p-0" @click="$emit('abrir', x.id)">{{ x.nombre }}</button>
            <span class="cd-muted"> · {{ x.tareas }} tareas · última: {{ x.ultima || 'sin información' }}</span>
          </li>
        </ul>
      </details>

      <h4 class="h6 fw-bold mt-3">Propuestas esperando aprobación</h4>
      <p v-if="!d.propuestas.pendientes.length" class="small cd-muted mb-0">No hay propuestas pendientes.</p>
      <ul v-else class="list-unstyled small mb-0">
        <li v-for="p in d.propuestas.pendientes" :key="`${p.clase}-${p.id}`">
          <button type="button" class="btn btn-sm btn-link p-0" @click="$emit('abrir', p.component_id)">{{ p.componente }}</button>
          — {{ p.clase }} #{{ p.id }}: {{ p.titulo }}
          <span class="cd-muted">({{ p.accion === 'crear' ? 'crear tarea' : `vincular #${p.item_id}` }} · {{ fechaHora(p.fecha) }})</span>
        </li>
      </ul>

      <h4 class="h6 fw-bold mt-3">Límites y congelamientos</h4>
      <p class="small cd-muted mb-1"><i class="bi bi-info-circle me-1"></i>Son avisos: no frenan el despacho ni cambian tareas.</p>
      <p v-if="!d.controles.length" class="small cd-muted mb-1">Ninguno activo.</p>
      <article v-for="c in d.controles" :key="c.id" class="border-top py-2 small" style="border-color: var(--cd-line) !important">
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <strong>{{ c.clase === 'limite' ? `Límite de ${c.limite_en_curso} en curso` : 'Congelamiento' }} · {{ c.alcance || 'Sin información' }}</strong>
          <span class="cd-etiqueta">
            <i class="bi me-1" :class="c.aviso ? 'bi-exclamation-triangle' : 'bi-check-circle'"></i>{{ c.aviso ? `Aviso: ${c.afectadas} tarea(s)` : 'Sin incumplimiento' }}
          </span>
        </div>
        <div>{{ c.motivo }}</div>
        <div class="cd-muted">Aprobó {{ c.aprobado_por }} · desde {{ c.desde }}<template v-if="c.hasta"> · hasta {{ c.hasta }}</template></div>
        <ul v-if="c.tareas.length" class="mb-1">
          <li v-for="t in c.tareas" :key="t.id"><a :href="`/roadmap/item/${t.id}`" target="_blank" rel="noopener">#{{ t.id }}</a> {{ t.title }}</li>
        </ul>
        <div v-for="e in c.excepciones" :key="e.id" class="cd-muted">
          Excepción: #{{ e.item_id }} — {{ e.motivo }} ({{ e.aprobado_por }}<template v-if="e.hasta">, hasta {{ e.hasta }}</template>)
        </div>
        <div v-if="d.puede.priorizar" class="d-flex gap-1 mt-1">
          <button type="button" class="btn btn-sm btn-outline-primary" @click="abrirControl(c.id, 'excepciones')">Aprobar excepción</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" @click="abrirControl(c.id, 'levantamiento')">Levantar</button>
        </div>
        <form v-if="activo && activo.id === c.id" class="row g-2 mt-1" @submit.prevent="enviarControl">
          <template v-if="activo.accion === 'excepciones'">
            <div class="col-md-2"><input v-model.number="f.item_id" type="number" min="1" class="form-control form-control-sm cd-control" placeholder="# de tarea" aria-label="Número de tarea" required /></div>
            <div class="col-md-2"><input v-model="f.hasta" type="date" class="form-control form-control-sm cd-control" aria-label="Vence (opcional)" /></div>
          </template>
          <div class="col-md-6"><input v-model="f.motivo" class="form-control form-control-sm cd-control" maxlength="2000" placeholder="Motivo (obligatorio)" aria-label="Motivo" required /></div>
          <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-primary flex-grow-1" :disabled="guardando">Confirmar</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" aria-label="Cancelar" @click="activo = null"><i class="bi bi-x-lg"></i></button>
          </div>
        </form>
      </article>

      <details v-if="d.puede.priorizar && d.alcances" class="small mt-2">
        <summary>Registrar límite o congelamiento</summary>
        <form class="row g-2 mt-1" @submit.prevent="crear">
          <div class="col-md-2">
            <select v-model="nuevo.clase" class="form-select form-select-sm cd-control" aria-label="Clase">
              <option value="congelamiento">Congelamiento</option><option value="limite">Límite en curso</option>
            </select>
          </div>
          <div class="col-md-4">
            <select v-model="nuevo.alcance" class="form-select form-select-sm cd-control" aria-label="Alcance" required>
              <option value="" disabled>— área o componente —</option>
              <optgroup label="Áreas">
                <option v-for="(nombre, slug) in d.alcances.areas" :key="slug" :value="`area:${slug}`">{{ nombre }}</option>
              </optgroup>
              <optgroup label="Componentes">
                <option v-for="x in d.alcances.componentes" :key="x.id" :value="`componente:${x.id}`">{{ x.nombre }}</option>
              </optgroup>
            </select>
          </div>
          <div v-if="nuevo.clase === 'limite'" class="col-md-2"><input v-model.number="nuevo.limite" type="number" min="0" max="500" class="form-control form-control-sm cd-control" placeholder="Máximo" aria-label="Máximo de tareas en curso" required /></div>
          <div class="col-md-2"><input v-model="nuevo.hasta" type="date" class="form-control form-control-sm cd-control" aria-label="Vence (opcional)" /></div>
          <div class="col-md-10"><input v-model="nuevo.motivo" class="form-control form-control-sm cd-control" maxlength="2000" placeholder="Motivo (obligatorio)" aria-label="Motivo" required /></div>
          <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100" :disabled="guardando">Registrar</button></div>
        </form>
      </details>
    </template>
  </details>
</template>

<script>
import { ref, reactive } from "vue";
import axios from "axios";
import { BASE, fechaHora, mensajeError } from "./controlTextos.js";

const EDADES = {
    hasta_7: "Abiertas hasta 7 días", de_8_a_30: "De 8 a 30 días", de_31_a_90: "De 31 a 90 días",
    mas_de_90: "Más de 90 días", sin_fecha: "Sin fecha de alta",
};
const vacio = () => ({ clase: "congelamiento", alcance: "", limite: "", hasta: "", motivo: "" });

export default {
    name: "ControlCrecimiento",
    emits: ["abrir"],
    setup() {
        const d = ref(null);
        const error = ref("");
        const dias = ref(30);
        const guardando = ref(false);
        const activo = ref(null);
        const f = reactive({ item_id: "", hasta: "", motivo: "" });
        const nuevo = reactive(vacio());

        async function cargar() {
            error.value = "";
            try {
                const { data } = await axios.get(`${BASE}/crecimiento`, { params: { dias: dias.value } });
                d.value = data;
            } catch (e) {
                error.value = mensajeError(e, "No se pudo cargar el control de crecimiento.");
            }
        }

        // Cada vez que se abre se vuelve a pedir: los vínculos pueden haber cambiado.
        const alAbrir = (ev) => { if (ev.target.open) cargar(); };

        async function enviar(url, cuerpo, limpiar) {
            guardando.value = true;
            error.value = "";
            try {
                await axios.post(`${BASE}/priorizacion/controles${url}`, cuerpo);
                limpiar();
                await cargar();
            } catch (e) {
                error.value = mensajeError(e, "No se pudo guardar.");
            } finally {
                guardando.value = false;
            }
        }

        function abrirControl(id, accion) {
            activo.value = { id, accion };
            Object.assign(f, { item_id: "", hasta: "", motivo: "" });
        }

        const enviarControl = () => {
            const { id, accion } = activo.value;
            const cuerpo = accion === "excepciones"
                ? { item_id: f.item_id, motivo: f.motivo, hasta: f.hasta || null }
                : { motivo: f.motivo };
            enviar(`/${id}/${accion}`, cuerpo, () => { activo.value = null; });
        };

        const crear = () => {
            const [tipo, valor] = nuevo.alcance.split(":");
            enviar("", {
                clase: nuevo.clase,
                component_id: tipo === "componente" ? Number(valor) : null,
                area: tipo === "area" ? valor : null,
                limite_en_curso: nuevo.clase === "limite" ? nuevo.limite : null,
                hasta: nuevo.hasta || null,
                motivo: nuevo.motivo,
            }, () => Object.assign(nuevo, vacio()));
        };

        return { d, error, dias, guardando, activo, f, nuevo, cargar, alAbrir, abrirControl, enviarControl, crear, fechaHora, EDADES };
    },
};
</script>
