# Módulo Monitoreo Oficial

> Seguimiento de expedientes y publicaciones oficiales (IMPI y otras autoridades). `app/Modules/Addons/MonitoreoOficial/` · slug `addon-monitoreo-oficial` (id 260) · versión 1.0.0 · addon, `active: false` en `module.json` (se activa desde el administrador de módulos).

## 0. En simple
Es una carpeta digital de trámites ante autoridades (por ejemplo, el registro de una marca ante el IMPI). Se da de alta el expediente, se sube el PDF oficial cada vez que hay uno nuevo, y el sistema lo compara con el anterior usando IA. Si detecta un cambio de fondo, avisa por la campana interna y, si el expediente lo pide, por correo y WhatsApp.

## 1. Qué es
Add-on portable: opera con el núcleo y solo enciende los canales opcionales (WhatsApp, IA) si existen en la instancia. Guarda fuentes oficiales, expedientes, documentos con su análisis de IA y el estado de las conexiones con otros servicios.

## 2. Pantallas y quién puede verlas
La autorización va en el controlador (`abort_unless(... can(...), 403)`), no en `config/route_permission.php`. Todas las rutas llevan `web` + `auth` y el prefijo `/monitoreo-oficial`.

| Pantalla | Ruta | Permiso | Qué hace |
|---|---|---|---|
| Panel | `/monitoreo-oficial` | `monitoring.view` | Resumen (total, activos, con cambio reciente; global, no depende de filtros), lista de expedientes con su último documento y panel de conexiones. Búsqueda (`q`: nombre, número de expediente o de registro) y filtros por autoridad y estado de monitoreo por query string, paginado de 25 (#3848). Al abrirlo refresca la detección de servicios (sin romper si falla). |
| Exportar expedientes | `/monitoreo-oficial/expedientes/exportar` | `monitoring.view` | CSV por streaming (UTF-8 con BOM): autoridad, número, nombre, estado legal, estado de monitoreo y último cambio. No incluye correos ni WhatsApp de aviso y neutraliza fórmulas de Excel (#3857). |
| Ficha de expediente | `/monitoreo-oficial/expedientes/{id}` | `monitoring.view` | Datos del expediente, historial de documentos con resumen y cambio detectados por la IA, y las últimas 5 revisiones programadas (#3854). |
| Alta / edición de expediente | `/expedientes/crear`, `/expedientes/{id}/editar` | `monitoring.manage_cases` | Formulario: fuente, nombre, autoridad, número de expediente (único por autoridad), registro, referencia, clase, estado legal, estado de monitoreo (`activo`/`pausado`), correo y WhatsApp de aviso. |
| Eliminar expediente | `DELETE /expedientes/{id}` | `monitoring.manage_cases` | Borra el expediente y su carpeta de PDFs en disco (#3842). El expediente de ejemplo (`is_demo`) responde 403. |
| Subir documento | `POST /expedientes/{id}/documentos` | `monitoring.manage_cases` | Solo PDF, máximo 15 MB, con nota opcional (500 caracteres). |
| Descargar documento | `/documentos/{documentId}/descargar` | `monitoring.view` | Descarga el PDF guardado. |
| Eliminar documento | `DELETE /documentos/{documentId}` | `monitoring.manage_cases` | Borra el documento. |
| Reanalizar documento | `POST /documentos/{documentId}/reanalizar` | `monitoring.run_manual` | Vuelve a pedir el análisis a la IA. |
| Configuración | `/monitoreo-oficial/configuracion` | `monitoring.manage_integrations` | Lista las fuentes oficiales y las integraciones detectadas. También aparece como sección de configuración (`config_sections`). |
| Alta / edición / baja de fuente | `/fuentes/crear`, `/fuentes/{id}/editar`, `PUT`/`DELETE /fuentes/{id}` | `monitoring.manage_sources` | Autoridad, nombre, tipo (`manual_pdf`, `url`, `siga`, `vidoc`, `gaceta`), URL base opcional y estado (`disponible`/`inactiva`). Al borrar una fuente, la configuración avisa cuántos expedientes la usan (#3844); el borrado no se bloquea y esos expedientes quedan sin fuente. |

Menú "Monitoreo Oficial" (ícono campana) y tarjeta en `/admin/administracion`, ambos con `monitoring.view`; los declara `module.json`, no se edita el sidebar.

## 3. Permisos
`monitoring.view` · `monitoring.manage_cases` · `monitoring.manage_sources` · `monitoring.manage_integrations` · `monitoring.run_manual`.

## 4. Cómo funciona
- **Tablas:** `monitoring_sources`, `monitoring_cases`, `monitoring_case_documents`, `monitoring_module_connections` (y se asegura la tabla `notifications` del núcleo).
- **Subida de documento** (`CaseDocumentService`): guarda el PDF en el disco `local` (`monitoreo-oficial/expedientes/{id}/`, nombre generado por Laravel) con su hash SHA-256. Si el hash es igual al del último documento, queda en el historial pero no se marca como cambio ni se analiza. Si es distinto, actualiza `last_change_at` y encola `AnalyzeCaseDocumentJob`.
- **Análisis con IA** (`DocumentAnalysisService`, job `AnalyzeCaseDocumentJob`): compara el PDF nuevo con el anterior del mismo expediente y guarda resumen, qué cambió y si el cambio es relevante (o el error). Usa los servicios compartidos del Hub con la clave `monitoreo-oficial` (`config('monitoreo.service_key')`); no hay cliente de IA propio.
- **Avisos** (`CaseChangeNotificationService`): solo si la IA marcó cambio relevante. Tres canales independientes y de mejor esfuerzo: campana interna (a quien subió el documento y a quien creó el expediente), correo (si el expediente tiene `notify_email`) y WhatsApp (si tiene `notify_whatsapp`, por el proveedor activo del gateway único).
- **Detección de capacidades** (`CapabilityDetector`): registra en `monitoring_module_connections` si están disponibles correo del núcleo, campana interna, WhatsApp e IA. Estados: `disponible`, `sin_config`, `sin_conexion`, `no_instalado`, `error`. Corre al abrir el panel, al instalar y al actualizar; al desinstalar con datos conservados marca todo como desconectado.
- **Fallo de la IA** (#3851): si el análisis devuelve error, `AnalyzeCaseDocumentJob` guarda `ai_error` y `CaseChangeNotificationService::notificarFalloIa` manda una campana solo a quien subió el documento (mejor esfuerzo; nunca tumba el job). Se reintenta con «Reanalizar».
- **Revisión programada:** el job `ReviewMonitoringCaseJob` solo hace bookkeeping: sella `last_checked_at` y pone `next_check_at` a 7 días. Todavía no existe ningún adaptador de descarga automática (SIGA, VIDOC, gaceta, URL): para esas fuentes deja una línea en el log diciendo que se omitió. Las fuentes `manual_pdf` se revisan a mano por diseño. Cada ejecución queda en `activity_log` (`log_name='monitoreo'`) como «Revisión realizada» u «Revisión omitida (fuente sin adaptador automático)», con `source_type` y `resultado`; es lo que muestra la ficha (#3854). Alcance: solo expedientes con `monitoring_status = activo`; los pausados no se encolan.

### Flujo de punta a punta
1. **Alta:** el equipo (`monitoring.manage_cases`) crea el expediente, con fuente, autoridad, número (único por autoridad) y, si quiere avisos, correo y/o WhatsApp.
2. **Subida:** se sube el PDF oficial (solo PDF, 15 MB). Se guarda con su SHA-256; si es igual al último, queda en el historial sin marcar cambio ni analizar.
3. **Análisis:** si es distinto, se actualiza `last_change_at` y se encola `AnalyzeCaseDocumentJob`: la IA compara contra el documento anterior y guarda resumen, qué cambió y si es relevante.
4. **Aviso:** si el cambio es relevante, campana a quien subió y a quien creó el expediente, más correo y WhatsApp si el expediente los tiene. Si la IA falló, campana de error a quien subió.
5. **Seguimiento:** cada día a las 04:00 la revisión programada sella fechas e historial; la ficha muestra documentos y revisiones.

## 5. Comandos
| Comando | Qué hace |
|---|---|
| `monitoring:revisar-expedientes [--dry-run]` | Encola una revisión por cada expediente activo; con `--dry-run` solo cuenta. Está registrado en el schedule dinámico (`command_configs`) por la migración `2026_10_08_180500`: diario a las 04:00, activo. |
| `monitoring:import-demo-impi [--force]` | Importa (idempotente) el expediente de ejemplo IMPI de MEGANET. En instancias que no son MEGANET (operador) pide `--force`. |

## 6. Banderas de configuración (`config/monitoreo.php`)
- `auto_seed_demo` (default `null`): `null` = al instalar, siembra el expediente de ejemplo solo si la instancia es operador (`RolInstancia::esOperador()`); `true` = forzar; `false` = vetar. La instalación de otro ISP nunca lo siembra sola. Se fija con la env `MONITOREO_AUTOSEED_DEMO` (sin ella queda `null`); la prueba es `AutoseedDemoConfigTest`.
- `service_key` (`monitoreo-oficial`): clave del módulo ante los servicios compartidos (IA, correo, WhatsApp).

Correo y WhatsApp dependen de la configuración global de correo (`mail.from.address`) y de los add-ons Hub/WhatsApp; el módulo no define banderas propias para ellos.

## 7. Pruebas existentes
Todas en `tests/Feature/MonitoreoOficial/`; se corren por nombre de archivo contra la base de pruebas, nunca el directorio.

| Archivo | Cubre |
|---|---|
| `HumoRutasMonitoreoOficialTest` | Rutas GET: 200 con permiso, 403/redirección sin él (#3495) |
| `ConsultasMonitoreoOficialListadoTest` | El panel no hace consultas por fila (1 y 30 expedientes, mismo número) (#3538) |
| `ContratoMonitoreoOficialTest` | Las pantallas GET leen solo datos locales (#3540) |
| `ExpedientesCrudTest`, `FuentesCrudTest` | Alta, edición y baja de expedientes y fuentes (#3829, #3830) |
| `DocumentosTest` | Subida, descarga y eliminación de documentos (#3833) |
| `AvisosCambioTest` | Campana, correo y WhatsApp por cambio relevante (#3834) |
| `AlertaFalloIaTest` | Campana a quien subió cuando falla la IA (#3851) |
| `AnalisisDocumentoTest` | Análisis con IA (#3836) |
| `RevisionProgramadaTest` | Comando y job de revisión (#3838) |
| `HistorialRevisionesTest` | Historial de revisiones en la ficha (#3854) |
| `CapabilityDetectorTest` | Detección de servicios (#3839) |
| `PanelFiltrosTest` | Búsqueda, filtros y paginado (#3848) |
| `ExportarExpedientesTest` | CSV de expedientes (#3857) |
| `BorrarExpedienteArchivosTest` | Borra la carpeta de PDFs (#3842) |
| `FuenteEnUsoTest` | Aviso y desvinculación al borrar fuente en uso (#3844) |
| `AutoseedDemoConfigTest` | Bandera `auto_seed_demo`: default `null`, lectura de la env, `true` fuerza y `false` veta (#4124) |

## 8. Pendientes conocidos y decisiones de producto
- Adaptadores de descarga automática por tipo de fuente (hoy solo PDF manual). **Decisión pendiente de Irving:** implica scraping de sitios de autoridades y posibles credenciales; la opción recomendada es dejarlo fuera y seguir con subida manual.
- Alertas por vencimiento o plazo de expediente. **Decisión pendiente de Irving:** hay que definir qué plazos legales existen y a quién se avisa; recomendado posponer.
- El comentario de `auto_seed_demo` en el archivo menciona la variable `MONITOREO_AUTOSEED_DEMO`, pero el archivo no la lee con `env()`: hoy el valor se fija en el propio archivo.
