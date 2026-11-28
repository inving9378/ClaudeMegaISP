<template>
  <!-- #2204 — pie de un nivel del mapa: cargando, error, vacío o hay más. -->
  <span class="small">
    <span v-if="clase === 'cargando'" class="cd-muted" role="status"><span class="spinner-border spinner-border-sm me-1"></span>Cargando…</span>
    <span v-else-if="clase === 'error'" class="text-danger">
      <i class="bi bi-exclamation-triangle me-1"></i>{{ nivel?.error }}
      <button type="button" class="btn btn-sm btn-link p-0 ms-1 align-baseline" @click="$emit('reintentar')">Reintentar</button>
    </span>
    <span v-else-if="clase === 'vacio'" class="cd-muted">Sin elementos.</span>
    <button v-else type="button" class="btn btn-sm btn-outline-secondary my-1" @click="$emit('mas')">
      Cargar más ({{ nivel.nodos.length }} / {{ nivel.total }})
    </button>
  </span>
</template>

<script>
export default {
    name: "ControlMapaAviso",
    props: {
        clase: { type: String, required: true },
        nivel: { type: Object, default: null },
    },
    emits: ["mas", "reintentar"],
};
</script>
