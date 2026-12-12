<template>
    <!-- #2832 (F3b de #2827): leyenda única de conectores, la misma en el rack y en la configuración. -->
    <span class="mr-ley" :class="{ 'mr-ley--columna': columna }">
        <span class="mr-ley__i"><span class="mr-ley__c" style="border-color:#1e88e5"></span>UPC (azul)</span>
        <span class="mr-ley__i"><span class="mr-ley__c" style="border-color:#639922"></span>APC (verde)</span>
        <span class="mr-ley__i" title="SFP con dos fibras: transmisión (A) y recepción (B)">
            <span class="mr-ley__c mr-ley__c--mitad" style="border-color:#888780">A</span><span class="mr-ley__c mr-ley__c--mitad" style="border-color:#888780">B</span>Dual (A y B)
        </span>
        <span class="mr-ley__i" title="SFP de una sola fibra"><span class="mr-ley__c" style="border-color:#888780"></span>Simple</span>
        <span class="mr-ley__i"><span class="mr-ley__c" style="border-color:#b4b2a9;border-style:dashed"></span>Vacío (gris)</span>
        <span class="mr-ley__i mr-ley__n">Cuadrado: SC · Estrecho: LC</span>
    </span>
</template>

<script>
export default {
    name: "LeyendaConectores",
    props: { columna: { type: Boolean, default: false } },
};
</script>

<style scoped>
.mr-ley { display: inline-flex; flex-wrap: wrap; gap: 2px 12px; align-items: center; font-size: 12px; }
.mr-ley--columna { flex-direction: column; align-items: flex-start; }
.mr-ley__i { display: inline-flex; align-items: center; gap: 4px; }
.mr-ley__n { color: #6b7280; }
.mr-ley__c { display: inline-flex; align-items: center; justify-content: center; width: 12px; height: 12px; border: 3px solid; border-radius: 2px; box-sizing: content-box; }
.mr-ley__c--mitad { width: 8px; height: 10px; font: 700 7px / 1 system-ui, sans-serif; border-width: 2px; margin-right: -2px; }
</style>
