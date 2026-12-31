<template>
    <div class="cat-art">
        <div class="cat-card cat-barra">
            <div class="cat-fila">
                <input
                    v-model="q"
                    type="search"
                    class="cat-buscar"
                    placeholder="Buscar por nombre, código o tipo"
                    @input="buscarConEspera"
                />
                <div class="cat-vista" role="group" aria-label="Vista del catálogo">
                    <button type="button" class="cat-vista-btn" :class="{ activo: modoVista === 'cuadro' }" aria-label="Vista de cuadro" :aria-pressed="modoVista === 'cuadro'" @click="cambiarVista('cuadro')">
                        <i class="fas fa-th-large"></i> Cuadro
                    </button>
                    <button type="button" class="cat-vista-btn" :class="{ activo: modoVista === 'lista' }" aria-label="Vista de lista" :aria-pressed="modoVista === 'lista'" @click="cambiarVista('lista')">
                        <i class="fas fa-list"></i> Lista
                    </button>
                </div>
                <button type="button" class="cat-btn" @click="$emit('ver-lista')">Ver como lista</button>
            </div>
            <div class="cat-chips">
                <button
                    v-for="c in chips"
                    :key="c.id"
                    type="button"
                    class="cat-chip"
                    :class="{ activo: chip === c.id && !almacenId }"
                    @click="elegirChip(c.id)"
                >
                    {{ c.texto }}
                </button>
                <select v-model="almacenId" class="cat-chip cat-select" :class="{ activo: !!almacenId }" @change="recargar">
                    <option value="">Almacén: todos</option>
                    <option v-for="a in almacenes" :key="a.id" :value="a.id">{{ a.name }}</option>
                </select>
                <button type="button" class="cat-chip" @click="masFiltros = !masFiltros">Más filtros</button>
            </div>
            <div v-if="masFiltros" class="cat-fila cat-mas">
                <select v-model="tipoId" class="cat-select" @change="recargar">
                    <option value="">Tipo de artículo: todos</option>
                    <option v-for="t in tipos" :key="t.id" :value="t.id">{{ t.name }}</option>
                </select>
                <select v-model="userId" class="cat-select" @change="recargar">
                    <option value="">Asignado a: nadie en particular</option>
                    <option v-for="u in usuarios" :key="u.id" :value="u.id">{{ u.name }}</option>
                </select>
            </div>
        </div>

        <div v-if="cargando && !items.length" class="cat-vacio">Cargando artículos…</div>
        <div v-else-if="error && !items.length" class="cat-vacio cat-error">
            <div>No se pudo cargar el catálogo.</div>
            <button type="button" class="cat-btn primario" @click="cargar(1)">Reintentar</button>
        </div>
        <div v-else-if="!items.length" class="cat-vacio">No hay artículos con esos filtros.</div>
        <div v-else-if="modoVista === 'lista'" class="cat-card cat-lista">
            <div v-for="i in items" :key="i.id" class="cat-lista-fila" @click="abrir(i.id)">
                <div class="cat-foto cat-mini">
                    <img v-if="i.foto" :src="i.foto" :alt="i.nombre" loading="lazy" />
                    <i v-else :class="i.clase === 'herramienta' ? 'fas fa-tools' : 'fas fa-box'"></i>
                </div>
                <div class="cat-lista-txt">
                    <div class="cat-lista-nombre">{{ i.nombre }}</div>
                    <div class="cat-sec">{{ i.unidad }} · {{ i.existencia_texto }}</div>
                </div>
                <span class="cat-pill" :class="'est-' + i.estado">{{ etiqueta[i.estado] }}</span>
            </div>
        </div>
        <div v-else class="cat-grid">
            <div v-for="i in items" :key="i.id" class="cat-card cat-item" @click="abrir(i.id)">
                <div class="cat-foto">
                    <img v-if="i.foto" :src="i.foto" :alt="i.nombre" loading="lazy" />
                    <i v-else :class="i.clase === 'herramienta' ? 'fas fa-tools' : 'fas fa-box'"></i>
                </div>
                <div class="cat-nombre">{{ i.nombre }}</div>
                <div class="cat-sec">{{ i.unidad }} · {{ i.existencia_texto }}</div>
                <div class="cat-pie">
                    <span class="cat-pill" :class="'est-' + i.estado">{{ etiqueta[i.estado] }}</span>
                </div>
            </div>
        </div>

        <div v-if="error && items.length" class="cat-mas-btn cat-error">
            No se pudo cargar el catálogo.
            <button type="button" class="cat-btn primario" @click="cargar(pagina + 1)">Reintentar</button>
        </div>
        <div v-else-if="pagina < ultima" class="cat-mas-btn">
            <button type="button" class="cat-btn" :disabled="cargando" @click="cargar(pagina + 1)">
                Mostrar más ({{ items.length }} de {{ total }})
            </button>
        </div>

        <div v-if="ficha" class="cat-modal" @click.self="ficha = null">
            <div class="cat-card cat-ficha">
                <button type="button" class="cat-cerrar" @click="ficha = null" aria-label="Cerrar">×</button>
                <div class="cat-ficha-top">
                    <div class="cat-foto cat-foto-grande">
                        <img v-if="ficha.foto" :src="ficha.foto" :alt="ficha.nombre" />
                        <i v-else :class="ficha.clase === 'herramienta' ? 'fas fa-tools' : 'fas fa-box'"></i>
                    </div>
                    <div>
                        <h5 class="cat-titulo">{{ ficha.nombre }}</h5>
                        <div class="cat-sec">Código {{ ficha.codigo }} · {{ ficha.tipo }} · {{ ficha.unidad }}</div>
                        <p class="cat-desc">{{ ficha.descripcion || 'Sin descripción.' }}</p>
                        <div class="cat-datos">
                            <div class="cat-dato"><small>Existencia total</small><b>{{ ficha.existencia_texto }}</b>
                                <span class="cat-pill" :class="'est-' + ficha.estado">{{ etiqueta[ficha.estado] }}</span></div>
                            <div class="cat-dato"><small>Mínimo / máximo</small><b>{{ ficha.minimo ?? '—' }} / {{ ficha.maximo ?? '—' }}</b></div>
                        </div>
                    </div>
                </div>
                <div class="cat-desglose">
                    <div>
                        <small>Por almacén</small>
                        <div v-for="(a, k) in ficha.almacenes" :key="'a' + k" class="cat-linea"><span>{{ a.nombre }}</span><b>{{ a.existencia }}</b></div>
                        <div v-if="!ficha.almacenes.length" class="cat-sec">Sin existencia en almacenes.</div>
                    </div>
                    <div>
                        <small>En custodia de técnicos</small>
                        <div v-for="(a, k) in ficha.custodia" :key="'c' + k" class="cat-linea"><span>{{ a.nombre }}</span><b>{{ a.existencia }}</b></div>
                        <div v-if="!ficha.custodia.length" class="cat-sec">Ninguna.</div>
                    </div>
                </div>
                <div class="cat-acciones">
                    <button type="button" class="cat-btn primario" @click="movimiento">Realizar movimiento</button>
                    <a v-if="ficha.puede_editar" class="cat-btn" :href="fichaCompleta ? `/inventory/articulo/${ficha.id}` : '/inventory/inventory_item'">Editar</a>
                    <a class="cat-btn" href="/inventory/inventory_movement">Historial</a>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
