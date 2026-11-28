// #2200 — etiquetas e iconos de Control de desarrollo. El estado se dice con texto e icono, no solo color.
export const BASE = "/api/roadmap/control";

export const CLASIFICACION = {
    candidato: { texto: "Candidato", icono: "bi-question-circle" },
    confirmado: { texto: "Confirmado", icono: "bi-check-circle" },
    excluido: { texto: "Excluido", icono: "bi-dash-circle" },
    obsoleto: { texto: "Obsoleto", icono: "bi-archive" },
    reemplazado: { texto: "Reemplazado", icono: "bi-arrow-left-right" },
};

export const TIPO = {
    modulo: "Módulo", submodulo: "Submódulo", addon: "Addon", core: "Núcleo", integracion: "Integración",
    servicio: "Servicio", proceso: "Proceso", agente_ia: "Agente de IA", compartido: "Compartido",
    experimental: "Experimental",
};

const ESTADOS = {
    sin_informacion: "Sin información", pendiente: "Pendiente", en_desarrollo: "En desarrollo",
    terminado: "Terminado", no_desplegado: "No desplegado", operando: "Operando", con_fallas: "Con fallas",
    retirado: "Retirado", en_revision: "En revisión", auditado: "Auditado", baja: "Baja", media: "Media",
    alta: "Alta", critica: "Crítica",
};

export const estado = (v) => ESTADOS[v] || v || "Sin información";

export const VINCULO = { confirmado: "Confirmados", sugerido: "Sugeridos", rechazado: "Desvinculados" };

export const fechaHora = (iso) =>
    iso ? new Date(iso).toLocaleString("es-MX", { dateStyle: "short", timeStyle: "short" }) : "Sin información";

export const mensajeError = (e, porDefecto) => {
    const d = e?.response?.data;
    const primero = d?.errors ? Object.values(d.errors)[0]?.[0] : null;
    return primero || d?.message || porDefecto;
};

// #2202 — evidencias y certificación.
export const TIPO_EVIDENCIA = {
    prueba_automatica: "Prueba automática", validacion_manual: "Validación manual", revision_codigo: "Revisión de código",
    medicion: "Medición", documentacion: "Documentación", auditoria: "Auditoría", otro: "Otro",
};

export const RESULTADO = {
    cumple: "Cumple", parcial: "Parcial", no_cumple: "No cumple", no_evaluado: "No evaluado", no_aplica: "No aplica",
};

export const VIGENCIA = {
    vigente: { texto: "Vigente", icono: "bi-check-circle" },
    historica: { texto: "Histórica", icono: "bi-clock-history" },
    sin_evidencia: { texto: "Sin evidencia", icono: "bi-question-circle" },
};

export const CERTIFICACION = {
    vigente: { texto: "Certificada", icono: "bi-patch-check" },
    pendiente_revalidacion: { texto: "Pendiente de revalidación", icono: "bi-exclamation-triangle" },
};

export const MOTIVO = {
    cambio_relevante: "Cambio relevante", dependencia_critica: "Dependencia crítica", regresion: "Regresión",
};

// #2203 — resumen y matriz.
export const SIN_INFORMACION = "Sin información";

export const PREPARACION = {
    listo: { texto: "Listo", icono: "bi-check-circle" },
    no_listo: { texto: "No listo", icono: "bi-x-circle" },
    pendiente: { texto: "Pendiente de demostrar", icono: "bi-hourglass" },
    sin_informacion: { texto: SIN_INFORMACION, icono: "bi-question-circle" },
};

export const ESTADO_DIMENSION = {
    calculado: { texto: "Con información", icono: "bi-check-circle" },
    sin_informacion: { texto: SIN_INFORMACION, icono: "bi-question-circle" },
    no_aplica: { texto: "No aplica", icono: "bi-dash-circle" },
    sin_criterios: { texto: "Sin criterios", icono: "bi-slash-circle" },
};

export const RIESGO = {
    cualquiera: "Algún riesgo", bloqueantes: "Bloqueantes incumplidos", revalidacion: "Pendiente de revalidación",
    desaparecido: "Ya no está en las fuentes", critico_sin_auditar: "Crítico sin auditar",
};

export const SIN_CERTIFICAR = { texto: "Sin certificación", icono: "bi-dash-circle" };

// 0 es un dato; null es «sin información».
export const porcentaje = (v) => (v === null || v === undefined ? SIN_INFORMACION : `${v}%`);

// #2207 — hallazgos y deuda técnica.
export const REGISTRO = {
    abierto: { texto: "Abierto", icono: "bi-record-circle" },
    resuelto: { texto: "Resuelto", icono: "bi-check-circle" },
    descartado: { texto: "Descartado", icono: "bi-dash-circle" },
};

export const SOLICITUD = { auditoria: "Auditoría", revision_humana: "Revisión humana" };

// #2205 — dependencias entre componentes.
export const DEPENDENCIA = {
    tipo: {
        tecnica: "Técnica", funcional: "Funcional", datos: "Datos", seguridad: "Seguridad", operativa: "Operativa",
        regulatoria: "Regulatoria", comercial: "Comercial", terceros: "Terceros", infraestructura: "Infraestructura",
    },
    exigencia: {
        sin_informacion: "Sin información", obligatoria: "Obligatoria", opcional: "Opcional",
        bloqueante: "Bloqueante", recomendada: "Recomendada",
    },
    estado: { por_confirmar: "Por confirmar", confirmada: "Confirmada", descartada: "Descartada" },
    situacion: { sin_informacion: "Sin información", pendiente: "Pendiente", resuelta: "Resuelta" },
    confianza: { sin_informacion: "Sin información", baja: "Baja", media: "Media", alta: "Alta" },
};

export const ICONO_DEPENDENCIA = {
    por_confirmar: "bi-question-circle", confirmada: "bi-check-circle", descartada: "bi-dash-circle",
};

// #2206 — prioridades y plan maestro.
export const ORIGEN_NIVEL = { puntaje: "puntaje", ajuste: "ajuste de una persona", escalamiento: "escalamiento" };

export const ESFUERZO = { sin_informacion: SIN_INFORMACION, xs: "XS", s: "S", m: "M", l: "L", xl: "XL" };

export const ESCALA = { ninguno: "Ninguno", bajo: "Bajo", medio: "Medio", alto: "Alto", critico: "Crítico" };

export const SITUACION_PLAN = {
    libre: { texto: "Sin bloqueos (puede ir en paralelo)", icono: "bi-unlock" },
    bloqueado: { texto: "Bloqueado", icono: "bi-lock" },
    sin_determinar: { texto: "Sin determinar", icono: "bi-question-circle" },
    sin_dependencias: { texto: "Sin dependencias registradas", icono: "bi-slash-circle" },
};

export const ACCION = {
    descubrir_inventario: "Descubrir el inventario",
    calificar_prioridad: "Calificar la prioridad",
    revisar_bloqueo: "Revisar el bloqueo",
    destrabar: "Destrabar",
    revisar_clasificacion: "Revisar la clasificación",
    avanzar_items: "Avanzar sus items abiertos",
    evaluar: "Evaluar",
    completar_certificacion: "Completar la certificación",
    sin_pendientes: "Sin acciones pendientes",
};
