<template>
    <div class="fho">
        <div class="fho-fecha">
            <input :id="inputId" type="text" class="form-control" readonly
                   placeholder="Elige el día" :value="fechaTexto" />
            <i class="fa fa-calendar-alt fho-icono"></i>
            <!-- Siempre como menú (breakpoint 0) y por encima de los modales de Bootstrap del sistema,
                 que llevan z-index 9999: el menú de Quasar va en 6000 y quedaba detrás. -->
            <q-popup-proxy ref="calendario" :breakpoint="0" style="z-index: 10050"
                           transition-show="scale" transition-hide="scale">
                <q-date v-model="fecha" mask="YYYY-MM-DD" :locale="calendarioEs" today-btn :options="diaPermitido"
                        :dark="darkMode" class="fho-calendario" @update:model-value="$refs.calendario.hide()" />
            </q-popup-proxy>
        </div>
        <select class="form-select" v-model="hora" aria-label="Hora" :disabled="!fecha">
            <option value="">Hora</option>
            <option v-for="h in opciones" :key="h.valor" :value="h.valor" :disabled="h.ocupada">{{ h.texto }}</option>
        </select>
        <div v-if="horaOcupada" class="fho-aviso text-danger small">
            <i class="fa fa-exclamation-circle me-1"></i>A esa hora ya tiene la orden {{ horaOcupada }}.
        </div>
    </div>
</template>

<script>
import axios from "axios";
import { darkMode } from "../../../hook/appConfig.js";

const CALENDARIO_ES = {
    days: ["Domingo", "Lunes", "Martes", "Miércoles", "Jueves", "Viernes", "Sábado"],
    daysShort: ["Dom", "Lun", "Mar", "Mié", "Jue", "Vie", "Sáb"],
    months: ["Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", "Septiembre", "Octubre", "Noviembre", "Diciembre"],
    monthsShort: ["Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic"],
    firstDayOfWeek: 1,
    format24h: false,
    pluralDay: "días",
};
// 18-nov-2026 (plática Irving–David): la hora va en punto o a la media, sin minutos sueltos. Las mismas
// medias horas que ofrece el servidor (ChoqueAgendaOrdenes::franjas): de 7:00 a.m. a 8:00 p.m.
const textoHora = (hhmm) => {
    const [h, m] = hhmm.split(":").map(Number);
    return `${h % 12 === 0 ? 12 : h % 12}:${String(m).padStart(2, "0")} ${h < 12 ? "a.m." : "p.m."}`;
};
const MEDIAS_HORAS = Array.from({ length: 27 }, (_, i) => {
    const min = 7 * 60 + i * 30;
    return `${String(Math.floor(min / 60)).padStart(2, "0")}:${String(min % 60).padStart(2, "0")}`;
});

/**
 * Día y hora de una orden de trabajo de Talento (2026-10-27): calendario en español y hora sin segundos.
 * Lo usan «Asignar trabajo» (fichas de cliente, prospecto y ticket), «Nueva orden» (Talento › Órdenes)
 * y «Reprogramar». El valor es null, "YYYY-MM-DD" o "YYYY-MM-DD HH:mm".
 * Desde el 18-nov-2026 la hora es una sola lista de medias horas; con colaboradorId (o ordenId al
 * reprogramar) pide al servidor cuáles tiene ocupadas esa persona ese día y no deja elegirlas.
 * Una hora vieja fuera de la lista (10:05) se conserva al editar.
 */