const CLAVE_VISTA = "inventario.catalogo.vista";

function leerVista() {
    try {
        return localStorage.getItem(CLAVE_VISTA) === "lista" ? "lista" : "cuadro";
    } catch (e) {
        return "cuadro";
    }
}

export default {
    name: "CatalogoArticulos",
    props: { fichaCompleta: { type: Boolean, default: false } }, // #2518
    emits: ["ver-lista", "movimiento"],
    data() {
        return {
            q: "", chip: "todos", almacenId: "", tipoId: "", userId: "", masFiltros: false,
            items: [], pagina: 1, ultima: 1, total: 0, cargando: false, error: false, ficha: null, espera: null, peticion: 0,
            almacenes: [], tipos: [], usuarios: [],
            modoVista: leerVista(), // #2573: preferencia local, nunca en la URL
            chips: [
                { id: "todos", texto: "Todos" },
                { id: "material", texto: "Material" },
                { id: "herramienta", texto: "Herramienta" },
                { id: "bajo_minimo", texto: "Bajo mínimo" },
            ],
            etiqueta: { disponible: "En existencia", bajo: "Por agotarse", agotado: "Agotado" },
        };
    },
    mounted() {
        this.cargar(1);
        axios.get("/inventory/inventory_store/get-all").then((r) => (this.almacenes = r.data || [])).catch(() => {});
    },
    methods: {
        params(page) {
            return {
                q: this.q, chip: this.chip, tipo_id: this.tipoId || undefined,
                almacen_id: this.almacenId || undefined, user_id: this.userId || undefined, page,
            };
        },
        async cargar(page) {
            const n = ++this.peticion;
            this.cargando = true;
            this.error = false;
            try {
                const { data } = await axios.get("/inventory/inventory_item_stock/catalogo", { params: this.params(page) });
                if (n !== this.peticion) return;
                this.items = page === 1 ? data.data : this.items.concat(data.data);
                if (data.tipos) { this.tipos = data.tipos; this.usuarios = data.usuarios; }
                this.pagina = data.pagina; this.ultima = data.ultima; this.total = data.total;
            } catch (e) {
                // Un fallo del servidor no es «sin resultados»: se avisa y se ofrece reintentar (#2527).
                if (n !== this.peticion) return;
                this.error = true;
                if (page === 1) this.items = [];
            } finally {
                if (n === this.peticion) this.cargando = false;
            }
        },
        recargar() { this.cargar(1); },
        buscarConEspera() {
            clearTimeout(this.espera);
            this.espera = setTimeout(() => this.cargar(1), 350);
        },
        elegirChip(id) { this.chip = id; this.almacenId = ""; this.cargar(1); },
        async abrir(id) {
            const { data } = await axios.get(`/inventory/inventory_item_stock/catalogo/${id}`);
            this.ficha = data;
        },
        cambiarVista(modo) {
            this.modoVista = modo === "lista" ? "lista" : "cuadro";
            try { localStorage.setItem(CLAVE_VISTA, this.modoVista); } catch (e) { /* sin almacenamiento: solo esta visita */ }
        },
        movimiento() { this.ficha = null; this.$emit("movimiento"); },
    },
};
</script>

