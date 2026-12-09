<template>
    <!-- #2518: ficha de artículo en pantalla completa. Cada pestaña pide sus datos al abrirse (una vez). -->
    <div class="fda">
        <div class="fda-cab">
            <div>
                <a class="fda-volver" href="/inventory/inventory_item_stock">‹ Artículos</a>
                <h4 class="fda-titulo">{{ esNuevo ? "Nuevo artículo" : form.name || "Artículo" }}</h4>
                <span v-if="!esNuevo" class="fda-codigo">{{ general.codigo }} · se maneja como {{ manejaTexto }}</span>
            </div>
            <div class="fda-acciones">
                <button v-if="!esNuevo && puedeEditar" type="button" class="fda-btn" @click="abrirIngreso">Registrar ingreso</button>
                <a v-if="!esNuevo" class="fda-btn" :href="opciones.entregas_url || '/inventory/inventory_item_stock'">Entregar a una persona</a>
                <a class="fda-btn" href="/inventory/inventory_item_stock">Cancelar</a>
                <button v-if="puedeGuardar" type="button" class="fda-btn fda-btn-pri" :disabled="guardando" @click="guardar">
                    {{ guardando ? "Guardando…" : "Guardar artículo" }}
                </button>
            </div>
        </div>

        <div class="fda-tabs">
            <button v-for="t in pestanas" :key="t.id" type="button" class="fda-tab" :class="{ activa: tab === t.id }"
                    :disabled="esNuevo && t.id !== 'general'" @click="irA(t.id)">{{ t.titulo }}</button>
        </div>

        <!-- General -->
        <div v-show="tab === 'general'" class="fda-panel">
            <div class="fda-general">
                <div class="fda-fotos-col">
                    <div class="fda-foto-principal">
                        <img v-if="fotos[0]" :src="fotos[0].url" alt="Foto principal" />
                        <span v-else class="fda-sinfoto">Sin foto</span>
                    </div>
                    <div class="fda-miniaturas">
                        <img v-for="f in fotos.slice(1, 5)" :key="f.id" :src="f.url" alt="" @click="irA('fotos')" />
                        <label v-if="!esNuevo && puedeEditar" class="fda-mas" title="Agregar fotos">
                            +<input type="file" accept="image/*" multiple hidden @change="subir" />
                        </label>
                    </div>
                    <small v-if="esNuevo" class="fda-ayuda">Guarda el artículo para agregarle fotos.</small>
                </div>
                <div class="fda-campos">
                    <label>Nombre<input v-model="form.name" class="fda-input" :disabled="!puedeGuardar" /></label>
                    <span class="fda-error" v-if="errores.name">{{ errores.name }}</span>
                    <label>Código<input :value="esNuevo ? 'Se asigna al guardar' : general.codigo" class="fda-input" disabled /></label>
                    <label>Tipo de artículo
                        <select v-model="form.inventory_item_type_id" class="fda-input" :disabled="!puedeGuardar">
                            <option :value="null">Elige un tipo</option>
                            <option v-for="t in opciones.tipos" :key="t.id" :value="t.id">{{ t.nombre }}</option>
                        </select>
                    </label>
                    <span class="fda-error" v-if="errores.inventory_item_type_id">{{ errores.inventory_item_type_id }}</span>
                    <div class="fda-label">Se maneja como
                        <div class="fda-chips">
                            <span class="fda-chip" :class="{ on: maneja === 'material' }">Material</span>
                            <span class="fda-chip" :class="{ on: maneja === 'herramienta' }">Herramienta</span>
                        </div>
                        <small class="fda-ayuda">Lo define el tipo de artículo.</small>
                    </div>
                    <label>Unidad de medida
                        <select v-model="form.unidad" class="fda-input" :disabled="!puedeGuardar">
                            <option value="pieza">Pieza</option>
                            <option value="metro">Metro</option>
                        </select>
                    </label>
                    <label>Mínimo antes de avisar<input v-model="form.middle_limit" type="number" min="0" class="fda-input" :disabled="!puedeGuardar" /></label>
                    <span class="fda-error" v-if="errores.middle_limit">{{ errores.middle_limit }}</span>
                    <label class="fda-check"><input type="checkbox" v-model="form.serial_number_enable" :disabled="!puedeGuardar" /> Tiene número de serie</label>
                    <label v-if="form.serial_number_enable">Número de serie<input v-model="form.serial_number" class="fda-input" :disabled="!puedeGuardar" /></label>
                    <span class="fda-error" v-if="errores.serial_number">{{ errores.serial_number }}</span>
                    <label class="fda-ancho">Descripción<textarea v-model="form.description" rows="3" class="fda-input" :disabled="!puedeGuardar"></textarea></label>
                </div>
            </div>
        </div>

        <!-- Fotos -->
        <div v-if="tab === 'fotos'" class="fda-panel">
            <div class="fda-barra">
                <span>{{ fotos.length }} foto(s). La primera es la principal.</span>
                <label v-if="puedeEditar" class="fda-btn fda-btn-pri">Subir fotos<input type="file" accept="image/*" multiple hidden @change="subir" /></label>
            </div>
            <div class="fda-galeria">
                <div v-for="(f, i) in fotos" :key="f.id" class="fda-galeria-item">
                    <img :src="f.url" :alt="f.nombre" />
                    <div v-if="puedeEditar" class="fda-galeria-acc">
                        <button type="button" :disabled="i === 0" title="Mover antes" @click="mover(i, -1)">‹</button>
                        <button type="button" :disabled="i === 0" title="Hacer principal" @click="mover(i, -i)">★</button>
                        <button type="button" :disabled="i === fotos.length - 1" title="Mover después" @click="mover(i, 1)">›</button>
                    </div>
                </div>
                <p v-if="!fotos.length" class="fda-vacio">Este artículo aún no tiene fotos.</p>
            </div>
        </div>

        <!-- Características -->
        <div v-if="tab === 'caracteristicas'" class="fda-panel">
            <h6>Descripción</h6>
            <p class="fda-texto">{{ form.description || "Sin descripción." }}</p>
            <div v-if="!opciones.caracteristicas" class="fda-proximamente">Próximamente: características como pares clave / valor (por ejemplo «Color: negro», «Hilos: 12»).</div>
            <template v-else>
                <!-- #2540: pares clave / valor; quitar uno borra solo ese par, el artículo no se toca. -->
                <h6>Características</h6>
                <p v-if="cargando.caracteristicas" class="fda-vacio">Cargando…</p>
                <table v-else class="fda-tabla fda-car">
                    <thead><tr><th>Característica</th><th>Valor</th><th v-if="puedeEditar"></th></tr></thead>
                    <tbody>
                        <tr v-for="(c, i) in caracteristicas" :key="c.id">
                            <template v-if="editandoCar && editandoCar.id === c.id">
                                <td><input v-model="editandoCar.clave" class="fda-input" maxlength="100" /></td>
                                <td><input v-model="editandoCar.valor" class="fda-input" maxlength="255" @keyup.enter="guardarCar" /></td>
                                <td class="fda-car-acc">
                                    <button type="button" class="fda-btn fda-btn-pri" @click="guardarCar">Guardar</button>
                                    <button type="button" class="fda-btn" @click="editandoCar = null">Cancelar</button>
                                </td>
                            </template>
                            <template v-else>
                                <td>{{ c.clave }}</td>
                                <td>{{ c.valor || "—" }}</td>
                                <td v-if="puedeEditar" class="fda-car-acc">
                                    <button type="button" class="fda-icono" :disabled="i === 0" title="Subir" @click="moverCar(i, -1)">↑</button>
                                    <button type="button" class="fda-icono" :disabled="i === caracteristicas.length - 1" title="Bajar" @click="moverCar(i, 1)">↓</button>
                                    <button type="button" class="fda-icono" title="Editar" @click="editandoCar = { id: c.id, clave: c.clave, valor: c.valor || '' }">Editar</button>
                                    <button type="button" class="fda-icono fda-quitar" title="Quitar" @click="quitarCar(c)">Quitar</button>
                                </td>
                            </template>
                        </tr>
                        <tr v-if="!caracteristicas.length"><td :colspan="puedeEditar ? 3 : 2" class="fda-vacio">Este artículo aún no tiene características.</td></tr>
                    </tbody>
                </table>
                <div v-if="puedeEditar" class="fda-car-nueva">
                    <input v-model="nuevaCar.clave" class="fda-input" maxlength="100" placeholder="Característica (por ejemplo «Color»)" />
                    <input v-model="nuevaCar.valor" class="fda-input" maxlength="255" placeholder="Valor (por ejemplo «Negro»)" @keyup.enter="agregarCar" />
                    <button type="button" class="fda-btn fda-btn-pri" :disabled="!nuevaCar.clave.trim()" @click="agregarCar">Agregar</button>
                </div>
            </template>
        </div>

        <!-- Existencias -->
        <div v-if="tab === 'existencias'" class="fda-panel">
            <p v-if="cargando.existencias" class="fda-vacio">Cargando…</p>
            <template v-else-if="existencias">
                <div class="fda-barra"><span>Total: <strong>{{ existencias.total }}</strong><template v-if="existencias.minimo"> · mínimo {{ existencias.minimo }}</template></span></div>
                <table class="fda-tabla">
                    <thead><tr><th>Almacén</th><th>Zona</th><th>Cantidad</th><th>Estado</th></tr></thead>
                    <tbody>
                        <tr v-for="(f, i) in existencias.filas" :key="i">
                            <td>{{ f.lugar }}</td><td>{{ f.zona || "—" }}</td><td>{{ f.cantidad_texto }}</td>
                            <td>
                                <span class="fda-estado">{{ f.estado }}</span>
                                <span v-if="f.bajo_minimo" class="fda-estado fda-bajo">Bajo mínimo</span>
                            </td>
                        </tr>
                        <tr v-if="!existencias.filas.length"><td colspan="4" class="fda-vacio">Sin existencias.</td></tr>
                    </tbody>
                </table>
            </template>
        </div>

        <!-- Ingresos -->
        <div v-if="tab === 'ingresos'" class="fda-panel">
            <div class="fda-barra">
                <span>Entradas a almacén</span>
                <button v-if="puedeEditar" type="button" class="fda-btn fda-btn-pri" @click="abrirIngreso">Registrar ingreso</button>
            </div>
            <p v-if="cargando.ingresos" class="fda-vacio">Cargando…</p>
            <table v-else-if="ingresos" class="fda-tabla">
                <thead><tr><th>Fecha</th><th>Proveedor</th><th>Almacén</th><th>Cantidad</th><th>Nota</th><th>Factura o nota</th></tr></thead>
                <tbody>
                    <tr v-for="r in ingresos.data" :key="r.id">
                        <td>{{ r.fecha }}</td><td>{{ r.proveedor }}</td><td>{{ r.almacen }}<template v-if="r.zona"> · {{ r.zona }}</template></td>
                        <td>{{ r.cantidad }}</td><td>{{ r.nota }}</td>
                        <td>
                            <div v-if="r.adjunto" class="fda-adjunto-archivo">
                                <i :class="iconoAdjunto(r.adjunto.mime, r.adjunto.nombre)" aria-hidden="true"></i>
                                <a :href="`/inventory/articulo/ingreso/${r.id}/adjunto`" target="_blank" rel="noopener" data-spa-skip class="fda-adjunto-nombre" :title="r.adjunto.nombre">{{ r.adjunto.nombre }}</a>
                                <span class="fda-adjunto-kb">{{ tamanoKb(r.adjunto.tamano) }}</span>
                                <template v-if="puedeEditar">
                                    <button type="button" class="fda-icono" :disabled="filaOcupada === r.id" @click="elegirAdjuntoFila(r)">Cambiar</button>
                                    <button type="button" class="fda-quitar" :disabled="filaOcupada === r.id" aria-label="Quitar archivo" title="Quitar archivo" @click="quitarAdjuntoFila(r)">✕</button>
                                </template>
                            </div>
                            <button v-else-if="puedeEditar" type="button" class="fda-icono" :disabled="filaOcupada === r.id" @click="elegirAdjuntoFila(r)"><i class="fas fa-paperclip" aria-hidden="true"></i> Adjuntar</button>
                            <span v-else class="fda-ayuda">—</span>
                        </td>
                    </tr>
                    <tr v-if="!ingresos.data.length"><td colspan="6" class="fda-vacio">Sin ingresos registrados.</td></tr>
                </tbody>
            </table>
            <input ref="archivoFila" type="file" :accept="adjuntoAccept" hidden @change="subirAdjuntoFila" />
            <div v-if="ingresos && ingresos.ultima > 1" class="fda-paginas">
                <button type="button" class="fda-btn" :disabled="ingresos.pagina <= 1" @click="cargarIngresos(ingresos.pagina - 1)">Anterior</button>
                <span>{{ ingresos.pagina }} / {{ ingresos.ultima }}</span>
                <button type="button" class="fda-btn" :disabled="ingresos.pagina >= ingresos.ultima" @click="cargarIngresos(ingresos.pagina + 1)">Siguiente</button>
            </div>
        </div>

        <!-- Proveedores y precios -->
        <div v-if="tab === 'proveedores'" class="fda-panel">
            <p v-if="cargando.proveedores" class="fda-vacio">Cargando…</p>
            <template v-else-if="proveedores">
                <h6>Precios por proveedor</h6>
                <table class="fda-tabla">
                    <thead><tr><th>Proveedor</th><th>Precio</th><th>Mayoreo</th><th>Activo</th></tr></thead>
                    <tbody>
                        <tr v-for="p in proveedores.precios" :key="p.id">
                            <td>{{ p.proveedor }}</td><td>{{ dinero(p.precio) }}</td>
                            <td><template v-if="p.precio_mayoreo !== null">{{ dinero(p.precio_mayoreo) }} desde {{ p.mayoreo_desde }}</template><template v-else>—</template></td>
                            <td>{{ p.activo ? "Sí" : "No" }}</td>
                        </tr>
                        <tr v-if="!proveedores.precios.length"><td colspan="4" class="fda-vacio">Sin precios capturados.</td></tr>
                    </tbody>
                </table>
                <h6 class="mt-3">Últimas compras</h6>
                <table class="fda-tabla">
                    <thead><tr><th>Fecha</th><th>Proveedor</th><th>Factura</th><th>Cantidad</th><th>Precio</th></tr></thead>
                    <tbody>
                        <tr v-for="c in proveedores.compras" :key="c.id">
                            <td>{{ c.fecha }}</td><td>{{ c.proveedor }}</td><td>{{ c.factura || "—" }}</td><td>{{ c.cantidad }}</td><td>{{ dinero(c.precio) }}</td>
                        </tr>
                        <tr v-if="!proveedores.compras.length"><td colspan="5" class="fda-vacio">Sin compras registradas.</td></tr>
                    </tbody>
                </table>
            </template>
        </div>

        <!-- Registrar ingreso -->
        <div v-if="ingreso" class="fda-velo" @click.self="ingreso = null">
            <div class="fda-dialogo">
                <h5>Registrar ingreso</h5>
                <div class="fda-campos">
                    <label>Almacén
                        <select v-model="ingreso.inventory_store_id" class="fda-input" @change="cargarZonas">
                            <option :value="null">Elige el almacén</option>
                            <option v-for="a in opciones.almacenes" :key="a.id" :value="a.id">{{ a.nombre }}</option>
                        </select>
                    </label>
                    <label>Proveedor
                        <select v-model="ingreso.supplier_id" class="fda-input">
                            <option :value="null">Sin proveedor</option>
                            <option v-for="p in opciones.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                        </select>
                    </label>
                    <label>Fecha<input v-model="ingreso.fecha" type="date" class="fda-input" /></label>
                    <div class="fda-ancho fda-adjunto" :class="{ 'fda-arrastrando': arrastrando }"
                         @dragover.prevent="arrastrando = true" @dragleave.prevent="arrastrando = false" @drop.prevent="soltarAdjunto">
                        <span class="fda-label">Factura o nota <span class="fda-opcional">(opcional)</span></span>
                        <div class="fda-adjunto-fila">
                            <input v-model="ingreso.nota" class="fda-input" maxlength="255" placeholder="Folio o número de factura" aria-label="Folio o número de factura" />
                            <button type="button" class="fda-btn fda-adjunto-btn" @click="$refs.archivoIngreso.click()">
                                <i class="fas fa-paperclip" aria-hidden="true"></i> {{ ingreso.archivo ? "Cambiar archivo" : "Adjuntar archivo" }}
                            </button>
                            <input ref="archivoIngreso" type="file" :accept="adjuntoAccept" hidden @change="elegirAdjunto" />
                        </div>
                        <span class="fda-ayuda">PDF, JPG o PNG, hasta 10 MB. También puedes arrastrar el archivo aquí.</span>
                        <div v-if="ingreso.archivo" class="fda-adjunto-archivo">
                            <i :class="iconoAdjunto(ingreso.archivo.type, ingreso.archivo.name)" aria-hidden="true"></i>
                            <span class="fda-adjunto-nombre" :title="ingreso.archivo.name">{{ ingreso.archivo.name }}</span>
                            <span class="fda-adjunto-kb">{{ tamanoKb(ingreso.archivo.size) }}</span>
                            <button type="button" class="fda-quitar" aria-label="Quitar archivo" title="Quitar archivo" @click="ingreso.archivo = null">✕</button>
                        </div>
                        <span class="fda-error" v-if="errorArchivo">{{ errorArchivo }}</span>
                    </div>
                </div>
                <table class="fda-tabla mt-2">
                    <thead><tr><th>Artículo</th><th>Zona</th><th>Cantidad</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="(r, i) in ingreso.renglones" :key="i">
                            <td>
                                <select v-model="r.inventory_item_id" class="fda-input">
                                    <option v-for="a in articulosIngreso" :key="a.id" :value="a.id">{{ a.nombre }}</option>
                                </select>
                            </td>
                            <td>
                                <select v-model="r.store_zone_id" class="fda-input">
                                    <option :value="null">Sin zona</option>
                                    <option v-for="z in zonas" :key="z.id" :value="z.id">{{ z.nombre }}</option>
                                </select>
                            </td>
                            <td><input v-model.number="r.quantity" type="number" min="1" step="1" class="fda-input fda-num" /></td>
                            <td><button type="button" class="fda-quitar" :disabled="ingreso.renglones.length === 1" @click="ingreso.renglones.splice(i, 1)">✕</button></td>
                        </tr>
                    </tbody>
                </table>
                <div class="fda-barra">
                    <span class="fda-agregar">
                        <input v-model="busqueda" class="fda-input" placeholder="Buscar otro artículo…" @keydown.enter.prevent="buscarArticulo" />
                        <button type="button" class="fda-btn" @click="buscarArticulo">Agregar artículo</button>
                    </span>
                </div>
                <ul v-if="resultados.length" class="fda-resultados">
                    <li v-for="a in resultados" :key="a.id" @click="agregarRenglon(a)">{{ a.nombre }} <small>{{ a.codigo }}</small></li>
                </ul>
                <p class="fda-error" v-if="errorIngreso">{{ errorIngreso }}</p>
                <div class="fda-acciones fda-pie">
                    <button type="button" class="fda-btn" @click="ingreso = null">Cancelar</button>
                    <button type="button" class="fda-btn fda-btn-pri" :disabled="guardando" @click="guardarIngreso">Registrar</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import Swal from "sweetalert2";
