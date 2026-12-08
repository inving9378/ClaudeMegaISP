<template>
    <modal
        :show="props.showModal"
        :size="'xl modal-fullscreen-sm-down'"
        ocultar-cancelar
        atrapar-foco
        @update:show="updateShow"
        :title="'Modificar permisos de ' + props.entityName"
    >
        <template #body>
            <div class="pa" :class="{ 'pa-oscuro': darkMode, 'pa-cargando': !canSave }">
                <div
                    v-if="props.entityType === 'role' && catalogFailed"
                    class="alert alert-warning py-2 small mb-3"
                >
                    No se pudo cargar la pestaña «Otros / Sin categorizar». Puedes guardar lo
                    demás: los permisos de esa pestaña se quedan como están.
                </div>
                <!-- 7-dic-2026: a cuántas personas afecta el cambio, o si los permisos siguen cargando o fallaron. -->
                <div v-if="errorCarga" class="pa-aviso" role="alert">
                    <span>No se pudieron cargar los permisos de {{ props.entityName }}. Sin ellos no se puede guardar.</span>
                    <button type="button" class="pa-enlace" @click="getPermissions">Reintentar</button>
                </div>
                <p v-else-if="!canSave" class="pa-contexto" role="status">
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    Cargando los permisos de {{ props.entityName }}…
                </p>
                <p v-else-if="textoUsuarios" class="pa-contexto">{{ textoUsuarios }}</p>
                <!-- 8-dic-2026: cómo funciona, a la mano y plegado. -->
                <details class="pa-ayuda">
                    <summary>¿Cómo funcionan los permisos?</summary>
                    <ul>
                        <li v-if="props.entityType === 'role'">
                            Cada usuario con este rol recibe todos los permisos que marques aquí.
                        </li>
                        <li>Las tres secciones son el sistema web, el portal del colaborador («Mi espacio») y la app de campo.</li>
                        <li v-if="props.entityType === 'role'">
                            Algunos permisos tienen alcance: «De todos» deja ver lo de todos; «Solo los suyos», solo lo que
                            le toca a esa persona.
                        </li>
                        <li>Los cambios aplican cuando la persona vuelve a cargar el sistema.</li>
                    </ul>
                </details>

                <!-- ===================== BARRA: buscador, secciones y filtro ===================== -->
                <div class="pa-barra">
                    <div class="pa-barra-fila">
                        <!-- 7-dic-2026: buscador. Encuentra el permiso en cualquier módulo y sección mientras se escribe. -->
                        <div class="pa-buscar">
                            <i class="fas fa-search pa-buscar-icono" aria-hidden="true"></i>
                            <input
                                ref="inputBuscar"
                                v-model="consulta"
                                type="text"
                                class="pa-buscar-campo"
                                autocomplete="off"
                                :placeholder="angosta ? 'Buscar un permiso' : 'Buscar un permiso: escribe lo que hace, p. ej. «modificar», «colaborador», «mapa»'"
                                aria-label="Buscar un permiso"
                                @keydown.esc="escEnBuscador"
                            />
                            <button
                                v-if="consulta"
                                class="pa-buscar-borrar"
                                type="button"
                                title="Borrar la búsqueda"
                                aria-label="Borrar la búsqueda"
                                @click="limpiarBusqueda"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <!-- 2-dic-2026 (Irving): tres secciones: el sistema web, el portal del colaborador y la app de campo. -->
                        <div class="pa-secciones" role="tablist" aria-label="Sección de permisos">
                            <button
                                v-for="sec in SECCIONES"
                                :key="sec.valor"
                                type="button"
                                role="tab"
                                class="pa-seccion"
                                :class="{ activa: !vistaPlana && seccion === sec.valor }"
                                :aria-selected="!vistaPlana && seccion === sec.valor"
                                :tabindex="seccion === sec.valor ? 0 : -1"
                                @click="irASeccion(sec.valor)"
                                @keydown="teclaEnPestanas($event, 'horizontal')"
                            >
                                <i :class="sec.icono" aria-hidden="true"></i>
                                <span class="pa-sec-largo">{{ sec.texto }}</span>
                                <span class="pa-sec-corto">{{ sec.corto }}</span>
                                <span class="pa-num">{{ canSave ? { web: panelCount, portal: portalCount, app: appCount }[sec.valor] : "—" }}</span>
                            </button>
                        </div>
                    </div>
                    <div class="pa-barra-fila pa-barra-sub">
                        <select v-model="filtro" class="form-select form-select-sm pa-filtro-select" aria-label="Qué permisos mostrar">
                            <option v-for="op in OPCIONES_FILTRO" :key="op.valor" :value="op.valor">{{ op.texto }}</option>
                        </select>
                        <div class="pa-filtros" role="group" aria-label="Qué permisos mostrar">
                            <button
                                v-for="op in OPCIONES_FILTRO"
                                :key="op.valor"
                                type="button"
                                class="pa-filtro"
                                :class="{ activo: filtro === op.valor }"
                                :aria-pressed="filtro === op.valor"
                                @click="filtro = op.valor"
                            >
                                {{ op.texto }}
                            </button>
                        </div>
                        <span v-if="buscando && sinonimos.length" class="pa-sinonimos">
                            También busca: {{ sinonimos.slice(0, 6).join(", ") }}
                        </span>
                        <span v-else-if="consulta.trim().length === 1" class="pa-sinonimos" role="status">
                            Escribe 2 letras o más para buscar.
                        </span>
                    </div>
                </div>

                <!-- ===================== RESULTADOS DE LA BÚSQUEDA O CAMBIOS SIN GUARDAR ===================== -->
                <div v-if="vistaPlana" class="pa-cuerpo pa-cuerpo-una perm-resultados">
                    <div class="pa-panel">
                        <div class="pa-resumen" aria-live="polite">
                            <template v-if="!buscando && listaPlana.length">
                                <span>
                                    <strong>{{ listaPlana.length }}</strong>
                                    {{ listaPlana.length === 1 ? "cambio sin guardar" : "cambios sin guardar" }}:
                                    {{ textoCambios }}
                                </span>
                                <span class="pa-resumen-acciones">
                                    <button type="button" class="pa-enlace" @click="descartarCambios">Descartar todos</button>
                                </span>
                            </template>
                            <template v-else-if="buscando && resultados.length">
                                <span>
                                    <strong>{{ resultados.length }}</strong>
                                    {{ resultados.length === 1 ? "permiso" : "permisos" }} para «{{ consulta.trim() }}»
                                    <template v-if="filtro !== 'todos'">({{ textoFiltro }})</template>
                                </span>
                                <span class="pa-resumen-acciones">
                                    <button type="button" class="pa-enlace" @click="marcarResultados(true)">Marcar todos</button>
                                    <button type="button" class="pa-enlace" @click="marcarResultados(false)">Quitar todos</button>
                                </span>
                            </template>
                        </div>
                        <div v-if="!buscando && !listaPlana.length" class="pa-vacio">
                            <i class="fas fa-check" aria-hidden="true"></i>
                            <p>No hay cambios sin guardar.</p>
                        </div>
                        <div v-else-if="!resultados.length && buscando" class="pa-vacio">
                            <i class="fas fa-search" aria-hidden="true"></i>
                            <p>
                                Ningún permiso para «{{ consulta.trim() }}»<template v-if="filtro !== 'todos'"> ({{ textoFiltro }})</template>.
                            </p>
                            <p class="pa-vacio-ayuda">
                                Prueba con la acción («ver», «editar», «eliminar») o con el nombre de la pantalla.
                            </p>
                        </div>
                        <section v-for="grupo in listaPlanaPorModulo" :key="grupo.modulo" class="pa-grupo">
                            <header class="pa-grupo-cab">
                                <h6>{{ grupo.modulo }}</h6>
                                <span class="pa-cuenta">{{ grupo.items.length }}</span>
                            </header>
                            <div class="pa-lista">
                                <div
                                    v-for="r in grupo.items"
                                    :key="r.field"
                                    class="pa-fila perm-resultado"
                                >
                                    <div class="form-check form-switch pa-switch">
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            :id="`buscar-${r.field}`"
                                            :checked="marcado(r)"
                                            @change="marcar(r, $event.target.checked)"
                                        />
                                    </div>
                                    <label class="pa-texto" :for="`buscar-${r.field}`">
                                        <span class="pa-etiqueta">
                                            <template v-for="(t, i) in resaltar(r.label, consulta)" :key="i"
                                                ><mark v-if="t.marca" class="pa-marca">{{ t.texto }}</mark
                                                ><template v-else>{{ t.texto }}</template></template
                                            >
                                            <span v-if="r.seccion !== 'web'" class="pa-tag" :class="`pa-tag-${r.seccion}`">{{ TEXTO_SECCION[r.seccion] }}</span>
                                        </span>
                                        <span class="pa-desc">
                                            <template v-if="r.grupo">{{ r.grupo }}</template>
                                            <template v-if="r.grupo && r.description && r.description !== r.label"> · </template>
                                            <template v-if="r.description && r.description !== r.label">{{ r.description }}</template>
                                        </span>
                                    </label>
                                    <div class="pa-extra">
                                        <span v-if="cambiado(r)" class="pa-cambio">{{ marcado(r) ? "se agrega" : "se quita" }}</span>
                                        <span v-else-if="alcanceCambiado(r.field)" class="pa-cambio">cambia el alcance</span>
                                        <label v-if="isRoleScopeable(r.field) && marcado(r)" class="pa-alcance-campo">
                                            <span>Alcance</span>
                                            <select
                                                :value="r.objetos[0].scope || 'todos'"
                                                class="form-select form-select-sm pa-alcance"
                                                :aria-label="`Alcance de ${r.label}`"
                                                @change="fijarAlcance(r, $event.target.value)"
                                            >
                                                <option value="todos">De todos</option>
                                                <option value="propios">Solo los suyos</option>
                                            </select>
                                        </label>
                                        <button type="button" class="pa-ir" @click="irAlPermiso(r)">
                                            Ver en su módulo <i class="fas fa-arrow-right" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>

                <!-- ===================== SECCIÓN: SISTEMA WEB ===================== -->
                <div v-else-if="seccion === 'web'" class="pa-cuerpo pa-cuerpo-web">
                    <!-- 7-dic-2026: la pestaña la elige Vue (antes Bootstrap), para poder llevar a un permiso desde la
                         búsqueda; cada módulo dice cuántos tiene el rol. -->
                    <nav ref="navModulos" class="pa-modulos perm-modulos" role="tablist" aria-orientation="vertical" aria-label="Módulos" data-spa-skip>
                        <button
                            v-for="tab in tabsWebVisibles"
                            :key="tab.ref"
                            type="button"
                            role="tab"
                            :class="['pa-modulo perm-modulo', { active: moduloActivo === tab.ref }]"
                            :aria-selected="moduloActivo === tab.ref"
                            :tabindex="moduloActivo === tab.ref ? 0 : -1"
                            @click="moduloActivo = tab.ref"
                            @keydown="teclaEnPestanas($event, 'vertical')"
                        >
                            <span class="pa-modulo-nombre">{{ tab.title }}</span>
                            <span
                                v-if="cambiosPorModulo[tab.ref]"
                                class="pa-punto"
                                :title="`${cambiosPorModulo[tab.ref]} sin guardar`"
                                :aria-label="`${cambiosPorModulo[tab.ref]} sin guardar`"
                            ></span>
                            <span
                                class="pa-num"
                                :class="{ 'pa-num-con': conteos[tab.ref]?.marcados }"
                                :title="`${conteos[tab.ref]?.marcados || 0} de ${conteos[tab.ref]?.total || 0} asignados`"
                            >{{ canSave ? `${conteos[tab.ref]?.marcados || 0}/${conteos[tab.ref]?.total || 0}` : "—" }}</span>
                        </button>
                    </nav>
                    <div class="pa-panel">
                        <select
                            v-model="moduloActivo"
                            class="form-select pa-modulo-select"
                            aria-label="Módulo"
                        >
                            <option v-for="tab in tabsWebVisibles" :key="tab.ref" :value="tab.ref">
                                {{ tab.title }} ({{ conteos[tab.ref]?.marcados || 0 }}/{{ conteos[tab.ref]?.total || 0 }})
                            </option>
                        </select>
                        <template v-for="tab in tabsWeb" :key="tab.ref">
                            <div v-if="moduloActivo === tab.ref" class="tab-pane active" role="tabpanel">
                                <header class="pa-modulo-cab">
                                    <h5>{{ tab.title }}</h5>
                                    <span v-if="conteos[tab.ref] && canSave">
                                        {{ conteos[tab.ref].marcados }} de {{ conteos[tab.ref].total }} asignados
                                    </span>
                                </header>
                                <div v-if="filtro !== 'todos' && tab.ref !== 'promotions' && !hayEnModulo(tab.ref)" class="pa-vacio">
                                    <i class="fas fa-filter" aria-hidden="true"></i>
                                    <p>Nada en este módulo ({{ textoFiltro }}).</p>
                                </div>
                                <template
                                    v-for="(accordion, index) in accordions[tab.ref]"
                                    :key="index"
                                >
                                    <section
                                        v-for="lista in [permisosDelGrupo(tab.ref, accordion)]"
                                        v-show="tab.ref === 'promotions' || lista.length"
                                        :key="`g-${index}`"
                                        class="pa-grupo"
                                    >
                                        <header class="pa-grupo-cab">
                                            <h6>{{ accordion.title }}</h6>
                                            <span v-if="tab.ref !== 'promotions'" class="pa-grupo-der">
                                                <span class="pa-cuenta">{{ marcadosDe(lista) }} de {{ lista.length }}</span>
                                                <button
                                                    v-if="lista.length > 1"
                                                    type="button"
                                                    class="pa-enlace"
                                                    @click="marcarGrupo(lista)"
                                                >{{ todosMarcados(lista) ? `Quitar los ${lista.length}` : `Marcar los ${lista.length}` }}</button>
                                            </span>
                                        </header>
                                        <div class="pa-lista">
                                            <template v-if="tab.ref === 'promotions'">
                                                <div
                                                    v-for="perm in allPromotions.filter((p) => p.code === accordion.filter)"
                                                    :key="perm.id"
                                                    class="pa-fila"
                                                >
                                                    <div class="form-check form-switch pa-switch">
                                                        <input
                                                            class="form-check-input"
                                                            type="checkbox"
                                                            :id="`flexSwitchCheckDefault-${perm.id}`"
                                                            v-model="perm.value"
                                                        />
                                                    </div>
                                                    <label class="pa-texto" :for="`flexSwitchCheckDefault-${perm.id}`">
                                                        <span class="pa-etiqueta">{{ perm.promotionable.name }}</span>
                                                    </label>
                                                </div>
                                            </template>
                                            <template v-else>
                                                <div
                                                    v-for="perm in lista"
                                                    :key="perm.field"
                                                    class="pa-fila"
                                                    :class="{ 'pa-fila-hija': perm.field !== accordion.filter && lista[0]?.field === accordion.filter }"
                                                >
                                                    <div class="form-check form-switch pa-switch">
                                                        <input
                                                            class="form-check-input"
                                                            type="checkbox"
                                                            :id="`flexSwitchCheckDefault-${perm.field}`"
                                                            :checked="!!perm.value"
                                                            @change="fijar(perm, $event.target.checked)"
                                                        />
                                                    </div>
                                                    <label class="pa-texto" :for="`flexSwitchCheckDefault-${perm.field}`">
                                                        <span class="pa-etiqueta">{{ perm.label }}</span>
                                                        <span v-if="perm.description && perm.description !== perm.label" class="pa-desc">
                                                            {{ perm.description }}
                                                        </span>
                                                        <span v-if="perm.value && padreApagado(tab.ref, perm)" class="pa-desc pa-nota">
                                                            Va dentro de «{{ padreApagado(tab.ref, perm) }}», que este rol no tiene.
                                                        </span>
                                                    </label>
                                                    <div class="pa-extra">
                                                        <span v-if="cambioDe(perm)" class="pa-cambio">{{ perm.value ? "se agrega" : "se quita" }}</span>
                                                        <span v-else-if="alcanceCambiado(perm.field)" class="pa-cambio">cambia el alcance</span>
                                                        <label v-if="isRoleScopeable(perm.field) && perm.value" class="pa-alcance-campo">
                                                            <span>Alcance</span>
                                                            <select
                                                                :value="perm.scope || 'todos'"
                                                                class="form-select form-select-sm pa-alcance"
                                                                :aria-label="`Alcance de ${perm.label}`"
                                                                @change="fijarAlcanceCampo(perm, $event.target.value)"
                                                            >
                                                                <option value="todos">De todos</option>
                                                                <option value="propios">Solo los suyos</option>
                                                            </select>
                                                        </label>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </section>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- ===================== SECCIÓN: PORTAL DEL COLABORADOR ===================== -->
                <div v-else-if="seccion === 'portal'" class="pa-cuerpo pa-cuerpo-una">
                    <div class="pa-panel">
                        <header class="pa-modulo-cab">
                            <h5>Portal del colaborador</h5>
                            <span>Lo que cada persona ve de sí misma en «Mi espacio»: su ficha, asistencia, documentos, pagos…</span>
                        </header>
                        <div v-if="!portalGroups.length" class="pa-vacio">
                            <i class="fas fa-users" aria-hidden="true"></i>
                            <p>{{ filtro === "todos" ? "Sin permisos de portal en el catálogo." : `Nada en esta sección (${textoFiltro}).` }}</p>
                        </div>
                        <section v-for="grp in portalGroups" :key="grp.title" class="pa-grupo">
                            <header class="pa-grupo-cab">
                                <h6>{{ grp.title }}</h6>
                                <span class="pa-grupo-der">
                                    <span class="pa-cuenta">{{ marcadosDe(grp.perms) }} de {{ grp.perms.length }}</span>
                                    <button
                                        v-if="grp.perms.length > 1"
                                        type="button"
                                        class="pa-enlace"
                                        @click="marcarGrupo(grp.perms)"
                                    >{{ todosMarcados(grp.perms) ? `Quitar los ${grp.perms.length}` : `Marcar los ${grp.perms.length}` }}</button>
                                </span>
                            </header>
                            <div class="pa-lista">
                                <div v-for="perm in grp.perms" :key="perm.field" class="pa-fila">
                                    <div class="form-check form-switch pa-switch">
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            :id="`portal-${perm.field}`"
                                            :checked="!!perm.value"
                                            @change="fijar(perm, $event.target.checked)"
                                        />
                                    </div>
                                    <label class="pa-texto" :for="`portal-${perm.field}`">
                                        <span class="pa-etiqueta">{{ perm.label }}</span>
                                        <span v-if="perm.description && perm.description !== perm.label" class="pa-desc">{{ perm.description }}</span>
                                    </label>
                                    <div class="pa-extra">
                                        <span v-if="cambioDe(perm)" class="pa-cambio">{{ perm.value ? "se agrega" : "se quita" }}</span>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>

                <!-- ===================== SECCIÓN: APP DE CAMPO (APK) ===================== -->
                <div v-else class="pa-cuerpo pa-cuerpo-una">
                    <div class="pa-panel">
                        <header class="pa-modulo-cab">
                            <h5>App de campo (APK)</h5>
                            <span>Qué puede hacer en la app de campo. Lo que ya le da su puesto (técnico, planta externa) no hace falta marcarlo aquí: esto solo suma.</span>
                        </header>
                        <div v-if="!appVisibles.length" class="pa-vacio">
                            <i class="fas fa-mobile-alt" aria-hidden="true"></i>
                            <p>Nada en esta sección ({{ textoFiltro }}).</p>
                        </div>
                        <div v-else class="pa-lista">
                            <div
                                v-for="perm in appVisibles"
                                :key="`app-${perm.field}`"
                                class="pa-fila"
                            >
                                <div class="form-check form-switch pa-switch">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        :id="`app-${perm.field}`"
                                        :checked="!!perm.value"
                                        @change="fijar(perm, $event.target.checked)"
                                    />
                                </div>
                                <label class="pa-texto" :for="`app-${perm.field}`">
                                    <span class="pa-etiqueta">{{ perm.label }}</span>
                                    <span v-if="perm.description && perm.description !== perm.label" class="pa-desc">{{ perm.description }}</span>
                                </label>
                                <div class="pa-extra">
                                    <span v-if="cambioDe(perm)" class="pa-cambio">{{ perm.value ? "se agrega" : "se quita" }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </template>
        <template #footer>
            <div class="me-auto pa pa-pie perm-counter" :class="{ 'pa-oscuro': darkMode }" aria-live="polite">
                <span v-if="canSave && !hayCambios" class="pa-pie-conteo">Sin cambios por guardar</span>
                <template v-if="hayCambios">
                    <button
                        type="button"
                        class="pa-pendientes"
                        title="Ver todos los cambios sin guardar"
                        @click="verCambios"
                    >
                        <i class="fas fa-circle" aria-hidden="true"></i>
                        Sin guardar: {{ textoCambios }}
                    </button>
                    <button type="button" class="pa-enlace" @click="descartarCambios">Descartar</button>
                </template>
            </div>
            <button type="button" class="btn pa-cancelar" :class="{ 'pa-oscuro': darkMode }" @click="updateShow(false)">
                Cancelar
            </button>
            <button
                class="btn btn-primary pa-guardar"
                :disabled="!puedeGuardar"
                :title="puedeGuardar ? 'Guardar (Ctrl+Enter)' : null"
                @click="updatePermissions"
            >
                {{ saving ? "Guardando…" : canSave ? "Guardar" : "Cargando…" }}
            </button>
        </template>
    </modal>
</template>

<script setup>
/**
 * Modal compartido de asignación de permisos (#114).
 *
 * Dedup de PermissionUser.vue + PermissionRole.vue. Parametrizado por
 * entityType ('user' | 'role'). El BACKEND queda intacto: cada tipo usa su
 * propio endpoint load/save (user=permisos directos; role=cascade multi-rol),
 * con payloads idénticos a los modales originales. Las promociones son solo
 * para 'user'.
 *
 * Reforma de permisos B3: la vista se divide en DOS COLUMNAS por `context`
 * (Panel administrador | Portal colaborador). La lógica de carga/guardado NO
 * cambia — solo la presentación: los checkboxes de ambas columnas se enlazan a
 * los MISMOS objetos de fieldsJson, así que preparePermissionsData los recoge
 * igual. El split se hace por el `context` que devuelve el catálogo.
 */
import { watch, ref, computed, onMounted, onUnmounted, nextTick } from "vue";
import {
    fieldsJson as importedFieldsJson,
    accordions,
    extraModuleTabs,
    buildModuleTabs,
    MODULOS_NUEVOS,
    moduloDePermiso,
} from "./rol/helper/constants.js";
import {
    getPermissionsCatalog,
    getPermissionsForRole,
    updatePermissionByRole,
} from "./rol/helper/request";
import {
    getPermissionsForUser,
    updatePermissionByUser,
} from "./user/helper/request";
import { crearBuscador, resaltar, sinonimosParaMostrar } from "./rol/helper/buscarPermisos.js";
import Swal from "sweetalert2";
import Modal from "../../../shared/ModalSimple.vue";
import { darkMode } from "../../../hook/appConfig.js";

const props = defineProps({
    entityType: {
        type: String,
        required: true, // 'user' | 'role'
    },
    entityId: {
        type: Number,
        default: 0,
    },
    entityName: {
        type: String,
        required: true,
    },
    showModal: {
        type: Boolean,
        required: true,
    },
    // 7-dic-2026: cuántos usuarios tienen el rol (de la lista de roles), para decir a quién afecta el cambio.
    entityUsers: {
        type: Number,
        default: null,
    },
});

const emit = defineEmits(["update:showModal"]);

// Las promociones existen solo para usuarios (idéntico a PermissionUser original).
const hasPromotions = computed(() => props.entityType === "user");

const baseTabs = [
    { ref: "dashboard", active: true, title: "Dashboard" },
    { ref: "plan", active: false, title: "Planes" },
    { ref: "crm", active: false, title: "Clientes potenciales" },
    { ref: "client", active: false, title: "Clientes" },
    { ref: "seller", active: false, title: "Vendedores" },
    { ref: "ticket", active: false, title: "Tickets" },
    { ref: "finance", active: false, title: "Finanzas" },
    { ref: "maps", active: false, title: "Mapas" },
    { ref: "olts", active: false, title: "OLTs" },
    { ref: "scheduling", active: false, title: "Actividades Programadas" },
    { ref: "network", active: false, title: "Gestión de red" },
    { ref: "inventory", active: false, title: "Inventario" },
    { ref: "administration", active: false, title: "Administración" },
    { ref: "configuration", active: false, title: "Configuración" },
    { ref: "message", active: false, title: "Mensajes" },
];

// Orden idéntico a los originales: user inserta "promotions" entre message y releases.
const tabs = ref([
    ...baseTabs,
    ...(hasPromotions.value
        ? [{ ref: "promotions", active: false, title: "Promociones" }]
        : []),
    { ref: "releases", active: false, title: "Actualizaciones" },
    ...extraModuleTabs.map((t) => ({ ...t, active: false })),
]);

const fieldsJson = ref(importedFieldsJson);

// 2-dic-2026: sección visible (web | portal | app) y las pestañas de la web (la de la app va en su sección).
const seccion = ref("web");
const tabsWeb = computed(() => tabs.value.filter((t) => t.ref !== "app"));
// 7-dic-2026: el módulo abierto lo lleva Vue (antes las pestañas de Bootstrap), para poder ir a él desde la búsqueda.
const moduloActivo = ref("dashboard");
const permissions = ref([]);
const allPromotions = ref([]);
const avaiablesPromotions = ref([]);

// Reforma B3: mapa nombre_permiso => 'panel' | 'portal' (del catálogo).
const contextByName = ref({});
const contextOf = (name) =>
    contextByName.value[name] === "portal" ? "portal" : "panel";

// Item #866 (Fase C): mapa nombre_permiso => criterio_propios para los permisos
// declarados en `permission_scopes` (#851 Fase A). Solo estos muestran el selector
// Propios/Todos, y solo en el editor de ROL (el alcance se persiste por rol, #865).
const scopeableByName = ref({});
const isRoleScopeable = (name) =>
    props.entityType === "role" &&
    Object.prototype.hasOwnProperty.call(scopeableByName.value, name);

// Alcance vigente del rol cargado (nombre_permiso => 'propios'); ausente = 'todos'.
const roleScopes = ref({});

// Fija perm.scope ('propios'/'todos') en cada field scopeable de fieldsJson, a
// partir de roleScopes. Se llama tras cargar el catálogo y tras cargar el rol
// (el orden de resolución de ambas peticiones no está garantizado).
const applyScopes = () => {
    if (props.entityType !== "role") return;
    for (const tab in fieldsJson.value) {
        fieldsJson.value[tab].forEach((field) => {
            if (
                Object.prototype.hasOwnProperty.call(
                    scopeableByName.value,
                    field.field
                )
            ) {
                field.scope = roleScopes.value[field.field]
                    ? "propios"
                    : "todos";
            }
        });
    }
};

// Columna derecha: permisos de context 'portal', agrupados por prefijo de módulo.
const portalGroups = computed(() => {
    const groups = {};
    for (const tab in fieldsJson.value) {
        fieldsJson.value[tab].forEach((f) => {
            if (contextOf(f.field) !== "portal" || !pasaFiltro(f)) return;
            const titulo = moduloDePermiso(f.field);
            (groups[titulo] = groups[titulo] || []).push(f);
        });
    }
    return Object.keys(groups)
        .sort()
        .map((k) => ({ title: k, perms: groups[k] }));
});

// ===================== 7-dic-2026: buscador, filtro y cambios sin guardar =====================

const OPCIONES_FILTRO = [
    { valor: "todos", texto: "Todos" },
    { valor: "si", texto: "Los que tiene" },
    { valor: "no", texto: "Los que no tiene" },
    { valor: "cambios", texto: "Cambios sin guardar" },
];
const TEXTO_SECCION = { web: "Sistema web", portal: "Portal", app: "App de campo" };
const SECCIONES = [
    { valor: "web", texto: "Sistema web", corto: "Web", icono: "fas fa-desktop" },
    { valor: "portal", texto: "Portal del colaborador", corto: "Portal", icono: "fas fa-users" },
    { valor: "app", texto: "App de campo", corto: "App", icono: "fas fa-mobile-alt" },
];

// 8-dic-2026: pantalla angosta (teléfono): el buscador lleva un texto corto que cabe.
const consultaAngosta = typeof window !== "undefined" && window.matchMedia ? window.matchMedia("(max-width: 767.98px)") : null;
const angosta = ref(!!consultaAngosta?.matches);
const alCambiarAncho = (e) => (angosta.value = e.matches);

const consulta = ref("");
const filtro = ref("todos");
const inputBuscar = ref(null);
const buscando = computed(() => consulta.value.trim().length >= 2);
const textoFiltro = computed(
    () => (OPCIONES_FILTRO.find((o) => o.valor === filtro.value)?.texto || "").toLowerCase()
);

// Lo que el rol tenía al abrir la ventana: con esto se sabe qué cambió.
const permisosGuardados = computed(() => new Set(permissions.value));

const pasaFiltro = (perm) => {
    switch (filtro.value) {
        case "si":
            return !!perm.value;
        case "no":
            return !perm.value;
        case "cambios":
            return !!perm.value !== permisosGuardados.value.has(perm.field) || alcanceCambiado(perm.field);
        default:
            return true;
    }
};

// Los permisos de un grupo de un módulo web, más el filtro. 7-dic-2026: el permiso que da nombre al grupo va
// primero, ninguno se repite y el que es cabeza de otro grupo del módulo solo sale en el suyo (antes «Ver
// Proveedores» salía dos veces en Inventario).
const permisosDelGrupo = (tabRef, accordion) => {
    const cabezas = new Set((accordions.value[tabRef] || []).map((a) => a.filter));
    const vistos = new Set();
    const lista = [];
    for (const p of fieldsJson.value[tabRef] || []) {
        const esCabeza = p.field === accordion.filter;
        const esHijo = p.depend === accordion.filter && !cabezas.has(p.field);
        if (!(esCabeza || esHijo) || vistos.has(p.field)) continue;
        if (contextOf(p.field) === "portal" || !pasaFiltro(p)) continue;
        vistos.add(p.field);
        esCabeza ? lista.unshift(p) : lista.push(p);
    }
    return lista;
};
const hayEnModulo = (tabRef) =>
    (accordions.value[tabRef] || []).some((a) => permisosDelGrupo(tabRef, a).length);

// Cuántos permisos de la web tiene el rol en cada módulo (la lista de la izquierda).
const conteos = computed(() => {
    const salida = {};
    for (const tab of tabsWeb.value) {
        const todos = new Set();
        const marcados = new Set();
        for (const f of fieldsJson.value[tab.ref] || []) {
            if (contextOf(f.field) === "portal") continue;
            todos.add(f.field);
            if (f.value) marcados.add(f.field);
        }
        salida[tab.ref] = { total: todos.size, marcados: marcados.size };
    }
    return salida;
});
// 7-dic-2026: en orden alfabético, como se buscan, con «Otros / Sin categorizar» al final.
const tabsWebVisibles = computed(() =>
    tabsWeb.value
        .filter((t) => t.ref === "promotions" || conteos.value[t.ref]?.total)
        .slice()
        .sort((a, b) => (a.ref === "otros") - (b.ref === "otros") || a.title.localeCompare(b.title, "es"))
);
// Cuántos cambios sin guardar hay en cada módulo de la web (el punto de la lista de módulos).
const cambiosPorModulo = computed(() => {
    const salida = {};
    if (!canSave.value) return salida;
    for (const tab of tabsWeb.value) {
        const vistos = new Set();
        for (const f of fieldsJson.value[tab.ref] || []) {
            if (contextOf(f.field) === "portal" || vistos.has(f.field)) continue;
            vistos.add(f.field);
            if (!!f.value !== permisosGuardados.value.has(f.field) || alcanceCambiado(f.field)) salida[tab.ref] = (salida[tab.ref] || 0) + 1;
        }
    }
    return salida;
});

// Permisos que ya no hacen nada: no se ofrecen; si el rol aún lo tiene, se muestra para poder quitarlo.
// 7-dic-2026: «Fotos de la galería» volvió a usarse (jefe de un área o con el permiso); por ahora no hay ninguno.
const PERMISOS_EN_DESUSO = new Set([]);
const ofrecer = (f) => !PERMISOS_EN_DESUSO.has(f.field) || !!f.value;
const appVisibles = computed(() => (fieldsJson.value.app || []).filter((f) => pasaFiltro(f) && ofrecer(f)));

// Cómo se llama el módulo en el menú lateral cuando no coincide con la pestaña: también se encuentra así.
const ALIAS_MODULO = {
    network: "Red",
    scheduling: "Scheduling",
    crm: "CRM",
    releases: "Torre de Control",
    monitoreo: "Monitoreo Oficial",
    talento: "Mi espacio",
    ia: "Asistente IA",
};

// Índice de la búsqueda: un renglón por permiso, aunque esté en dos pestañas (se marcan juntas).
const entradas = computed(() => {
    const porNombre = new Map();
    const titulos = Object.fromEntries(tabs.value.map((t) => [t.ref, t.title]));
    for (const tabRef in fieldsJson.value) {
        if (tabRef === "promotions") continue;
        for (const f of fieldsJson.value[tabRef]) {
            if (!ofrecer(f)) continue;
            let e = porNombre.get(f.field);
            if (!e) {
                const deApp = tabRef === "app";
                const sec = deApp ? "app" : contextOf(f.field) === "portal" ? "portal" : "web";
                const grupo = deApp || sec === "portal"
                    ? ""
                    : (accordions.value[tabRef] || []).find((a) => a.filter === f.field || a.filter === f.depend)?.title || "";
                e = {
                    field: f.field,
                    label: f.label || f.field,
                    description: f.description || "",
                    seccion: sec,
                    tabRef,
                    modulo: deApp
                        ? "App de campo"
                        : sec === "portal"
                            ? `Portal · ${moduloDePermiso(f.field)}`
                            : titulos[tabRef] || MODULOS_NUEVOS[tabRef] || tabRef,
                    grupo: grupo === (titulos[tabRef] || "") ? "" : grupo,
                    alias: deApp || sec === "portal" ? "" : ALIAS_MODULO[tabRef] || "",
                    objetos: [],
                };
                porNombre.set(f.field, e);
            }
            e.objetos.push(f);
        }
    }
    return [...porNombre.values()];
});
const buscador = computed(() => crearBuscador(entradas.value));

const marcado = (e) => e.objetos.some((o) => o.value);
const cambiado = (e) => marcado(e) !== permisosGuardados.value.has(e.field);
const marcar = (e, valor) => e.objetos.forEach((o) => (o.value = valor));
const fijarAlcance = (e, valor) => e.objetos.forEach((o) => (o.scope = valor));
const pasaFiltroEntrada = (e) =>
    filtro.value === "todos" ||
    (filtro.value === "si" && marcado(e)) ||
    (filtro.value === "no" && !marcado(e)) ||
    (filtro.value === "cambios" && (cambiado(e) || alcanceCambiado(e.field)));

const resultados = computed(() =>
    buscando.value
        ? buscador.value(consulta.value).map((r) => r.entrada).filter(pasaFiltroEntrada)
        : []
);
// 7-dic-2026: la búsqueda y «Cambios sin guardar» se ven igual: una lista de todas las secciones por módulo.
const vistaPlana = computed(() => buscando.value || filtro.value === "cambios");
const listaPlana = computed(() =>
    buscando.value
        ? resultados.value
        : filtro.value === "cambios"
            ? entradas.value.filter((e) => cambiado(e) || alcanceCambiado(e.field))
            : []
);
// Agrupados por módulo, en el orden en que aparece el primero de cada uno (el más parecido arriba).
const listaPlanaPorModulo = computed(() => {
    const grupos = new Map();
    for (const r of listaPlana.value) {
        if (!grupos.has(r.modulo)) grupos.set(r.modulo, []);
        grupos.get(r.modulo).push(r);
    }
    return [...grupos.entries()].map(([modulo, items]) => ({ modulo, items }));
});
const sinonimos = computed(() => (buscando.value ? sinonimosParaMostrar(consulta.value) : []));

const marcarResultados = (valor) => resultados.value.forEach((r) => marcar(r, valor));
const marcadosDe = (lista) => lista.filter((p) => p.value).length;
// Un permiso puede estar en dos módulos (y en la app): se marca en todos a la vez, si no la copia que quedaba
// marcada lo conservaba al guardar.
const objetosPorCampo = computed(() => new Map(entradas.value.map((e) => [e.field, e.objetos])));
const fijar = (perm, valor) => (objetosPorCampo.value.get(perm.field) || [perm]).forEach((o) => (o.value = valor));
// 8-dic-2026: el alcance también se fija en todas las copias del permiso (antes el selector del módulo cambiaba
// solo la suya, y si la otra copia seguía en «Solo los suyos» eso era lo que se guardaba).
const fijarAlcanceCampo = (perm, valor) =>
    (objetosPorCampo.value.get(perm.field) || [perm]).forEach((o) => (o.scope = valor));
// Un permiso que el rol ya tenía y sigue marcado, pero con otro alcance que el guardado.
const alcanceGuardado = (field) => (roleScopes.value[field] ? "propios" : "todos");
const alcanceCambiado = (field) => {
    if (!canSave.value || !isRoleScopeable(field) || !permisosGuardados.value.has(field)) return false;
    const objetos = objetosPorCampo.value.get(field) || [];
    if (!objetos.some((o) => o.value)) return false;
    const ahora = objetos.some((o) => o.scope === "propios") ? "propios" : "todos";
    return ahora !== alcanceGuardado(field);
};
const todosMarcados = (lista) => lista.length > 0 && lista.every((p) => p.value);
const marcarGrupo = (lista) => {
    const valor = !todosMarcados(lista);
    lista.forEach((p) => fijar(p, valor));
};
// El permiso «padre» de un hijo marcado, si el rol no lo tiene (solo informa: no se cambia nada solo).
const padreApagado = (tabRef, perm) => {
    if (!perm.depend) return "";
    const padre = (fieldsJson.value[tabRef] || []).find((f) => f.field === perm.depend);
    return padre && !padre.value ? padre.label || padre.field : "";
};
const cambioDe = (perm) => canSave.value && !!perm.value !== permisosGuardados.value.has(perm.field);
// Elegir una sección también cierra la búsqueda.
const irASeccion = (valor) => {
    seccion.value = valor;
    consulta.value = "";
    if (filtro.value === "cambios") filtro.value = "todos";
};

const limpiarBusqueda = () => {
    consulta.value = "";
    nextTick(() => inputBuscar.value?.focus());
};
// 8-dic-2026: Esc con texto borra la búsqueda; con el buscador vacío sigue de largo y cierra la ventana.
const escEnBuscador = (ev) => {
    if (!consulta.value) return;
    ev.preventDefault();
    ev.stopPropagation();
    limpiarBusqueda();
};

// 8-dic-2026: secciones y módulos se recorren con las flechas (Inicio y Fin van a la primera y la última);
// Tab entra a la lista una sola vez.
const teclaEnPestanas = (ev, orientacion) => {
    const atras = orientacion === "vertical" ? "ArrowUp" : "ArrowLeft";
    const adelante = orientacion === "vertical" ? "ArrowDown" : "ArrowRight";
    if (![atras, adelante, "Home", "End"].includes(ev.key)) return;
    const botones = [...ev.currentTarget.parentElement.querySelectorAll('[role="tab"]')];
    const i = botones.indexOf(ev.currentTarget);
    const j =
        ev.key === "Home" ? 0
        : ev.key === "End" ? botones.length - 1
        : (i + (ev.key === adelante ? 1 : -1) + botones.length) % botones.length;
    ev.preventDefault();
    botones[j].click();
    nextTick(() => botones[j]?.focus());
};

// 8-dic-2026: la lista de módulos se desplaza sola hasta el módulo abierto si quedó fuera de la vista (al ir desde
// la búsqueda, al cambiar el filtro o de sección), sin mover el resto de la ventana.
const navModulos = ref(null);
const mostrarModuloActivo = (centrar = false) => {
    const nav = navModulos.value;
    const activo = nav?.querySelector(".pa-modulo.active");
    if (!activo) return;
    const arriba = activo.getBoundingClientRect().top - nav.getBoundingClientRect().top;
    const abajo = arriba + activo.offsetHeight;
    if (centrar) nav.scrollTop += arriba - nav.clientHeight / 2 + activo.offsetHeight / 2;
    else if (arriba < 0) nav.scrollTop += arriba - 8;
    else if (abajo > nav.clientHeight) nav.scrollTop += abajo - nav.clientHeight + 8;
};
watch([moduloActivo, seccion, vistaPlana, filtro], () => nextTick(() => mostrarModuloActivo()));

// «ver en su módulo»: cierra la búsqueda, abre la sección y el módulo, y deja el permiso a la vista y resaltado.
const irAlPermiso = async (e) => {
    consulta.value = "";
    if (filtro.value === "cambios" || !pasaFiltroEntrada(e)) filtro.value = "todos";
    seccion.value = e.seccion;
    if (e.seccion === "web") moduloActivo.value = e.tabRef;
    await nextTick();
    mostrarModuloActivo(true);
    const prefijo = { web: "flexSwitchCheckDefault-", portal: "portal-", app: "app-" }[e.seccion];
    const casilla = document.getElementById(prefijo + e.field);
    if (!casilla) return;
    const renglon = casilla.closest(".pa-fila") || casilla;
    renglon.scrollIntoView({ block: "center", behavior: "smooth" });
    renglon.classList.add("perm-destacado");
    setTimeout(() => renglon.classList.remove("perm-destacado"), 2500);
};

// Cuántos se agregan y cuántos se quitan al guardar (los mismos que confirma confirmRemovals).
const cambios = computed(() => {
    if (!canSave.value) return null;
    const ahora = new Set();
    const mostrados = new Set();
    for (const tab in fieldsJson.value) {
        fieldsJson.value[tab].forEach((f) => {
            mostrados.add(f.field);
            if (f.value) ahora.add(f.field);
        });
    }
    let agregar = 0;
    let quitar = 0;
    let alcance = 0;
    ahora.forEach((n) => {
        if (!permisosGuardados.value.has(n)) agregar++;
        else if (alcanceCambiado(n)) alcance++;
    });
    permisosGuardados.value.forEach((n) => { if (mostrados.has(n) && !ahora.has(n)) quitar++; });
    return { agregar, quitar, alcance };
});
const hayCambios = computed(
    () => !!cambios.value && cambios.value.agregar + cambios.value.quitar + cambios.value.alcance > 0
);
// «2 por agregar, 1 por quitar y 1 de alcance»: solo lo que hay.
const textoCambios = computed(() => {
    if (!cambios.value) return "";
    const { agregar, quitar, alcance } = cambios.value;
    const partes = [`${agregar} por agregar`, `${quitar} por quitar`];
    if (alcance) partes.push(`${alcance} de alcance`);
    return partes.length === 2 ? partes.join(" y ") : `${partes[0]}, ${partes[1]} y ${partes[2]}`;
});
// Para el aviso al guardar: «3 agregados, 1 quitado».
const resumenGuardado = () => {
    const { agregar = 0, quitar = 0, alcance = 0 } = cambios.value || {};
    const partes = [];
    if (agregar) partes.push(agregar === 1 ? "1 agregado" : `${agregar} agregados`);
    if (quitar) partes.push(quitar === 1 ? "1 quitado" : `${quitar} quitados`);
    if (alcance) partes.push(alcance === 1 ? "1 cambio de alcance" : `${alcance} cambios de alcance`);
    return partes.join(", ");
};
// 8-dic-2026: en un rol, Guardar se enciende cuando hay algo que guardar.
const puedeGuardar = computed(
    () => canSave.value && !saving.value && (props.entityType !== "role" || hayCambios.value)
);
const verCambios = () => {
    filtro.value = "cambios";
    consulta.value = "";
};
// Vuelve todo a como estaba al abrir la ventana (lo guardado), alcances incluidos.
const descartarCambios = () => {
    applyPermissions();
    applyScopes();
    if (filtro.value === "cambios") filtro.value = "todos";
};

// A cuántas personas les cambia algo al guardar (solo en roles).
const textoUsuarios = computed(() => {
    if (props.entityType !== "role" || props.entityUsers === null) return "";
    const n = props.entityUsers;
    if (!n) return "Ningún usuario tiene este rol todavía: lo que guardes aplicará a quien se le asigne.";
    return n === 1
        ? "Este rol lo tiene 1 usuario: lo que guardes le aplica en cuanto vuelva a cargar el sistema."
        : `Este rol lo tienen ${n} usuarios: lo que guardes les aplica a todos en cuanto vuelvan a cargar el sistema.`;
});

// Contadores del footer ("X admin · Y colaborador"): permisos ACTIVOS por contexto.
// 7-dic-2026: un permiso que está en dos módulos cuenta una vez (antes la ventana decía 303 y la lista 300).
const countChecked = (ctx) => {
    const marcados = new Set();
    for (const tab in fieldsJson.value) {
        if (ctx === "panel" && tab === "app") continue; // la app tiene su sección
        fieldsJson.value[tab].forEach((f) => {
            if (f.value && contextOf(f.field) === ctx) marcados.add(f.field);
        });
    }
    return marcados.size;
};
const panelCount = computed(() => countChecked("panel"));
const portalCount = computed(() => countChecked("portal"));
const appCount = computed(() => new Set((fieldsJson.value.app || []).filter((f) => f.value).map((f) => f.field)).size);

// 2026-11-02: los permisos se vuelven a pedir cada vez que se abre la ventana (antes solo al
// cambiar de rol, y reabrir el mismo mostraba lo de la vez anterior). Hasta tenerlos no se
// puede guardar: con la carga a medias, las casillas no reflejan el rol y guardar le quitaría
// lo que no salió marcado.
const loadedFor = ref(0);
const saving = ref(false);
const catalogFailed = ref(false);
const errorCarga = ref(false);
const canSave = computed(
    () => !!props.entityId && loadedFor.value === props.entityId
);
let loadSeq = 0;

const getPermissions = async () => {
    const seq = ++loadSeq;
    loadedFor.value = 0;
    errorCarga.value = false;
    try {
        if (props.entityType === "user") {
            const response = await getPermissionsForUser(props.entityId);
            if (seq !== loadSeq) return;
            permissions.value = response.permissions;
            allPromotions.value = response.all_promotions;
            avaiablesPromotions.value = response.avaiables_promotions;
        } else {
            const response = await getPermissionsForRole(props.entityId);
            if (seq !== loadSeq) return;
            permissions.value = response.permissions;
            roleScopes.value = response.scopes || {};
        }
        applyPermissions();
        applyScopes();
        loadedFor.value = props.entityId;
    } catch (error) {
        console.log(error);
        // 7-dic-2026: antes se quedaba «Cargando…» para siempre sin decir nada.
        if (seq === loadSeq) errorCarga.value = true;
    }
};

watch(
    () => [props.showModal, props.entityId],
    ([show, id]) => {
        if (show && id) {
            getPermissions();
            if (catalogFailed.value) loadCatalog();
        }
    },
    { immediate: true }
);

// 7-dic-2026: cada vez que se abre, la búsqueda y el filtro empiezan vacíos y el cursor queda en el buscador.
watch(
    () => props.showModal,
    (show) => {
        if (!show) return;
        consulta.value = "";
        filtro.value = "todos";
        nextTick(() => inputBuscar.value?.focus());
    },
    { immediate: true }
);

/**
 * Recorre los campos una sola vez (versión robusta del PermissionUser original):
 * fija value=true/false según el Set de permisos. Para roles el resultado es
 * idéntico (checked sii el permiso está en la lista). Promociones solo en user.
 */
const applyPermissions = () => {
    const permSet = new Set(permissions.value);
    for (const tab in fieldsJson.value) {
        fieldsJson.value[tab].forEach((field) => {
            field.value = permSet.has(field.field);
        });
    }
    if (hasPromotions.value) {
        const avaiables = avaiablesPromotions.value.map((p) => p.id);
        allPromotions.value.forEach((p) => {
            p.value = avaiables.includes(p.id);
        });
    }
};

// Pestaña dinámica "Otros": expone cualquier permiso de BD no curado (item #71)
const loadCatalog = async () => {
    const { permissions: catalog, contexts, descriptions, scopeable, failed } =
        await getPermissionsCatalog();
    catalogFailed.value = !!failed;
    if (failed) return;
    contextByName.value = contexts || {};
    scopeableByName.value = scopeable || {};
    // 2-dic-2026: los permisos no curados van a su módulo (pestaña existente o nueva); «Otros», solo lo que no tiene.
    const porModulo = buildModuleTabs(catalog, descriptions, contexts);
    const nuevas = [];
    for (const [ref, { fields, accordions: accs }] of Object.entries(porModulo)) {
        const existente = ref !== "otros" && !MODULOS_NUEVOS[ref] && fieldsJson.value[ref];
        if (existente) {
            // Se suman sin repetir (el catálogo se vuelve a cargar al abrir otra vez la ventana).
            const ya = new Set(fieldsJson.value[ref].map((f) => f.field));
            fieldsJson.value[ref].push(...fields.filter((f) => !ya.has(f.field)));
            const acc = accordions.value[ref] || (accordions.value[ref] = []);
            accs.forEach((a) => { if (!acc.some((x) => x.filter === a.filter)) acc.push(a); });
            continue;
        }
        fieldsJson.value[ref] = fields;
        accordions.value[ref] = accs;
        if (!tabs.value.some((t) => t.ref === ref)) {
            nuevas.push({ ref, active: false, title: ref === "otros" ? "Otros / Sin categorizar" : MODULOS_NUEVOS[ref] || ref });
        }
    }
    nuevas.sort((a, b) => (a.ref === "otros") - (b.ref === "otros") || a.title.localeCompare(b.title, "es"));
    tabs.value.push(...nuevas);
    if (permissions.value.length) applyPermissions();
    applyScopes();
};

onMounted(loadCatalog);

const alTeclear = (ev) => {
    if (!props.showModal || Swal.isVisible()) return;
    if (ev.key === "Escape") {
        ev.preventDefault();
        updateShow(false);
    } else if (ev.key === "Enter" && (ev.ctrlKey || ev.metaKey)) {
        ev.preventDefault();
        updatePermissions();
    }
};
onMounted(() => {
    document.addEventListener("keydown", alTeclear);
    consultaAngosta?.addEventListener?.("change", alCambiarAncho);
});
onUnmounted(() => {
    document.removeEventListener("keydown", alTeclear);
    consultaAngosta?.removeEventListener?.("change", alCambiarAncho);
});

const preparePermissionsData = () => {
    let permissionsData = [];
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => {
            if (field.value) {
                permissionsData.push(field.field);
            }
        });
    }
    return permissionsData;
};

