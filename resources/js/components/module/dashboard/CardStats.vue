<template>
    <div class="col-sm-12 col-md-6">
        <div class="card">
            <div class="card-header">
                <i class="fa fa-user fa-fw"></i> {{ tableName }}
            </div>
            <div class="card-body">
                <p v-if="estado === 'cargando'" class="tc-estado">Cargando…</p>
                <p v-else-if="estado === 'error'" class="tc-estado">
                    No se pudo cargar.
                    <a href="#" @click.prevent="$emit('reintentar')">Reintentar</a>
                </p>
                <p v-else-if="estado === 'vacio'" class="tc-estado">Sin datos</p>
                <div v-else class="list-group">
                    <a
                        class="list-group-item"
                        v-for="(val, item_index) in dataStat"
                        :key="item_index"
                    >{{
                            item_index
                        }}<span class="pull-right">{{ val.total }}</span></a
                    >
                </div>
            </div>
        </div>
    </div>
</template>

<script>

export default {
    name: "CardStats",
    props: {
        dataStat: Object,
        tableName: String,
        estado: { type: String, default: "listo" },
    },
    emits: ["reintentar"],
};
</script>

<style scoped>
.list-group-item {
    background: var(--tc-surface, #fff);
    border-color: var(--tc-line, #dee2e6);
    color: var(--tc-ink, #212529);
}
.tc-estado {
    margin: 0;
    color: var(--tc-muted, #6b7280);
}
</style>