import { ADJUNTO_ACCEPT, errorAdjunto, iconoAdjunto, tamanoKb } from "./helper/adjuntoIngreso.js";

const PESTANAS = [
    { id: "general", titulo: "General" },
    { id: "fotos", titulo: "Fotos" },
    { id: "caracteristicas", titulo: "Características" },
    { id: "existencias", titulo: "Existencias" },
    { id: "ingresos", titulo: "Ingresos" },
    { id: "proveedores", titulo: "Proveedores y precios" },
];

export default {
    name: "FichaArticulo",
    props: { articulo_id: { type: Number, default: 0 } },
    data() {
        return {
            pestanas: PESTANAS,
            tab: "general",
            opciones: { tipos: [], almacenes: [], proveedores: [], puede_editar: false, puede_crear: false },
            general: {},
            form: { name: "", inventory_item_type_id: null, unidad: "pieza", description: "", middle_limit: 1, serial_number_enable: false, serial_number: "" },
            fotos: [],
            existencias: null,
            ingresos: null,
            proveedores: null,
            caracteristicas: [],
            caracteristicasCargadas: false,
            nuevaCar: { clave: "", valor: "" },
            editandoCar: null,
            cargando: { existencias: false, ingresos: false, proveedores: false, caracteristicas: false },
            errores: {},
            guardando: false,
            ingreso: null,
            zonas: [],
            articulosIngreso: [],
            busqueda: "",
            resultados: [],
            errorIngreso: "",
            errorArchivo: "",
            arrastrando: false,
            filaAdjunto: null,
            filaOcupada: null,
            adjuntoAccept: ADJUNTO_ACCEPT,
        };
    },
    computed: {
        esNuevo() { return !this.articulo_id; },
        puedeEditar() { return !!this.opciones.puede_editar; },
        puedeGuardar() { return this.esNuevo ? !!this.opciones.puede_crear : this.puedeEditar; },
        maneja() {
            const t = this.opciones.tipos.find((x) => x.id === this.form.inventory_item_type_id);
            return t ? t.maneja : null;
        },
        manejaTexto() { return this.maneja === "herramienta" ? "herramienta" : "material"; },
    },
    async mounted() {
        const pedidos = [axios.get("/inventory/articulo/opciones")];
        if (!this.esNuevo) pedidos.push(axios.get(`/inventory/articulo/${this.articulo_id}/general`));
        const [op, gen] = await Promise.all(pedidos);
        this.opciones = op.data;
        if (gen) this.cargarGeneral(gen.data);
        const inicial = new URLSearchParams(window.location.search).get("pestana");
        if (inicial && PESTANAS.some((p) => p.id === inicial)) this.irA(inicial);
    },
    methods: {
        cargarGeneral(g) {
            this.general = g;
            this.fotos = g.fotos || [];
            this.form = {
                name: g.name, inventory_item_type_id: g.inventory_item_type_id, unidad: g.unidad, description: g.description || "",
                middle_limit: g.middle_limit ?? 0, serial_number_enable: g.serial_number_enable, serial_number: g.serial_number || "",
            };
        },
        irA(id) {
            if (this.esNuevo && id !== "general") return;
            this.tab = id;
            if (id === "existencias" && !this.existencias) this.cargar("existencias");
            if (id === "ingresos" && !this.ingresos) this.cargarIngresos(1);
            if (id === "proveedores" && !this.proveedores) this.cargar("proveedores");
            if (id === "caracteristicas" && this.opciones.caracteristicas && !this.caracteristicasCargadas) this.cargarCaracteristicas();
        },
        // #2540 — características (pares clave / valor). Cada acción devuelve la lista completa ya ordenada.
        async cargarCaracteristicas() {
            this.cargando.caracteristicas = true;
            try {
                this.caracteristicas = (await axios.get(`/inventory/articulo/${this.articulo_id}/caracteristicas`)).data;
                this.caracteristicasCargadas = true;
            } catch (e) { Swal.fire("Error", this.errorDe(e), "error"); }
            finally { this.cargando.caracteristicas = false; }
        },
        async accionCar(url, datos) {
            try { this.caracteristicas = (await axios.post(`/inventory/articulo/${this.articulo_id}/caracteristicas${url}`, datos)).data; return true; }
            catch (e) { Swal.fire("Error", this.errorDe(e), "error"); return false; }
        },
        async agregarCar() {
            if (!this.nuevaCar.clave.trim()) return;
            if (await this.accionCar("/agregar", this.nuevaCar)) this.nuevaCar = { clave: "", valor: "" };
        },
        async guardarCar() {
            const c = this.editandoCar;
            if (await this.accionCar(`/${c.id}/guardar`, { clave: c.clave, valor: c.valor })) this.editandoCar = null;
        },
        async quitarCar(c) {
            const r = await Swal.fire({ icon: "question", title: `¿Quitar «${c.clave}»?`, text: "Solo se quita esta característica; el artículo no cambia.", showCancelButton: true, confirmButtonText: "Quitar", cancelButtonText: "Cancelar", confirmButtonColor: "#1E88E5" });
            if (r.isConfirmed) await this.accionCar(`/${c.id}/quitar`, {});
        },
        async moverCar(i, delta) {
            const lista = this.caracteristicas.slice();
            const [c] = lista.splice(i, 1);
            lista.splice(i + delta, 0, c);
            this.caracteristicas = lista;
            await this.accionCar("/ordenar", { ids: lista.map((x) => x.id) });
        },
        async cargar(que) {
            this.cargando[que] = true;
            try { this[que] = (await axios.get(`/inventory/articulo/${this.articulo_id}/${que}`)).data; }
            finally { this.cargando[que] = false; }
        },
        async cargarIngresos(pagina) {
            this.cargando.ingresos = true;
            try { this.ingresos = (await axios.get(`/inventory/articulo/${this.articulo_id}/ingresos`, { params: { page: pagina } })).data; }
            finally { this.cargando.ingresos = false; }
        },
        errorDe(e) {
            const d = e.response?.data;
            if (d?.errors) return Object.values(d.errors)[0][0];
            return d?.message || "Ocurrió un error al guardar.";
        },
        async guardar() {
            this.guardando = true;
            this.errores = {};
            try {
                const url = this.esNuevo ? "/inventory/articulo/guardar" : `/inventory/articulo/${this.articulo_id}/guardar`;
                const { data } = await axios.post(url, this.form);
                if (this.esNuevo) {
                    window.location.href = `/inventory/articulo/${data.id}`;
                    return;
                }
                Swal.fire({ icon: "success", title: data.message, timer: 1200, showConfirmButton: false });
            } catch (e) {
                if (e.response?.status === 422) {
                    Object.entries(e.response.data.errors || {}).forEach(([k, v]) => { this.errores[k] = v[0]; });
                    this.tab = "general";
                } else {
                    Swal.fire("Error", this.errorDe(e), "error");
                }
            } finally {
                this.guardando = false;
            }
        },
        async subir(ev) {
            const archivos = Array.from(ev.target.files || []);
            ev.target.value = "";
            if (!archivos.length) return;
            const fd = new FormData();
            archivos.forEach((f) => fd.append("files[]", f));
            try { this.fotos = (await axios.post(`/inventory/articulo/${this.articulo_id}/fotos/subir`, fd)).data; }
            catch (e) { Swal.fire("Error", this.errorDe(e), "error"); }
        },
        async mover(i, delta) {
            const lista = this.fotos.slice();
            const [f] = lista.splice(i, 1);
            lista.splice(i + delta, 0, f);
            this.fotos = lista;
            try { this.fotos = (await axios.post(`/inventory/articulo/${this.articulo_id}/fotos/ordenar`, { ids: lista.map((x) => x.id) })).data; }
            catch (e) { Swal.fire("Error", this.errorDe(e), "error"); }
        },
        iconoAdjunto,
        tamanoKb,
        ponerAdjunto(archivo) {
            this.arrastrando = false;
            if (!archivo) return;
            this.errorArchivo = errorAdjunto(archivo);
            if (!this.errorArchivo) this.ingreso.archivo = archivo;
        },
        elegirAdjunto(e) {
            this.ponerAdjunto(e.target.files[0]);
            e.target.value = "";
        },
        soltarAdjunto(e) {
            this.ponerAdjunto(e.dataTransfer?.files?.[0]);
        },
        elegirAdjuntoFila(r) {
            this.filaAdjunto = r;
            this.$refs.archivoFila.click();
        },
        async subirAdjuntoFila(e) {
            const archivo = e.target.files[0];
            e.target.value = "";
            const r = this.filaAdjunto;
            if (!archivo || !r) return;
            const error = errorAdjunto(archivo);
            if (error) { Swal.fire("Archivo no válido", error, "warning"); return; }
            const fd = new FormData();
            fd.append("archivo", archivo);
            this.filaOcupada = r.id;
            try { r.adjunto = (await axios.post(`/inventory/articulo/ingreso/${r.id}/adjunto/cambiar`, fd)).data.adjunto; }
            catch (err) { Swal.fire("Error", this.errorDe(err), "error"); }
            finally { this.filaOcupada = null; }
        },
        async quitarAdjuntoFila(r) {
            const ok = await Swal.fire({ icon: "question", title: "¿Quitar el archivo de este ingreso?", text: "Queda registrado en la bitácora.", showCancelButton: true, confirmButtonText: "Quitar", cancelButtonText: "Cancelar" });
            if (!ok.isConfirmed) return;
            this.filaOcupada = r.id;
            try { await axios.post(`/inventory/articulo/ingreso/${r.id}/adjunto/quitar`); r.adjunto = null; }
            catch (err) { Swal.fire("Error", this.errorDe(err), "error"); }
            finally { this.filaOcupada = null; }
        },
        abrirIngreso() {
            this.errorIngreso = "";
            this.errorArchivo = "";
            this.arrastrando = false;
            this.resultados = [];
            this.busqueda = "";
            this.zonas = [];
            this.articulosIngreso = [{ id: this.articulo_id, nombre: this.form.name }];
            this.ingreso = {
                inventory_store_id: null, supplier_id: null, fecha: new Date().toISOString().slice(0, 10), nota: "", archivo: null,
                renglones: [{ inventory_item_id: this.articulo_id, store_zone_id: null, quantity: 1 }],
            };
        },
        async cargarZonas() {
            this.zonas = [];
            this.ingreso.renglones.forEach((r) => { r.store_zone_id = null; });
            if (!this.ingreso.inventory_store_id) return;
            this.zonas = (await axios.get(`/inventory/articulo/zonas/${this.ingreso.inventory_store_id}`)).data;
        },
        async buscarArticulo() {
            const q = this.busqueda.trim();
            if (!q) return;
            const { data } = await axios.get("/inventory/inventory_item_stock/catalogo", { params: { q } });
            this.resultados = (data.data || []).slice(0, 10);
        },
        agregarRenglon(a) {
            if (!this.articulosIngreso.some((x) => x.id === a.id)) this.articulosIngreso.push({ id: a.id, nombre: a.nombre });
            this.ingreso.renglones.push({ inventory_item_id: a.id, store_zone_id: null, quantity: 1 });
            this.resultados = [];
            this.busqueda = "";
        },
        async guardarIngreso() {
            this.errorIngreso = "";
            this.errorArchivo = "";
            this.guardando = true;
            try {
                const { archivo, ...datos } = this.ingreso;
                let cuerpo = datos;
                if (archivo) {
                    // #2605: con archivo va como multipart; los renglones viajan como JSON.
                    cuerpo = new FormData();
                    Object.entries(datos).forEach(([k, v]) => {
                        if (k === "renglones") cuerpo.append(k, JSON.stringify(v));
                        else if (v !== null && v !== undefined) cuerpo.append(k, v);
                    });
                    cuerpo.append("archivo", archivo);
                }
                const { data } = await axios.post("/inventory/articulo/ingreso", cuerpo);
                this.ingreso = null;
                this.existencias = null;
                Swal.fire({ icon: "success", title: data.message, timer: 1400, showConfirmButton: false });
                this.cargarIngresos(1);
                if (this.tab === "existencias") this.cargar("existencias");
            } catch (e) {
                const errArchivo = e.response?.data?.errors?.archivo?.[0];
                if (errArchivo) this.errorArchivo = errArchivo;
                else if (e.response?.status === 413) this.errorArchivo = "El archivo pasa de 10 MB.";
                else this.errorIngreso = this.errorDe(e);
            } finally {
                this.guardando = false;
            }
        },
        dinero(v) {
            return v === null || v === undefined ? "—" : "$" + Number(v).toLocaleString("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
    },
};
</script>

<style scoped>
.fda { padding: 12px 16px; color: #1f2933; }
.fda-cab { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px; border-bottom: 2px solid #1e88e5; padding-bottom: 10px; }
.fda-volver { color: #1e88e5; font-size: 13px; text-decoration: none; }
.fda-titulo { margin: 2px 0; font-weight: 600; }
.fda-codigo { color: #607080; font-size: 13px; }
.fda-acciones { display: flex; flex-wrap: wrap; gap: 8px; }
.fda-btn { border: 1px solid #1e88e5; background: #fff; color: #1e88e5; border-radius: 4px; padding: 6px 12px; font-size: 14px; cursor: pointer; text-decoration: none; display: inline-block; }
.fda-btn:hover { background: #e3f2fd; }
.fda-btn-pri { background: #1e88e5; color: #fff; }
.fda-btn-pri:hover { background: #1976d2; }
.fda-btn:disabled { opacity: .5; cursor: default; }
.fda-tabs { display: flex; flex-wrap: wrap; gap: 2px; border-bottom: 1px solid #d6dde4; margin: 12px 0; }
.fda-tab { border: 0; background: none; padding: 8px 14px; color: #52606d; border-bottom: 3px solid transparent; cursor: pointer; }
.fda-tab.activa { color: #1e88e5; border-bottom-color: #1e88e5; font-weight: 600; }
.fda-tab:disabled { color: #b0bac4; cursor: default; }
.fda-panel { background: #fff; border: 1px solid #e1e7ec; border-radius: 4px; padding: 14px; }
.fda-general { display: flex; flex-wrap: wrap; gap: 20px; }
.fda-fotos-col { width: 240px; }
.fda-foto-principal { width: 240px; height: 200px; border: 1px solid #e1e7ec; border-radius: 4px; display: flex; align-items: center; justify-content: center; overflow: hidden; background: #f5f8fa; }
.fda-foto-principal img { max-width: 100%; max-height: 100%; object-fit: contain; }
.fda-sinfoto { color: #9aa5b1; }
.fda-miniaturas { display: flex; gap: 6px; margin-top: 6px; }
.fda-miniaturas img, .fda-mas { width: 52px; height: 52px; border: 1px solid #e1e7ec; border-radius: 4px; object-fit: cover; cursor: pointer; }
.fda-mas { display: flex; align-items: center; justify-content: center; font-size: 24px; color: #1e88e5; margin: 0; }
.fda-campos { flex: 1; min-width: 280px; display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px 16px; align-items: start; }
.fda-campos label, .fda-label { display: flex; flex-direction: column; font-size: 13px; color: #52606d; margin: 0; }
.fda-ancho { grid-column: 1 / -1; }
.fda-check { flex-direction: row !important; align-items: center; gap: 6px; }
.fda-input { border: 1px solid #cbd2d9; border-radius: 4px; padding: 6px 8px; font-size: 14px; color: #1f2933; margin-top: 3px; width: 100%; }
.fda-input:focus { outline: none; border-color: #1e88e5; }
.fda-num { width: 90px; }
.fda-chips { display: flex; gap: 6px; margin-top: 4px; }
.fda-chip { border: 1px solid #cbd2d9; border-radius: 14px; padding: 3px 12px; color: #9aa5b1; }
.fda-chip.on { border-color: #1e88e5; background: #1e88e5; color: #fff; }
.fda-ayuda { color: #7b8794; font-size: 12px; }
.fda-error { color: #d32f2f; font-size: 12px; }
.fda-barra { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; }
.fda-galeria { display: flex; flex-wrap: wrap; gap: 12px; }
.fda-galeria-item { width: 160px; border: 1px solid #e1e7ec; border-radius: 4px; overflow: hidden; }
.fda-galeria-item img { width: 160px; height: 130px; object-fit: cover; display: block; }
.fda-galeria-acc { display: flex; justify-content: space-between; padding: 4px; }
.fda-galeria-acc button, .fda-quitar { border: 0; background: none; color: #1e88e5; cursor: pointer; font-size: 15px; }
.fda-galeria-acc button:disabled { color: #cbd2d9; }
.fda-quitar { color: #d32f2f !important; }
.fda-texto { white-space: pre-line; }
.fda-proximamente { border: 1px dashed #1e88e5; border-radius: 4px; padding: 14px; color: #1e88e5; background: #f3f9fe; }
.fda-car td { vertical-align: middle; }
.fda-car-acc { white-space: nowrap; text-align: right; }
.fda-icono { border: 0; background: none; color: #1e88e5; cursor: pointer; font-size: 13px; padding: 2px 6px; }
.fda-icono:disabled { color: #cbd2d9; cursor: default; }
.fda-car-nueva { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 10px; }
.fda-car-nueva .fda-input { flex: 1; min-width: 180px; margin-top: 0; }
.fda-tabla { width: 100%; border-collapse: collapse; font-size: 14px; }
.fda-tabla th { text-align: left; color: #52606d; font-weight: 600; border-bottom: 2px solid #e1e7ec; padding: 6px; }
.fda-tabla td { border-bottom: 1px solid #eef1f4; padding: 6px; vertical-align: middle; }
.fda-estado { display: inline-block; border-radius: 10px; padding: 1px 8px; font-size: 12px; background: #e3f2fd; color: #1565c0; margin-right: 4px; }
.fda-bajo { background: #fdecea; color: #c62828; }
.fda-vacio { color: #9aa5b1; text-align: center; }
.fda-paginas { display: flex; gap: 8px; align-items: center; justify-content: flex-end; margin-top: 8px; }
.fda-velo { position: fixed; inset: 0; background: rgba(15, 23, 42, .45); z-index: 1050; display: flex; align-items: flex-start; justify-content: center; padding-top: 6vh; }
.fda-dialogo { background: #fff; border-radius: 6px; border-top: 4px solid #1e88e5; padding: 16px; width: min(760px, 94vw); max-height: 88vh; overflow: auto; }
.fda-agregar { display: flex; gap: 6px; flex: 1; }
.fda-resultados { list-style: none; padding: 0; margin: 0 0 8px; border: 1px solid #e1e7ec; border-radius: 4px; }
.fda-resultados li { padding: 6px 10px; cursor: pointer; }
.fda-resultados li:hover { background: #e3f2fd; }
.fda-pie { justify-content: flex-end; margin-top: 10px; }
/* #2605 — «Factura o nota» con archivo adjunto */
.fda-adjunto { display: flex; flex-direction: column; gap: 3px; border-radius: 4px; }
.fda-arrastrando { outline: 2px dashed #1e88e5; outline-offset: 4px; }
.fda-opcional { color: #9aa5b1; }
.fda-adjunto-fila { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.fda-adjunto-fila .fda-input { flex: 1 1 220px; margin-top: 0; }
.fda-adjunto-btn { white-space: nowrap; }
.fda-adjunto-archivo { display: flex; align-items: center; gap: 8px; background: rgba(30, 136, 229, .12); border-radius: 4px; padding: 5px 8px; font-size: 13px; min-width: 0; }
.fda-adjunto-archivo > i { color: #1e88e5; font-size: 16px; }
.fda-adjunto-nombre { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: inherit; }
a.fda-adjunto-nombre { color: #1e88e5; }
.fda-adjunto-kb { color: #7b8794; white-space: nowrap; }
.fda-adjunto-archivo .fda-quitar { font-size: 14px; padding: 0 4px; }
/* Tema oscuro (#2576) */
[data-layout-mode=dark] .fda { color: #ced4da; }
[data-layout-mode=dark] .fda-codigo, [data-layout-mode=dark] .fda-ayuda, [data-layout-mode=dark] .fda-sinfoto, [data-layout-mode=dark] .fda-vacio { color: #8c95a3; }
[data-layout-mode=dark] .fda-tab, [data-layout-mode=dark] .fda-campos label, [data-layout-mode=dark] .fda-label, [data-layout-mode=dark] .fda-tabla th { color: #adb5bd; }
[data-layout-mode=dark] .fda-tab:disabled { color: #5c6470; }
[data-layout-mode=dark] .fda-tabs { border-color: #3a3d50; }
[data-layout-mode=dark] .fda-panel, [data-layout-mode=dark] .fda-dialogo { background: #2a2d3e; border-color: #3a3d50; }
[data-layout-mode=dark] .fda-btn { background: transparent; }
[data-layout-mode=dark] .fda-btn:hover, [data-layout-mode=dark] .fda-resultados li:hover { background: #1f3550; }
[data-layout-mode=dark] .fda-btn-pri { background: #1e88e5; }
[data-layout-mode=dark] .fda-btn-pri:hover { background: #1976d2; }
[data-layout-mode=dark] .fda-input { background: #232637; border-color: #3a3d50; color: #ced4da; }
[data-layout-mode=dark] .fda-input:focus { border-color: #1e88e5; }
[data-layout-mode=dark] .fda-foto-principal { background: #232637; border-color: #3a3d50; }
[data-layout-mode=dark] .fda-miniaturas img, [data-layout-mode=dark] .fda-mas, [data-layout-mode=dark] .fda-galeria-item, [data-layout-mode=dark] .fda-resultados { border-color: #3a3d50; }
[data-layout-mode=dark] .fda-chip { border-color: #3a3d50; color: #8c95a3; }
[data-layout-mode=dark] .fda-chip.on { border-color: #1e88e5; color: #fff; }
[data-layout-mode=dark] .fda-tabla th { border-color: #3a3d50; }
[data-layout-mode=dark] .fda-tabla td { border-color: #33364a; }
[data-layout-mode=dark] .fda-proximamente { background: #1c2a3d; }
[data-layout-mode=dark] .fda-estado { background: #1f3550; color: #90caf9; }
[data-layout-mode=dark] .fda-bajo { background: #43201e; color: #f0a39e; }
[data-layout-mode=dark] .fda-opcional, [data-layout-mode=dark] .fda-adjunto-kb { color: #8c95a3; }
/* #2623: app.css pinta de blanco todo <span> en oscuro con `[data-layout-mode=dark] span:not(…14 :not…) { color:#FFF !important }`
   (especificidad 0,15,1). El :not(#fda-sin-id) suma un id (1,x,x) para ganarle sin listar clases. */
[data-layout-mode=dark] .fda-ayuda:not(#fda-sin-id), [data-layout-mode=dark] .fda-opcional:not(#fda-sin-id), [data-layout-mode=dark] .fda-adjunto-kb:not(#fda-sin-id) { color: #8c95a3 !important; }
[data-layout-mode=dark] .fda-adjunto-archivo { background: rgba(30, 136, 229, .18); }
[data-layout-mode=dark] a.fda-adjunto-nombre, [data-layout-mode=dark] .fda-adjunto-archivo > i { color: #64b5f6; }
[data-layout-mode=dark] .fda-galeria-acc button:disabled, [data-layout-mode=dark] .fda-icono:disabled { color: #5c6470; }
</style>
