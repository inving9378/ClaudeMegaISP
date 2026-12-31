<template>
    <div class="mb-2 text-right">
        <button type="button" class="btn btn-success btn-sm" :disabled="cargando" @click="exportar">
            <i class="fas fa-file-excel"></i> {{ cargando ? "Exportando..." : "Exportar" }}
        </button>
    </div>
</template>

<script>
import { exportarBandeja } from "../helper/exportarBandeja";

export default {
    name: "BotonExportarBandeja",
    props: { bandeja: { type: String, required: true } },
    data() {
        return { cargando: false };
    },
    methods: {
        async exportar() {
            this.cargando = true;
            try {
                await exportarBandeja(this.bandeja);
            } catch (e) {
                alert("No se pudo exportar la bandeja.");
            } finally {
                this.cargando = false;
            }
        },
    },
};
</script>
