<template>
    <!-- «A quién se le llama» (27-nov, pedido de Irving): estados, el lugar en cascada (18-dic: distrito →
         zona → caja, porque la zona se repite en cada distrito) y la deuda (18-dic: todos, los que deben
         o los que no deben). Los números salen de la misma lista a la que se llama (ver AudienciaCampana.php). -->
    <div class="ca" :class="{ 'ca--barra': compacta, 'ca--cargando': cargando && resumen }" :aria-busy="cargando">
        <div class="ca-cuerpo">
            <!-- Fija (4-dic): la lista es la lista; aquí solo la deuda. -->
            <fieldset v-if="!soloDeben" class="ca-grupo ca-grupo--estados">
                <legend class="cp-etiqueta ca-leyenda">Estado del cliente</legend>
                <div class="ca-estados">
                    <label v-for="(etiqueta, e) in ESTADOS_CLIENTE" :key="e" class="ca-estado" :class="{ 'ca-estado--marcado': marcado(e) }">
                        <input type="checkbox" :checked="marcado(e)" @change="alternar(e)">
                        <span class="ca-estado-texto">{{ etiqueta }}</span>
                        <span class="ca-estado-n cp-num">
                            <span v-if="resumen">{{ n(resumen.por_estado[e]) }}</span>
                            <span v-else-if="cargando" class="ca-esqueleto" aria-hidden="true"></span>
                            <span v-else aria-hidden="true">—</span>
                        </span>
                    </label>
                </div>
                <p v-if="!estados.length" class="cp-error">Marca al menos un estado.</p>
            </fieldset>

            <div v-if="!soloDeben" class="ca-lugar">
                <!-- Con búsqueda (28-nov): en prod son cientos de zonas y de cajas. Cada nivel se abre al elegir
                     el de arriba: la zona 1 de un distrito no es la de otro. -->
                <div class="cp-campo-grupo ca-lugar-distrito">
                    <label :id="`${idBase}-distrito-etiqueta`" :for="`${idBase}-distrito`" class="cp-etiqueta">Distrito <span class="cp-opcional">· opcional</span></label>
                    <campanas-selector :id="`${idBase}-distrito`" :id-etiqueta="`${idBase}-distrito-etiqueta`" :model-value="distritoElegido"
                                       :grupos="gruposDistritos" texto-todas="Todos los distritos" buscar-etiqueta="Buscar distrito"
                                       vacio="Ningún cliente tiene distrito con estos filtros." @update:model-value="elegirDistrito" />
                </div>
                <div class="cp-campo-grupo">
                    <label :id="`${idBase}-zona-etiqueta`" :for="`${idBase}-zona`" class="cp-etiqueta">Zona <span class="cp-opcional">· opcional</span></label>
                    <campanas-selector :id="`${idBase}-zona`" :id-etiqueta="`${idBase}-zona-etiqueta`" :model-value="zona"
                                       :grupos="gruposZonas" texto-todas="Todas las zonas" buscar-etiqueta="Buscar zona"
                                       vacio="Este distrito no tiene zonas con clientes." :disabled="!distritoElegido" texto-deshabilitado="Elige antes el distrito"
                                       @update:model-value="elegirZona" />
                </div>
                <div class="cp-campo-grupo">
                    <label :id="`${idBase}-caja-etiqueta`" :for="`${idBase}-caja`" class="cp-etiqueta">Caja <span class="cp-opcional">· opcional</span></label>
                    <campanas-selector :id="`${idBase}-caja`" :id-etiqueta="`${idBase}-caja-etiqueta`" :model-value="caja"
                                       :grupos="gruposCajas" texto-todas="Todas las cajas" buscar-etiqueta="Buscar caja"
                                       vacio="Esta zona no tiene cajas con clientes." :disabled="!zona" texto-deshabilitado="Elige antes la zona"
                                       alinear="derecha" @update:model-value="$emit('update:caja', $event || null)" />
                </div>
            </div>

            <!-- La deuda (18-dic, pedido de Irving: «no todas las campañas son para morosos»). -->
            <fieldset class="ca-grupo ca-deben">
                <legend class="cp-etiqueta ca-leyenda">Deuda</legend>
                <div class="ca-estados">
                    <label v-for="(etiqueta, d) in DEUDAS" :key="d" class="ca-estado" :class="{ 'ca-estado--marcado': deuda === d }">
                        <input type="radio" :name="`${idBase}-deuda`" :value="d" :checked="deuda === d" @change="elegirDeuda(d)">
                        <span class="ca-estado-texto">{{ etiqueta }}</span>
                    </label>
                </div>
                <div v-if="deuda !== 'todos'" class="ca-dias">
                    <label :for="`${idBase}-dias`">{{ deuda === 'deben' ? 'Factura vencida hace' : 'Ninguna factura vencida hace' }}</label>
                    <input :id="`${idBase}-dias`" type="number" min="0" max="3650" inputmode="numeric" class="cp-campo ca-dias-campo cp-num"
                           :value="dias" @change="cambiarDias($event.target)">
                    <span>{{ Number(dias) === 1 ? 'día o más' : 'días o más' }}</span>
                </div>
                <p v-if="!compacta" class="cp-ayuda ca-deben-ayuda">{{ ayudaDeuda }}</p>
            </fieldset>
        </div>
    </div>
