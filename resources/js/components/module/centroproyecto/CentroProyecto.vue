<template>
    <div class="centro-proyecto tc-wrap" :class="{ 'tc-dark': darkMode }">
        <div class="d-flex align-items-center mb-3">
            <button type="button" class="btn btn-primary btn-sm me-3" :disabled="cargandoAlguno" @click="actualizar">
                <i class="fas fa-sync-alt me-1"></i> Actualizar
            </button>
            <span class="tc-muted-txt small cp-actualizado">{{ actualizado }}</span>
        </div>
        <div class="row">
            <div v-for="p in paneles" :key="p.clave" class="col-12 col-lg-6 mb-3">
                <div class="card h-100 tc-card cp-panel">
                    <div class="card-body">
                        <h5 class="card-title tc-h2">{{ p.titulo }}</h5>
                        <p v-if="estados[p.clave].estado === 'cargando'" class="tc-muted-txt mb-0">Cargando…</p>
                        <p v-else-if="estados[p.clave].estado === 'error'" class="mb-0">
                            No se pudo cargar.
                            <a href="#" @click.prevent="reintentar(p.clave)">Reintentar</a>
                        </p>
                        <p v-else-if="estados[p.clave].estado === 'vacio'" class="tc-muted-txt mb-0">Sin datos</p>
                        <ul v-else class="list-unstyled mb-0">
                            <li v-for="f in filas(estados[p.clave].datos)" :key="f.k">
                                <span class="tc-muted-txt">{{ f.k }}:</span> {{ f.v }}
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import "./centroproyecto.css";
import { darkMode } from "../../../hook/appConfig.js";
import { PANELES, estadoInicial, cargarPaneles, horaActualizado } from "./helper/cargarPaneles";

export default {
    name: "CentroProyecto",
    data() {
        return { darkMode, paneles: PANELES, estados: estadoInicial(), actualizado: "" };
    },
    computed: {
        cargandoAlguno() {
            return Object.values(this.estados).some((e) => e.estado === "cargando");
        },
    },
    mounted() {
        this.actualizar();
    },
    methods: {
        poner(clave, estado) {
            this.estados = { ...this.estados, [clave]: estado };
        },
        async actualizar() {
            await cargarPaneles(this.poner);
            this.actualizado = horaActualizado();
        },
        async reintentar(clave) {
            await cargarPaneles(this.poner, { claves: [clave] });
            this.actualizado = horaActualizado();
        },
        // Texto y números simples: aplana el JSON a «clave: valor» (objetos y listas se resumen).
        filas(datos, prefijo = "") {
            const out = [];
            const entradas = Array.isArray(datos) ? datos.map((v, i) => [i + 1, v]) : Object.entries(datos || {});
            entradas.forEach(([k, v]) => {
                const nombre = prefijo ? prefijo + " › " + k : String(k);
                if (v !== null && typeof v === "object") out.push(...this.filas(v, nombre));
                else out.push({ k: nombre, v: v === null || v === "" ? "—" : String(v) });
            });
            return out;
        },
    },
};
</script>
