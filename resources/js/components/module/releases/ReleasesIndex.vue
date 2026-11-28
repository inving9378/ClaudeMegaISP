<template>
    <div class="container my-5 release-timeline" :class="{ 'torre-acoplada': dockPx > 0 }" :style="dockPx > 0 ? { '--jcd-dock': dockPx + 'px' } : null">

        <!-- ── Encabezado: la Torre de control es el contenedor/hub ── -->
        <div class="d-flex align-items-center gap-2 mb-3">
            <i class="bi bi-broadcast-pin fs-4"></i>
            <h1 class="h4 fw-bold mb-0">Torre de control V2</h1>
            <!-- Item #827 (Jarvis Parte 3b, Fase 3) — drawer del chat de sugerencias, a la
                 derecha del título para que se vea desde cualquier pestaña de la Torre. -->
            <!-- #1068 — uso de la suscripción de Claude con la que trabajan las terminales. -->
            <!-- Limpieza de la Hoja de ruta: la cola en vivo, con la misma regla del despachador. -->
            <torre-cola-resumen class="ms-auto" />
            <torre-cuota-plan />
            <jarvis-chat-drawer :user-id="user_id" :pestana="tab" @dock="dockPx = $event" />
        </div>

        <!-- Item #891 §3 — alerta anticipada del certificado TLS en la CABECERA, no solo en el
             panel de Salud del entorno: es el único fallo de la lista que se lleva la Torre entera
             consigo, así que hay que verlo aunque no estés en esa pestaña. Solo se pinta a <30 días
             (mismo umbral 'amarillo'/'rojo' que calcula el backend); si el aviso no carga, no se
             muestra nada (no es crítico para el resto de la Torre). -->
        <div v-if="certAviso && certAviso.estado !== 'verde'"
             class="alert mb-3 py-2 px-3"
             :class="certAviso.estado === 'rojo' ? 'alert-danger' : 'alert-warning'">
            <i class="bi bi-shield-exclamation me-1"></i>
            <b>Certificado TLS de {{ certAviso.host }}</b> expira en <b>{{ certAviso.dias_restantes }} días</b>.
            Renuévalo antes de que expire — si expira, se pierde la Torre completa (incluido este aviso).
        </div>

        <!-- #1073 — IA del sistema ciega (llave rechazada, sin saldo o sin cuota): sin esto el
             supervisor escala todo y el circuito solo parece prudente. -->
        <div v-if="iaAviso && iaAviso.estado === 'rojo'"
             class="alert alert-danger mb-2 py-1 px-3 d-flex align-items-center gap-2 text-truncate"
             style="white-space:nowrap">
            <i class="bi bi-robot"></i>
            <b>La IA del sistema está ciega.</b>
            <span class="text-truncate">{{ iaAviso.mensaje }}</span>
            <a href="/integraciones" class="alert-link ms-auto">Integraciones</a>
        </div>

        <!-- Item #9991088 (Fase 3 de #9991086) — el checkout principal (/var/www/megaisp, lo que
             sirve dev.meganett.com.mx) puede quedar con archivos viejos en disco aunque `main` ya
             avance, si el sync post-merge no corrió. Antes eso se veía como un bug de frontend
             (#9991082); ahora se ve aquí. -->
        <div v-if="checkoutAviso && checkoutAviso.estado !== 'verde'"
             class="alert mb-2 py-1 px-3 d-flex align-items-center gap-2 text-truncate"
             style="white-space:nowrap"
             :class="checkoutAviso.estado === 'rojo' ? 'alert-danger' : 'alert-warning'"
             :title="`rama ${checkoutAviso.rama} · sha checkout ${checkoutAviso.sha_principal} · sha main ${checkoutAviso.sha_main} · ${checkoutAviso.commits_detras || 0} detrás, ${checkoutAviso.commits_adelante || 0} adelante`">
            <i class="bi bi-hdd-network"></i>
            <b>Checkout principal desincronizado.</b>
            <span v-if="checkoutAviso.mensaje" class="text-truncate">{{ checkoutAviso.mensaje }}</span>
            <a href="#" class="alert-link ms-auto" @click.prevent="tab = 'configuracion'">Ver</a>
        </div>

        <!-- Item #9990671 (F1) — banner rojo con el conteo de versiones no publicadas en
             GitHub. Si GitHub no respondió, aviso amarillo aparte (nunca se pinta en verde
             sin poder verificarlo). -->
        <div v-if="publicacionAviso && publicacionAviso.ok && publicacionAviso.no_publicadas > 0"
             class="alert alert-danger mb-2 py-1 px-3 d-flex align-items-center gap-2 text-truncate"
             style="white-space:nowrap">
            <i class="bi bi-cloud-slash"></i>
            <b>{{ publicacionAviso.no_publicadas }} versión(es) no publicada(s) en GitHub.</b>
            <a href="#" class="alert-link ms-auto" @click.prevent="subHistorial = 'versiones'; tab = 'historial-unico'">Ver lista</a>
        </div>
        <div v-else-if="publicacionAviso && !publicacionAviso.ok"
             class="alert alert-warning mb-3 py-2 px-3">
            <i class="bi bi-cloud-slash me-1"></i>
            No se pudo verificar el estado de publicación en GitHub ({{ publicacionAviso.error }}).
            Estado de todas las versiones: desconocido.
        </div>

        <!-- ── Sub-secciones de la Torre ── -->
        <ul class="nav nav-tabs mb-4">
            <li class="nav-item">
                <a class="nav-link" :class="{ active: tab === 'panorama' }" href="#" @click.prevent="tab = 'panorama'">
                    <i class="bi bi-speedometer2 me-1"></i> Panorama
                </a>
            </li>
            <li class="nav-item" v-if="tabsClasicas">
                <a class="nav-link" :class="{ active: tab === 'roadmap' }" href="#" @click.prevent="tab = 'roadmap'">
                    <i class="bi bi-map me-1"></i> Hoja de ruta
                </a>
            </li>
            <!-- Item #9990970 (CIRC-09 Fase 3) — árbol jerárquico Módulo→Épica→Item, aparte de
                 "Panorama" a propósito: todavía no tiene paneles de decisión (Fase 5) ni acciones
                 (Fase 6), así que "Panorama" sigue siendo donde Irving decide hasta que ese trabajo
                 aterrice. Cuando el árbol tenga paridad completa, este es el punto de swap. -->
            <li class="nav-item">
                <a class="nav-link" :class="{ active: tab === 'arbol' }" href="#" @click.prevent="tab = 'arbol'">
                    <i class="bi bi-list-nested me-1"></i> Módulos
                </a>
            </li>
            <li class="nav-item ms-2 align-self-center">
                <label class="form-check form-check-inline small text-muted mb-0" title="Muestra «Hoja de ruta» y «Módulos» como pestañas separadas, como antes">
                    <input type="checkbox" class="form-check-input" v-model="tabsClasicas" @change="onTabsClasicas"> Pestañas clásicas
                </label>
            </li>
            <li class="nav-item">
                <a class="nav-link" :class="{ active: tab === 'terminales' }" href="#" @click.prevent="tab = 'terminales'">
                    <i class="bi bi-terminal me-1"></i> Terminales
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" :class="{ active: tab === 'integracion' }" href="#" @click.prevent="tab = 'integracion'">
                    <i class="bi bi-diagram-3 me-1"></i> Para mergear
                </a>
            </li>
            <!-- #1146 (Paso 5c) — Historial único: acciones, actividad del equipo y versiones en una
                 sola pestaña con sub-selector. Cada sub-sección conserva su gate (la del equipo sigue
                 pidiendo torre.actividad.view). Las pestañas viejas siguen detrás del interruptor
                 `pestanasViejas` y se retiran al final. -->
            <li class="nav-item">
                <a class="nav-link" :class="{ active: tab === 'historial-unico' }" href="#" @click.prevent="tab = 'historial-unico'">
                    <i class="bi bi-clock-history me-1"></i> Historial
                </a>
            </li>
            <template v-if="pestanasViejas">
            <li class="nav-item">
                <a class="nav-link" :class="{ active: tab === 'acciones' }" href="#" @click.prevent="tab = 'acciones'">
                    <i class="bi bi-list-check me-1"></i> Historial de acciones
                </a>
            </li>
            <!-- Item #9990375 — gateada aparte de la Torre en general: torre.actividad.view,
                 por defecto solo super-administrator + DESARROLLADOR. -->
            <li class="nav-item" v-if="hasPermission.data.canView('torre.actividad.view')">
                <a class="nav-link" :class="{ active: tab === 'actividad-equipo' }" href="#" @click.prevent="tab = 'actividad-equipo'">
                    <i class="bi bi-people me-1"></i> Actividad del equipo
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" :class="{ active: tab === 'historial' }" href="#" @click.prevent="tab = 'historial'">
                    <i class="bi bi-clock-history me-1"></i> Historial de versiones
                </a>
            </li>
            </template>
            <!-- #2200 — solo con roadmap.control.view y habilitada en la instancia (lo decide el servidor). -->
            <li class="nav-item" v-if="control_desarrollo">
                <a class="nav-link" :class="{ active: tab === 'control' }" href="#" @click.prevent="tab = 'control'">
                    <i class="bi bi-clipboard-data me-1"></i> Control de desarrollo
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" :class="{ active: tab === 'configuracion' }" href="#" @click.prevent="tab = 'configuracion'">
                    <i class="bi bi-gear me-1"></i> Configuración
                </a>
            </li>
            <!-- Engrane de configuración de la Torre. Va al final, empujado con margin-left:auto
                 (dentro del propio componente) para que no dependa del ancho de las pestañas.
                 #648 — ya NO abre un tablero propio: trae a la pestaña «Configuración», que es la
                 única pantalla de configuración. Tres lugares mostrando lo mismo era la queja. -->
            <torre-config-panel @abrir-configuracion="tab = 'configuracion'" />
        </ul>

        <!-- ── Tab: Configuración de la Torre (#648) ── -->
        <!-- #649 — RED DE SEGURIDAD. Un error de render en una sub-pestaña dejaba el panel EN
             BLANCO: Vue desmonta el subárbol y el único rastro queda en la consola del navegador,
             que nadie tiene abierta. Una pantalla en blanco no dice si falta desplegar, si reventó
             o si es que no hay datos. Ahora dice cuál de las tres. -->
        <div v-if="errorTab" class="alert alert-danger">
            <b>⚠ Esta pestaña no pudo pintarse.</b>
            <div class="small mt-1"><code>{{ errorTab }}</code></div>
            <div class="small text-muted mt-1">
                El resto de la Torre sigue funcionando. Si acabas de desplegar, recarga con Ctrl+F5;
                si persiste, este texto es el error exacto.
            </div>
            <button class="btn btn-sm btn-outline-secondary mt-2" @click="errorTab = ''">Reintentar</button>
        </div>
        <torre-configuracion v-else-if="tab === 'configuracion'" :key="'cfg-' + reintentos" />

        <!-- ── Tab: Control de desarrollo (#2200) — se monta y pide datos solo al abrirla ── -->
        <control-desarrollo v-if="tab === 'control' && control_desarrollo && !errorTab" :key="'ctl-' + reintentos" />

        <!-- ── Tab: Hoja de ruta ── -->
        <roadmap-tab v-if="tab === 'roadmap'" />

        <!-- ── Sub-sección: Panorama (dashboard de la Torre) ── -->
        <torre-control v-if="tab === 'panorama'" :user-id="user_id" @ir-a="tab = $event" />

        <!-- ── Sub-sección: Árbol jerárquico (#9990970, CIRC-09 Fase 3) ── -->
        <torre-panorama-arbol v-if="tab === 'arbol' && tabsClasicas" />
        <torre-modulos v-if="tab === 'arbol' && !tabsClasicas" />

        <!-- ── Sub-sección: Terminales en vivo (rejilla por sesión, #350) ── -->
        <torre-terminales v-if="tab === 'terminales'" />

        <!-- ── Sub-sección: Integración / Ramas ── -->
        <integracion-ramas v-if="tab === 'integracion'" />

        <!-- ── Sub-sección: Historial de acciones (Fase 8, Épica #874, #885) ── -->
        <!-- #1146 — Historial único con sub-selector -->
        <ul v-if="tab === 'historial-unico'" class="nav nav-pills mb-3">
            <li class="nav-item">
                <a class="nav-link py-1" :class="{ active: subHistorial === 'acciones' }" href="#" @click.prevent="subHistorial = 'acciones'">Acciones</a>
            </li>
            <li class="nav-item" v-if="hasPermission.data.canView('torre.actividad.view')">
                <a class="nav-link py-1" :class="{ active: subHistorial === 'actividad-equipo' }" href="#" @click.prevent="subHistorial = 'actividad-equipo'">Equipo</a>
            </li>
            <li class="nav-item">
                <a class="nav-link py-1" :class="{ active: subHistorial === 'versiones' }" href="#" @click.prevent="subHistorial = 'versiones'">Versiones</a>
            </li>
        </ul>
        <torre-historial-acciones v-if="tab === 'acciones' || (tab === 'historial-unico' && subHistorial === 'acciones')" />

        <!-- ── Sub-sección: Actividad del equipo (#9990375) ── -->
        <torre-actividad-equipo v-if="(tab === 'actividad-equipo' || (tab === 'historial-unico' && subHistorial === 'actividad-equipo')) && hasPermission.data.canView('torre.actividad.view')" />

        <!-- ── Tab: Historial ── -->
        <template v-if="tab === 'historial' || (tab === 'historial-unico' && subHistorial === 'versiones')">
        <div class="d-flex justify-content-between align-items-center mb-5">
            <h2 class="fw-bold">Historial de versiones</h2>
            <button
                class="btn btn-primary px-3 py-2 fw-semibold"
                type="button"
                @click="showModal()"
                v-if="hasPermission.data.canView('release_add_release')"
            >
                + Nueva versión
            </button>
        </div>

        <!-- Timeline -->
        <div class="timeline-wrapper position-relative">
            <div
                v-for="(release, index) in releases"
                :key="release.id"
                class="timeline-item d-flex align-items-start mb-5"
                :class="index % 2 === 0 ? 'flex-row' : 'flex-row-reverse'"
            >
                <div
                    class="timeline-line position-absolute top-0 start-50 translate-middle-x"
                ></div>
                <div class="timeline-dot position-relative bg-primary"></div>

                <div
                    class="timeline-card shadow-sm rounded-4 p-4"
                    :class="
                        index % 2 === 0
                            ? 'ms-auto text-start'
                            : 'me-auto text-start'
                    "
                >
                    <h4
                        class="fw-bold text-dark mb-2 cursor-pointer"
                        @click="copyToClipboard(release.version)"
                        title="Haz clic para copiar"
                    >
                        {{ release.version }}
                        <i
                            v-if="copiedVersion === release.version"
                            class="bi bi-check2 text-success ms-2"
                        ></i>
                    </h4>

                    <hr />

                    <!-- Título en línea -->
                    <div class="d-flex align-items-center mb-2">
                        <strong class="me-2">Título:</strong>
                        <p class="text-muted">{{ release.title }}</p>
                    </div>

                    <!-- Descripción debajo -->
                    <div>
                        <strong>Descripción:</strong>
                        <p class="text-muted mb-3">{{ release.summary }}</p>
                    </div>
                    <div
                        class="d-flex justify-content-between align-items-center mb-2"
                    >
                        <span
                            v-if="release.reversibilidad"
                            class="badge"
                            :class="reversibilidadClase(release.reversibilidad.estado)"
                            :title="reversibilidadTooltip(release.reversibilidad)"
                        >
                            <i class="bi me-1" :class="reversibilidadIcono(release.reversibilidad.estado)"></i>
                            {{ reversibilidadTexto(release.reversibilidad.estado) }}
                            <template v-if="release.reversibilidad.estado === 'con_perdida' && release.reversibilidad.peor">
                                ({{ release.reversibilidad.peor.filas_nuevas }} filas)
                            </template>
                        </span>
                        <!-- Item #9990671 (F1) — estado real de publicación en GitHub por
                             versión (verde=publicada, rojo=no publicada, gris=desconocido). -->
                        <span
                            v-if="publicacionEstadoDe(release.version)"
                            class="badge ms-1"
                            :class="publicacionClase(publicacionEstadoDe(release.version))"
                            :title="publicacionTooltip(publicacionEstadoDe(release.version))"
                        >
                            <i class="bi me-1" :class="publicacionIcono(publicacionEstadoDe(release.version))"></i>
                            {{ publicacionTexto(publicacionEstadoDe(release.version)) }}
                        </span>
                    </div>
                    <div
                        class="d-flex justify-content-between align-items-center"
                    >
                        <small class="fw-semibold text-secondary">
                            {{ formatDate(release.release_date) }}
                        </small>
                        <div>
                            <button
                                v-if="release.tag_exists === false && hasPermission.data.canView('release_add_release')"
                                class="btn btn-sm btn-outline-warning me-2"
                                @click="redeploy(release)"
                                :disabled="redeployingId === release.id"
                                title="Esta versión está registrada pero su tag no existe en git: no se publicó. Re-lanza el deploy."
                            >
                                <span v-if="redeployingId === release.id" class="spinner-border spinner-border-sm me-1"></span>
                                <i v-else class="bi bi-arrow-clockwise me-1"></i>
                                Re-desplegar
                            </button>
                            <button
                                class="btn btn-sm btn-outline-secondary me-2"
                                @click="showModal(release)"
                                v-if="
                                    hasPermission.data.canView(
                                        'release_edit_release'
                                    )
                                "
                            >
                                Editar
                            </button>
                            <button
                                class="btn btn-sm btn-outline-dark me-2"
                                @click="verPlanRegreso(release)"
                                :disabled="planRegresoLoadingId === release.id"
                                title="Genera un documento de regreso a esta versión (checkout, migraciones, verificación). No ejecuta nada — es para revisar y correr a mano en producción."
                            >
                                <span v-if="planRegresoLoadingId === release.id" class="spinner-border spinner-border-sm me-1"></span>
                                <i v-else class="bi bi-file-earmark-text me-1"></i>
                                Plan de regreso
                            </button>
                            <button
                                class="btn btn-sm btn-outline-primary"
                                @click="goToVersion(release)"
                            >
                                Ver más
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Loader -->
        <div v-if="isLoading" class="text-center py-4">
            <div class="spinner-border text-primary" role="status"></div>
            <p class="text-muted mt-2">Cargando más versiones...</p>
        </div>

        <releases-crud
            ref="crudModal"
            :id="currentId"
            @save="refreshList"
            @deploy-started="onDeployStarted"
        />
        <deploy-progress-modal
            ref="deployModal"
            :deployment-id="activeDeploymentId"
            :version="activeDeploymentVersion"
            @closed="onDeployClosed"
        />

        <!-- Item #1021 (sub-item 5/5 de #1012) — Plan de regreso: documento de solo lectura,
             no ejecuta nada. Irving lo revisa y lo corre a mano en producción. -->
        <div class="modal fade" id="planRegresoModal" data-bs-backdrop="static" data-backdrop="static">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h6 class="m-0">Plan de regreso — {{ planRegresoVersion }}</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <div v-if="planRegresoLoadingId" class="text-center py-4">
                            <div class="spinner-border text-primary" role="status"></div>
                        </div>
                        <pre v-else class="plan-regreso-pre">{{ planRegresoMarkdown }}</pre>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary" @click="copiarPlanRegreso" :disabled="!planRegresoMarkdown">
                            <i class="bi bi-clipboard me-1"></i> Copiar
                        </button>
                        <button class="btn btn-outline-primary" @click="descargarPlanRegreso" :disabled="!planRegresoMarkdown">
                            <i class="bi bi-download me-1"></i> Descargar .md
                        </button>
                        <button class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>
        </template><!-- /tab historial -->

    </div>
</template>

<script>
import { currentSearch } from "../../../hook/comunValues.js";
import { ref, onMounted, onBeforeUnmount, onErrorCaptured, reactive, watch } from "vue";
import axios from "axios";
import ReleasesCrud from "./ReleasesCrud.vue";
import RoadmapTab from "./torre-control/RoadmapTab.vue";
import TorreModulos from "./torre-control/TorreModulos.vue";
import TorreControl from "./torre-control/TorreControl.vue";
import TorrePanoramaArbol from "./torre-control/TorrePanoramaArbol.vue";
import TorreTerminales from "./torre-control/TorreTerminales.vue";
import TorreHistorialAcciones from "./torre-control/TorreHistorialAcciones.vue";
import TorreActividadEquipo from "./torre-control/TorreActividadEquipo.vue";
import IntegracionRamas from "./torre-control/IntegracionRamas.vue";
import JarvisChatDrawer from "./torre-control/JarvisChatDrawer.vue";
import TorreCuotaPlan from "./torre-control/TorreCuotaPlan.vue";
import TorreColaResumen from "./torre-control/TorreColaResumen.vue";
import DeployProgressModal from "./DeployProgressModal.vue";
import ControlDesarrollo from "./control-desarrollo/ControlDesarrollo.vue";
import Swal from "sweetalert2";
import Permission from "../../../helpers/Permission";
import { allViewHasPermission } from "../../../helpers/Request";

export default {
    name: "ReleasesIndex",
    components: { ReleasesCrud, RoadmapTab, TorreModulos, TorreControl, TorrePanoramaArbol, TorreTerminales, TorreHistorialAcciones, TorreActividadEquipo, IntegracionRamas, JarvisChatDrawer, TorreCuotaPlan, TorreColaResumen, DeployProgressModal, ControlDesarrollo },
    props: {
        releases: { type: String },
        next_page_url: { type: String },
        // #1030 — id del usuario en sesión, solo para guardar preferencias de la Torre en el navegador
        // separadas por usuario (p. ej. si «Detalle técnico» queda abierto). No viaja a ningún lado.
        user_id: { type: String, default: '' },
        // #2200 — '1' cuando el usuario puede ver Control de desarrollo en esta instancia.
        control_desarrollo: { type: String, default: '' },
    },
    setup(props) {
        // #648 — la pestaña inicial se puede fijar por query string (`/releases?tab=configuracion`).
        // Es lo que usan los engranes de fuera de esta pantalla para traer aquí en vez de abrir cada
        // uno su propio tablero. Un valor desconocido cae a 'panorama'.
        const TABS_VALIDAS = [...(props.control_desarrollo ? ['control'] : []), 'panorama', 'roadmap', 'terminales', 'integracion', 'acciones',
            'actividad-equipo', 'historial', 'historial-unico', 'configuracion'];
        // #1146 — interruptor de las pestañas viejas (acciones / equipo / versiones por separado).
        // Apagado: solo se ve «Historial». Los enlaces viejos (?tab=acciones…) caen al historial único.
        const pestanasViejas = ref(false);
        const subHistorial = ref('acciones');
        const tabInicial = (() => {
            try {
                const q = new URLSearchParams(currentSearch()).get('tab');
                if (['acciones', 'actividad-equipo', 'historial'].includes(q)) {
                    subHistorial.value = q === 'historial' ? 'versiones' : q;
                    return 'historial-unico';
                }
                return TABS_VALIDAS.includes(q) ? q : 'panorama';
            } catch (e) {
                return 'panorama';
            }
        })();
        // #1145 — interruptor de pestañas clásicas (Hoja de ruta + Módulos separadas). Por navegador.
        const tabsClasicas = ref(false);
        try { tabsClasicas.value = window.localStorage.getItem('torre_tabs_clasicas') === '1'; } catch (e) { /* sin storage */ }
        const tabInicialEf = (tabInicial === 'roadmap' && !tabsClasicas.value) ? 'arbol' : tabInicial;
        const tab = ref(tabInicialEf);
        const onTabsClasicas = () => {
            try { window.localStorage.setItem('torre_tabs_clasicas', tabsClasicas.value ? '1' : '0'); } catch (e) { /* sin storage */ }
            if (!tabsClasicas.value && tab.value === 'roadmap') tab.value = 'arbol';
        };
        const dockPx = ref(0); // #1112: ancho que Jarvis acoplado le quita a la Torre

        // Captura los errores de render de las sub-pestañas (Vue los propaga al padre). Devolver
        // `false` corta la propagación: el error se muestra aquí y no tumba la Torre entera.
        const errorTab = ref('');
        const reintentos = ref(0);
        onErrorCaptured((err) => {
            errorTab.value = (err && (err.message || String(err))) || 'error desconocido';
            return false;
        });
        watch(tab, () => { errorTab.value = ''; reintentos.value += 1; });
        const releases = ref(JSON.parse(props.releases));
        const nextPageUrl = ref(props.next_page_url);
        const isLoading = ref(false);

        const crudModal = ref(null);
        const deployModal = ref(null);
        const currentId = ref(null);
        const activeDeploymentId = ref(null);
        const activeDeploymentVersion = ref(null);
        const redeployingId = ref(null);
        const copiedVersion = ref(null);
        // Item #1021 — Plan de regreso (documento de solo lectura, no ejecuta nada)
        const planRegresoLoadingId = ref(null);
        const planRegresoVersion = ref("");
        const planRegresoMarkdown = ref("");
        const hasPermission = reactive({
            data: new Permission({}),
        });
        // Item #891 §3 — aviso de certificado en la cabecera, independiente de la pestaña activa.
        const certAviso = ref(null);
        // Item #9991088 (Fase 3 de #9991086) — aviso de desync del checkout principal vs main,
        // mismo endpoint que certAviso (una sola llamada alimenta los dos avisos de cabecera).
        const checkoutAviso = ref(null);
        const iaAviso = ref(null); // #1073 — IA del sistema ciega, mismo endpoint
        async function cargarSaludEntornoAvisos() {
            try {
                const { data } = await axios.get("/api/roadmap/torre/salud-entorno");
                certAviso.value = data.certificado || null;
                checkoutAviso.value = data.checkout_principal || null;
                iaAviso.value = data.ia || null;
            } catch (e) {
                certAviso.value = null; // best-effort: si falla, no hay banner, no se rompe la Torre
                checkoutAviso.value = null;
                iaAviso.value = null;
            }
        }

        // Item #9990671 (F1) — estado de publicación por versión, consultando GitHub por API
        // HTTPS (NUNCA SSH), cacheado 5 min en backend. `publicacionAviso.ok=false` significa
        // que GitHub no respondió: todas las versiones quedan 'desconocido' (nunca 'publicada').
        const publicacionAviso = ref(null);
        const publicacionEstados = ref({});
        async function cargarPublicacionEstado() {
            try {
                const { data } = await axios.get("/releases/publicacion-estado");
                publicacionAviso.value = data;
                publicacionEstados.value = data.estados || {};
            } catch (e) {
                publicacionAviso.value = null; // best-effort: si falla la llamada, sin badges ni banner
                publicacionEstados.value = {};
            }
        }

        const handleScroll = async () => {
            const scrollBottom =
                window.innerHeight + window.scrollY >=
                document.body.offsetHeight - 300;

            if (scrollBottom && nextPageUrl.value && !isLoading.value) {
                await loadMore();
            }
        };

        const loadMore = async () => {
            if (!nextPageUrl.value) return;
            isLoading.value = true;
            try {
                const { data } = await axios.get(nextPageUrl.value);
                releases.value.push(...data.data);
                nextPageUrl.value = data.next_page_url;
            } catch (e) {
                console.error("Error cargando más versiones", e);
            } finally {
                isLoading.value = false;
            }
        };

        const showModal = async (release = null) => {
            currentId.value = release ? release.id : null;
            await crudModal.value.load(currentId.value);
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('releaseModal')).show();
        };

        const refreshList = (saved) => {
            const i = releases.value.findIndex((r) => r.id === saved.id);
            if (i !== -1) releases.value[i] = saved;
            else releases.value.unshift(saved);
        };

        const formatDate = (date) =>
            new Date(date).toLocaleDateString("es-ES", {
                day: "numeric",
                month: "long",
                year: "numeric",
            });

        const onDeployStarted = ({ deploymentId, version }) => {
            activeDeploymentId.value = deploymentId;
            activeDeploymentVersion.value = version;
            // Pasar id/version directo: el prop del modal se actualiza recién
            // en el próximo tick, así el primer poll() arranca de inmediato.
            deployModal.value.open(deploymentId, version);
        };

        const onDeployClosed = (finalStatus) => {
            // Si el re-deploy terminó OK, el tag ya existe → oculta el botón sin recargar.
            if (finalStatus === "success" && activeDeploymentVersion.value) {
                const r = releases.value.find(
                    (x) => x.version === activeDeploymentVersion.value
                );
                if (r) r.tag_exists = true;
            }
            activeDeploymentId.value = null;
            activeDeploymentVersion.value = null;
        };

        const redeploy = async (release) => {
            const confirm = await Swal.fire({
                icon: "warning",
                title: `¿Re-desplegar ${release.version}?`,
                html: "Esta versión está registrada pero <strong>su tag no existe en git</strong> (no se publicó).<br>Se re-lanzará el pipeline: commit, tag, push a GitHub y deploy a <strong>producción</strong>.",
                showCancelButton: true,
                confirmButtonText: "Sí, re-desplegar",
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#d33",
            });
            if (!confirm.isConfirmed) return;

            redeployingId.value = release.id;
            try {
                const { data } = await axios.post(
                    `/releases/${release.id}/redeploy`
                );
                if (data.success) {
                    onDeployStarted({
                        deploymentId: data.deployment_id,
                        version: data.version,
                    });
                } else {
                    Swal.fire("No se pudo", data.message || "Error", "error");
                }
            } catch (e) {
                Swal.fire(
                    "Error",
                    e.response?.data?.message || "Error al re-desplegar",
                    "error"
                );
            } finally {
                redeployingId.value = null;
            }
        };

        const goToVersion = (release) => {
            window.location.href = `/releases/${release.version}`;
        };

        // Item #1021 — genera el plan de regreso (markdown) y lo muestra en un modal.
        // Solo lectura: no hace checkout ni migrate:rollback, no toca nada.
        const verPlanRegreso = async (release) => {
            planRegresoVersion.value = release.version;
            planRegresoMarkdown.value = "";
            planRegresoLoadingId.value = release.id;
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('planRegresoModal')).show();
            try {
                const { data } = await axios.get(`/releases/${release.id}/plan-regreso`);
                if (data.success) {
                    planRegresoMarkdown.value = data.markdown;
                } else {
                    planRegresoMarkdown.value = "No se pudo generar el plan.";
                }
            } catch (e) {
                planRegresoMarkdown.value =
                    e.response?.data?.message || "Error al generar el plan de regreso.";
            } finally {
                planRegresoLoadingId.value = null;
            }
        };

        const copiarPlanRegreso = async () => {
            try {
                await navigator.clipboard.writeText(planRegresoMarkdown.value);
                Swal.fire({
                    toast: true,
                    icon: "success",
                    title: "Plan copiado al portapapeles",
                    timer: 1500,
                    position: "bottom-end",
                    showConfirmButton: false,
                });
            } catch (e) {
                Swal.fire("Error", "No se pudo copiar el plan", "error");
            }
        };

        const descargarPlanRegreso = () => {
            const blob = new Blob([planRegresoMarkdown.value], { type: "text/markdown" });
            const url = URL.createObjectURL(blob);
            const a = document.createElement("a");
            a.href = url;
            a.download = `plan-de-regreso-${planRegresoVersion.value}.md`;
            a.click();
            URL.revokeObjectURL(url);
        };

        onMounted(async () => {
            window.addEventListener("scroll", handleScroll);
            hasPermission.data = new Permission(await allViewHasPermission());
            cargarSaludEntornoAvisos();
            cargarPublicacionEstado();
        });

        onBeforeUnmount(() =>
            window.removeEventListener("scroll", handleScroll)
        );

        const copyToClipboard = async (text) => {
            try {
                await navigator.clipboard.writeText(text);
                copiedVersion.value = text;

                // Mensaje temporal con SweetAlert (opcional)
                Swal.fire({
                    toast: true,
                    icon: "success",
                    title: "Versión copiada al portapapeles",
                    timer: 1500,
                    position: "bottom-end",
                    showConfirmButton: false,
                });

                // Quitar el check después de un momento
                setTimeout(() => (copiedVersion.value = null), 2000);
            } catch (err) {
                console.error("Error al copiar:", err);
                Swal.fire(
                    "Error",
                    err.message || "Hubo un error al copiar la versión",
                    "error"
                );
            }
        };

        // Item #1020: ventana de reversibilidad medida en filas nuevas — badge visible en la
        // tarjeta sin tener que abrirla. `release.reversibilidad` viene calculado del backend
        // (ReleaseReversibilityService::estadoPara).
        const REVERSIBILIDAD_UI = {
            limpio: { clase: "bg-success", icono: "bi-check-circle", texto: "Regreso limpio" },
            con_perdida: { clase: "bg-warning text-dark", icono: "bi-exclamation-triangle", texto: "Regreso con pérdida" },
            no_reversible: { clase: "bg-danger", icono: "bi-x-circle", texto: "No reversible" },
            sin_datos: { clase: "bg-secondary", icono: "bi-question-circle", texto: "Sin datos de reversibilidad" },
        };

        const reversibilidadClase = (estado) =>
            (REVERSIBILIDAD_UI[estado] || REVERSIBILIDAD_UI.sin_datos).clase;
        const reversibilidadIcono = (estado) =>
            (REVERSIBILIDAD_UI[estado] || REVERSIBILIDAD_UI.sin_datos).icono;
        const reversibilidadTexto = (estado) =>
            (REVERSIBILIDAD_UI[estado] || REVERSIBILIDAD_UI.sin_datos).texto;
        const reversibilidadTooltip = (rev) => {
            if (!rev) return "";
            if (rev.estado === "no_reversible") {
                return rev.motivo || "Esta versión no se puede regresar.";
            }
            if (rev.estado === "con_perdida" && rev.peor) {
                return `Tabla "${rev.peor.tabla}" (${rev.peor.criticidad}) tiene ${rev.peor.filas_nuevas} filas nuevas, por encima del umbral (${rev.peor.umbral}). Regresar esta versión perdería esas filas.`;
            }
            if (rev.estado === "limpio") {
                return "Ninguna tabla afectada por esta versión superó su umbral de filas nuevas: se puede regresar sin perder datos.";
            }
            return "Esta versión no tiene snapshot de filas para medir su ventana de reversibilidad (previa al mecanismo, o aún sin desplegar).";
        };

        // Item #9990671 (F1) — badge de estado de publicación por versión.
        const PUBLICACION_UI = {
            publicada: { clase: "bg-success", icono: "bi-cloud-check", texto: "Publicada en GitHub" },
            no_publicada: { clase: "bg-danger", icono: "bi-cloud-slash", texto: "No publicada en GitHub" },
            desconocido: { clase: "bg-secondary", icono: "bi-question-circle", texto: "Publicación: desconocida" },
        };
        const publicacionEstadoDe = (version) => publicacionEstados.value[version] || null;
        const publicacionClase = (estado) =>
            (PUBLICACION_UI[estado] || PUBLICACION_UI.desconocido).clase;
        const publicacionIcono = (estado) =>
            (PUBLICACION_UI[estado] || PUBLICACION_UI.desconocido).icono;
        const publicacionTexto = (estado) =>
            (PUBLICACION_UI[estado] || PUBLICACION_UI.desconocido).texto;
        const publicacionTooltip = (estado) => {
            if (estado === "publicada") return "Existe un GitHub Release con este tag.";
            if (estado === "no_publicada") return "No existe GitHub Release para este tag (o el tag no llegó a GitHub).";
            return "No se pudo consultar GitHub para verificar esta versión.";
        };

        return {
            pestanasViejas, subHistorial,
            dockPx,
            tab,
            tabsClasicas,
            onTabsClasicas,
            errorTab,
            reintentos,
            releases,
            crudModal,
            deployModal,
            currentId,
            activeDeploymentId,
            activeDeploymentVersion,
            redeployingId,
            redeploy,
            showModal,
            refreshList,
            onDeployStarted,
            onDeployClosed,
            formatDate,
            goToVersion,
            isLoading,
            copyToClipboard,
            copiedVersion,
            hasPermission,
            certAviso,
            checkoutAviso,
            iaAviso,
            publicacionAviso,
            publicacionEstadoDe,
            publicacionClase,
            publicacionIcono,
            publicacionTexto,
            publicacionTooltip,
            reversibilidadClase,
            reversibilidadIcono,
            reversibilidadTexto,
            reversibilidadTooltip,
            planRegresoLoadingId,
            planRegresoVersion,
            planRegresoMarkdown,
            verPlanRegreso,
            copiarPlanRegreso,
            descargarPlanRegreso,
        };
    },
};
</script>

<style scoped>
/* #1112 — Jarvis acoplado: la Torre cede el ancho del panel en vez de quedar tapada. */
.torre-acoplada { margin-left: 0; margin-right: var(--jcd-dock); max-width: none; width: auto; }
.plan-regreso-pre {
    white-space: pre-wrap;
    word-break: break-word;
    font-size: 0.85rem;
    background: #f8f9fa;
    border-radius: 6px;
    padding: 1rem;
    max-height: 60vh;
}
</style>
