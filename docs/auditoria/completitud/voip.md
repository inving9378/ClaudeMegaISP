# Auditoría de completitud — VoIP (parte de #3609, item #3671)

Fecha: 2026-12-30. Solo lectura del código; no se cambió nada de la app. Módulo que toca llamadas reales (Asterisk/AMI): los items nuevos son SOLO de documentación (`docs/modulos/voip.md`); lo demás va al item de decisiones de Irving.

## 1. Inventario
- **Código:** `app/Modules/Addons/VoIP/` — 8 controladores (Dashboard, Extension, GrupoTimbrado, IaBot, MegaVozKpi, MiTelefono, Sincronizacion, Troncal), 23 servicios (+ `Services/Voz`), 12 comandos en `Console/`, `routes.php` (56 rutas), `module.json` (24 permisos `voip.*`, v1.1.0).
- **Pantallas (GET con vista):** `/voip` (dashboard de llamadas), `/voip/troncales`, `/voip/extensiones`, `/voip/grupos-timbrado`, `/voip/ia-bot`, `/voip/kpis`. JSON: `/dashboard/data`, `/dashboard/llamadas`, `/grabaciones/{uniqueid}`, `/sincronizacion`, `/mi-telefono/{credenciales,disponibilidad,ficha}`, estados y diagnóstico de troncales/extensiones.
- **Vue:** `resources/js/components/module/voip/` (VoipDashboard, VoipKpis, VoipTroncales, VoipExtensiones, VoipGruposTimbrado, VoipIaBotManager, AvisoVoip) y `components/megavoz/` (teléfono web).
- **Permisos:** `voip.view`, `voip.dashboard.view`, `voip.grabaciones.escuchar`, `voip.kpis.view`, `voip.{troncales,extensiones}.{view,create,edit,delete,provision,test}`, `voip.grupos.{view,create,edit,delete}`, `voip.ia-bot.{view,config,leads,kb}`.
- **Pruebas:** 49 archivos en `tests/Unit/VoIP/` (troncales, grupos, sincronizador, inyección, teléfono web JS, campañas, voz) y `tests/js/avisoVoip.test.mjs`. `tests/Feature/`: ninguna de VoIP (acceso por permiso de las rutas sin cubrir).
- **Docs:** `docs/modulos/voip.md` (86 líneas; vigente en troncales, extensiones, grupos y teléfono web) y `docs/modulos/cobranzablaster.md`.
- **Hoja de Ruta existente:** #235 y #343 (doc y endpoints, hechos), #476 (null-safety, hecho); abiertos #2352–#2355 y #2362 (asistente de voz, grupo «repetir», IA padre) y #3923 (CobranzaBlaster, documentar pantallas de Config. VoIP).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Troncales: alta/edición/baja, provisión PJSIP Realtime, estados, diagnóstico, probar conexión | hecha |
| 2 | Extensiones: CRUD, provisión, estados, segmentos 1000/2000, liberación por ciclo de vida del usuario | hecha |
| 3 | Grupos de timbrado (ringall/secuencial/respaldo) y dialplan generado | hecha |
| 4 | Teléfono web MegaVoz (una pestaña, reconexión, timbre, ficha del cliente) | hecha |
| 5 | Asistente de voz «María» y bot IA (config, conversaciones, leads, KB) | hecha |
| 6 | Sincronización y revisión final contra Asterisk (`/voip/sincronizacion`, comandos) | hecha |
| 7 | Dashboard de llamadas e historial + grabaciones con permiso | hecha (sin doc) |
| 8 | KPIs de cola (`/voip/kpis`, `queue_log`) | hecha (sin doc) |
| 9 | Compresión y purga de grabaciones (`voip:comprimir-grabaciones`, `purgar-grabaciones`) | hecha (sin doc) |
| 10 | Defensa contra ataques SIP (`AtaquesSip`, `ips-confiables`) | hecha, doc de una línea |
| 11 | Pruebas Unit de troncales, grupos, sincronizador, teléfono web | hecha |
| 12 | Pruebas Feature de rutas y permisos `voip.*` | falta |
| 13 | Pruebas JS de Dashboard, KPIs e historial | falta (solo `avisoVoip`) |
| 14 | Documentación de dashboard, KPIs, grabaciones y Mi teléfono | falta |
| 15 | Documentación de los 12 comandos artisan | parcial: 2 de 12 en la doc |
| 16 | Sección 4 de la doc (qué expone/consume) al día | parcial: omite dashboard, KPIs, Mi teléfono, grabaciones |
| 17 | Mapa permiso → pantalla/acción en la doc | falta |
| 18 | Bloqueo de 1998/1999 al dar de alta extensión | falta (la doc lo reconoce) |
| 19 | Guía de JARVIS del módulo | parcial: depende de la doc |

