<template>
  <div class="card-text-body">
    <p v-if="estado === 'cargando'" class="card-text tc-estado">Cargando…</p>
    <p v-else-if="estado === 'error'" class="card-text tc-estado">
      No se pudo cargar.
      <a href="#" @click.prevent="cargar">Reintentar</a>
    </p>
    <p v-else-if="estado === 'vacio'" class="card-text tc-estado">Sin datos</p>
    <p v-else class="card-text">
      Hoy se emitirá:
      <br />- Facturas: {{ data.invoises }}
      <br />- Transacciones: {{ data.transactions }}
      <br /> Verificar la Prevista de movimiento Bancarios
    </p>
  </div>
</template>

<script>
import { onMounted, ref, computed } from "vue";
import { requestStatisticsForTextCardInDashBoard, estadoBloque } from "./helper/request";
export default {
  name: "CardTextDashboard",
   props: {},
   setup() {
    const data = ref({});
    const cargando = ref(true);
    const error = ref(false);
    const estado = computed(() => estadoBloque(cargando.value, error.value, data.value));

    const cargar = async () => {
      cargando.value = true;
      const r = await requestStatisticsForTextCardInDashBoard();
      data.value = r.datos || {};
      error.value = r.error;
      cargando.value = false;
    };

    onMounted(cargar);

    return {
      data,
      estado,
      cargar,
    };
  },
};
</script>

<style scoped>
.tc-estado {
  color: var(--tc-muted, #6b7280);
}
</style>
