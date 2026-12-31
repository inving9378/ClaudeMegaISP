<template>
    <div class="d-flex flex-wrap gap-3 align-items-end mb-2">
        <div>
            <label class="form-label mb-1">Prioridad</label>
            <select v-model="prioridad" class="form-select form-select-sm">
                <option value="">Todas</option>
                <option v-for="(texto, valor) in prioridades" :key="valor" :value="valor">{{ texto }}</option>
            </select>
        </div>
        <div>
            <label class="form-label mb-1">Tipo</label>
            <select v-model="tipo" class="form-select form-select-sm">
                <option value="">Todos</option>
                <option v-for="t in tipos" :key="t" :value="t">{{ t }}</option>
            </select>
        </div>
    </div>
    <Datatable
        :key="`${prioridad}|${tipo}`"
        module="tickets"
        model="Ticket"
        :add="add"
        :list="list"
        :filters="filters"
        :persistent-filters="persistentes"
    ></Datatable>
</template>

<script>
export default {
    name: "BandejaTickets",
    props: {
        filters: { type: [Array, Object], default: () => [] },
        add: { type: String, default: "Agregar Ticket" },
        list: { type: String, default: "Listado Ticket" },
    },
    data() {
        return {
            prioridad: "",
            tipo: "",
            prioridades: { 1: "Urgente", 2: "Alta", 3: "Normal", 4: "Baja" },
            tipos: ["Problema", "Pregunta", "Solicitud de función"],
        };
    },
    computed: {
        // Sin selección no se manda nada: el listado queda como estaba.
        persistentes() {
            const f = {};
            if (this.prioridad !== "") f.priority = [this.prioridad];
            if (this.tipo !== "") f.type = [this.tipo];
            return f;
        },
    },
};
</script>