</template>

<script>
import { ESTADOS_CLIENTE, DEUDAS, deudaDe, nombreDistrito, nombreZona, nombreCaja, leerClave } from './audiencia.js';
import CampanasSelector from './CampanasSelector.vue';

export default {
    name: 'CampanasAudiencia',
    components: { CampanasSelector },
    props: {
        estados:      { type: Array, default: () => [] },
        // D1 · D1Z54 · D1Z54C7: cada uno dentro del de arriba.
        distrito:     { type: String, default: null },
        zona:         { type: String, default: null },
        caja:         { type: String, default: null },
        soloDeudores: { type: Boolean, default: false },
        // Solo los que no deben (18-dic): va en la audiencia; no cuenta con «solo los que deben».
        noDeben:      { type: Boolean, default: false },
        dias:         { type: Number, default: 1 },
        // Respuesta de /campanas/audiencia (por_estado, zonas…); null mientras llega la primera.
        resumen:      { type: Object, default: null },
        cargando:     { type: Boolean, default: false },
        compacta:     { type: Boolean, default: false },
        // Campaña fija: sin estados ni zona (la lista ya dice a quién).
        soloDeben:    { type: Boolean, default: false },
        idBase:       { type: String, required: true },
    },
    emits: ['update:estados', 'update:distrito', 'update:zona', 'update:caja', 'update:soloDeudores', 'update:noDeben', 'update:dias'],
    setup() {
        return { ESTADOS_CLIENTE, DEUDAS };
    },
    computed: {
        deuda() {
            return deudaDe(this.soloDeudores, this.noDeben);
        },
        ayudaDeuda() {
            if (this.soloDeben) {
                return {
                    deben:    'De la lista, solo se les llama a los que deben; el mensaje puede decir su saldo y al que pague ya no se le llama.',
                    no_deben: 'De la lista, solo se les llama a los que no tienen ninguna factura vencida.',
                }[this.deuda] || 'Se le llama a toda la lista, deba o no.';
            }
            return {
                deben:    'El mensaje puede decir el saldo de cada cliente, y al que pague ya no se le llama.',
                no_deben: 'Solo a quien no tiene ninguna factura vencida: va al corriente.',
            }[this.deuda] || 'Se le llama a todos, deban o no.';
        },
        // Una campaña de antes del 18-dic trae zona sin distrito: el distrito sale de la zona.
        distritoElegido() {
            if (this.distrito) return this.distrito;
            const k = leerClave(this.zona);
            return k ? `D${k.d}` : null;
        },
        distritos() {
            const lista = [...((this.resumen && this.resumen.distritos) || [])];
            // El elegido sigue a la vista aunque hoy no tenga clientes con estos filtros.
            const d = this.distritoElegido;
            if (d && !lista.some(x => x.clave === d)) lista.push({ clave: d, distrito: Number(d.slice(1)), clientes: 0 });
            return lista.sort((a, b) => a.distrito - b.distrito);
        },
        // Las zonas del distrito elegido: fibra primero, luego WiFi, cada una por número.
        zonas() {
            const d = this.distritoElegido;
            if (!d) return [];
            const lista = ((this.resumen && this.resumen.zonas) || []).filter(z => `D${z.distrito}` === d);
            if (this.zona && !lista.some(z => z.clave === this.zona)) {
                const k = leerClave(this.zona);
                if (k && `D${k.d}` === d) lista.push({ clave: this.zona, distrito: k.d, letra: k.l, zona: k.z, clientes: 0, cajas: [] });
            }
            return lista.sort((a, b) => (a.letra || 'Z').localeCompare(b.letra || 'Z') || a.zona - b.zona);
        },
        cajas() {
            const lista = [...((this.zonas.find(z => z.clave === this.zona) || {}).cajas || [])];
            if (this.caja && !lista.some(c => c.clave === this.caja)) {
                const k = leerClave(this.caja);
                if (k) lista.push({ clave: this.caja, caja: k.c, clientes: 0 });
            }
            return lista.sort((a, b) => a.caja - b.caja);
        },
        gruposDistritos() {
            return [{ titulo: null, opciones: this.distritos.map(d => ({ valor: d.clave, etiqueta: nombreDistrito(d.clave), n: d.clientes, buscar: d.clave })) }];
        },
        // El distrito ya está elegido arriba: la zona va sin él. Se encuentra también por «wifi» o por la clave.
        gruposZonas() {
            return [{
                titulo: null,
                opciones: this.zonas.map(z => ({
                    valor: z.clave, etiqueta: nombreZona(z.clave, false), n: z.clientes,
                    buscar: `${z.clave} ${z.letra === 'W' ? 'wifi' : 'zona'} ${z.zona}`,
                })),
            }];
        },
        gruposCajas() {
            return [{ titulo: null, opciones: this.cajas.map(cj => ({ valor: cj.clave, etiqueta: nombreCaja(cj.clave), n: cj.clientes, buscar: cj.clave })) }];
        },
    },
    methods: {
        n(x) {
            return Number(x || 0).toLocaleString('es-MX');
        },
        marcado(e) {
            return this.estados.includes(e);
        },
        alternar(e) {
            const nuevos = this.marcado(e) ? this.estados.filter(x => x !== e) : [...this.estados, e];
            // Siempre en el mismo orden (Activos, Bloqueados, Inactivos): así se resume igual.
            this.$emit('update:estados', Object.keys(ESTADOS_CLIENTE).filter(x => nuevos.includes(x)));
        },
        // Al cambiar un nivel, lo de abajo se vacía: la zona de otro distrito no existe en este.
        elegirDistrito(clave) {
            this.$emit('update:distrito', clave || null);
            this.$emit('update:zona', null);
            this.$emit('update:caja', null);
        },
        elegirZona(clave) {
            // Una campaña de antes del 18-dic solo trae la zona: al quitarla, el distrito se queda.
            if (!this.distrito && this.distritoElegido) this.$emit('update:distrito', this.distritoElegido);
            this.$emit('update:zona', clave || null);
            this.$emit('update:caja', null);
        },
        elegirDeuda(d) {
            this.$emit('update:soloDeudores', d === 'deben');
            this.$emit('update:noDeben', d === 'no_deben');
        },
        cambiarDias(campo) {
            const d = Math.max(0, Math.min(3650, Math.trunc(Number(campo.value) || 0)));
            campo.value = d;
            this.$emit('update:dias', d);
        },
    },
};
</script>

