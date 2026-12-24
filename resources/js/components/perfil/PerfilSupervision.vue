<template>
    <div class="perfil-supervision" :class="{ 'ps-dark': darkMode }">
        <div v-if="cargando" class="ps-vacio">Cargando…</div>
        <template v-else>
            <div v-if="esPropio" class="ps-tarjeta ps-tu-supervisor" data-testid="tu-supervisor">
                <span class="ps-etiqueta">Tu supervisor</span>
                <strong v-if="miSupervisor">{{ miSupervisor.nombre }}</strong>
                <span v-else class="ps-muted">Sin supervisor</span>
            </div>

            <div v-if="ficha">
                <div class="ps-tarjeta">
                    <span class="ps-etiqueta">Es supervisor</span>
                    <span :class="['ps-pill', ficha.es_supervisor ? 'ps-si' : 'ps-no']">
                        {{ ficha.es_supervisor ? "Sí" : "No" }}
                    </span>
                </div>
                <div class="ps-tarjeta">
                    <span class="ps-etiqueta">Supervisor directo</span>
                    <strong v-if="nombreSupervisorDirecto">{{ nombreSupervisorDirecto }}</strong>
                    <span v-else class="ps-muted">Sin supervisor</span>
                </div>
                <div class="ps-tarjeta">
                    <span class="ps-etiqueta">Áreas</span>
                    <span v-for="a in ficha.areas" :key="a.id" class="ps-chip">{{ a.nombre }}</span>
                    <span v-if="!ficha.areas.length" class="ps-muted">Sin áreas</span>
                </div>
                <div class="ps-tarjeta">
                    <span class="ps-etiqueta">Equipo</span>
                    <span>{{ ficha.equipo.length }} persona(s) a su cargo</span>
                </div>
                <div class="ps-tarjeta ps-col">
                    <span class="ps-etiqueta">Capacidades</span>
                    <ul class="ps-lista">
                        <li v-for="c in ficha.capacidades" :key="c.permiso">
                            <span :class="['ps-marca', c.activa ? 'ps-si' : 'ps-no']">{{ c.activa ? "✔" : "✖" }}</span>
                            {{ c.etiqueta }}
                        </li>
                    </ul>
                </div>
            </div>
            <div v-else-if="!esPropio" class="ps-vacio">No tienes acceso a la información de supervisión de este usuario.</div>
        </template>
    </div>
</template>

<script>
import { onMounted, ref, computed } from "vue";
import { darkMode } from "../../hook/appConfig.js";

export default {
    name: "PerfilSupervision",
    props: {
        id: { type: String, default: null },
        esPropio: { type: Boolean, default: false },
    },
    setup(props) {
        const cargando = ref(true);
        const ficha = ref(null);
        const miSupervisor = ref(null);
        const nombreSupervisorDirecto = ref(null);

        onMounted(async () => {
            try {
                const r = await axios.get(`/supervision/api/ficha/${props.id}`);
                ficha.value = r.data;
                if (r.data.supervisor_directo_id) {
                    const p = await axios.post(`/perfil/get-perfil-by-id/${r.data.supervisor_directo_id}`, {});
                    nombreSupervisorDirecto.value = p.data && p.data.name ? p.data.name : null;
                }
            } catch (e) {
                ficha.value = null; // sin permiso supervision.asignar: no se muestra la ficha
            }
            if (props.esPropio) {
                try {
                    miSupervisor.value = (await axios.get("/supervision/api/mi-supervisor")).data.supervisor;
                } catch (e) {
                    miSupervisor.value = null;
                }
            }
            cargando.value = false;
        });

        return { cargando, ficha, miSupervisor, nombreSupervisorDirecto, darkMode };
    },
};
</script>

<style scoped>
.perfil-supervision { --ps-bg:#f8f9fa; --ps-fg:#212529; --ps-mut:#6c757d; --ps-bd:#dee2e6; --ps-chip:#e7f1ff; }
.perfil-supervision.ps-dark { --ps-bg:#2a3042; --ps-fg:#e9ecef; --ps-mut:#a6b0cf; --ps-bd:#3b4258; --ps-chip:#33405e; }
.ps-tarjeta { display:flex; align-items:center; flex-wrap:wrap; gap:.6rem; padding:.7rem 1rem; margin-bottom:.6rem; background:var(--ps-bg); color:var(--ps-fg); border:1px solid var(--ps-bd); border-radius:.5rem; }
.ps-col { align-items:flex-start; flex-direction:column; }
.ps-etiqueta { color:var(--ps-mut); min-width:9rem; font-size:.85rem; }
.ps-muted, .ps-vacio { color:var(--ps-mut); }
.ps-chip { background:var(--ps-chip); color:var(--ps-fg); padding:.15rem .6rem; border-radius:1rem; font-size:.85rem; }
.ps-pill { padding:.1rem .6rem; border-radius:1rem; font-size:.8rem; }
.ps-si { color:#2e9e5b; } .ps-no { color:var(--ps-mut); }
.ps-lista { list-style:none; margin:0; padding:0; }
.ps-tu-supervisor { border-left:4px solid #556ee6; }
</style>
