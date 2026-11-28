<template>
    <q-dialog :model-value="modelValue" @update:model-value="(v) => $emit('update:modelValue', v)">
        <q-card style="width: 760px; max-width: 95vw">
            <q-card-section class="row items-center q-pb-none">
                <div class="text-h6 col">Pendientes de nombre de caja</div>
                <q-btn flat dense round icon="close" aria-label="Cerrar" v-close-popup />
            </q-card-section>
            <q-card-section class="text-caption text-grey-8 q-pb-none">
                Cajas sin patrón Z{n}C{m} o con número repetido en su zona. Cada nombre se confirma uno por uno.
            </q-card-section>
            <q-card-section style="max-height: 60vh; overflow: auto">
                <q-inner-loading :showing="cargando" />
                <div v-if="error" class="text-negative">{{ error }}</div>
                <div v-else-if="!cargando && !items.length" class="text-grey-7">No hay cajas pendientes.</div>
                <q-list v-else separator dense>
                    <q-item v-for="f in items" :key="f.caja_id">
                        <q-item-section>
                            <q-item-label>
                                Caja #{{ f.caja_id }} · actual: {{ f.nombre_actual || "(sin nombre)" }}
                                <q-badge :color="f.motivo === 'repetido' ? 'orange' : 'grey'" class="q-ml-xs">
                                    {{ f.motivo === "repetido" ? "repetido" : "sin patrón" }}
                                </q-badge>
                            </q-item-label>
                            <q-item-label caption>
                                <template v-if="f.zona_sin_determinar === null">Zona por calcular (se infiere del puerto PON que la alimenta)</template>
                                <template v-else-if="f.zona_sin_determinar">Zona sin determinar: escribe el nombre a mano</template>
                                <template v-else>Zona {{ f.zona }} · propuesta: <b>{{ f.propuesta }}</b></template>
                            </q-item-label>
                            <q-input
                                v-if="puedeEditar && f.zona_sin_determinar"
                                v-model="manual[f.caja_id]"
                                dense
                                outlined
                                class="q-mt-xs"
                                style="max-width: 200px"
                                label="Nombre a mano (Z12C3)"
                            />
                            <div v-if="errores[f.caja_id]" class="text-negative text-caption">{{ errores[f.caja_id] }}</div>
                        </q-item-section>
                        <q-item-section side>
                            <div class="row q-gutter-xs">
                                <q-btn flat dense size="sm" icon="place" label="Ver en el mapa" @click="$emit('ver', f.caja_id)" />
                                <q-btn
                                    v-if="f.zona_sin_determinar === null"
                                    flat
                                    dense
                                    size="sm"
                                    color="primary"
                                    icon="auto_fix_high"
                                    label="Proponer"
                                    :loading="!!proponiendo[f.caja_id]"
                                    @click="proponer(f)"
                                />
                                <q-btn
                                    v-if="puedeEditar"
                                    dense
                                    size="sm"
                                    color="primary"
                                    label="Aplicar"
                                    :disable="!nombreAAplicar(f)"
                                    @click="confirmar(f)"
                                />
                            </div>
                        </q-item-section>
                    </q-item>
                </q-list>
            </q-card-section>
            <!-- Sin q-card-actions: su clase .row choca con la de Bootstrap del admin y apilaba la paginación. -->
            <div v-if="total > porPagina" class="mr-paginas">
                <q-btn flat dense no-caps label="Anterior" :disable="pagina <= 1" @click="ir(pagina - 1)" />
                <span class="text-caption">Página {{ pagina }} de {{ Math.ceil(total / porPagina) }}</span>
                <q-btn flat dense no-caps label="Siguiente" :disable="pagina * porPagina >= total" @click="ir(pagina + 1)" />
            </div>
        </q-card>
    </q-dialog>
</template>

<script>
// #1650 (cajas F-A2): lista de solo lectura + «Aplicar» una por una (PUT /cajas/{id}/nombre). Sin cambios masivos.
export default {
    name: "PendientesNombreCaja",
    props: { modelValue: Boolean, puedeEditar: Boolean },
    emits: ["update:modelValue", "ver"],
    data: () => ({ items: [], total: 0, pagina: 1, porPagina: 50, cargando: false, error: "", manual: {}, errores: {}, proponiendo: {} }),
    mounted() {
        this.$watch("modelValue", (v) => v && this.ir(1), { immediate: true });
    },
    methods: {
        nombreAAplicar(f) {
            return (f.propuesta || this.manual[f.caja_id] || "").trim();
        },
        async ir(p) {
            this.pagina = p;
            this.cargando = true;
            this.error = "";
            try {
                const { data } = await window.axios.get("/mapa-red/api/cajas/pendientes-nombre", {
                    params: { pagina: p, por_pagina: this.porPagina },
                });
                this.items = data.items;
                this.total = data.total;
            } catch (e) {
                this.error = "No se pudo cargar la lista.";
            } finally {
                this.cargando = false;
            }
        },
        // La zona de una caja sin patrón se infiere bajo pedido: recorrer su ruta de luz cuesta ~1 s por caja.
        async proponer(f) {
            this.proponiendo[f.caja_id] = true;
            this.errores[f.caja_id] = "";
            try {
                const { data } = await window.axios.get(`/mapa-red/api/cajas/${f.caja_id}/propuesta-nombre`);
                Object.assign(f, { zona: data.zona, propuesta: data.propuesta, zona_sin_determinar: data.zona_sin_determinar });
            } catch (e) {
                this.errores[f.caja_id] = e?.response?.data?.message || "No se pudo calcular la propuesta.";
            } finally {
                this.proponiendo[f.caja_id] = false;
            }
        },
        confirmar(f) {
            const nombre = this.nombreAAplicar(f);
            if (!nombre) return;
            this.$q
                .dialog({
                    title: "Confirmar nombre",
                    message: `¿Cambiar el nombre de la caja #${f.caja_id} a ${nombre}?`,
                    cancel: true,
                })
                .onOk(() => this.aplicar(f, nombre));
        },
        async aplicar(f, nombre) {
            this.errores[f.caja_id] = "";
            try {
                await window.axios.put(`/mapa-red/api/cajas/${f.caja_id}/nombre`, { nombre });
                this.items = this.items.filter((x) => x.caja_id !== f.caja_id);
                this.total = Math.max(0, this.total - 1);
            } catch (e) {
                this.errores[f.caja_id] = e?.response?.data?.message || "No se pudo aplicar.";
            }
        },
    },
};
</script>

<style scoped>
.mr-paginas {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 4px 16px 10px;
}
</style>
