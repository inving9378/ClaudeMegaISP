<template>
  <!-- #2205 — dependencias entre componentes: análisis, grafo y su lista equivalente. -->
  <div>
    <div class="cd-caja">
      <div class="d-flex flex-wrap gap-3 align-items-center">
        <h3 class="cd-titulo mb-0">Dependencias entre componentes</h3>
        <label class="small mb-0">
          <input v-model="hipotetico" type="checkbox" class="me-1" @change="cargar" />
          Incluir las «por confirmar» (resultado hipotético)
        </label>
        <span class="small cd-muted ms-auto" aria-live="polite">
          <template v-if="cargando">Cargando…</template>
          <template v-else-if="d">
            <span v-for="(texto, clave) in DEPENDENCIA.estado" :key="clave" class="cd-etiqueta ms-1">
              <i class="bi me-1" :class="ICONO_DEPENDENCIA[clave]"></i>{{ texto }}: {{ d.conteos[clave] }}
            </span>
          </template>
        </span>
      </div>
      <p v-if="error" class="text-danger small mb-0 mt-2">
        <i class="bi bi-exclamation-triangle me-1"></i>{{ error }}
        <button type="button" class="btn btn-sm btn-link" @click="cargar">Reintentar</button>
      </p>
      <p v-if="aviso" class="small mb-0 mt-2" role="status"><i class="bi bi-check-circle me-1"></i>{{ aviso }}</p>
    </div>

    <template v-if="d">
      <section class="cd-caja">
        <h4 class="cd-titulo">Análisis</h4>
        <p v-if="!d.dependencias.length" class="small cd-muted mb-0">
          Sin dependencias registradas: no hay nada que analizar. Las sugerencias del código se generan con
          <code>php artisan roadmap:control-dependencias</code>.
        </p>
        <p v-else-if="!an.aristas_consideradas" class="small cd-muted mb-0">
          Ninguna dependencia entra al análisis<template v-if="!hipotetico && d.conteos.por_confirmar">:
          hay {{ d.conteos.por_confirmar }} por confirmar</template>.
        </p>
        <template v-else>
          <p v-if="an.incluye_por_confirmar" class="small mb-2">
            <i class="bi bi-exclamation-triangle me-1"></i><strong>Resultado hipotético:</strong> incluye dependencias que nadie ha confirmado.
          </p>
          <dl class="cd-datos">
            <div>
              <dt><i class="bi bi-arrow-repeat me-1"></i>Ciclos ({{ an.ciclos.length }})</dt>
              <dd v-if="!an.ciclos.length">Ninguno detectado</dd>
              <dd v-for="(c, i) in an.ciclos" :key="i">⟳ {{ grupo(c) }}</dd>
            </div>
            <div>
              <dt><i class="bi bi-sign-stop me-1"></i>Cadenas de bloqueo ({{ an.bloqueos.cadenas.length }})</dt>
              <dd v-if="!an.bloqueos.cadenas.length">Ningún bloqueo pendiente registrado</dd>
              <dd v-for="(c, i) in an.bloqueos.cadenas" :key="i">{{ c.map(grupo).join(" → necesita ") }}</dd>
            </div>
            <div>
              <dt>Qué destrabar primero</dt>
              <dd v-if="!an.bloqueos.causas.length">Sin bloqueos</dd>
              <dd v-for="(c, i) in an.bloqueos.causas" :key="i">{{ grupo(c.componentes) }} — afecta a {{ c.afectados }}</dd>
            </div>
            <div>
              <dt>Sin determinar ({{ an.sin_determinar.length }})</dt>
              <dd v-if="!an.sin_determinar.length">Ninguna</dd>
              <dd v-for="(p, i) in an.sin_determinar" :key="i">{{ nombre(p.de) }} → {{ nombre(p.a) }}: no se sabe si está resuelta</dd>
            </div>
            <div>
              <dt>Alto impacto</dt>
              <dd v-if="!an.alto_impacto.length">Ninguno</dd>
              <dd v-for="x in an.alto_impacto" :key="x.id">{{ nombre(x.id) }} — dependen {{ x.dependientes }} ({{ x.directos }} directos)</dd>
            </div>
            <div>
              <dt>Puntos únicos de fallo</dt>
              <dd v-if="!an.puntos_unicos.length">Ninguno</dd>
              <dd v-for="x in an.puntos_unicos" :key="x.id">{{ nombre(x.id) }} — lo necesitan {{ grupo(x.dependientes) }}</dd>
            </div>
          </dl>
          <h5 class="h6 fw-bold mt-3">Secuencia y trabajo en paralelo</h5>
          <p v-if="!an.oleadas.length" class="small cd-muted mb-1">No queda nada pendiente de las que frenan.</p>
          <ol v-else class="small mb-1">
            <li v-for="(o, i) in an.oleadas" :key="i">
              <span v-for="(g, j) in o" :key="j" class="cd-etiqueta me-1 mb-1"><template v-if="g.ciclo">⟳ ciclo: </template>{{ grupo(g.componentes) }}</span>
            </li>
          </ol>
          <p v-if="an.oleadas.length" class="small cd-muted mb-1">Cada paso espera al anterior; lo de un mismo paso puede avanzar en paralelo.</p>
          <p class="small cd-muted mb-0"><strong>Ruta crítica temporal:</strong> {{ an.ruta_critica.motivo }}</p>
        </template>
      </section>

      <section class="cd-caja" v-if="d.dependencias.length">
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
          <div class="btn-group" role="group" aria-label="Vista">
            <button type="button" class="btn btn-sm" :class="vista === 'lista' ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="vista === 'lista'" @click="vista = 'lista'"><i class="bi bi-list-ul me-1"></i>Lista</button>
            <button type="button" class="btn btn-sm" :class="vista === 'grafo' ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="vista === 'grafo'" @click="vista = 'grafo'"><i class="bi bi-diagram-3 me-1"></i>Grafo</button>
          </div>
          <select v-model="foco" class="form-select form-select-sm w-auto cd-control" aria-label="Enfocar un componente" @change="pagina = 1">
            <option value="">Todos los componentes</option>
            <option v-for="c in d.componentes" :key="c.id" :value="c.id">{{ c.nombre }}</option>
          </select>
          <select v-if="vista === 'lista'" v-model="filtroEstado" class="form-select form-select-sm w-auto cd-control" aria-label="Estado" @change="pagina = 1">
            <option value="">Todos los estados</option>
            <option v-for="(texto, clave) in DEPENDENCIA.estado" :key="clave" :value="clave">{{ texto }}</option>
          </select>
        </div>

        <template v-if="vista === 'grafo'">
          <p v-if="!aristasGrafo.length" class="small cd-muted mb-0">
            No hay dependencias que dibujar con este filtro (las descartadas no se dibujan; las «por confirmar», solo si se incluyen).
          </p>
          <control-grafo v-else :aristas="aristasGrafo" :capas="an.capas" :nombres="nombres" :en-ciclo="enCiclo" @abrir="$emit('abrir', $event)" />
        </template>

        <template v-else>
          <p v-if="!filtradas.length" class="small cd-muted mb-0">Ninguna dependencia coincide con el filtro.</p>
          <div v-else class="table-responsive">
            <table class="cd-tabla">
              <thead><tr><th>Componente</th><th>Necesita</th><th>Tipo</th><th>Exigencia</th><th>Estado</th><th>Situación</th><th>Confianza</th><th>Evidencia</th><th></th></tr></thead>
              <tbody>
                <template v-for="x in visibles" :key="x.id">
                  <tr>
                    <td><button type="button" class="btn btn-sm btn-link p-0 text-start" @click="$emit('abrir', x.component_id)">{{ nombre(x.component_id) }}</button></td>
                    <td><button type="button" class="btn btn-sm btn-link p-0 text-start" @click="$emit('abrir', x.depende_de_id)">{{ nombre(x.depende_de_id) }}</button></td>
                    <td>{{ DEPENDENCIA.tipo[x.tipo] }}</td>
                    <td>{{ DEPENDENCIA.exigencia[x.exigencia] }}</td>
                    <td><span class="cd-etiqueta"><i class="bi me-1" :class="ICONO_DEPENDENCIA[x.estado]"></i>{{ DEPENDENCIA.estado[x.estado] }}</span></td>
                    <td>{{ DEPENDENCIA.situacion[x.situacion] }}</td>
                    <td>{{ DEPENDENCIA.confianza[x.confianza] }}</td>
                    <td style="max-width: 320px; overflow-wrap: anywhere">
                      {{ x.evidencia || 'Sin información' }}
                      <div class="cd-muted">{{ x.origen === 'persona' ? 'Registrada por una persona' : 'Análisis estático' }}<template v-if="x.revisado"> · revisada</template></div>
                    </td>
                    <td><button v-if="d.puede.revisar" type="button" class="btn btn-sm btn-outline-primary" :aria-expanded="edicion.id === x.id" @click="editar(x)">Revisar</button></td>
                  </tr>
                  <tr v-if="edicion.id === x.id">
                    <td colspan="9">
                      <form class="row g-2" @submit.prevent="revisar">
                        <label v-for="(etiqueta, campo) in CAMPOS" :key="campo" class="col-md-3 small mb-0">{{ etiqueta }}
                          <select v-model="edicion[campo]" class="form-select form-select-sm cd-control">
                            <option v-for="(texto, clave) in DEPENDENCIA[campo]" :key="clave" :value="clave">{{ texto }}</option>
                          </select>
                        </label>
                        <div class="col-md-12"><input v-model="edicion.evidencia" class="form-control form-control-sm cd-control" maxlength="2000" minlength="3" placeholder="Evidencia" aria-label="Evidencia" required /></div>
                        <div class="col-md-8"><input v-model="edicion.motivo" class="form-control form-control-sm cd-control" maxlength="500" minlength="3" placeholder="Motivo de la revisión (obligatorio)" aria-label="Motivo" required /></div>
                        <div class="col-md-4 d-flex gap-2">
                          <button type="submit" class="btn btn-sm btn-primary" :disabled="guardando">Guardar revisión</button>
                          <button type="button" class="btn btn-sm btn-outline-secondary" @click="edicion.id = null">Cancelar</button>
                        </div>
                      </form>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <div v-if="paginas > 1" class="d-flex gap-2 align-items-center justify-content-end mt-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="pagina <= 1" @click="pagina--">Anterior</button>
            <span class="small cd-muted">Página {{ pagina }} de {{ paginas }} · {{ filtradas.length }} dependencia(s)</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="pagina >= paginas" @click="pagina++">Siguiente</button>
          </div>
        </template>
      </section>

      <details v-if="d.puede.revisar" class="cd-caja" @toggle="altaAbierta = $event.target.open">
        <summary class="cd-titulo mb-0">Registrar dependencia</summary>
        <form v-if="altaAbierta" class="row g-2 mt-1" @submit.prevent="registrar">
          <div class="col-md-6"><control-busca-componente v-model="nueva.component_id" etiqueta="Componente que depende" /></div>
          <div class="col-md-6"><control-busca-componente v-model="nueva.depende_de_id" etiqueta="Componente que necesita" /></div>
          <label class="col small mb-0">Tipo
            <select v-model="nueva.tipo" class="form-select form-select-sm cd-control" required>
              <option value="" disabled>— tipo —</option>
              <option v-for="(texto, clave) in DEPENDENCIA.tipo" :key="clave" :value="clave">{{ texto }}</option>
            </select>
          </label>
          <label v-for="(etiqueta, campo) in CAMPOS" :key="campo" class="col small mb-0">{{ etiqueta }}
            <select v-model="nueva[campo]" class="form-select form-select-sm cd-control">
              <option v-for="(texto, clave) in DEPENDENCIA[campo]" :key="clave" :value="clave">{{ texto }}</option>
            </select>
          </label>
          <div class="col-md-10"><input v-model="nueva.evidencia" class="form-control form-control-sm cd-control" maxlength="2000" minlength="3" placeholder="Evidencia: en qué se basa (obligatorio)" aria-label="Evidencia" required /></div>
          <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100" :disabled="guardando">Registrar</button></div>
        </form>
      </details>
    </template>
  </div>