export default {
    name: "FechaHoraOrden",
    props: {
        modelValue: { type: String, default: null },
        inputId: { type: String, default: "fho_fecha" },
        // "YYYY-MM-DD": primer día que se puede elegir (reprogramar no deja ir hacia atrás). Sin él, cualquiera.
        desde: { type: String, default: null },
        // Para marcar las horas ocupadas: la persona a quien se agenda, o la orden que se reprograma/edita.
        colaboradorId: { type: [Number, String], default: null },
        ordenId: { type: [Number, String], default: null },
    },
    emits: ["update:modelValue"],
    setup() {
        return { darkMode };
    },
    data() {
        return {
            fecha: "",
            hora: "",
            calendarioEs: CALENDARIO_ES,
            ocupadas: {}, // "HH:mm" → "#1720 Instalación a las 10:00"
            pedido: null,
        };
    },
    computed: {
        diaPermitido() {
            // q-date pasa "YYYY/MM/DD".
            return this.desde ? (d) => d.replace(/\//g, "-") >= this.desde : undefined;
        },
        opciones() {
            const horas = MEDIAS_HORAS.includes(this.hora) || this.hora === "" ? MEDIAS_HORAS : [...MEDIAS_HORAS, this.hora].sort();
            return horas.map((h) => ({
                valor: h,
                ocupada: !!this.ocupadas[h] && h !== this.hora,
                texto: textoHora(h) + (this.ocupadas[h] ? " · ocupada" : ""),
            }));
        },
        horaOcupada() {
            return this.hora ? this.ocupadas[this.hora] || null : null;
        },
        valor() {
            if (!this.fecha) return null;
            if (this.hora === "") return this.fecha;
            return `${this.fecha} ${this.hora}`;
        },
        consultaHorario() {
            if (!this.fecha || (!this.colaboradorId && !this.ordenId)) return null;
            return this.ordenId && !this.colaboradorId
                ? { fecha: this.fecha, orden_id: this.ordenId }
                : { fecha: this.fecha, colaborador_id: this.colaboradorId, excluir: this.ordenId || undefined };
        },
        fechaTexto() {
            if (!this.fecha) return "";
            return new Date(this.fecha + "T12:00:00").toLocaleDateString("es-MX", {
                weekday: "long", day: "numeric", month: "long", year: "numeric",
            });
        },
    },
    watch: {
        // Quien abre el formulario de nuevo lo deja en null: aquí se vacía también.
        modelValue: {
            immediate: true,
            handler(v) {
                if ((v || null) === this.valor) return;
                const m = /^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(v || "");
                this.fecha = m ? m[1] : "";
                this.hora = m && m[2] ? `${m[2]}:${m[3]}` : "";
            },
        },
        // Al quitar el día en el calendario (clic sobre el día elegido) se va también la hora.
        fecha(v) {
            if (!v) this.hora = "";
        },
        consultaHorario: {
            immediate: true,
            handler(q) {
                this.ocupadas = {};
                if (!q) return;
                const pedido = JSON.stringify(q);
                this.pedido = pedido;
                axios
                    .get("/talento/api/ordenes/horario", { params: q })
                    .then(({ data }) => {
                        if (this.pedido !== pedido) return; // ya se cambió el día o la persona
                        this.ocupadas = Object.fromEntries((data.franjas || []).filter((f) => f.ocupada).map((f) => [f.hora, f.por]));
                    })
                    .catch(() => {}); // sin permiso o sin red: se elige sin el aviso; el servidor revisa al guardar
            },
        },
        valor(v) {
            if (v !== (this.modelValue || null)) this.$emit("update:modelValue", v);
        },
    },
};
</script>

<style scoped>
.fho {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 150px;
    gap: 8px;
}
.fho-aviso {
    grid-column: 1 / -1;
}
.fho-fecha {
    position: relative;
    cursor: pointer;
}
.fho-fecha input {
    cursor: pointer;
    padding-right: 34px;
    background-color: var(--bs-body-bg, #fff);
}
.fho-icono {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    opacity: 0.6;
    pointer-events: none;
}
/* El calendario de Quasar usa .row por dentro y el Bootstrap global les pone ancho completo y relleno
   (ver PortalClienteApariencia.vue): se neutraliza solo dentro del calendario. */
.fho-calendario :deep(.row) {
    --bs-gutter-x: 0;
    --bs-gutter-y: 0;
}
.fho-calendario :deep(.row > *) {
    width: auto;
    max-width: none;
}
@media (max-width: 420px) {
    .fho {
        grid-template-columns: 1fr;
    }
}
</style>
