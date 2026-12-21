<template>
    <div class="pcp q-pa-md">
        <div class="pcp-header">
            <div class="pcp-header-texto">
                <div class="text-h5 text-weight-bold">Promociones de la app</div>
                <div class="text-caption text-grey-7">
                    Lo que ve el cliente en la app de Meganet: el aviso al abrirla y el carrusel de abajo. Se ve en
                    cuanto se guarda; no hay que publicar.
                </div>
            </div>
            <q-btn v-if="puedeEditar" color="primary" icon="add" label="Nueva promoción" no-caps @click="abrir(null)" />
        </div>

        <div v-if="cargando" class="q-pa-xl text-center text-grey-7">
            <q-spinner size="32px" color="primary" />
        </div>

        <q-banner v-else-if="errorCarga" class="bg-red-1 text-red-9" rounded>
            {{ errorCarga }}
            <template #action><q-btn flat color="red-9" label="Reintentar" @click="cargar" /></template>
        </q-banner>

        <template v-else>
            <q-banner v-if="!puedeEditar" class="bg-grey-2 text-grey-9 q-mb-md" rounded dense>
                <template #avatar><q-icon name="visibility" /></template>
                Tienes acceso de solo lectura: puedes ver las promociones, pero no cambiarlas.
            </q-banner>

            <div v-if="!promociones.length" class="pcp-vacio text-grey-7">
                <q-icon name="campaign" size="40px" color="grey-5" />
                <div class="q-mt-sm">Todavía no hay promociones. Los clientes ven la app sin aviso ni banner.</div>
            </div>

            <div v-else class="pcp-grid">
                <q-card v-for="p in promociones" :key="p.id" flat bordered class="pcp-card" :class="{ 'pcp-apagada': !p.vigente }">
                    <div class="pcp-imagen">
                        <img v-if="p.imagen_url" :src="p.imagen_url" :alt="p.titulo">
                    </div>
                    <q-card-section class="q-pb-sm">
                        <div class="pcp-chips">
                            <q-chip dense :color="estado(p).color" :text-color="estado(p).texto" :icon="estado(p).icono">
                                {{ estado(p).etiqueta }}
                            </q-chip>
                            <q-chip v-if="p.al_abrir" dense color="mn-suave" text-color="mn-suave" icon="open_in_new">Aviso al abrir</q-chip>
                        </div>
                        <div class="text-subtitle1 text-weight-bold q-mt-xs">{{ p.titulo }}</div>
                        <div v-if="p.texto" class="text-body2 text-grey-8">{{ p.texto }}</div>
                        <div class="text-caption text-grey-7 q-mt-xs">{{ vigencia(p) }}</div>
                        <div class="text-caption q-mt-xs pcp-audiencia" :class="p.general ? 'text-grey-7' : 'text-primary'">
                            <q-icon :name="p.general ? 'groups' : 'filter_alt'" size="14px" /> {{ audiencia(p) }}
                        </div>
                        <div v-if="p.enlace" class="text-caption text-grey-7 pcp-enlace">
                            <q-icon name="link" size="14px" /> {{ p.enlace }}
                        </div>
                    </q-card-section>
                    <q-card-actions v-if="puedeEditar" align="between" class="q-pt-none">
                        <q-toggle :model-value="p.activa" label="Activa" dense :disable="guardando === p.id"
                                  @update:model-value="cambiarActiva(p, $event)" />
                        <div>
                            <q-btn flat dense round icon="edit" color="primary" @click="abrir(p)"><q-tooltip>Cambiar</q-tooltip></q-btn>
                            <q-btn flat dense round icon="delete" color="negative" @click="aBorrar = p"><q-tooltip>Borrar</q-tooltip></q-btn>
                        </div>
                    </q-card-actions>
                </q-card>
            </div>
        </template>

        <q-dialog v-model="dialogo" persistent>
            <q-card class="pcp-dialogo">
                <q-card-section class="text-h6">{{ form.id ? 'Cambiar promoción' : 'Nueva promoción' }}</q-card-section>
                <q-card-section class="q-pt-none pcp-form">
                    <div>
                        <div class="text-caption text-grey-8 q-mb-xs">Imagen</div>
                        <div class="pcp-imagen pcp-imagen-form" @click="$refs.archivo.click()">
                            <img v-if="vistaPrevia" :src="vistaPrevia" alt="">
                            <div v-else class="text-grey-7 text-center">
                                <q-icon name="add_photo_alternate" size="32px" /><br>Elegir imagen
                            </div>
                        </div>
                        <div class="text-caption text-grey-7 q-mt-xs">
                            JPG, PNG o WebP de al menos {{ minimo[0] }} × {{ minimo[1] }} px. Se ve mejor de 1200 × 400 (tres veces más ancha que alta).
                        </div>
                        <input ref="archivo" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="elegirArchivo">
                    </div>
                    <q-input v-model="form.titulo" label="Título" outlined dense maxlength="80" counter />
                    <q-input v-model="form.texto" label="Texto (opcional)" type="textarea" autogrow outlined dense maxlength="240" counter />
                    <q-input v-model="form.enlace" label="Enlace (opcional)" outlined dense maxlength="500"
                             hint="«/servicios» abre esa pantalla del portal dentro de la app; «https://…» abre el navegador." />
                    <div class="pcp-fechas">
                        <q-input v-model="form.desde" type="date" label="Desde" outlined dense stack-label clearable />
                        <q-input v-model="form.hasta" type="date" label="Hasta" outlined dense stack-label clearable />
                        <q-input v-model.number="form.orden" type="number" label="Orden" outlined dense min="0" max="999"
                                 hint="Menor sale primero" />
                    </div>
                    <div class="text-subtitle2 q-mt-sm">¿A quién le sale?</div>
                    <div class="text-caption text-grey-7">Deja una lista vacía para que sea para todos. Si llenas varias, el cliente tiene que cumplir todas.</div>
                    <q-select v-model="form.segmentos" :options="opciones('segmentos')" label="Segmento" outlined dense multiple
                              emit-value map-options use-chips clearable hint="Vacío = todos los segmentos" />
                    <q-select v-model="form.estados_pago" :options="opciones('estados_pago')" label="Estado de pago" outlined dense multiple
                              emit-value map-options use-chips clearable hint="Vacío = al corriente, con adeudo y bloqueados" />
                    <q-select v-model="form.servicios" :options="opciones('servicios')" label="Tipo de servicio" outlined dense multiple
                              emit-value map-options use-chips clearable hint="Vacío = tenga lo que tenga contratado" />
                    <div class="text-caption" :class="esGeneral(form) ? 'text-grey-7' : 'text-primary'">
                        <q-icon :name="esGeneral(form) ? 'groups' : 'filter_alt'" size="14px" /> {{ audiencia(form) }}
                    </div>
                    <q-toggle v-model="form.al_abrir" label="Mostrarla como aviso al abrir la app" />
                    <q-toggle v-model="form.activa" label="Activa" />
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat label="Cancelar" no-caps :disable="guardando === 'form'" @click="dialogo = false" />
                    <q-btn color="primary" label="Guardar" no-caps :loading="guardando === 'form'" @click="guardar" />
                </q-card-actions>
            </q-card>
        </q-dialog>

        <q-dialog :model-value="!!aBorrar" @update:model-value="aBorrar = null">
            <q-card class="pcp-dialogo">
                <q-card-section>
                    ¿Borrar «{{ aBorrar && aBorrar.titulo }}»? Deja de verse en la app y su imagen se elimina.
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat label="Cancelar" no-caps @click="aBorrar = null" />
                    <q-btn color="negative" label="Borrar" no-caps :loading="guardando === 'borrar'" @click="borrar" />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </div>