**Avance real: 11 hechas + 4 parciales×0.5 + 4 faltan×0 = 13 de 19 ≈ 68 %** (las funciones «hecha (sin doc)» cuentan hechas; su hueco es la doc, items 14–17).

## 3. Items nuevos
ITEM | VoIP · Documentar Dashboard de llamadas, grabaciones y Mi teléfono | A | Agregar a `docs/modulos/voip.md` una sección «3.6 Dashboard, grabaciones y Mi teléfono» que explique en lenguaje llano `DashboardLlamadasController` (`routes.php:15-19`: `inicio`, `data`, `llamadas`, `grabacion`), el permiso `voip.grabaciones.escuchar` y `MiTelefonoController` (`routes.php:92-97`: `credenciales`, `disponibilidad`, `ficha`). Solo se lee código y se escribe doc; no se cambia nada de la app. Terminado cuando la sección existe y `tests/Unit/Asistente/TopeGuiaTest.php` sigue en verde. Decisión recomendada: texto corto, una viñeta por endpoint.
ITEM | VoIP · Documentar los KPIs de cola y el historial | A | Agregar a `docs/modulos/voip.md` la sección «3.7 KPIs de cola» sobre `MegaVozKpiController` (`routes.php:103-104`), `MegaVozKpiService`, `ImportarQueueLogCommand` e `HistorialLlamadasService`: qué mide cada KPI, de dónde sale (`queue_log`), cada cuánto se importa y el permiso `voip.kpis.view`. Terminado cuando la sección existe y la prueba `tests/Unit/Asistente/TopeGuiaTest.php` pasa. Decisión recomendada: tabla «KPI | qué mide | fuente».
ITEM | VoIP · Documentar los comandos artisan del módulo | A | La doc menciona 2 de 12 comandos de `app/Modules/Addons/VoIP/Console/`. Agregar la sección «Comandos» con una tabla (nombre del `$signature`, qué hace, cuándo corre —cron o a mano—, si escribe en Asterisk o solo lee) para `AplicarPendientes`, `BotVozEscuchar`, `BotVozProbar`, `ComprimirGrabaciones`, `GenerarConfigAsterisk`, `ImportarQueueLog`, `IpsConfiables`, `ProvisionarAsterisk`, `PurgarGrabaciones`, `Reconciliar`, `ReconciliarEstados`, `SincronizarAsterisk`. Marcar los destructivos (purga) con advertencia. Terminado cuando los 12 aparecen. Decisión recomendada: leer el `$signature` y `$description` de cada clase, sin ejecutarlos.
ITEM | VoIP · Poner al día «Qué expone / qué consume» y mapa de permisos | A | Reescribir la sección 4 de `docs/modulos/voip.md`: sus rutas listan solo troncales, extensiones, grupos e IA Bot (omite `/voip`, `/kpis`, `/sincronizacion`, `/mi-telefono`, `/grabaciones`), dice «sin consumidor externo aún» de los servicios y cita 2 comandos. Agregar tabla «permiso → pantalla/acción» con los 24 permisos de `module.json`. Terminado cuando todas las rutas GET de `routes.php` y los 24 permisos aparecen en la doc. Decisión recomendada: derivar la lista de `php artisan route:list --path=voip` en dev, solo lectura.

## 4. Para Irving (item aparte, `requiere_irving`)
Pruebas Feature de rutas y permisos `voip.*` (tocan permisos/Asterisk), pruebas JS de Dashboard y KPIs, bloquear 1998/1999 en el alta de extensiones (cambia comportamiento de llamadas reales) y revisar que `AtaquesSip`/`ips-confiables` cubran lo que se espera en producción.