// Item #866 (Fase C): nombre_permiso => 'propios' solo para los que el admin
// eligió así. El backend asume 'todos' para cualquier permiso ausente aquí.
const prepareScopesData = () => {
    const scopesData = {};
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => {
            if (field.scope === "propios") {
                scopesData[field.field] = "propios";
            }
        });
    }
    return scopesData;
};

// Todos los permisos que muestra la ventana: el servidor solo quita de estos
// (PermissionController::update), así lo que no llegó a cargarse se queda como está.
const prepareShownData = () => {
    const shown = [];
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => shown.push(field.field));
    }
    return shown;
};

const escapeHtml = (text) =>
    String(text).replace(
        /[&<>"']/g,
        (c) =>
            ({
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                '"': "&quot;",
                "'": "&#39;",
            }[c])
    );

// 2026-11-02: antes de quitarle permisos al rol se dice cuáles y se pide confirmarlo.
// 7-dic-2026: también al agregar 10 o más de una vez, y dice a cuántos usuarios les aplica.
const MINIMO_PARA_CONFIRMAR_ALTAS = 10;
const confirmRemovals = async (checkedNames, shownNames) => {
    const checked = new Set(checkedNames);
    const shown = new Set(shownNames);
    const removed = [...new Set(permissions.value)].filter(
        (name) => shown.has(name) && !checked.has(name)
    );
    const guardados = new Set(permissions.value);
    const added = [...checked].filter((name) => !guardados.has(name));
    const confirmarAltas = added.length >= MINIMO_PARA_CONFIRMAR_ALTAS;
    if (!removed.length && !confirmarAltas) return true;

    const labels = {};
    for (const tabKey in fieldsJson.value) {
        fieldsJson.value[tabKey].forEach((field) => {
            labels[field.field] = field.label || field.field;
        });
    }
    const lista = (nombres) =>
        `<ul style="text-align:left;max-height:200px;overflow:auto">` +
        nombres
            .map(
                (name) =>
                    `<li>${escapeHtml(labels[name] || name)} <small class="text-muted">(${escapeHtml(name)})</small></li>`
            )
            .join("") +
        `</ul>`;
    const rol = escapeHtml(props.entityName);
    const partes = [];
    if (removed.length) partes.push(`<p>Al guardar, el rol ${rol} deja de tener:</p>` + lista(removed));
    if (confirmarAltas) partes.push(`<p>${removed.length ? "Y gana" : `Al guardar, el rol ${rol} gana`} ${added.length} permisos:</p>` + lista(added));
    if (textoUsuarios.value) partes.push(`<p class="small">${escapeHtml(textoUsuarios.value)}</p>`);

    const titulo = removed.length
        ? removed.length === 1
            ? "Se va a quitar 1 permiso"
            : `Se van a quitar ${removed.length} permisos`
        : `Se van a agregar ${added.length} permisos`;
    const result = await Swal.fire({
        icon: "warning",
        title: titulo,
        html: partes.join(""),
        showCancelButton: true,
        confirmButtonText: removed.length ? "Sí, guardar" : "Sí, agregarlos",
        cancelButtonText: "Revisar",
    });
    return result.isConfirmed;
};

const updatePermissions = async () => {
    if (!puedeGuardar.value) return;
    const permissionsToUpdate = preparePermissionsData();
    const resumen = resumenGuardado();

    let response;
    if (props.entityType === "user") {
        saving.value = true;
        try {
            response = await updatePermissionByUser(props.entityId, {
                permissions: permissionsToUpdate,
                promotions: allPromotions.value
                    .filter((p) => p.value)
                    .map((p) => p.id),
            });
        } finally {
            saving.value = false;
        }
    } else {
        const shown = prepareShownData();
        if (!(await confirmRemovals(permissionsToUpdate, shown))) return;
        saving.value = true;
        try {
            response = await updatePermissionByRole(props.entityId, {
                permissions: permissionsToUpdate,
                scopes: prepareScopesData(),
                shown,
                loaded: permissions.value,
            });
        } finally {
            saving.value = false;
        }
    }

    if (response.status == 200) {
        Swal.fire({
            toast: true,
            position: "top-end",
            icon: "success",
            titleText: `Permisos de ${props.entityName} guardados`,
            text: resumen,
            showConfirmButton: false,
            timer: 4000,
            timerProgressBar: true,
        });
        emit("update:showModal", false);
    } else {
        Swal.fire(
            "¡Error!",
            response.message || "Hubo un error al actualizar los permisos",
            "error"
        );
    }
};

// 7-dic-2026: cerrar con cambios sin guardar pregunta antes; lo que se ofrece por defecto es seguir editando.
const updateShow = async (newValue) => {
    if (!newValue && hayCambios.value && !saving.value) {
        const { agregar, quitar, alcance } = cambios.value;
        const n = agregar + quitar + alcance;
        const result = await Swal.fire({
            icon: "warning",
            title: n === 1 ? "Tienes 1 cambio sin guardar" : `Tienes ${n} cambios sin guardar`,
            html:
                `<p>En ${escapeHtml(props.entityName)}: ${escapeHtml(textoCambios.value)}.</p>` +
                `<p>Si cierras ahora, se pierden.</p>`,
            showCancelButton: true,
            confirmButtonText: "Seguir editando",
            cancelButtonText: "Descartar cambios",
            focusConfirm: true,
        });
        if (result.dismiss !== Swal.DismissReason.cancel) return;
        descartarCambios();
    }
    emit("update:showModal", newValue);
};
</script>

<style scoped>
/* 7-dic-2026: ventana de permisos rehecha con los colores, la letra y los radios del sistema (IBM Plex Sans, 14 px,
   radio 4 px, color principal --mn-principal). Bootstrap 5.0 no trae variables de color, así que los tonos van aquí
   y el modo oscuro (el ref darkMode de appConfig.js) los cambia con la clase pa-oscuro. */
.pa {
    --pa-fondo: #ffffff;
    --pa-fondo-2: #f6f7f9;
    --pa-hover: #f3f5f8;
    --pa-borde: #e9e9ef;
    --pa-borde-fuerte: #ced4da;
    --pa-texto: #343a40;
    --pa-texto-2: #495057;
    --pa-tenue: #626779;
    --pa-marca: #fff1bf;
    --pa-cambio-fondo: #fff4de;
    --pa-cambio-texto: #8a5300;
    --pa-principal: var(--mn-principal, #1e88e5);
    --pa-principal-texto: var(--mn-principal-texto, #1565c0);
    --pa-principal-suave: var(--mn-principal-suave, #dceefc);
    --pa-sobre-suave: var(--mn-sobre-suave, #0c447c);
    color: var(--pa-texto-2);
}
.pa.pa-oscuro {
    --pa-fondo: #313533;
    --pa-fondo-2: #2a2e2c;
    --pa-hover: #363a38;
    --pa-borde: #3b403d;
    --pa-borde-fuerte: #4a504c;
    --pa-texto: #e2e6ea;
    --pa-texto-2: #ced4da;
    --pa-tenue: #a6adb6;
    --pa-marca: rgba(255, 200, 60, 0.28);
    --pa-cambio-fondo: rgba(255, 176, 32, 0.16);
    --pa-cambio-texto: #ffc870;
}

/* ---------- Barra superior ---------- */
.pa-barra {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding-bottom: 1rem;
    margin-bottom: 1rem;
    border-bottom: 1px solid var(--pa-borde);
}
.pa-barra-fila {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
}
.pa-buscar {
    position: relative;
    flex: 1 1 22rem;
    min-width: 16rem;
}
.pa-buscar-icono {
    position: absolute;
    left: 0.85rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--pa-tenue);
    font-size: 0.85rem;
    pointer-events: none;
}
.pa-buscar-campo {
    width: 100%;
    height: 2.5rem;
    padding: 0 2.4rem 0 2.35rem;
    font-size: 0.875rem;
    color: var(--pa-texto);
    background: var(--pa-fondo);
    border: 1px solid var(--pa-borde-fuerte);
    border-radius: 4px;
    transition: border-color 0.15s ease-out, box-shadow 0.15s ease-out;
}
.pa-buscar-campo::placeholder {
    color: var(--pa-tenue);
    opacity: 1;
}
.pa-buscar-campo:focus {
    outline: none;
    border-color: var(--pa-principal);
    box-shadow: 0 0 0 3px rgba(var(--mn-principal-rgb, 30, 136, 229), 0.18);
}
.pa-buscar-borrar {
    position: absolute;
    right: 0.35rem;
    top: 50%;
    transform: translateY(-50%);
    width: 1.9rem;
    height: 1.9rem;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--pa-tenue);
}
.pa-buscar-borrar:hover {
    background: var(--pa-hover);
    color: var(--pa-texto);
}

/* Secciones: control segmentado */
.pa-secciones {
    display: inline-flex;
    padding: 3px;
    gap: 2px;
    background: var(--pa-fondo-2);
    border: 1px solid var(--pa-borde);
    border-radius: 6px;
}
.pa-seccion {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    height: 2.1rem;
    padding: 0 0.8rem;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--pa-texto-2);
    font-size: 0.8125rem;
    font-weight: 500;
    white-space: nowrap;
    transition: background-color 0.15s ease-out, color 0.15s ease-out;
}
.pa-seccion i {
    font-size: 0.8rem;
    color: var(--pa-tenue);
}
.pa-seccion:hover {
    color: var(--pa-texto);
}
.pa-seccion.activa {
    background: var(--pa-fondo);
    color: var(--pa-principal-texto);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08), 0 1px 4px rgba(0, 0, 0, 0.05);
}
.pa-seccion.activa i {
    color: var(--pa-principal-texto);
}

/* Números (conteos) */
.pa-num {
    font-size: 0.75rem;
    font-weight: 500;
    font-variant-numeric: tabular-nums;
    color: var(--pa-tenue);
}
.pa-num-con,
.pa-seccion.activa .pa-num {
    color: var(--pa-principal-texto);
}

/* Filtro */
.pa-barra-sub {
    gap: 0.5rem 1rem;
}
.pa-filtros {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 0.375rem;
}
.pa-filtro {
    height: 1.75rem;
    padding: 0 0.75rem;
    border: 1px solid var(--pa-borde);
    border-radius: 999px;
    background: var(--pa-fondo);
    color: var(--pa-texto-2);
    font-size: 0.75rem;
    font-weight: 500;
    transition: background-color 0.15s ease-out, border-color 0.15s ease-out, color 0.15s ease-out;
}
.pa-filtro:hover {
    border-color: var(--pa-borde-fuerte);
    color: var(--pa-texto);
}
.pa-filtro.activo {
    background: var(--pa-principal-suave);
    border-color: transparent;
    color: var(--pa-sobre-suave);
}
.pa-sinonimos {
    font-size: 0.75rem;
    color: var(--pa-tenue);
}
/* 8-dic-2026: ayuda plegada. */
.pa-ayuda {
    margin: -0.25rem 0 0.75rem;
    font-size: 0.8125rem;
    color: var(--pa-texto-2);
}
.pa-ayuda summary {
    display: inline-block;
    padding: 0.1rem 0.25rem;
    margin-left: -0.25rem;
    border-radius: 4px;
    color: var(--pa-principal-texto);
    font-weight: 500;
    cursor: pointer;
    list-style: none;
}
.pa-ayuda summary::-webkit-details-marker {
    display: none;
}
.pa-ayuda summary::before {
    content: "\25B8";
    display: inline-block;
    width: 1em;
    transition: transform 0.15s ease-out;
}
.pa-ayuda[open] summary::before {
    transform: rotate(90deg);
}
.pa-ayuda summary:hover {
    background: var(--pa-principal-suave);
    color: var(--pa-sobre-suave);
}
.pa-ayuda summary:focus-visible {
    outline: 2px solid var(--pa-principal);
    outline-offset: 2px;
}
.pa-ayuda ul {
    max-width: 48rem;
    margin: 0.5rem 0 0;
    padding-left: 1.25rem;
}
.pa-ayuda li + li {
    margin-top: 0.25rem;
}
.pa-sec-corto,
.pa-filtro-select {
    display: none;
}
/* A quién afecta, cargando o error de carga */
.pa-contexto {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin: 0 0 0.75rem;
    font-size: 0.8125rem;
    color: var(--pa-texto-2);
}
.pa-contexto .spinner-border {
    width: 0.875rem;
    height: 0.875rem;
    border-width: 0.15em;
    color: var(--pa-principal);
}
.pa-aviso {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin: 0 0 0.75rem;
    padding: 0.5rem 0.75rem;
    border-radius: 4px;
    background: #fdecea;
    color: #8a1c13;
    font-size: 0.8125rem;
}
.pa-aviso .pa-enlace {
    color: inherit;
    text-decoration: underline;
    text-underline-offset: 2px;
}
.pa-oscuro .pa-aviso {
    background: #4a2320;
    color: #ffd0cb;
}
/* Mientras carga, las casillas no reflejan el rol: se ven apagadas y no se pueden tocar. */
.pa-cargando .pa-cuerpo {
    opacity: 0.5;
    pointer-events: none;
}

/* ---------- Cuerpo: alto fijo y desplazamiento propio ---------- */
.pa-cuerpo {
    height: min(58vh, 620px);
    min-height: 320px;
}
.pa-cuerpo-web {
    display: grid;
    grid-template-columns: 15rem minmax(0, 1fr);
    gap: 1.25rem;
}
.pa-panel {
    height: 100%;
    overflow-y: auto;
    padding-right: 0.25rem;
    scrollbar-width: thin;
    scrollbar-color: var(--pa-borde-fuerte) transparent;
}

/* Lista de módulos */
.pa-modulos {
    display: flex;
    flex-direction: column;
    gap: 1px;
    height: 100%;
    overflow-y: auto;
    padding: 0.375rem;
    background: var(--pa-fondo-2);
    border: 1px solid var(--pa-borde);
    border-radius: 6px;
    scrollbar-width: thin;
    scrollbar-color: var(--pa-borde-fuerte) transparent;
}
.pa-modulo {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    width: 100%;
    min-height: 2.125rem;
    padding: 0.35rem 0.625rem;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--pa-texto-2);
    font-size: 0.8125rem;
    text-align: left;
    transition: background-color 0.12s ease-out, color 0.12s ease-out;
}
.pa-modulo:hover {
    background: var(--pa-hover);
    color: var(--pa-texto);
}
.pa-modulo.active {
    background: var(--pa-principal-suave);
    color: var(--pa-sobre-suave);
    font-weight: 600;
}
.pa-modulo.active .pa-num {
    color: var(--pa-sobre-suave);
}
.pa-modulo-nombre {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.pa-modulo-select {
    display: none;
    margin-bottom: 1rem;
}

/* Encabezado del módulo o sección */
.pa-modulo-cab {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.25rem 0.75rem;
    margin-bottom: 1.25rem;
}
.pa-modulo-cab h5 {
    margin: 0;
    font-size: 1.0625rem;
    font-weight: 600;
    color: var(--pa-texto);
}
.pa-modulo-cab span {
    font-size: 0.8125rem;
    color: var(--pa-tenue);
}

/* Grupos */
.pa-grupo + .pa-grupo {
    margin-top: 1.5rem;
}
.pa-grupo-cab {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 0.5rem;
}
.pa-grupo-cab h6 {
    margin: 0;
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--pa-texto);
}
.pa-grupo-der {
    display: inline-flex;
    align-items: baseline;
    gap: 0.5rem;
}
.pa-grupo-der .pa-enlace {
    padding: 0.1rem 0.4rem;
}
.pa-punto {
    flex: none;
    width: 0.5rem;
    height: 0.5rem;
    margin-left: auto;
    border-radius: 50%;
    background: #e0a106;
}
.pa-punto + .pa-num {
    margin-left: 0.4rem;
}
.pa-nota {
    color: var(--pa-cambio-texto);
}
.pa-cuenta {
    font-size: 0.75rem;
    font-variant-numeric: tabular-nums;
    color: var(--pa-tenue);
    white-space: nowrap;
}

