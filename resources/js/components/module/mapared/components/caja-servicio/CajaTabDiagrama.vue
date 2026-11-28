<template>
    <div class="q-pa-md caja-tab-diagrama">
        <div class="row items-center q-gutter-sm q-mb-md no-print">
            <q-btn color="primary" icon="download" label="Descargar SVG" no-caps dense @click="descargarSvg" :disable="!planos.length" />
            <q-btn color="primary" outline icon="print" label="Imprimir o guardar PDF" no-caps dense @click="imprimir" :disable="!planos.length" />
            <span class="text-caption text-grey-7">El plano se genera al momento ({{ fecha }}).</span>
        </div>
        <potencia-entrada class="no-print" :potencia="vista.caja?.potencia_entrada" />
        <div v-if="!planos.length" class="text-grey-7">Esta caja aún no tiene charolas que dibujar.</div>
        <div v-for="p in planos" :key="p.charola" class="plano-charola q-mb-lg" v-html="p.svg"></div>
    </div>
</template>

<script setup>
// #1701 (S6) — solo pinta: la geometría vive en helper/planoCaja.js (con su prueba).
import { computed } from "vue";
import store from "../../../../../store";
import PotenciaEntrada from "./PotenciaEntrada.vue";
import { fechaHora, planoASvg, planoCharola } from "../../helper/planoCaja";

defineOptions({ name: "CajaTabDiagrama" });
const props = defineProps({
    vista: { type: Object, required: true },
});

// Presupuesto OLT→caja: solo con el permiso de S11-a (mapa_red.caja.presupuesto.view).
const verPresupuesto = computed(() => store.getters.hasPermission("mapa_red.caja.presupuesto.view"));
const ahora = new Date();
const fecha = fechaHora(ahora);
const planos = computed(() =>
    (props.vista?.charolas ?? []).map((c) => {
        const plano = planoCharola(props.vista, c, { ahora, presupuesto: verPresupuesto.value });
        return { charola: c.numero, titulo: plano.titulo, svg: planoASvg(plano) };
    })
);

const descargarSvg = () => {
    planos.value.forEach((p) => {
        const blob = new Blob([p.svg], { type: "image/svg+xml" });
        const a = document.createElement("a");
        a.href = URL.createObjectURL(blob);
        a.download = `${p.titulo.replace(/[^\w\-·]+/g, "_")}_charola-${p.charola}.svg`;
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000); // revocar en el mismo tick puede cancelar la descarga
    });
};

// Imprime solo los planos: la hoja de impresión oculta todo menos .plano-charola (ver <style>).
const imprimir = () => {
    document.body.classList.add("imprimiendo-plano");
    const limpiar = () => {
        document.body.classList.remove("imprimiendo-plano");
        window.removeEventListener("afterprint", limpiar);
    };
    window.addEventListener("afterprint", limpiar);
    window.print();
};
</script>

<style>
.caja-tab-diagrama .plano-charola { background: #fff; overflow-x: auto; border: 1px solid #e0e0e0; }
.caja-tab-diagrama .plano-charola svg { max-width: 100%; height: auto; display: block; }
@media print {
    body.imprimiendo-plano * { visibility: hidden !important; }
    body.imprimiendo-plano .caja-tab-diagrama .plano-charola,
    body.imprimiendo-plano .caja-tab-diagrama .plano-charola * { visibility: visible !important; }
    body.imprimiendo-plano .caja-tab-diagrama { position: absolute; left: 0; top: 0; width: 100%; }
    body.imprimiendo-plano .caja-tab-diagrama .plano-charola { page-break-after: always; border: 0; overflow: visible; }
    body.imprimiendo-plano .caja-tab-diagrama .no-print { display: none !important; }
}
</style>
