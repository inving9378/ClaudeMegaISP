<template>
    <div class="px-3 pb-3 border-top pt-3" v-if="storeId">
        <h6 class="mb-2">Personas con acceso</h6>
        <p class="text-muted small mb-2" v-if="!puedeAdministrar">Solo un responsable del almacén puede cambiar esta lista.</p>
        <table class="table table-sm mb-2">
            <thead><tr><th>Persona</th><th>Nivel</th><th v-if="puedeAdministrar"></th></tr></thead>
            <tbody>
                <tr v-for="m in members" :key="m.user_id">
                    <td>{{ m.name }}</td>
                    <td>
                        <select v-if="puedeAdministrar" class="form-select form-select-sm" :value="m.level" @change="guardar(m.user_id, $event.target.value)">
                            <option v-for="n in niveles" :key="n" :value="n">{{ n }}</option>
                        </select>
                        <span v-else>{{ m.level }}</span>
                    </td>
                    <td v-if="puedeAdministrar">
                        <button type="button" class="btn btn-sm btn-outline-danger" @click="quitar(m.user_id)">Quitar</button>
                    </td>
                </tr>
                <tr v-if="!members.length"><td colspan="3" class="text-muted">Sin personas asignadas.</td></tr>
            </tbody>
        </table>
        <div v-if="puedeAdministrar" class="d-flex gap-2 align-items-center">
            <input class="form-control form-control-sm" placeholder="Buscar persona" v-model="busqueda" @input="buscar" list="personas-acceso-lista" />
            <datalist id="personas-acceso-lista"><option v-for="c in candidatos" :key="c.id" :value="c.name"></option></datalist>
            <select class="form-select form-select-sm w-auto" v-model="nivelNuevo">
                <option v-for="n in niveles" :key="n" :value="n">{{ n }}</option>
            </select>
            <button type="button" class="btn btn-sm btn-primary" @click="agregar">Agregar</button>
        </div>
        <div class="text-danger small mt-1" v-if="error">{{ error }}</div>
    </div>
</template>

<script>
export default {
    name: "PersonasConAcceso",
    props: { storeId: { type: [Number, String], default: null } },
    data() {
        return { members: [], niveles: ['visor', 'operador', 'responsable'], puedeAdministrar: false, candidatos: [], busqueda: '', nivelNuevo: 'visor', error: '' };
    },
    mounted() { this.cargar(); },
    watch: { storeId() { this.cargar(); } },
    methods: {
        base() { return `/inventory/inventory_store/${this.storeId}`; },
        async cargar() {
            if (!this.storeId) return;
            try {
                const { data } = await axios.get(`${this.base()}/members`);
                this.members = data.members; this.puedeAdministrar = data.puede_administrar; this.niveles = data.niveles;
            } catch (e) { this.error = 'No se pudo cargar la lista.'; }
        },
        async buscar() {
            if (!this.puedeAdministrar) return;
            const { data } = await axios.get(`${this.base()}/member-candidates`, { params: { q: this.busqueda } });
            this.candidatos = data;
        },
        async guardar(userId, level) {
            this.error = '';
            try { await axios.post(`${this.base()}/members`, { user_id: userId, level }); }
            catch (e) { this.error = e.response?.data?.message || 'No se pudo guardar.'; }
            this.cargar();
        },
        async agregar() {
            const c = this.candidatos.find(x => x.name === this.busqueda);
            if (!c) { this.error = 'Elige a una persona de la lista.'; return; }
            await this.guardar(c.id, this.nivelNuevo);
            this.busqueda = '';
        },
        async quitar(userId) {
            this.error = '';
            try { await axios.post(`${this.base()}/members/${userId}/remove`); }
            catch (e) { this.error = e.response?.data?.message || 'No se pudo quitar.'; }
            this.cargar();
        },
    },
};
</script>