/* Lista de permisos */
.pa-lista {
    border: 1px solid var(--pa-borde);
    border-radius: 6px;
    background: var(--pa-fondo);
}
.pa-fila {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.625rem 0.875rem;
    transition: background-color 0.12s ease-out;
}
.pa-fila + .pa-fila {
    border-top: 1px solid var(--pa-borde);
}
.pa-fila:hover {
    background: var(--pa-hover);
}
.pa-fila:first-child {
    border-radius: 6px 6px 0 0;
}
.pa-fila:last-child {
    border-radius: 0 0 6px 6px;
}
/* Sub-permiso (#538): se mete bajo su permiso principal con una guía fina. */
.pa-fila-hija {
    padding-left: 2.75rem;
    position: relative;
}
.pa-fila-hija::before {
    content: "";
    position: absolute;
    left: 1.9rem;
    top: 0;
    bottom: 0;
    width: 1px;
    background: var(--pa-borde-fuerte);
}
.pa-fila + .pa-fila-hija {
    border-top-color: transparent;
}
.pa-fila + .pa-fila-hija::after {
    content: "";
    position: absolute;
    left: 2.75rem;
    right: 0;
    top: -1px;
    height: 1px;
    background: var(--pa-borde);
}
.pa-switch {
    flex: none;
    min-height: 0;
    margin: 0;
    padding-left: 2.5rem;
    padding-top: 0.0625rem;
}
.pa-switch .form-check-input {
    width: 2.125rem;
    height: 1.125rem;
    margin-top: 0;
    margin-left: -2.5rem;
    cursor: pointer;
}
.pa-switch .form-check-input:checked {
    background-color: var(--pa-principal);
    border-color: var(--pa-principal);
}
.pa-switch .form-check-input:focus {
    box-shadow: 0 0 0 3px rgba(var(--mn-principal-rgb, 30, 136, 229), 0.22);
}
/* 7-dic-2026: con el teclado el foco se ve claro (una regla global quitaba el contorno). */
.pa-switch .form-check-input:focus-visible {
    outline: 2px solid var(--pa-principal);
    outline-offset: 2px;
    box-shadow: none;
}
.pa button:focus-visible,
.pa select:focus-visible,
.pa input[type="search"]:focus-visible,
.pa input[type="text"]:focus-visible {
    outline: 2px solid var(--pa-principal) !important;
    outline-offset: 2px;
}
.pa-texto {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    margin: 0;
    cursor: pointer;
}
.pa-etiqueta {
    font-size: 0.875rem;
    font-weight: 500;
    line-height: 1.3;
    color: var(--pa-texto);
}
.pa-desc {
    font-size: 0.75rem;
    font-weight: 400;
    line-height: 1.35;
    color: var(--pa-tenue);
}
.pa-desc:empty {
    display: none;
}
.pa-extra {
    flex: none;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-left: auto;
}
.pa-alcance-campo {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    margin: 0;
    font-size: 0.75rem;
    color: var(--pa-tenue);
}
.pa-alcance {
    width: auto;
    min-width: 7.5rem;
    padding-top: 0.125rem;
    padding-bottom: 0.125rem;
    font-size: 0.75rem;
}
.pa-cambio {
    padding: 0.125rem 0.5rem;
    border-radius: 999px;
    background: var(--pa-cambio-fondo);
    color: var(--pa-cambio-texto);
    font-size: 0.6875rem;
    font-weight: 600;
    white-space: nowrap;
}
.pa-tag {
    display: inline-block;
    margin-left: 0.5rem;
    padding: 0 0.4rem;
    border-radius: 4px;
    border: 1px solid var(--pa-borde-fuerte);
    color: var(--pa-tenue);
    font-size: 0.6875rem;
    font-weight: 500;
    vertical-align: 1px;
}
.pa-marca {
    padding: 0 1px;
    border-radius: 2px;
    background: var(--pa-marca);
    color: inherit;
}
.pa-ir {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.2rem 0.45rem;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--pa-tenue);
    font-size: 0.75rem;
    font-weight: 500;
    white-space: nowrap;
    transition: color 0.12s ease-out, background-color 0.12s ease-out;
}
.pa-fila:hover .pa-ir,
.pa-fila:focus-within .pa-ir {
    color: var(--pa-principal-texto);
}
@media (hover: none) {
    .pa-ir {
        color: var(--pa-principal-texto);
    }
}
.pa-ir i {
    font-size: 0.65rem;
}
.pa-ir:hover,
.pa-ir:focus-visible {
    background: var(--pa-principal-suave);
    color: var(--pa-sobre-suave);
}

