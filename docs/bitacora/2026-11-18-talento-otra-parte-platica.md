# Talento: la otra parte de la plática Irving–David (18-nov-2026)

## 2026-11-18 17:07 — Hoy, Órdenes por pagar, agenda por medias horas, garantía de 6 meses y castigo por potencia

Origen: la segunda parte de la plática Irving–David (transcripción que pasó David el 18-nov). Decisiones de
David ese día: la garantía la atiende siempre quien hizo el trabajo, solo va otro si esa persona ya no
trabaja aquí (y entonces cobra normal); los 6 meses los abren la instalación y la garantía; se hace todo
en este orden.

**1. App 1.35 (repo TalentoEquipo, ramas feat/hoy-y-por-pagar y build/version-135):**
- La primera pestaña dice «Hoy» (antes mostraba el nombre de la empresa) y la app abre ahí (desde el
  30-oct abría en Talento → Información). Hoy = lo que hay que hacer hoy y lo atrasado; lo terminado sale
  de ahí con el aviso «Terminaste N hoy. Están en Órdenes»; se queda lo que regresó con corrección pedida.
- Órdenes: «Por pagar» (espera validación + validadas por semana aún sin pagar, con puntos, cuota y monto
  si ya se liquidó) e «Historial» (semanas cerradas, si se pagaron, y su detalle). Se quitó la lista vieja
  con filtros y las vistas de 1.34 «Esta semana / Semana pasada» (la semana sigue como detalle del historial).
- Servidor: GET /talento/api/ots/por-pagar, GET /talento/api/ots/semanas y /ots/semana?semana=AAAA-MM-DD.
  Una semana sale de «Por pagar» cuando su liquidación queda «pagada»; se mira hasta
  talento.ordenes_por_pagar_semanas (8) atrás. Para que una semana salga, hay que marcarla pagada en
  Liquidaciones.
- APK public/downloads/meganetV135.apk (56,602,290 bytes, versionCode 135, misma firma que la 1.34);
  registro en la migración 2026_11_18_170000.

**2. Agenda por medias horas («le ponen 10:02 y ya entra»):**
- ChoqueAgendaOrdenes: la hora va en punto o a la media (crear; editar y reprogramar solo si cambia la
  hora, la vieja se respeta); cada orden ocupa 1 h como ya estaba. franjas() + GET
  /talento/api/ordenes/horario (colaborador_id u orden_id) dicen qué medias horas tiene libres.
- Web: FechaHoraOrden es una sola lista de 7:00 a.m. a 8:00 p.m. de media en media hora y marca las
  ocupadas de la persona (Nueva orden, Asignar trabajo, Reprogramar). «Crear tarea» desde el ticket no
  revisaba choques: ahora elige por medias horas y aplica la misma regla.

**3. Garantía de 6 meses (GarantiaResponsableService):**
- Si el cliente tuvo instalación o garantía validada en los últimos 6 meses
  (talento.garantia_tecnico_meses), la garantía nueva se asigna a quien la hizo; crear o editar a otra
  persona da 422 con el motivo. Excepción: esa persona ya no está activa.
- Esa orden queda en 0 puntos, no cobrable, ligada a la de origen (tasks.garantia_de_tarea_id, migración
  2026_11_18_150000) y sin bono de potencia.
- Asignar trabajo y Nueva orden dejan elegida a la persona y lo explican (GET /talento/api/ordenes/garantia).
- Lee las órdenes directo; no usa las ventanas viejas (talento_responsibility_windows, apagadas).
- Límite: con el interruptor ordenes_desde_ticket_g2 apagado, la orden desde un ticket se revisa con el
  cliente del ticket pero se guarda sin cliente (como hoy), así que esa garantía no abre otra ventana.

**4. Castigo por potencia (HealthBonusService, regla del puesto):**
- Campos nuevos en la regla (migración 2026_11_18_160000): rango bajo (dBm) + descuento, fuera de rango
  (dBm) + descuento. Montos de la plática: -26 → $20, peor que -27 → $200 (el bono de $40 ya existía:
  bono_calidad). Vacíos = sin castigo; no se llenó ninguna regla.
- Se aplica al validar, antes del bono, si el cliente quedó en el rango bajo o fuera: penalización del tipo
  «Potencia baja del cliente» (nace inactivo para no salir en las manuales) en la semana de la orden,
  firmada por quien valida; se puede apelar. Una sola vez por orden.

**Pruebas (megaisp_test, por nombre):** AgendaMediasHorasTest, OrdenesPorPagarAppTest, GarantiaResponsableTest,
CastigoPotenciaTest y las de regresión (OrdenesSemanaAppTest, ChoqueAgendaOrdenesTest,
OrdenesEditarEliminarTest, ReprogramarAppTest, BonoCalidadPorPuestoTest). Vista previa web de la app (Hoy,
Por pagar, Historial y detalle) sin errores.

**Falta:** compilar la web (selector de horas, avisos de garantía y campos del castigo), probar la 1.35 en
un teléfono, y llenar el castigo en la regla de cada puesto. Después: KPIs de garantías (y su causa),
encuesta de mostrador y reglas de planta externa con quien lleva los avances.