</template>

<script>
const BASE = '/configuracion/portal-cliente/promociones';

const vacio = () => ({
    id: null, titulo: '', texto: '', enlace: '', desde: '', hasta: '', orden: 0, al_abrir: false, activa: true,
    segmentos: [], estados_pago: [], servicios: [],
});

// Listas de audiencia (19-dic-2026): vacía = para todos.
const AUDIENCIAS = ['segmentos', 'estados_pago', 'servicios'];

export default {
    name: 'PortalClientePromociones',
    data() {
        return {
            cargando: true,
            errorCarga: null,
            promociones: [],
            puedeEditar: false,
            minimo: [900, 300],
            audiencias: { segmentos: [], estados_pago: [], servicios: [] },
            dialogo: false,
            form: vacio(),
            archivo: null,
            vistaPrevia: null,
            guardando: null,
            aBorrar: null,
        };
    },
    mounted() {
        this.cargar();
    },
    methods: {
        async cargar() {
            this.cargando = true;
            this.errorCarga = null;
            try {
                const { data } = await axios.get(`${BASE}/lista`);
                this.promociones = data.promociones;
                this.puedeEditar = data.puede_editar;
                this.minimo = data.imagen.minimo;
                if (data.audiencias) this.audiencias = data.audiencias;
            } catch (e) {
                this.errorCarga = (e.response && e.response.status === 403)
                    ? 'No tienes permiso para ver las promociones de la app.'
                    : 'No se pudieron cargar las promociones.';
            } finally {
                this.cargando = false;
            }
        },
        estado(p) {
            const hoy = new Date().toISOString().slice(0, 10);
            if (!p.activa) return { etiqueta: 'Apagada', color: 'grey-3', texto: 'grey-8', icono: 'pause_circle' };
            if (p.desde && p.desde > hoy) return { etiqueta: 'Programada', color: 'blue-1', texto: 'blue-9', icono: 'schedule' };
            if (p.hasta && p.hasta < hoy) return { etiqueta: 'Vencida', color: 'orange-1', texto: 'orange-10', icono: 'event_busy' };
            return { etiqueta: 'Se ve en la app', color: 'green-1', texto: 'green-9', icono: 'check_circle' };
        },
        vigencia(p) {
            const f = (d) => new Date(`${d}T12:00:00`).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', year: 'numeric' });
            if (p.desde && p.hasta) return `Del ${f(p.desde)} al ${f(p.hasta)}`;
            if (p.desde) return `Desde el ${f(p.desde)}, sin fecha de fin`;
            if (p.hasta) return `Hasta el ${f(p.hasta)}`;
            return 'Sin fechas: se ve mientras esté activa';
        },
        opciones(lista) {
            return (this.audiencias[lista] || []).map((o) => ({ label: o.nombre, value: o.codigo }));
        },
        esGeneral(p) {
            return AUDIENCIAS.every((lista) => !(p[lista] || []).length);
        },
        audiencia(p) {
            if (this.esGeneral(p)) return 'Para todos los clientes';
            const nombres = (lista) => (p[lista] || [])
                .map((c) => ((this.audiencias[lista] || []).find((o) => o.codigo === c) || { nombre: c }).nombre)
                .join(' o ');
            return 'Solo para: ' + AUDIENCIAS.filter((l) => (p[l] || []).length).map(nombres).join(' · ');
        },
        abrir(p) {
            this.form = p
                ? {
                    id: p.id, titulo: p.titulo, texto: p.texto || '', enlace: p.enlace || '', desde: p.desde || '', hasta: p.hasta || '', orden: p.orden, al_abrir: p.al_abrir, activa: p.activa,
                    segmentos: [...(p.segmentos || [])], estados_pago: [...(p.estados_pago || [])], servicios: [...(p.servicios || [])],
                }
                : vacio();
            this.archivo = null;
            this.vistaPrevia = p ? p.imagen_url : null;
            this.dialogo = true;
        },
        elegirArchivo(evento) {
            const archivo = evento.target.files && evento.target.files[0];
            if (!archivo) return;
            this.archivo = archivo;
            this.vistaPrevia = URL.createObjectURL(archivo);
            this.$refs.archivo.value = '';
        },
        datos(campos, archivo) {
            const datos = new FormData();
            datos.append('titulo', campos.titulo || '');
            ['texto', 'enlace', 'desde', 'hasta'].forEach((c) => { if (campos[c]) datos.append(c, campos[c]); });
            datos.append('orden', Number.isFinite(campos.orden) ? campos.orden : 0);
            datos.append('al_abrir', campos.al_abrir ? 1 : 0);
            datos.append('activa', campos.activa ? 1 : 0);
            // Se mandan siempre: si no, al prender o apagar una promoción se perdería a quién va.
            AUDIENCIAS.forEach((lista) => (campos[lista] || []).forEach((v) => datos.append(`${lista}[]`, v)));
            if (archivo) datos.append('archivo', archivo);
            return datos;
        },
        async guardar() {
            this.guardando = 'form';
            try {
                const url = this.form.id ? `${BASE}/${this.form.id}` : BASE;
                const { data } = await axios.post(url, this.datos(this.form, this.archivo));
                this.dialogo = false;
                this.notificar(data.message, 'positive');
                await this.cargar();
            } catch (e) {
                this.manejarError(e, 'No se pudo guardar la promoción.');
            } finally {
                this.guardando = null;
            }
        },
        async cambiarActiva(p, activa) {
            this.guardando = p.id;
            try {
                await axios.post(`${BASE}/${p.id}`, this.datos({ ...p, activa }, null));
                await this.cargar();
            } catch (e) {
                this.manejarError(e, 'No se pudo cambiar la promoción.');
            } finally {
                this.guardando = null;
            }
        },
        async borrar() {
            this.guardando = 'borrar';
            try {
                const { data } = await axios.delete(`${BASE}/${this.aBorrar.id}`);
                this.aBorrar = null;
                this.notificar(data.message, 'info');
                await this.cargar();
            } catch (e) {
                this.manejarError(e, 'No se pudo borrar la promoción.');
            } finally {
                this.guardando = null;
            }
        },
        manejarError(e, porDefecto) {
            const r = e.response;
            if (r && r.status === 422 && r.data && r.data.errors) {
                const mensajes = [...new Set(Object.values(r.data.errors).flat())];
                this.notificar(mensajes.slice(0, 4).join(' · '), 'negative');
                return;
            }
            if (r && r.status === 403) {
                this.notificar('No tienes permiso para esta acción.', 'negative');
                return;
            }
            this.notificar((r && r.data && r.data.message) || porDefecto, 'negative');
        },
        notificar(message, color) {
            if (this.$q && this.$q.notify) this.$q.notify({ message, color, timeout: 4000, classes: 'pca-notif' });
            else window.alert(message);
        },
    },
};
</script>