/* Resumen de la búsqueda */
.pa-resumen {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 1rem;
    font-size: 0.8125rem;
    color: var(--pa-tenue);
}
.pa-resumen:empty {
    display: none;
}
.pa-resumen strong {
    color: var(--pa-texto);
}
.pa-resumen-acciones {
    display: inline-flex;
    gap: 0.25rem;
}
.pa-enlace {
    padding: 0.2rem 0.5rem;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--pa-principal-texto);
    font-size: 0.75rem;
    font-weight: 500;
}
.pa-enlace:hover {
    background: var(--pa-principal-suave);
    color: var(--pa-sobre-suave);
}

/* Vacío */
.pa-vacio {
    padding: 2.5rem 1rem;
    text-align: center;
    color: var(--pa-tenue);
}
.pa-vacio i {
    font-size: 1.25rem;
    margin-bottom: 0.75rem;
    opacity: 0.7;
}
.pa-vacio p {
    margin: 0;
    font-size: 0.875rem;
    color: var(--pa-texto-2);
}
.pa-vacio .pa-vacio-ayuda {
    margin-top: 0.25rem;
    font-size: 0.8125rem;
    color: var(--pa-tenue);
}

/* «Ver en su módulo»: el permiso queda resaltado un momento. */
.perm-destacado {
    background: var(--pa-principal-suave) !important;
    box-shadow: inset 0 0 0 1px var(--pa-principal);
    transition: background-color 0.6s ease-out;
}

