<template>
    <div class="ea-wrap" :class="{ 'ea-dark': darkMode }">
        <section v-if="!puedeGestionar" class="ea-card">
            <div class="ea-body">Solo un super-administrador puede ver y cambiar los envíos automáticos.</div>
        </section>

        <template v-else-if="estado">
            <div v-if="estado.entorno_pruebas" class="ea-entorno" role="status">
                <b>Entorno de pruebas: los correos no salen.</b>
                <template v-if="estado.entorno_pruebas.buzon">
                    Todo correo va solo al buzón de pruebas {{ estado.entorno_pruebas.buzon }}, con el asunto
                    «{{ estado.entorno_pruebas.prefijo }}».
                </template>
                <template v-else>Todo correo se cancela y queda en el log.</template>
                El WhatsApp de facturación está bloqueado.
            </div>
            <section class="ea-card">
                <div class="ea-head">Avisos de cobro automáticos</div>
                <div class="ea-body">
                    <div class="ea-fila">
                        <div class="form-check form-switch m-0 ea-switch">
                            <input id="ea-interruptor" class="form-check-input" type="checkbox" role="switch"
                                   :checked="estado.encendido" :disabled="!!dialogo" @click.prevent="alternar" />
                            <label class="form-check-label" for="ea-interruptor">
                                <b>{{ estado.encendido ? "Encendidos" : "Apagados" }}</b>
                            </label>
                        </div>
                        <span class="ea-nota m-0">
                            <template v-if="estado.cambiado_at">
                                {{ estado.encendido ? "Encendidos" : "Apagados" }} por {{ estado.cambiado_por || "un proceso del sistema" }} ·
                                {{ fecha(estado.cambiado_at) }}
                            </template>
                            <template v-else>Sin registro de quién ni cuándo: el último cambio es anterior a esta pantalla.</template>
                        </span>
                    </div>
                    <div class="ea-fila ea-ritmo">
                        <b>Ritmo:</b>
                        <span class="ea-badge" :class="ritmoVista.clase">{{ ritmoVista.texto }}</span>
                        <button v-if="estado.encendido" type="button" class="btn btn-outline-primary btn-sm" @click="abrir('ritmo')">
                            Cambiar ritmo…
                        </button>
                        <span v-if="estado.etapa.cambiada_at" class="ea-nota m-0">
                            Cambiado por {{ estado.etapa.cambiada_por || "un proceso del sistema" }} · {{ fecha(estado.etapa.cambiada_at) }}
                        </span>
                    </div>
                    <p class="ea-nota">
                        Encendidos, salen prefacturas y recibos automáticos con el ritmo elegido. Apagados, los documentos se
                        siguen generando y quedan en cola; nada sale solo.
                    </p>
                    <p v-if="estado.ritmo" class="ea-aviso">
                        Enviando en lotes de {{ estado.ritmo.por_hora }} por hora ({{ estado.ritmo.enviados_ultima_hora }} en la
                        última hora) hasta vaciar lo acumulado antes del {{ fecha(estado.ritmo.acumulado_hasta) }}. Después se quita solo.
                    </p>
                    <p class="ea-nota">
                        Cada corrida es cada 15 minutos y se detiene con {{ estado.etapa.max_errores_por_corrida }} errores · WhatsApp
                        {{ estado.etapa.whatsapp ? "aprobado" : "no aprobado" }}.
                    </p>
                </div>
            </section>

            <section class="ea-card">
                <div class="ea-head ea-fila">
                    En cola
                    <a href="/configuracion/envios-automaticos/cola" class="btn btn-outline-primary btn-sm ms-auto ea-btn-head">Ver detalle de la cola</a>
                    <button type="button" class="btn btn-outline-secondary btn-sm ea-btn-head" @click="abrir('depurar')">
                        Depurar cola…
                    </button>
                </div>
                <div class="ea-body">
                    <table class="table table-sm ea-tabla mb-1">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th class="text-end">En cola</th>
                                <th class="text-end">Con más de {{ estado.opciones.horas_descarte }} h</th>
                                <th class="text-end">Con correo</th>
                                <th>La más vieja</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="t in estado.cola.tipos" :key="t.tipo">
                                <td>{{ t.nombre }}</td>
                                <td class="text-end">{{ numero(t.total) }}</td>
                                <td class="text-end">{{ numero(t.viejas) }}</td>
                                <td class="text-end">{{ numero(t.con_correo) }}</td>
                                <td>{{ t.mas_vieja ? `${antiguedad(t.mas_vieja)} (${fecha(t.mas_vieja, true)})` : "—" }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="ea-nota">Solo salen los que tienen correo y ya cumplieron su ventana de espera.</p>
                </div>
            </section>

            <section class="ea-card">
                <div class="ea-head">Proforma anticipada</div>
                <div class="ea-body">
                    <div class="ea-fila">
                        <div class="form-check form-switch m-0 ea-switch">
                            <input id="ea-proforma" class="form-check-input" type="checkbox" role="switch"
                                   :checked="pa.encendido" :disabled="!!dialogo" @click.prevent="abrir(pa.encendido ? 'proforma-apagar' : 'proforma-encender')" />
                            <label class="form-check-label" for="ea-proforma">
                                <b>{{ pa.encendido ? "Encendida" : "Apagada" }}</b>
                            </label>
                        </div>
                        <span class="ea-nota m-0">
                            <template v-if="pa.cambiado_at">
                                {{ pa.encendido ? "Encendida" : "Apagada" }} por {{ pa.cambiado_por || "un proceso del sistema" }} · {{ fecha(pa.cambiado_at) }}
                            </template>
                            <template v-else>Sin registro de quién ni cuándo: el valor viene del .env del servidor, de antes de esta pantalla.</template>
                        </span>
                    </div>
                    <div class="ea-fila ea-ritmo">
                        <b>Días de anticipo:</b>
                        <span class="ea-badge" :class="pa.encendido ? 'ea-badge-activo' : 'ea-badge-gris'">
                            {{ dias(pa.dias) }}{{ pa.encendido ? "" : " · se usan al encender" }}
                        </span>
                        <button type="button" class="btn btn-outline-primary btn-sm" @click="abrir('proforma-dias')">Cambiar días…</button>
                        <span v-if="pa.dias_cambiados_at" class="ea-nota m-0">
                            Cambiados por {{ pa.dias_cambiados_por || "un proceso del sistema" }} · {{ fecha(pa.dias_cambiados_at) }}
                        </span>
                    </div>
                    <p class="ea-nota">
                        Encendida, cada cliente Activo recibe su proforma esos días antes de su día de facturación. Apagada, todas se
                        generan el día 25 del mes anterior. Generar la proforma no la envía: eso depende de «Avisos de cobro automáticos».
                    </p>
                    <p class="ea-nota">
                        <template v-if="pa.clientes_con_valor_propio">
                            {{ numero(pa.clientes_con_valor_propio) }} clientes tienen su propio valor (de {{ pa.rango_propio[0] }} a
                            {{ pa.rango_propio[1] }} días) y lo conservan.
                        </template>
                        Los días también se cambian en Notificaciones Finanzas › Facturas proforma.
                    </p>
                    <p v-if="pa.creacion_automatica !== true" class="ea-aviso">
                        La creación automática de proformas está {{ pa.creacion_automatica === false ? "apagada" : "sin configurar" }}
                        (Notificaciones Finanzas › Facturas proforma): no se genera ninguna, con o sin este interruptor.
                    </p>
                </div>
            </section>
        </template>

        <div v-else-if="errorCarga" class="ea-card"><div class="ea-body">{{ errorCarga }}</div></div>

        <div v-if="dialogo" class="ea-velo" @click.self="cerrar">
            <div class="ea-dialogo" role="dialog" aria-modal="true">
                <template v-if="dialogo === 'encender'">
                    <div class="ea-head">Encender los envíos automáticos</div>
                    <div class="ea-body">
                        <p class="mb-2">
                            <b>¿Qué hago con lo acumulado?</b> Hay {{ numero(estado.cola.total) }} avisos en cola;
                            {{ numero(estado.cola.con_correo) }} tienen correo y podrían salir.
                        </p>
                        <label class="ea-opcion" :class="{ 'ea-opcion-sel': opcion === 'descartar_48h' }">
                            <input v-model="opcion" type="radio" value="descartar_48h" />
                            <span>
                                <b>Descartar lo de más de {{ estado.opciones.horas_descarte }} h</b> <span class="ea-reco">Recomendada</span><br />
                                Se cancelan {{ numero(estado.cola.viejas) }} avisos viejos (no se borran y se pueden revertir). Sale solo lo reciente.
                            </span>
                        </label>
                        <label class="ea-opcion" :class="{ 'ea-opcion-sel': opcion === 'enviar_todo' }">
                            <input v-model="opcion" type="radio" value="enviar_todo" />
                            <span>
                                <b>Enviar todo</b><br />
                                Sale lo que hay en cola, incluidos avisos de hace meses que pueden ya no ser ciertos.
                            </span>
                        </label>
                        <label class="ea-opcion" :class="{ 'ea-opcion-sel': opcion === 'lotes_por_hora' }">
                            <input v-model="opcion" type="radio" value="lotes_por_hora" />
                            <span>
                                <b>Enviar por lotes</b><br />
                                Sale todo, pero con tope por hora hasta vaciar lo acumulado.
                                <span v-if="opcion === 'lotes_por_hora'" class="ea-fila mt-1">
                                    <input v-model.number="porHora" type="number" class="form-control form-control-sm ea-input"
                                           :min="estado.opciones.lote_min" :max="estado.opciones.lote_max" aria-label="Por hora" />
                                    por hora · unas {{ horasParaVaciar }} h para vaciar
                                </span>
                            </span>
                        </label>
                        <p class="mt-3 mb-2"><b>Ritmo</b></p>
                        <label class="ea-opcion" :class="{ 'ea-opcion-sel': ritmo === 'prueba' }">
                            <input v-model="ritmo" type="radio" value="prueba" />
                            <span>
                                <b>Prueba</b> <span class="ea-reco">Para empezar</span><br />
                                {{ estado.opciones.prueba_por_corrida }} por corrida y {{ estado.opciones.prueba_por_dia }} al día.
                            </span>
                        </label>
                        <label class="ea-opcion" :class="{ 'ea-opcion-sel': ritmo === 'normal' }">
                            <input v-model="ritmo" type="radio" value="normal" />
                            <span><b>Normal</b><br />Sin tope de ritmo: hasta 100 por corrida.</span>
                        </label>
                        <label class="ea-label" for="ea-conf">Escribe REACTIVAR para confirmar</label>
                        <input id="ea-conf" v-model="confirmacion" class="form-control form-control-sm" autocomplete="off" />
                    </div>
                </template>
                <template v-else-if="dialogo === 'ritmo'">
                    <div class="ea-head">Cambiar el ritmo</div>
                    <div class="ea-body">
                        <label class="ea-opcion" :class="{ 'ea-opcion-sel': ritmo === 'prueba' }">
                            <input v-model="ritmo" type="radio" value="prueba" />
                            <span><b>Prueba</b><br />{{ estado.opciones.prueba_por_corrida }} por corrida y {{ estado.opciones.prueba_por_dia }} al día.</span>
                        </label>
                        <label class="ea-opcion" :class="{ 'ea-opcion-sel': ritmo === 'normal' }">
                            <input v-model="ritmo" type="radio" value="normal" />
                            <span><b>Normal</b><br />Sin tope de ritmo: hasta 100 por corrida.</span>
                        </label>
                        <p class="ea-nota">Se aplica desde la siguiente corrida.</p>
                    </div>
                </template>
                <template v-else-if="dialogo === 'depurar'">
                    <div class="ea-head">Depurar la cola de avisos</div>
                    <div class="ea-body">
                        <p class="mb-2">
                            Cancela los avisos que llevan más de las horas indicadas en cola. No se borran: queda un archivo para
                            revertirlo. Funciona aunque los envíos estén pausados.
                        </p>
                        <div class="ea-fila mb-2">
                            <label class="ea-label m-0" for="ea-horas">Con más de</label>
                            <input id="ea-horas" v-model.number="depurarHoras" type="number" min="1" :max="estado.opciones.depurar_max_horas"
                                   class="form-control form-control-sm ea-input" @input="pedirConteo" />
                            <span>horas</span>
                            <select v-model="depurarTipo" class="form-select form-select-sm ea-select" aria-label="Tipo de aviso">
                                <option value="">Todos los tipos</option>
                                <option v-for="t in estado.cola.tipos" :key="t.tipo" :value="t.tipo">{{ t.nombre }}</option>
                            </select>
                        </div>
                        <table class="table table-sm ea-tabla mb-1">
                            <thead><tr><th>Tipo</th><th class="text-end">Se cancelarían</th></tr></thead>
                            <tbody>
                                <tr v-for="t in conteo?.tipos || []" :key="t.tipo" :class="{ 'ea-fuera': depurarTipo && depurarTipo !== t.tipo }">
                                    <td>{{ t.nombre }}</td>
                                    <td class="text-end">{{ contando ? "…" : numero(t.n) }}</td>
                                </tr>
                                <tr><td><b>Total a cancelar</b></td><td class="text-end"><b>{{ contando ? "…" : numero(aDepurar) }}</b></td></tr>
                            </tbody>
                        </table>
                        <label class="ea-label" for="ea-conf">Escribe DEPURAR para confirmar</label>
                        <input id="ea-conf" v-model="confirmacion" class="form-control form-control-sm" autocomplete="off" />
                    </div>
                </template>
                <template v-else-if="dialogo === 'proforma-encender'">
                    <div class="ea-head">Encender la proforma anticipada</div>
                    <div class="ea-body">
                        <p class="mb-2">
                            Desde la próxima corrida (todos los días a las 03:00) las proformas dejan de generarse todas el día 25 del mes
                            anterior: cada cliente Activo recibe la suya los días indicados antes de su día de facturación.
                        </p>
                        <label class="ea-label" for="ea-dias">Días de anticipo (valor general)</label>
                        <div class="ea-fila">
                            <input id="ea-dias" v-model.number="diasForm" type="number" min="0" :max="pa.max_dias" class="form-control form-control-sm ea-input" />
                            <span class="ea-nota m-0" v-if="pa.clientes_con_valor_propio">
                                {{ numero(pa.clientes_con_valor_propio) }} clientes con valor propio conservan el suyo.
                            </span>
                        </div>
                        <ul class="ea-lista">
                            <li>
                                Con esta regla solo los clientes Activos ({{ numero(pa.clientes_activos) }}) reciben proforma; Bloqueados,
                                Inactivos y Nuevos ({{ numero(pa.clientes_sin_proforma_al_encender) }}) ya no.
                                {{ pa.estado_cuenta_mensual
                                    ? "Bloqueados e Inactivos con adeudo reciben en su lugar el estado de cuenta mensual."
                                    : "El estado de cuenta mensual que la sustituye está apagado: no reciben ningún documento del mes." }}
                            </li>
                            <li>No es retroactiva: un corte que ya pasó no se recupera. Las proformas que ya existen no cambian.</li>
                            <li>
                                Generarla no la envía: los avisos de cobro siguen {{ estado.encendido ? "encendidos" : "apagados" }}.
                            </li>
                        </ul>
                        <p v-if="pa.creacion_automatica !== true" class="ea-aviso">
                            La creación automática de proformas está {{ pa.creacion_automatica === false ? "apagada" : "sin configurar" }}:
                            aunque la enciendas, no se genera ninguna.
                        </p>
                        <label class="ea-label" for="ea-conf">Escribe ENCENDER para confirmar</label>
                        <input id="ea-conf" v-model="confirmacion" class="form-control form-control-sm" autocomplete="off" />
                    </div>
                </template>
                <template v-else-if="dialogo === 'proforma-apagar'">
                    <div class="ea-head">Apagar la proforma anticipada</div>
                    <div class="ea-body">
                        <p class="m-0">
                            Desde la próxima corrida las proformas vuelven a generarse el día 25 del mes anterior, para todos los clientes
                            que no están cancelados. Las que ya existen no cambian. Los días de anticipo quedan guardados para la próxima vez.
                        </p>
                    </div>
                </template>
                <template v-else-if="dialogo === 'proforma-dias'">
                    <div class="ea-head">Cambiar los días de anticipo</div>
                    <div class="ea-body">
                        <label class="ea-label mt-0" for="ea-dias">Días antes del día de facturación (valor general)</label>
                        <input id="ea-dias" v-model.number="diasForm" type="number" min="0" :max="pa.max_dias" class="form-control form-control-sm ea-input" />
                        <p class="ea-nota">
                            Aplica a los clientes sin valor propio<template v-if="pa.clientes_con_valor_propio">
                            ({{ numero(pa.clientes_con_valor_propio) }} tienen el suyo)</template>.
                            {{ pa.encendido ? "Se aplica desde la próxima corrida (03:00)." : "La proforma anticipada está apagada: se usan cuando la enciendas." }}
                        </p>
                    </div>
                </template>
                <template v-else>
                    <div class="ea-head">Apagar los envíos automáticos</div>
                    <div class="ea-body">
                        <p class="m-0">Dejan de salir prefacturas y recibos automáticos desde ya. Lo que se genere queda en cola hasta encenderlos.</p>
                    </div>
                </template>
                <div v-if="errorAccion" class="ea-error">{{ errorAccion }}</div>
                <div class="ea-pie">
                    <button type="button" class="btn btn-light btn-sm" :disabled="enviando" @click="cerrar">Cancelar</button>
                    <button type="button" class="btn btn-sm"
                            :class="{ encender: 'btn-success', ritmo: 'btn-primary', 'proforma-encender': 'btn-success', 'proforma-dias': 'btn-primary' }[dialogo] || 'btn-danger'"
                            :disabled="enviando || !confirmacionValida || (dialogo === 'depurar' && (contando || !aDepurar)) || (dialogo === 'ritmo' && ritmo === estado.etapa.ritmo)
                                || (dialogo.startsWith('proforma-') && dialogo !== 'proforma-apagar' && !diasValidos) || (dialogo === 'proforma-dias' && diasForm === pa.dias)"
                            @click="aplicar">
                        {{ enviando ? "Aplicando…" : { encender: "Encender", apagar: "Apagar", depurar: `Cancelar ${numero(aDepurar)}`, ritmo: "Guardar ritmo",
                            'proforma-encender': "Encender", 'proforma-apagar': "Apagar", 'proforma-dias': "Guardar días" }[dialogo] }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
/**
 * Configuración › Finanzas › «Envíos automáticos»: estado y control de billing_config.envio_pausado,
 * la cola por tipo y la proforma anticipada. Solo super-administrador (lo exige el servidor).
 * Un interruptor maneja juntas la pausa y la etapa (billing_config): encender pide qué hacer con lo
 * acumulado, el ritmo y REACTIVAR, y no cambia hasta confirmar; apagar es inmediato.
 * #581: la proforma anticipada tiene su propio interruptor (billing_config.proforma_anticipada):
 * encender pide los días de anticipo y ENCENDER; apagar, confirmación simple; los días, aparte.
 * GET /configuracion/envios-automaticos/estado · POST …/encender · POST …/apagar · POST …/ritmo ·
 * GET …/depurar/conteo · POST …/depurar · POST …/proforma/encender · …/proforma/apagar · …/proforma/dias.
 */
import { computed, onMounted, ref } from "vue";
import { darkMode } from "../../../../../hook/appConfig";

const props = defineProps({ puedeGestionar: { type: Boolean, default: false } });

const estado = ref(null);
const errorCarga = ref("");
const dialogo = ref(null);
const opcion = ref("descartar_48h");
const porHora = ref(50);
const confirmacion = ref("");
const enviando = ref(false);
const errorAccion = ref("");

const depurarHoras = ref(48);
const depurarTipo = ref("");
const conteo = ref(null);
const contando = ref(false);
let temporizadorConteo = null;

const ritmo = ref("prueba");
const diasForm = ref(5);

const pa = computed(() => estado.value?.proforma_anticipada || {});
const diasValidos = computed(() => Number.isInteger(diasForm.value) && diasForm.value >= 0 && diasForm.value <= (pa.value.max_dias ?? 60));
const palabra = computed(() => ({ encender: "REACTIVAR", depurar: "DEPURAR", "proforma-encender": "ENCENDER" })[dialogo.value] || null);
/** El ritmo junto al interruptor: el vigente si está encendido; si no, el guardado que se propone al encender. */
const ritmoVista = computed(() => {
    const e = estado.value?.etapa || {};
    if (!e.ritmo) return { texto: "Sin elegir (se elige al encender)", clase: "ea-badge-gris" };
    if (!estado.value.encendido) return { texto: `${e.ritmo_nombre} · se usa al encender`, clase: "ea-badge-gris" };
    return { texto: e.ritmo_nombre, clase: e.ritmo === "prueba" ? "ea-badge-baja" : "ea-badge-activo" };
});
const aDepurar = computed(() => {
    if (!conteo.value) return 0;
    return depurarTipo.value ? conteo.value.tipos.find((t) => t.tipo === depurarTipo.value)?.n || 0 : conteo.value.total;
});
const confirmacionValida = computed(() => !palabra.value || confirmacion.value.trim().toUpperCase() === palabra.value);
const horasParaVaciar = computed(() => {
    const n = Number(porHora.value) || 0;
    return n > 0 ? Math.ceil((estado.value?.cola.con_correo || 0) / n) : "—";
});

const cargar = async () => {
    try {
        const { data } = await axios.get("/configuracion/envios-automaticos/estado");
        estado.value = data;
        porHora.value = data.opciones.lote_sugerido;
    } catch (e) {
        errorCarga.value = e.response?.data?.message || "No se pudo cargar el estado de los envíos.";
    }
};

onMounted(() => {
    if (props.puedeGestionar) cargar();
});

const abrir = (tipo) => {
    dialogo.value = tipo;
    opcion.value = "descartar_48h";
    confirmacion.value = "";
    errorAccion.value = "";
    if (tipo === "encender") ritmo.value = estado.value.etapa.ritmo || "prueba";
    if (tipo === "ritmo") ritmo.value = estado.value.etapa.ritmo === "prueba" ? "normal" : "prueba";
    if (tipo.startsWith("proforma-")) diasForm.value = pa.value.dias;
    if (tipo === "depurar") {
        depurarHoras.value = estado.value.opciones.horas_descarte;
        depurarTipo.value = "";
        conteo.value = null;
        cargarConteo();
    }
};

const cargarConteo = async () => {
    const horas = Number(depurarHoras.value);
    if (!Number.isInteger(horas) || horas < 1) {
        conteo.value = null;
        return;
    }
    contando.value = true;
    try {
        const { data } = await axios.get("/configuracion/envios-automaticos/depurar/conteo", { params: { horas } });
        if (horas === Number(depurarHoras.value)) conteo.value = data;
    } catch (e) {
        errorAccion.value = e.response?.data?.message || "No se pudo contar la cola.";
    } finally {
        contando.value = false;
    }
};

const pedirConteo = () => {
    clearTimeout(temporizadorConteo);
    temporizadorConteo = setTimeout(cargarConteo, 400);
};

/** El interruptor no cambia solo: encender abre el diálogo (si se cancela, sigue apagado); apagar pide una confirmación simple. */
const alternar = () => abrir(estado.value.encendido ? "apagar" : "encender");

const cerrar = () => {
    if (!enviando.value) dialogo.value = null;
};

const aplicar = async () => {
    enviando.value = true;
    errorAccion.value = "";
    try {
        const url = `/configuracion/envios-automaticos/${dialogo.value.replace("proforma-", "proforma/")}`;
        const palabraEscrita = confirmacion.value.trim().toUpperCase();
        const cuerpo = {
            encender: {
                opcion: opcion.value,
                ritmo: ritmo.value,
                por_hora: opcion.value === "lotes_por_hora" ? porHora.value : null,
                confirmacion: palabraEscrita,
            },
            apagar: {},
            ritmo: { ritmo: ritmo.value },
            depurar: { horas: Number(depurarHoras.value), tipo: depurarTipo.value || null, esperado: aDepurar.value, confirmacion: palabraEscrita },
            "proforma-encender": { dias: diasForm.value, confirmacion: palabraEscrita },
            "proforma-apagar": {},
            "proforma-dias": { dias: diasForm.value },
        }[dialogo.value];
        const { data } = await axios.post(url, cuerpo);
        estado.value = data.estado;
        toastr.success(data.message, dialogo.value.startsWith("proforma-") ? "Proforma anticipada" : "Envíos automáticos");
        dialogo.value = null;
    } catch (e) {
        const errores = e.response?.data?.errors;
        errorAccion.value = errores ? Object.values(errores).flat()[0] : e.response?.data?.message || "No se pudo aplicar.";
        if (e.response?.data?.estado) estado.value = e.response.data.estado;
        if (e.response?.data?.conteo) conteo.value = e.response.data.conteo;
    } finally {
        enviando.value = false;
    }
};

const numero = (n) => Number(n || 0).toLocaleString("es-MX");
const dias = (n) => `${n} ${n === 1 ? "día" : "días"}`;
const fecha = (iso, soloDia = false) => {
    const d = new Date(iso);
    return soloDia
        ? d.toLocaleDateString("es-MX", { day: "numeric", month: "short", year: "numeric" })
        : d.toLocaleString("es-MX", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });
};
const antiguedad = (iso) => {
    const horas = Math.floor((Date.now() - new Date(iso).getTime()) / 3600000);
    if (horas < 48) return `hace ${horas} h`;
    const dias = Math.floor(horas / 24);
    return dias < 60 ? `hace ${dias} días` : `hace ${Math.floor(dias / 30)} meses`;
};
</script>

<style scoped>
.ea-wrap { max-width: 980px; }
.ea-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; margin: 12px 0; }
.ea-head { padding: 10px 16px; font-weight: 700; font-size: 0.92rem; background: var(--mn-50); color: var(--mn-700);
    border-bottom: 1px solid #f1f3f5; border-radius: 12px 12px 0 0; }
.ea-body { padding: 12px 16px; }
.ea-fila { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
.ea-badge { font-weight: 700; font-size: 12px; padding: 3px 10px; border-radius: 999px; }
.ea-badge-pausa { background: #FEF3C7; color: #92400E; }
.ea-badge-activo { background: #DCFCE7; color: #166534; }
.ea-badge-gris { background: #F1F5F9; color: #475569; }
.ea-badge-baja { background: #E0F2FE; color: #075985; }
.ea-nota { font-size: 12px; color: #6b7280; margin: 6px 0 0; }
.ea-aviso { font-size: 12.5px; background: #FFF7ED; color: #9A3412; border-radius: 8px; padding: 6px 10px; margin: 8px 0 0; }
.ea-etapa { font-size: 12.5px; margin-top: 10px; color: #334155; }
.ea-tabla { font-size: 13px; }
.ea-input { width: 90px; display: inline-block; }
.ea-select { width: auto; display: inline-block; }
.ea-btn-head { font-weight: 500; }
.ea-switch { display: flex; align-items: center; gap: 8px; padding-left: 0; min-height: 0; }
.ea-switch .form-check-input { width: 2.6em; height: 1.35em; cursor: pointer; margin: 0; }
.ea-ritmo { margin-top: 10px; }
.ea-entorno { margin: 12px 0 0; padding: 10px 14px; border-radius: 12px; border: 2px solid #F59E0B; background: #FEF3C7; color: #92400E; font-size: 13px; }
.ea-fuera td { opacity: 0.45; }
.ea-lista { font-size: 13px; margin: 10px 0 0; padding-left: 18px; }
.ea-lista li { margin-bottom: 4px; }
.ea-label { display: block; font-size: 12px; font-weight: 600; color: #475569; margin: 10px 0 4px; }
.ea-velo { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); z-index: 1050; display: flex;
    align-items: center; justify-content: center; padding: 16px; }
.ea-dialogo { background: #fff; border-radius: 12px; width: 100%; max-width: 560px; max-height: 90vh; overflow: auto; }
.ea-opcion { display: flex; gap: 10px; align-items: flex-start; border: 1px solid #e5e7eb; border-radius: 10px;
    padding: 8px 10px; margin-bottom: 8px; font-size: 13px; cursor: pointer; }
.ea-opcion input[type="radio"] { margin-top: 4px; }
.ea-opcion-sel { border-color: var(--mn-principal); background: #F5F7FF; }
.ea-opcion-off { opacity: 0.55; cursor: not-allowed; }
.ea-reco { font-size: 11px; font-weight: 700; color: #166534; background: #DCFCE7; border-radius: 999px; padding: 1px 8px; }
.ea-error { color: #B91C1C; font-size: 12.5px; padding: 0 16px 8px; }
.ea-pie { display: flex; justify-content: flex-end; gap: 8px; padding: 10px 16px; border-top: 1px solid #f1f3f5; }
.ea-dark .ea-card, .ea-dark .ea-dialogo { background: #1d1d21; border-color: #2c2c34; color: #e5e7eb; }
.ea-dark .ea-head { background: #26262c; color: #e5e7eb; border-color: #2c2c34; }
.ea-dark .ea-nota, .ea-dark .ea-etapa { color: #9ca3af; }
.ea-dark .ea-label { color: #cbd5e1; }
.ea-dark .ea-opcion { border-color: #2c2c34; }
.ea-dark .ea-opcion-sel { background: #26262c; border-color: var(--mn-300); }
.ea-dark .ea-aviso { background: #3b2a1a; color: #fdba74; }
.ea-dark .ea-entorno { background: #3b2a1a; border-color: #B45309; color: #FDE68A; }
.ea-dark .ea-entorno b { color: #FDE68A !important; }
.ea-dark .ea-tabla { color: #e5e7eb; }
/* El tema oscuro global pinta de blanco el texto de los span: los distintivos fijan el suyo. */
.ea-dark .ea-badge-pausa { background: #78350F; color: #FDE68A !important; }
.ea-dark .ea-badge-activo { background: #14532D; color: #BBF7D0 !important; }
.ea-dark .ea-badge-gris { background: #334155; color: #E2E8F0 !important; }
.ea-dark .ea-badge-baja { background: #0C4A6E; color: #BAE6FD !important; }
.ea-dark .ea-reco { background: #14532D; color: #BBF7D0 !important; }
</style>