<style scoped>
.cat-card { background: #fff; border: 1px solid #e3e6ea; border-radius: 10px; }
.cat-barra { padding: 12px; margin-bottom: 12px; }
.cat-fila { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.cat-buscar { flex: 1 1 260px; padding: 9px 12px; border: 1px solid #ccd1d6; border-radius: 8px; background: transparent; color: inherit; font-size: 14px; }
.cat-chips { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
.cat-mas { margin-top: 10px; }
.cat-chip, .cat-btn { padding: 5px 12px; border: 1px solid #ccd1d6; border-radius: 16px; background: transparent; color: inherit; font-size: 12.5px; cursor: pointer; }
.cat-btn { border-radius: 8px; text-decoration: none; display: inline-block; }
.cat-chip.activo, .cat-btn.primario { background: #1E88E5; border-color: #1E88E5; color: #fff; }
.cat-select { padding: 5px 10px; background: transparent; color: inherit; border: 1px solid #ccd1d6; border-radius: 8px; font-size: 12.5px; }
.cat-vista { display: inline-flex; border: 1px solid #ccd1d6; border-radius: 8px; overflow: hidden; }
.cat-vista-btn { padding: 5px 12px; border: 0; background: transparent; color: #6c757d; font-size: 12.5px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
.cat-vista-btn + .cat-vista-btn { border-left: 1px solid #ccd1d6; }
.cat-vista-btn.activo { background: #1E88E5; color: #fff; }
.cat-select option { color: #222; }
.cat-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
@media (min-width: 768px) { .cat-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (min-width: 1200px) { .cat-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
.cat-item { padding: 10px; cursor: pointer; transition: border-color .15s; }
.cat-item:hover { border-color: #9aa4ae; }
.cat-foto { aspect-ratio: 4 / 3; border-radius: 8px; background: #f1f3f5; display: flex; align-items: center; justify-content: center; overflow: hidden; color: #8a949e; font-size: 30px; }
.cat-foto img { width: 100%; height: 100%; object-fit: cover; }
.cat-lista { overflow: hidden; }
.cat-lista-fila { display: flex; align-items: center; gap: 10px; padding: 8px 12px; border-bottom: 1px solid #eef0f2; cursor: pointer; }
.cat-lista-fila:last-child { border-bottom: 0; }
.cat-lista-fila:hover { background: rgba(30, 136, 229, .05); }
.cat-mini { width: 40px; height: 40px; aspect-ratio: auto; flex: 0 0 40px; font-size: 16px; border-radius: 6px; }
.cat-lista-txt { flex: 1 1 auto; min-width: 0; }
.cat-lista-nombre { font-weight: 500; font-size: 13.5px; line-height: 1.25; }
.cat-nombre { overflow-wrap: anywhere; margin-top: 8px; font-weight: 500; font-size: 13.5px; line-height: 1.25; }
.cat-sec { font-size: 12px; color: #6c757d; }
.cat-pie { display: flex; justify-content: space-between; align-items: center; margin-top: 8px; gap: 6px; }
.cat-pill { font-size: 11.5px; padding: 2px 9px; border-radius: 10px; white-space: nowrap; }
.est-disponible { background: #e3f4e8; color: #1e7b3a; }
.est-bajo { background: #fdf0d5; color: #8a5a00; }
.est-agotado { background: #fbe3e1; color: #b3261e; }
.cat-vacio { padding: 40px; text-align: center; color: #6c757d; }
.cat-mas-btn { text-align: center; margin-top: 14px; }
.cat-error { display: flex; flex-direction: column; align-items: center; gap: 10px; color: #b3261e; }
.cat-modal { position: fixed; inset: 0; background: rgba(0, 0, 0, .35); z-index: 1060; display: flex; align-items: center; justify-content: center; padding: 12px; }
.cat-ficha { position: relative; width: 100%; max-width: 760px; max-height: 92vh; overflow: auto; padding: 18px; }
.cat-cerrar { position: absolute; top: 6px; right: 12px; border: 0; background: none; font-size: 24px; color: inherit; cursor: pointer; }
.cat-ficha-top { display: grid; grid-template-columns: 1fr; gap: 14px; }
@media (min-width: 640px) { .cat-ficha-top { grid-template-columns: 240px 1fr; } }
.cat-titulo { margin: 0 0 2px; font-weight: 500; }
.cat-desc { font-size: 13px; margin: 8px 0; }
.cat-datos { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.cat-dato { border: 1px solid #e3e6ea; border-radius: 8px; padding: 8px 10px; display: flex; flex-direction: column; gap: 2px; align-items: flex-start; }
.cat-dato small, .cat-desglose small { color: #6c757d; font-size: 11.5px; }
.cat-desglose { display: grid; grid-template-columns: 1fr; gap: 14px; margin-top: 14px; }
@media (min-width: 640px) { .cat-desglose { grid-template-columns: 1fr 1fr; } }
.cat-linea { display: flex; justify-content: space-between; font-size: 13px; padding: 3px 0; border-bottom: 1px solid #eef0f2; }
.cat-acciones { display: flex; gap: 8px; margin-top: 16px; flex-wrap: wrap; }
[data-layout-mode=dark] .cat-card { background: #2a2d3e; border-color: #3a3d50; }
[data-layout-mode=dark] .cat-foto { background: #232637; color: #7c8594; }
[data-layout-mode=dark] .cat-chip, [data-layout-mode=dark] .cat-btn, [data-layout-mode=dark] .cat-buscar, [data-layout-mode=dark] .cat-select { border-color: #3a3d50; }
[data-layout-mode=dark] .cat-vista, [data-layout-mode=dark] .cat-vista-btn + .cat-vista-btn { border-color: #3a3d50; }
[data-layout-mode=dark] .cat-vista-btn { color: #adb5bd; }
[data-layout-mode=dark] .cat-vista-btn.activo { color: #fff; }
[data-layout-mode=dark] .cat-chip.activo, [data-layout-mode=dark] .cat-btn.primario { border-color: #1E88E5; }
[data-layout-mode=dark] .cat-dato, [data-layout-mode=dark] .cat-linea, [data-layout-mode=dark] .cat-lista-fila { border-color: #3a3d50; }
[data-layout-mode=dark] .cat-sec, [data-layout-mode=dark] .cat-dato small, [data-layout-mode=dark] .cat-desglose small { color: #adb5bd; }
[data-layout-mode=dark] .est-disponible { background: #17381f; color: #7fd19a; }
[data-layout-mode=dark] .est-bajo { background: #3f3210; color: #f0c870; }
[data-layout-mode=dark] .est-agotado { background: #43201e; color: #f0a39e; }
</style>