/* Pie */
.pa-pie-conteo {
    color: var(--pa-tenue);
}
.pa-pie {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 1rem;
    font-size: 0.8125rem;
    color: var(--pa-tenue);
}
.pa-pie strong {
    font-variant-numeric: tabular-nums;
    color: inherit;
    font-weight: 600;
}
.pa-pendientes {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.25rem 0.65rem;
    border: 0;
    border-radius: 999px;
    background: var(--pa-cambio-fondo);
    color: var(--pa-cambio-texto);
    font-size: 0.75rem;
    font-weight: 600;
}
.pa-pendientes i {
    font-size: 0.45rem;
}
.pa-pendientes:hover {
    filter: brightness(0.97);
}
/* Cancelar y Guardar de esta ventana: el azul oscuro de la paleta para que el texto blanco se lea (5.7:1). */
.btn.pa-guardar {
    color: #fff;
    background: var(--mn-principal-activo, #1565c0);
    border-color: var(--mn-principal-activo, #1565c0);
}
.btn.pa-guardar:hover:not(:disabled) {
    background: var(--mn-sobre-suave, #0c447c);
    border-color: var(--mn-sobre-suave, #0c447c);
}
.btn.pa-cancelar {
    color: #343a40;
    background: #fff;
    border-color: #ced4da;
}
.btn.pa-cancelar:hover {
    background: #f3f5f8;
}
.btn.pa-cancelar.pa-oscuro {
    color: #e2e6ea;
    background: transparent;
    border-color: #4a504c;
}
.btn.pa-cancelar.pa-oscuro:hover {
    background: #363a38;
}
.btn.pa-guardar:focus-visible,
.btn.pa-cancelar:focus-visible {
    outline: 2px solid var(--mn-principal, #1e88e5);
    outline-offset: 2px;
    box-shadow: none;
}

/* Pantallas angostas: la lista de módulos pasa a un selector arriba. */
@media (max-width: 767.98px) {
    /* La barra ocupa más alto en el teléfono: el cuerpo se ajusta para que el pie siga a la vista. */
    .pa-cuerpo {
        height: max(300px, calc(100vh - 28rem));
        min-height: 0;
    }
    .pa-cuerpo-web {
        grid-template-columns: minmax(0, 1fr);
    }
    .pa-modulos {
        display: none;
    }
    .pa-modulo-select {
        display: block;
    }
    .pa-secciones {
        width: 100%;
    }
    .pa-seccion {
        flex: 1 1 0;
        min-width: 0;
        height: auto;
        min-height: 2.5rem;
        justify-content: center;
        flex-wrap: wrap;
        gap: 0 0.3rem;
        padding: 0.3rem 0.4rem;
        font-size: 0.75rem;
        line-height: 1.2;
        white-space: normal;
        text-align: center;
    }
    .pa-seccion i {
        display: none;
    }
    .pa-sec-largo,
    .pa-filtros {
        display: none;
    }
    .pa-sec-corto {
        display: inline;
    }
    .pa-filtro-select {
        display: block;
        width: auto;
        min-width: 11rem;
    }
    /* El texto sigue junto a su interruptor; las etiquetas y el alcance van debajo del texto. */
    .pa-fila {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        column-gap: 0.75rem;
        row-gap: 0.375rem;
    }
    .pa-extra {
        grid-column: 2;
        flex-wrap: wrap;
        margin-left: 0;
    }
    .pa-extra:empty {
        display: none;
    }
    .pa-ir {
        margin-left: auto;
    }
    /* Pie compacto: lo pendiente, Cancelar y Guardar (los conteos ya están en las secciones). */
    .pa-pie-conteo {
        display: none;
    }
}
/* Teléfono: la ventana ocupa toda la pantalla y el cuerpo usa el alto que queda. */
@media (max-width: 575.98px) {
    .pa-cuerpo {
        height: auto;
        min-height: 0;
    }
}
</style>