<style scoped>
/* Mismo arreglo que Apariencia frente al `.row > *` de Bootstrap: dentro del panel toda `.row` es de Quasar. */
.pcp :deep(.row),
.pcp-dialogo :deep(.row) { --bs-gutter-x: 0; --bs-gutter-y: 0; }
.pcp :deep(.row > *),
.pcp-dialogo :deep(.row > *) { width: auto; max-width: none; }
.pcp :deep(.q-field__native),
.pcp-dialogo :deep(.q-field__native) { width: 100%; }

.pcp-header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
.pcp-header-texto { flex: 1 1 320px; }
.pcp-vacio { text-align: center; padding: 48px 16px; }
.pcp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; }
.pcp-card { overflow: hidden; }
.pcp-apagada .pcp-imagen img { opacity: .55; }
.pcp-imagen { aspect-ratio: 3 / 1; background: #eef1f5; display: flex; align-items: center; justify-content: center; overflow: hidden; }
.pcp-imagen img { width: 100%; height: 100%; object-fit: cover; display: block; }
.pcp-imagen-form { border-radius: 8px; cursor: pointer; border: 1px dashed #b0b8c4; }
.pcp-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-left: -4px; }
.pcp-enlace { word-break: break-all; }
.pcp-dialogo { width: 560px; max-width: 96vw; }
.pcp-form { display: flex; flex-direction: column; gap: 12px; }
.pcp-fechas { display: grid; grid-template-columns: 1fr 1fr 110px; gap: 8px; }
@media (max-width: 520px) { .pcp-fechas { grid-template-columns: 1fr 1fr; } }
.hidden { display: none; }
</style>
