<template>
    <div v-if="r" class="ficha-potencia-caja">
        <div class="text-subtitle2 q-mb-xs">Potencia de la caja</div>
        <div class="ficha-potencia-caja__aviso" :class="`ficha-potencia-caja__aviso--${r.estado.nivel}`" role="status">
            <q-icon :name="r.estado.icono" size="18px" aria-hidden="true" />
            <span>{{ r.estado.texto }}</span>
        </div>
        <div v-if="r.contexto" class="text-caption text-grey-7 q-mb-xs">{{ r.contexto }}</div>
        <div class="text-caption text-grey-7">Puerto de la OLT: {{ r.olt }}</div>

        <template v-if="dec">
            <div class="ficha-potencia-caja__manual q-mt-xs">Lo declarado lo captura el técnico a mano y es informativo. El valor real es el que recibe la ONT.</div>
            <div class="ficha-potencia-caja__cifras">
                <div v-for="c in dec.cifras" :key="c.clave" class="ficha-potencia-caja__cifra" :class="{ 'ficha-potencia-caja__cifra--destacada': c.destacada }">
                    <small>{{ c.titulo }}</small>
                    <b>{{ c.valor }}</b>
                </div>
            </div>
            <div class="row items-center q-gutter-x-sm q-mb-sm">
                <span>Real contra declarado: {{ dec.diferencia }}</span>
                <q-badge v-if="dec.insignia" :color="dec.insignia.color" :label="dec.insignia.texto" />
            </div>
            <div class="text-subtitle2">Cómo se suma lo declarado</div>
            <div class="ficha-potencia-caja__scroll">
                <table class="ficha-potencia-caja__tabla">
                    <thead><tr><th>Concepto</th><th>Valor</th><th>Fuente</th></tr></thead>
                    <tbody>
                        <tr v-for="f in dec.renglones" :key="f.clave" :class="{ 'ficha-potencia-caja__sin-dato': f.sinDato }">
                            <td>{{ f.concepto }}</td>
                            <td>{{ f.valor }}</td>
                            <td>{{ f.fuente }}</td>
                        </tr>
                        <tr class="ficha-potencia-caja__destacada">
                            <td>Total declarado</td>
                            <td>{{ dec.total }}</td>
                            <td>{{ dec.faltan }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <q-expansion-item dense dense-toggle label="Detalle teórico por concepto" class="q-mt-xs">
        <div v-if="r.tabla" class="q-mt-xs ficha-potencia-caja__scroll">
            <table class="ficha-potencia-caja__tabla">
                <thead>
                    <tr>
                        <th>Concepto</th>
                        <th>Teórico<small>norma</small></th>
                        <th>Técnicos<small>solo lectura</small></th>
                        <th>Real<small>medido</small></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="f in r.tabla.filas" :key="f.clave" :class="{ 'ficha-potencia-caja__destacada': f.destacada }">
                        <td>{{ f.nombre }}</td>
                        <td>{{ f.teorico }}</td>
                        <td>{{ f.tecnicos }}<small v-if="f.nota">{{ f.nota }}</small></td>
                        <td>{{ f.real }}</td>
                    </tr>
                </tbody>
            </table>
            <div v-for="c in r.tabla.comparaciones" :key="c.titulo" class="ficha-potencia-caja__cmp">
                <span class="ficha-potencia-caja__punto" :class="'bg-' + c.color"></span>{{ c.titulo }}: {{ c.diferencia }} · {{ c.texto }}
            </div>
            <div v-if="r.lectura" class="text-caption text-grey-7">{{ r.lectura }}</div>
        </div>
        <div v-if="r.leyenda" class="text-caption text-grey-7 q-mt-xs ficha-potencia-caja__leyenda">{{ r.leyenda }}</div>
        </q-expansion-item>
        <ul v-if="r.faltantes.length" class="ficha-potencia-caja__faltan">
            <li v-for="(m, i) in r.faltantes" :key="i">{{ m }}</li>
        </ul>
    </div>
    <div v-else-if="error" class="text-caption text-grey-7 q-mb-md">No se pudo cargar la potencia de la caja.</div>
</template>

<script setup>
// #2834 (F3b de #2808) — ficha de potencia esperada vs real. Solo lectura: toda la cuenta es del servidor.
import { ref, computed, watch } from "vue";
import axios from "axios";
import { resumenDeclarado, resumenFicha, urlPotenciaCalculo } from "../../helper/potenciaCajaFicha";

defineOptions({ name: "FichaPotenciaCaja" });
const props = defineProps({ cajaId: { type: [Number, String], default: null } });
const datos = ref(null);
const error = ref(false);
const r = computed(() => resumenFicha(datos.value));
const dec = computed(() => resumenDeclarado(datos.value));

watch(
    () => props.cajaId,
    async (id) => {
        datos.value = null;
        error.value = false;
        if (!id) return;
        try {
            datos.value = (await axios.get(urlPotenciaCalculo(id))).data;
        } catch (e) {
            error.value = true;
        }
    },
    { immediate: true }
);
</script>

<style scoped>
.ficha-potencia-caja { border: 1px solid rgba(128, 128, 128, 0.45); border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 13px; }
.ficha-potencia-caja table { width: 100%; border-collapse: collapse; }
.ficha-potencia-caja td { padding: 2px 8px; border-bottom: 1px solid #e0e0e0; }
.ficha-potencia-caja__scroll { overflow-x: auto; }
.ficha-potencia-caja__tabla th { color: #1E88E5; text-align: left; font-weight: 600; padding: 2px 6px; border-bottom: 2px solid #1E88E5; }
.ficha-potencia-caja__tabla th small, .ficha-potencia-caja__tabla td small { display: block; font-weight: 400; font-size: 11px; color: #757575; }
.ficha-potencia-caja__tabla td { padding: 2px 6px; }
.ficha-potencia-caja__destacada td { background: #E1F5FE; font-weight: 700; }
.ficha-potencia-caja__cmp { margin-top: 4px; }
.ficha-potencia-caja__punto { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; }
.ficha-potencia-caja__aviso { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; padding: 6px 10px; border-left: 5px solid; border-radius: 0; font-weight: 500; font-size: 13px; }
.ficha-potencia-caja__aviso--ambar { background: #fff1d6; color: #5c3a00; border-left-color: #f59e0b; }
.ficha-potencia-caja__aviso--verde { background: #e3f4e6; color: #1b5e20; border-left-color: #43a047; }
.ficha-potencia-caja__aviso--rojo { background: #fde3e1; color: #7f1d1d; border-left-color: #e53935; }
.ficha-potencia-caja__aviso--gris { background: #eceff1; color: #37474f; border-left-color: #90a4ae; }
.ficha-potencia-caja__total { font-weight: 700; color: #1E88E5; }
.ficha-potencia-caja__faltan { margin: 6px 0 0; padding-left: 18px; font-size: 12px; color: #8a6d00; }
.ficha-potencia-caja__manual { background: rgba(30, 136, 229, 0.12); padding: 6px 10px; }
.ficha-potencia-caja__cifras { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin: 8px 0; text-align: center; }
.ficha-potencia-caja__cifra { border: 1px solid rgba(128, 128, 128, 0.35); padding: 6px 4px; }
.ficha-potencia-caja__cifra small { display: block; font-size: 11px; color: #757575; }
.ficha-potencia-caja__cifra b { font-size: 16px; }
.ficha-potencia-caja__cifra--destacada { border-color: #1E88E5; background: rgba(30, 136, 229, 0.12); color: #1E88E5; }
.ficha-potencia-caja__sin-dato td { color: #9e9e9e; }
[data-layout-mode="dark"] .ficha-potencia-caja__destacada td { background: rgba(30, 136, 229, 0.25); }
[data-layout-mode="dark"] .ficha-potencia-caja { background: var(--bg-surface); color: var(--text-primary); }
</style>
