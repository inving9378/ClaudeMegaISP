# Auditoría de completitud — Monitoreo Oficial (parte de #3609, item #3659)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app.

## 1. Inventario
- **Código:** `app/Modules/Addons/MonitoreoOficial/` (un controlador `MonitoringController` de 266 líneas, 5 servicios, 2 jobs, 2 comandos, 4 modelos, 8 migraciones, 5 vistas Blade). `module.json` declara 5 permisos `monitoring.*`, menú, tarjeta de admin, sección de configuración y 17 endpoints.
- **Pantallas (GET con vista):** `/monitoreo-oficial` (panel), `/configuracion`, `/expedientes/crear`, `/expedientes/{id}`, `/expedientes/{id}/editar`, `/fuentes/crear`, `/fuentes/{id}/editar`. Es Blade puro, sin Vue ni `tests/js`.
- **Permisos:** `monitoring.view`, `.manage_cases`, `.manage_sources`, `.manage_integrations`, `.run_manual` (autorizados en el controlador con `abort_unless(can())`).
- **Pruebas:** `tests/Feature/MonitoreoOficial/` → `HumoRutasMonitoreoOficialTest` (#3495), `ContratoMonitoreoOficialTest` (#3540), `ConsultasMonitoreoOficialListadoTest` (#3538). Ninguna cubre el alta/edición/baja, la subida de documentos, el análisis con IA, los avisos ni el job de revisión.
- **Docs:** `docs/modulos/monitoreooficial.md` (vigente, #3496).
- **Hoja de Ruta existente:** #496, #3449, #3495, #3496, #3538, #3540 (todos completados).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Alta/edición/baja de expedientes | hecha |
| 2 | Alta/edición/baja de fuentes oficiales | hecha |
| 3 | Subir PDF con hash y detección de duplicado | hecha |
| 4 | Análisis de cambios con IA (Hub compartido) | hecha |
| 5 | Avisos por campana, correo y WhatsApp | hecha |
| 6 | Detección de capacidades/conexiones | hecha |
| 7 | Expediente de ejemplo IMPI (demo) | hecha |
| 8 | Pruebas de humo, contrato y consultas constantes | hecha |
| 9 | Documentación del módulo | hecha |
| 10 | Revisión programada | parcial: `ReviewMonitoringCaseJob` solo sella fechas; no descarga nada |
| 11 | Descarga automática por tipo de fuente (url/siga/vidoc/gaceta) | falta |
| 12 | Borrar expediente borra también sus PDF en disco | parcial: `eliminarExpediente` (l.103) borra filas, los archivos quedan huérfanos en `monitoreo-oficial/expedientes/{id}/` |
| 13 | Borrar fuente avisa cuántos expedientes la usan | parcial: `eliminarFuente` (l.244) desvincula sin avisar |
| 14 | Listado paginado/filtrable de expedientes | parcial: el panel carga todo con `->get()` (l.32), sin búsqueda ni filtro por estado/autoridad |
| 15 | Alertas por vencimiento/plazo del expediente | falta |
| 16 | Historial de revisiones y avisos enviados por expediente | falta |
| 17 | Aviso cuando la IA falla o no está disponible | parcial: el error queda en el documento, sin alerta |
| 18 | Pruebas de CRUD de expedientes y fuentes | falta |
| 19 | Pruebas de subida de documento (duplicado/nuevo/validación) | falta |
| 20 | Pruebas de avisos (`CaseChangeNotificationService`) | falta |
| 21 | Pruebas del análisis (`DocumentAnalysisService`, job) | falta |
| 22 | Pruebas del job y comando de revisión | falta |
| 23 | Pruebas de `CapabilityDetector` | falta |
| 24 | Exportar listado de expedientes | falta |
| 25 | Bandera `MONITOREO_AUTOSEED_DEMO` documentada pero no leída | parcial |

**Avance real: 9 hechas + 7 parciales×0.5 = 12.5 de 25 → 50 %.**

## 3. Items nuevos
ITEM | MonitoreoOficial · Pruebas del CRUD de expedientes | A | Crear `tests/Feature/MonitoreoOficial/ExpedientesCrudTest.php` sobre `MonitoringController::guardarExpediente`, `actualizarExpediente`, `eliminarExpediente` (l.69-115): alta válida, número duplicado por autoridad rechazado, edición, baja, y el expediente demo (`is_demo`) responde 403 al borrar. Usuario con permisos inventado, datos inventados. No cambia código de la app. Terminado = `ExpedientesCrudTest.php` en verde. Decisión recomendada: probar el comportamiento actual sin modificarlo.
ITEM | MonitoreoOficial · Pruebas del CRUD de fuentes | A | Crear `tests/Feature/MonitoreoOficial/FuentesCrudTest.php` sobre `guardarFuente`, `actualizarFuente`, `eliminarFuente` (l.214-266): alta, validación del tipo (`manual_pdf`, `url`, `siga`, `vidoc`, `gaceta`), baja que deja `source_id` en null en sus expedientes. Terminado = `FuentesCrudTest.php` en verde. Decisión recomendada: solo prueba.
ITEM | MonitoreoOficial · Pruebas de subida y descarga de documentos | A | Crear `tests/Feature/MonitoreoOficial/DocumentosTest.php` sobre `subirDocumento`, `descargarDocumento`, `eliminarDocumento` y `Services/CaseDocumentService::subir` con `Storage::fake('local')` y `Queue::fake()`: PDF nuevo encola `AnalyzeCaseDocumentJob` y mueve `last_change_at`; el mismo PDF queda en historial sin encolar; no-PDF y >15 MB rechazados. Terminado = `DocumentosTest.php` en verde.
ITEM | MonitoreoOficial · Pruebas de los avisos de cambio | A | Crear `tests/Feature/MonitoreoOficial/AvisosCambioTest.php` sobre `Services/CaseChangeNotificationService` (96 líneas) con `Notification::fake()`, `Mail::fake()` y WhatsApp simulado: solo avisa si la IA marcó cambio relevante; campana a quien subió y a quien creó; correo solo con `notify_email`; WhatsApp solo con `notify_whatsapp`; un canal que falla no impide los otros. Terminado = `AvisosCambioTest.php` en verde.
ITEM | MonitoreoOficial · Pruebas del análisis con IA | A | Crear `tests/Feature/MonitoreoOficial/AnalisisDocumentoTest.php` sobre `Services/DocumentAnalysisService` y `Jobs/AnalyzeCaseDocumentJob` con el adaptador de IA simulado (sin red): guarda resumen/cambio/relevancia, guarda el error si falla, el primer documento (sin anterior) no se compara, y `reanalizarDocumento` lo vuelve a encolar. Terminado = `AnalisisDocumentoTest.php` en verde.
ITEM | MonitoreoOficial · Pruebas de la revisión programada | A | Crear `tests/Feature/MonitoreoOficial/RevisionProgramadaTest.php` sobre `Console/ReviewScheduledCasesCommand` (`monitoring:revisar-expedientes`, con y sin `--dry-run`) y `Jobs/ReviewMonitoringCaseJob`: encola solo expedientes `activo`, no los `pausado`; el job sella `last_checked_at` y pone `next_check_at` a +7 días; expediente borrado no truena. Terminado = `RevisionProgramadaTest.php` en verde.
ITEM | MonitoreoOficial · Pruebas de CapabilityDetector | A | Crear `tests/Feature/MonitoreoOficial/CapabilityDetectorTest.php` sobre `Services/CapabilityDetector` (146 líneas): registra en `monitoring_module_connections` correo, campana, WhatsApp e IA con los estados `disponible`, `sin_config`, `sin_conexion`, `no_instalado`, `error`; es idempotente y no truena si un detector falla. Terminado = `CapabilityDetectorTest.php` en verde.
ITEM | MonitoreoOficial · Borrar los PDF del disco al eliminar un expediente | A | En `MonitoringController::eliminarExpediente` (l.103-113), antes de `$case->delete()`, borrar los archivos de `$case->documents` con `Storage::disk('local')->delete($d->stored_path)` y el directorio `monitoreo-oficial/expedientes/{id}`, igual que ya hace `eliminarDocumento` (l.186). Hoy quedan huérfanos. Prueba: `tests/Feature/MonitoreoOficial/BorrarExpedienteArchivosTest.php` con `Storage::fake`. Decisión recomendada: borrar los archivos junto con el expediente, solo los de ese expediente.
ITEM | MonitoreoOficial · Aviso al borrar una fuente en uso | A | En `eliminarFuente` (l.244-252) y en `views/configuracion.blade.php`, mostrar «Esta fuente la usan N expedientes; quedarán sin fuente» como confirmación antes de borrar (conteo con `MonitoringCase::where('source_id',$id)->count()`), sin bloquear el borrado. Prueba: `tests/Feature/MonitoreoOficial/FuenteEnUsoTest.php`. Decisión recomendada: aviso informativo, la FK `nullOnDelete` se mantiene.
ITEM | MonitoreoOficial · Búsqueda y filtros en el panel de expedientes | A | En `dashboard()` (l.18-43) reemplazar `MonitoringCase::...->get()` (l.32) por paginado de 25 con filtros opcionales `q` (nombre/número), `authority` y `monitoring_status` por query string, y su barra de filtros en `views/dashboard.blade.php`. Mantener el número de consultas constante (`ConsultasMonitoreoOficialListadoTest` debe seguir en verde). Prueba nueva: `tests/Feature/MonitoreoOficial/PanelFiltrosTest.php`. Decisión recomendada: filtros por GET sin estado en sesión.
ITEM | MonitoreoOficial · Alerta cuando el análisis con IA falla | A | Cuando `AnalyzeCaseDocumentJob` guarda un error en el documento, enviar una notificación de campana (misma que usa `CaseChangeNotificationService`) a quien subió el documento: «No se pudo analizar el documento X; reintenta desde el expediente». Hoy el error queda mudo. Prueba: `tests/Feature/MonitoreoOficial/AlertaFalloIaTest.php` con IA simulada que falla. Decisión recomendada: solo campana, sin correo ni WhatsApp.
ITEM | MonitoreoOficial · Historial de revisiones por expediente | A | Registrar en `activity_log` (`log_name='monitoreo'`) cada vez que `ReviewMonitoringCaseJob` revisa u omite un expediente (tipo de fuente, fecha) y mostrar «Últimas revisiones» (5) en `views/expediente_show.blade.php`. Aditivo, sin tabla nueva. Prueba: `tests/Feature/MonitoreoOficial/HistorialRevisionesTest.php`. Decisión recomendada: reutilizar `activity_log`, solo lectura en la UI.
ITEM | MonitoreoOficial · Exportar expedientes a CSV | A | Agregar `GET /monitoreo-oficial/expedientes/exportar` en `routes.php` (antes de la ruta `{id}`) bajo el permiso ya existente `monitoring.view` que descargue CSV con autoridad, número, nombre, estado legal, estado de monitoreo y último cambio; declararlo en `module.json` → `api_endpoints`. Sin permisos nuevos. Prueba: `tests/Feature/MonitoreoOficial/ExportarExpedientesTest.php`. Decisión recomendada: CSV simple por streaming, sin los correos ni WhatsApp de aviso.
ITEM | MonitoreoOficial · Corregir la bandera MONITOREO_AUTOSEED_DEMO | A | `config/monitoreo.php` documenta `MONITOREO_AUTOSEED_DEMO` pero no la lee. Hacer que `auto_seed_demo` use `env('MONITOREO_AUTOSEED_DEMO')` (valor `null` por defecto, `env()` solo dentro de `config/`) y actualizar `docs/modulos/monitoreooficial.md` §6-7. Prueba: `tests/Feature/MonitoreoOficial/AutoseedDemoConfigTest.php`. Decisión recomendada: default `null`, sin cambiar el comportamiento actual.
ITEM | MonitoreoOficial · Ampliar documentación del módulo | A | Ampliar `docs/modulos/monitoreooficial.md` con la lista de pruebas existentes tras estos items, el flujo de punta a punta (alta → subida → análisis → aviso), el alcance de la revisión programada y referencias a #3495/#3538/#3540. Terminado = doc actualizado y revisado contra el código. Decisión recomendada: solo docs.

## 4. Decisiones para Irving
Dos puntos de producto, sin código nuevo mientras no decida (registrados en el item «MonitoreoOficial · Decisiones de Irving (auditoría de completitud)»):
1. **Descarga automática por fuente (SIGA, VIDOC, gaceta, URL).** Implica scraping de sitios de autoridades externas y posibles credenciales. Recomendada: dejarlo fuera y seguir con subida manual de PDF.
2. **Alertas por vencimiento/plazo de expediente.** Requiere definir qué plazos legales existen y a quién se avisa. Recomendada: posponer hasta que Irving defina los plazos.