<style scoped>
/* Mide su propio ancho: en la columna del alta va angosta, en la revisión ocupa todo el diálogo. */
.ca { container: ca / inline-size; }
.ca-cuerpo { display: grid; gap: 16px; }
.ca-cuerpo > * { min-width: 0; }
.ca--cargando .ca-estado-n, .ca--cargando .ca-lugar :deep(.cs-n) { opacity: .6; }
.ca-grupo { border: 0; margin: 0; padding: 0; min-width: 0; }
/* Un <legend> se dibuja ENCIMA del borde de su fieldset; flotado queda dentro de la caja. */
.ca-leyenda { float: left; width: 100%; padding: 0; }
.ca-leyenda + * { clear: both; }

/* Una lista de casillas con su número a la derecha; en tres columnas cuando caben. */
.ca-estados { display: grid; grid-template-columns: 1fr; gap: 6px; }
.ca-estado {
    display: flex; align-items: center; gap: 9px; min-height: 38px; margin: 0; padding: 7px 12px; cursor: pointer;
    border: 1px solid var(--cp-borde-campo); border-radius: 8px; background: var(--cp-superficie);
    font-size: 13.5px; font-weight: 500; color: var(--cp-tinta); transition: border-color .15s, background .15s;
}
.ca-estado:hover { border-color: var(--cp-acento); }
.ca-estado input { flex: none; width: 15px; height: 15px; margin: 0; accent-color: var(--cp-acento); cursor: pointer; }
.ca-estado-texto { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ca-estado-n { margin-left: auto; padding-left: 8px; font-size: 12.5px; font-weight: 500; color: var(--cp-tenue); }
.ca-estado--marcado { border-color: var(--cp-acento); background: var(--cp-acento-suave); box-shadow: inset 0 0 0 1px var(--cp-acento); }
.ca-estado--marcado .ca-estado-n { color: var(--cp-acento); font-weight: 600; }
.ca-estado:has(input:focus-visible) { box-shadow: 0 0 0 2px var(--cp-superficie), 0 0 0 4px var(--cp-acento); }
.ca-estado input:focus-visible { box-shadow: none !important; }
.ca-esqueleto { display: inline-block; width: 28px; height: 10px; border-radius: 5px; background: var(--cp-barra); vertical-align: middle; }

/* Distrito arriba y zona y caja debajo; en tres columnas cuando caben. */
.ca-lugar { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 14px; }
.ca-lugar .cp-campo-grupo { margin-bottom: 0; }
.ca-lugar-distrito { grid-column: 1 / -1; }

.ca-deben .ca-dias { margin-top: 10px; }
.ca-dias { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-size: 13px; color: var(--cp-tinta); }
.ca-dias label { margin: 0; font-weight: 400; }
/* .ca delante: el campo general (.cp-raiz .cp-campo) mide 100% y pesaría igual. */
.ca .ca-dias-campo { width: 68px; min-height: 32px; padding-top: 4px; padding-bottom: 4px; text-align: right; }
.ca-deben-ayuda { margin: 8px 0 0; }

@container ca (min-width: 540px) {
    .ca-estados { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
    .ca-lugar { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 14px; }
    .ca-lugar-distrito { grid-column: auto; }
}
@container ca (max-width: 339px) {
    .ca-lugar { grid-template-columns: 1fr; gap: 14px; }
}
/* En la revisión cada grupo va en su fila (18-dic): distrito, zona y caja no caben junto a los estados. */
.ca--barra .ca-cuerpo { gap: 14px; }
@media (max-width: 767px) {
    .ca-estado { min-height: 44px; }
    .ca .ca-dias-campo { min-height: 44px; }
}
</style>