</template>

<script>
import { ref, reactive, computed, onMounted } from "vue";
import axios from "axios";
import ControlGrafo from "./ControlGrafo.vue";
import ControlBuscaComponente from "./ControlBuscaComponente.vue";
import { BASE, DEPENDENCIA, ICONO_DEPENDENCIA, mensajeError } from "./controlTextos.js";

const POR_PAGINA = 50;
const CAMPOS = { exigencia: "Exigencia", estado: "Estado", situacion: "Situación", confianza: "Confianza" };
const altaVacia = () => ({
    component_id: "", depende_de_id: "", tipo: "", exigencia: "sin_informacion", estado: "por_confirmar",
    situacion: "sin_informacion", confianza: "sin_informacion", evidencia: "",
});

export default {
    name: "ControlDependencias",
    components: { ControlGrafo, ControlBuscaComponente },
    emits: ["abrir"],
    setup() {
        const d = ref(null);
        const hipotetico = ref(false);
        const cargando = ref(true);
        const guardando = ref(false);
        const error = ref("");
        const aviso = ref("");
        const vista = ref("lista");
        const foco = ref("");
        const filtroEstado = ref("");
        const pagina = ref(1);
        const altaAbierta = ref(false);
        const nueva = reactive(altaVacia());
        const edicion = reactive({ id: null });
        let turno = 0;

        async function cargar() {
            const mio = ++turno;
            cargando.value = true;
            error.value = "";
            try {
                const params = hipotetico.value ? { por_confirmar: 1 } : {};
                const { data } = await axios.get(`${BASE}/dependencias`, { params });
                if (mio !== turno) return;
                d.value = data;
                if (!data.componentes.some((c) => c.id === foco.value)) foco.value = "";
                if (pagina.value > paginas.value) pagina.value = paginas.value;
            } catch (e) {
                if (mio !== turno) return;
                d.value = null; // un análisis viejo no debe pasar por actual
                error.value = mensajeError(e, "No se pudieron cargar las dependencias.");
            } finally {
                if (mio === turno) cargando.value = false;
            }
        }

        const an = computed(() => d.value?.analisis);
        const nombres = computed(() => Object.fromEntries((d.value?.componentes || []).map((c) => [c.id, c.nombre])));
        const nombre = (id) => nombres.value[id] || `Componente ${id}`;
        const grupo = (ids) => ids.map(nombre).join(", ");
        const enCiclo = computed(() => Object.fromEntries((an.value?.ciclos || []).flat().map((id) => [id, true])));

        const filtradas = computed(() => (d.value?.dependencias || []).filter((x) =>
            (!filtroEstado.value || x.estado === filtroEstado.value)
            && (!foco.value || x.component_id === foco.value || x.depende_de_id === foco.value)));
        const paginas = computed(() => Math.max(1, Math.ceil(filtradas.value.length / POR_PAGINA)));
        const visibles = computed(() => filtradas.value.slice((pagina.value - 1) * POR_PAGINA, pagina.value * POR_PAGINA));

        // Una flecha por par: varios tipos entre los mismos dos se juntan.
        const aristasGrafo = computed(() => {
            if (!an.value) return [];
            const bloqueos = new Set(an.value.bloqueos.aristas.map((p) => `${p.de}|${p.a}`));
            const pares = new Map();
            for (const x of d.value.dependencias) {
                if (x.estado !== "confirmada" && !(an.value.incluye_por_confirmar && x.estado === "por_confirmar")) continue;
                const clave = `${x.component_id}|${x.depende_de_id}`;
                const par = pares.get(clave) || { de: x.component_id, a: x.depende_de_id, hipotetica: true, bloqueo: bloqueos.has(clave), textos: [] };
                par.hipotetica = par.hipotetica && x.estado === "por_confirmar";
                par.textos.push(`${DEPENDENCIA.tipo[x.tipo]}, ${DEPENDENCIA.exigencia[x.exigencia].toLowerCase()}, ${DEPENDENCIA.estado[x.estado].toLowerCase()}`);
                pares.set(clave, par);
            }
            let lista = [...pares.values()];
            if (foco.value) {
                // Todo lo que el componente necesita y todo lo que depende de él, directa o indirectamente.
                const elegidas = new Set();
                for (const [desde, hacia] of [["de", "a"], ["a", "de"]]) {
                    const vistos = new Set([foco.value]);
                    for (const id of vistos) { // el Set crece mientras se recorre
                        for (const e of lista) {
                            if (e[desde] !== id) continue;
                            elegidas.add(e);
                            vistos.add(e[hacia]);
                        }
                    }
                }
                lista = lista.filter((e) => elegidas.has(e));
            }

            return lista.map((e) => ({ ...e, titulo: `${nombre(e.de)} necesita ${nombre(e.a)}: ${e.textos.join(" / ")}` }));
        });

        function editar(x) {
            if (edicion.id === x.id) { edicion.id = null; return; }
            Object.assign(edicion, {
                id: x.id, exigencia: x.exigencia, estado: x.estado, situacion: x.situacion,
                confianza: x.confianza, evidencia: x.evidencia || "", motivo: "",
            });
        }

        // El formulario solo se limpia si el servidor aceptó: un rechazo conserva lo escrito.
        async function enviar(url, cuerpo, hecho) {
            guardando.value = true;
            error.value = "";
            aviso.value = "";
            try {
                const { data } = await axios.post(url, cuerpo);
                aviso.value = data.cambio === false ? "No había cambios que guardar." : hecho;
                await cargar();

                return true;
            } catch (e) {
                error.value = mensajeError(e, "No se pudo guardar.");

                return false;
            } finally {
                guardando.value = false;
            }
        }

        async function registrar() {
            if (await enviar(`${BASE}/inventario/dependencias`, { ...nueva }, "Dependencia registrada.")) {
                Object.assign(nueva, altaVacia());
            }
        }

        async function revisar() {
            const { id, ...cuerpo } = edicion;
            if (await enviar(`${BASE}/inventario/dependencias/${id}`, cuerpo, "Revisión guardada.")) edicion.id = null;
        }

        onMounted(cargar);

        return {
            d, an, hipotetico, cargando, guardando, error, aviso, vista, foco, filtroEstado, pagina, paginas,
            altaAbierta, nueva, edicion, filtradas, visibles, nombres, nombre, grupo, enCiclo, aristasGrafo,
            cargar, editar, registrar, revisar, CAMPOS, DEPENDENCIA, ICONO_DEPENDENCIA,
        };
    },
};
</script>
