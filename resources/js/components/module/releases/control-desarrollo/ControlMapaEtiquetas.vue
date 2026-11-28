<template>
  <!-- #2204 — un solo mapeo de estado a etiqueta para árbol, tarjetas y tabla: siempre texto e icono. -->
  <span class="cdm-etiquetas">
    <span v-for="e in etiquetas" :key="e.texto" class="cd-etiqueta" :class="{ 'cd-muted': e.tenue }">
      <i class="bi me-1" :class="e.icono"></i>{{ e.texto }}
    </span>
  </span>
</template>

<script>
import { computed } from "vue";
import { CLASIFICACION, TIPO, TIPO_EVIDENCIA, VIGENCIA, estado } from "./controlTextos.js";

const et = (icono, texto, tenue = false) => ({ icono, texto, tenue });
const sinDato = (texto) => et("bi-dash", texto, true);

export default {
    name: "ControlMapaEtiquetas",
    props: {
        nodo: { type: Object, required: true },
        // En la tabla las medidas ya tienen columna propia.
        soloMarcas: { type: Boolean, default: false },
    },
    setup(props) {
        const etiquetas = computed(() => {
            const n = props.nodo;
            if (n.nivel === "componente") {
                const c = CLASIFICACION[n.clasificacion];
                const lista = props.soloMarcas ? [] : [
                    et(c?.icono || "bi-question-circle", c?.texto || n.clasificacion),
                    et("bi-box", TIPO[n.tipo] || n.tipo),
                ];
                if (n.compartido) lista.push(et("bi-people", "Compartido"));
                if (n.desaparecido) lista.push(et("bi-exclamation-triangle", "Ya no está en las fuentes"));
                if (props.soloMarcas) return lista;
                if (n.cobertura === null) lista.push(sinDato("Evaluación: sin información"));
                else {
                    lista.push(et("bi-clipboard-check", `Cobertura ${n.cobertura} %`));
                    lista.push(n.verificado === null ? sinDato("Confianza: sin información")
                        : et("bi-shield-check", `Confianza ${n.verificado} %`));
                }
                if (n.bloqueos !== null) {
                    lista.push(n.bloqueos ? et("bi-slash-circle", `${n.bloqueos} bloqueo(s)`) : et("bi-check2", "Sin bloqueos"));
                }
                lista.push(n.pendientes === null ? sinDato("Pendientes: sin información")
                    : et("bi-hourglass-split", `${n.pendientes} pendiente(s)`));
                if (n.subcomponentes) lista.push(et("bi-diagram-3", `${n.subcomponentes} subcomponente(s)`));
                return lista;
            }
            if (n.resumen) {
                const r = n.resumen;
                const lista = [
                    et("bi-boxes", `${r.total} componente(s)`),
                    et(CLASIFICACION.confirmado.icono, `${r.confirmados} confirmado(s)`),
                    et(CLASIFICACION.candidato.icono, `${r.candidatos} candidato(s)`),
                ];
                if (r.compartidos) lista.push(et("bi-people", `${r.compartidos} compartido(s)`));
                if (r.desaparecidos) lista.push(et("bi-exclamation-triangle", `${r.desaparecidos} fuera de las fuentes`));
                lista.push(r.evaluados ? et("bi-clipboard-check", `${r.evaluados} con evaluación`)
                    : sinDato("Evaluación: sin información"));
                return lista;
            }
            if (n.nivel === "grupo") return n.nota ? [et("bi-info-circle", n.nota, true)] : [];
            if (n.nivel === "funcionalidad") {
                const lista = [et("bi-puzzle", estado(n.estado))];
                if (n.comprometida) lista.push(et("bi-flag", "Comprometida"));
                return lista;
            }
            if (n.nivel === "tarea") return [et("bi-card-checklist", (n.estado || "sin información").replace(/_/g, " "))];
            if (n.nivel === "evidencia") {
                const v = VIGENCIA[n.estado];
                return [
                    et(v?.icono || "bi-question-circle", v?.texto || n.estado),
                    et("bi-file-earmark-check", TIPO_EVIDENCIA[n.tipo_evidencia] || n.tipo_evidencia),
                    et("bi-tag", `${n.version} · ${n.fecha}`),
                ];
            }
            return [];
        });

        return { etiquetas };
    },
};
</script>
