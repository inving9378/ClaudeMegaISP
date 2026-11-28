# Revisión de evidencia con IA antes de cerrar órdenes de planta externa — R0 (Paso 0)

> Item #1709 (origen #1708). **Solo lectura**: inventario de lo que ya existe y propuesta de extensión.
> No se tocó código de la app ni se aplicó ninguna migración. Fecha: 2026-11-18.

## 1. Mapa de lo que existe

### 1.1 Órdenes de planta externa (Talento)
| Pieza | Dónde | Notas |
|---|---|---|
| Dos tablas de orden | `talento_work_orders` (OT clásica) y `tasks` (órdenes de Talento, de campo o internas) | `FieldFlowEntity::resolve()` y `OrdenTrabajoUnifiedService` las tratan como una sola; las tablas hijas llevan `work_order_id` **o** `tarea_id`. |
| Tipos de OT | `talento_work_order_types` (+ `familia`, #1200 E6) y `talento_work_order_templates` | Puntos, `billable`, `inicia_garantia`, `requires_validation`. |
| Evidencia requerida por tipo | `talento_ot_type_evidence_requirements` (tipo OT × tipo de evidencia, con `condition`) y catálogo `talento_evidence_types` (15 tipos; flags `permite_varias`, `requiere_justificacion`, `es_lectura_dbm`, `es_firma`) | Editable en `/talento/config/evidencias` (`TalentoEvidenciaConfigController`). |
| Fotos | `talento_work_order_media` (`type`, `evidence_type_id`, `file_path`, `potencia_dbm`, `captured_lat/lng/at`, `captured_in_app`, `watermark_applied`, `location_flagged`, `location_distance_m`, `correccion_id`, `client_uuid`) | **Corregido en F8 (#1739, 2026-11-18).** Las evidencias de la **app** se guardan en `OrdenTrabajoUnifiedService::subirEvidencia` (`storeAs` en el disco `local`, sin recodificar), **no** por `FieldMediaService`; la marca de agua con GPS/hora la pone **la app** (`ImageMarker`, `TalentoEquipo/src/screens/EvidenciaScreen.js`), no el servidor. `FieldMediaService` (marca a calidad 88, HEIC→JPG, ruta cifrada para INE) solo atiende el flujo de campo web (`TalentoFieldFlowController`), el portal del colaborador y `resolvePath` al servir fotos. Ver §1.2 y `docs/bitacora/2026-11-18-resumen-irving.md` §2. |
| Cierre | `OrdenTrabajoUnifiedService::completar()` (app: `POST /talento/api/ots/{id}/completar`; portal: `PortalTecnicoController::completarOt`) | Hoy bloquea por: estado, `validarEvidencias()` (faltantes) y `verificarGateDbm()`. Datos de cierre de plantilla: `CierrePlantillaService`. |
| Quién cierra | El técnico completa; **valida** el admin/supervisor (status `validated`; ahí se escribe el ledger). | |
| Revisión del supervisor | `RevisionOrdenesAppService` + `TalentoMobileRevisionController` (`/revision/ordenes`, `validar`, `devolver`) y `CorreccionEvidenciasService` (`talento_orden_correcciones`, #1286: pedir/devolver/enviar/cerrar corrección) | Es el punto natural de enganche de F3. |
| Bitácora de orden | `talento_order_events` vía `TalentoOrderEventRecorder::registrar(origen, orden, evento, de, a, actor, motivo, datos json)` | Ya registra quién/cuándo; **se reutiliza** para alertas/autorizaciones. |

### 1.2 App de campo
- Ruta `POST /ots/{id}/evidencia` (`TalentoMobileApiController::otEvidencia`): **`lat`/`lng` obligatorios**, `accuracy`, `potencia_dbm`, `justificacion`, `is_mock_location`, idempotencia por `client_uuid`.
- GPS = el que manda la app (confiable), **no** EXIF. Con eso calcula distancia a la orden (`location_flagged`, `location_distance_m`, radio configurable) — **solo para `talento_work_orders`**; las `tasks` no tienen coordenadas propias y la comprobación se omite.
- Cámara vs galería: la app es solo cámara (VisionCamera, sin galería; talento.md, sub-paso 11) y el servidor guarda `captured_in_app=true` **siempre** (el campo hoy no distingue nada; se fuerza a true). El portal web sí podría subir desde archivo.
- EXIF: solo se lee en recorridos (#1311, `RecorridoImportService`); **no** en evidencias de orden.
- **Diagnóstico del 18-nov** (solo lectura, dev; fuente: `docs/bitacora/2026-11-18-resumen-irving.md` §2):
  - **Peso:** la app no comprime; su reducción a 1280 px no funciona en Android. Llegan a 3060×4080, JPEG 70, **sin EXIF**; 643 KB promedio (46 fotos de prueba). El servidor las guarda tal cual.
  - **EXIF:** la app ya lo pierde al capturar; el GPS sí viaja en campos aparte (`lat`/`lng`). No hay EXIF que leer en evidencias de orden.
  - **Hora de captura:** `captured_at` y `server_captured_at` se llenan ambos con `now()` en el servidor (hora de llegada, no de la foto), así que la «frescura de la foto» (F1) no se puede medir hasta que la app mande su hora.
  - La inspección de caja sube la foto cruda (sin reducción). El único canal bien hecho es recorridos #1311 (`RecorridoImportService::reducir` + `ExifFoto::leer`: 1600 px, calidad 80), el modelo a reutilizar.
- `is_mock_location` llega pero no se persiste en la fila de media (confirmar en F1).

### 1.3 IA instalada
- Módulo IA: `App\Modules\Addons\IA\Services\IA` (`enviar($clave, $msg, $imagenes, …)`, `json()`, `configurada()`), claves en Integraciones → Módulos IA, proveedores `ia_proveedores`, adaptadores en `IA/Services/Adaptadores`.
- Patrón de visión de Talento: `FieldIaValidationService` (clave `talento.lectura_serie`): OCR del SN del módem y nombre de la INE, **no bloquea**, devuelve `flags[]` (`field/issue/severity`) guardados en `talento_work_order_ia_validations` (con `overridden`, `override_reason`, `overridden_by/at`). Rutas `/campo/{id}/ia-validacion` (POST/GET) y `/campo/ia-validacion/{id}/override`. Degrada sin IA (`IANoConfigurada` → flag de aviso).
- Patrón de visión de pagos: `PaymentReceiptExtractor` (clave `pagos.comprobantes`, `IA::enviar` + `IA::json`).
- Uso y costo: `IA::registrarUso()` acumula **por día y por función** en `api_integration_usage` (`feature`=clave, `call_count`, `cost_usd`) vía `ApiIntegrationService::trackUsage`. **No es por foto ni por orden**, y `FieldIaValidationService` no guarda costo ni tokens (`raw_response=null`). No existe **tope mensual** en ninguna parte.
- ⚠️ Hallazgo de privacidad ya presente: `FieldIaValidationService` compara el nombre leído de la INE con el cliente (`similar_text`). Respeta «no guardar el texto», pero el mensaje del flag **sí lo incluye** (`'Nombre en INE ({$ineText}) difiere…'`) y queda en `flags`. Corregir en F2.

### 1.4 Reglas / alertas de evidencia ya existentes
- Reglas exactas: faltantes por tipo, `Tipo Otro` exige justificación, tipo único salvo `permite_varias`, GPS obligatorio, umbrales dBm (`talento_dbm_thresholds`: ≥-8 y ≤-27 **bloquean**, -9..-18 aviso).
- `location_flagged` por distancia (solo OT clásica).
- Warnings no bloqueantes de la validación IA (falta SN, falta INE, falta presentación/cierre).
- Sin semáforo unificado ni pantalla de alertas para el supervisor.

### 1.5 Potencia
- `MedicionesPotenciaService` (#1656/#1660, Mapa de red): `mapared_mediciones_potencia` (layer_id, puerto_id, dbm, longitud_onda, origen, `orden_id`, user) con `evaluar($dbm,$long,$esperada)` → ok / desvío / sin esperada / fuera de rango (sensibilidad de la ONU). `esperadas($layerId)`.
- `PotenciaRutaService` (`desdePuertoPon`, `calcular`): potencia **esperada por caja/puerto** desde el árbol óptico; `LuzEsperadaVsRealService::comparar($esp,$real,$umbral)` (umbral dB propio).
- Presupuesto óptico en curso: Mapa de red #1694 (S10), aún no cerrado — no se asume su forma.
- Hoy la medición de la **orden** (`talento_work_order_media.potencia_dbm`) y la del **mapa** viven separadas; `mapared_mediciones_potencia.orden_id` es el único puente.

### 1.6 Del cliente
- Tipo: `client_additional_information.tipo_cliente` (enum `residencial | negocio | pyme | dedicado`, default `residencial`; migración 2026-11-04). «Empresarial» del pedido no existe como valor: probablemente `pyme`/`dedicado`.
- Ubicación: `FieldFlowService::updateClientLocation` actualiza coordenadas del cliente al cerrar la encuesta; **hay que confirmar la columna** (la tabla `clients` es la que recibe el update).
- Caja: se liga por `client_id`/SN en `mapared_*` (el mapa enlaza por `olt_onus.sn`, no por PK, por la divergencia dev/prod).

## 2. Qué se extiende en cada fase
| Fase | Extiende | Sin duplicar |
|---|---|---|
| **F1 — reglas exactas** | `OrdenTrabajoUnifiedService::validarEvidencias/verificarGateDbm` + `FieldMediaService` (distancia cliente/caja, frescura de `captured_at`, GPS falso) + `LuzEsperadaVsRealService`/`MedicionesPotenciaService` (dBm vs esperada) | no se crea otro motor de umbrales |
| **F2 — visión con IA** | `FieldIaValidationService` (mismo `IA::enviar`, clave nueva en Módulos IA), medición de costo por foto, tope mensual | no clientes HTTP ni llaves propias; sin guardar texto leído |
| **F3 — alertas, bloqueo y autorización** | `RevisionOrdenesAppService`, `CorreccionEvidenciasService`, `TalentoOrderEventRecorder` | la bitácora ya existe |

## 3. Huecos
1. No hay semáforo ni lista de alertas por orden; los `flags` viven en JSON y se **reemplazan** (delete+create) en cada corrida: se pierde historial.
2. Costo/uso de IA solo agregado por día/función; sin costo por foto ni tope.
3. `captured_in_app` fijo en true; sin origen real de la imagen; sin EXIF; `is_mock_location` no persistido.
4. Distancia a la ubicación solo en OT clásica; `tasks` sin comparación.
5. Cierre solo valida presencia y dBm de rango; no compara con la **esperada por caja**.
6. Sin permiso propio para ver la foto de identificación (hoy solo ruta cifrada).
7. Sin aviso de privacidad ligado a la captura.
8. Configuración por tipo de orden solo para qué evidencia se pide, no para qué reglas/IA aplican.

## 4. Propuesta de modelo de datos (NO aplicada)
Todo aditivo, genérico y configurable por `ot_type_id`.

- **`talento_evidencia_reglas`** (config): `id, ot_type_id, regla` (clave de catálogo: `distancia_cliente`, `foto_fresca`, `dbm_vs_esperada`, `serie_coincide`, `identificacion_coincide`…), `activa`, `severidad` (`info|aviso|bloquea`), `parametros json`, `usa_ia bool`.
- **`talento_evidencia_alertas`**: `id, origen, orden_id, media_id null, regla, severidad, semaforo (verde|amarillo|rojo), mensaje, resultado json` (solo comparación/porcentaje; **nunca** texto leído), `estado (abierta|corregida|autorizada|descartada)`, `detectada_at`, `resuelta_at, resuelta_por, motivo_resolucion`. Índice `(origen, orden_id, estado)`.
- **`talento_evidencia_ia_uso`**: `id, alerta_id null, media_id, integracion_id, modelo, tokens_in, tokens_out, costo_usd, mes (YYYY-MM), created_at` → costo **por foto** y suma mensual.
- **Tope mensual**: clave en configuración (p. ej. `talento.evidencia_ia.tope_mensual_usd`); al alcanzarlo se omite la llamada, se crea una alerta de sistema y las reglas exactas siguen.
- **Bitácora**: reutilizar `talento_order_events` con eventos `evidencia_alerta`, `evidencia_corregida`, `evidencia_autorizada` (actor + fecha + motivo). No se crea otra tabla.
- **Semáforo de la orden**: derivado (rojo si hay alerta abierta que bloquea; amarillo si solo avisos; verde si ninguna), sin columna propia.
- En `talento_work_order_media`: `origen_captura` (`camara|galeria|desconocido`), `exif_json null` mínimo, `mock_location bool`.
- **Permisos (propios, por acción, migración aparte, `givePermissionTo`)**: `talento.evidencia_alertas.view/.editar`, `talento.evidencia_reglas.view/.crear/.editar/.eliminar`, `talento.evidencia_identificacion.view` (foto del documento), `talento.evidencia_autorizar`. super-administrator y DESARROLLADOR todos; demás roles de personal solo `.view`; nunca `client`. Roles propuestos para `evidencia_autorizar` (los asigna Irving): supervisor de planta externa y jefe de operaciones.
- Migraciones: las escribe la terminal, **sin aplicar**; el SQL de producción va a su bitácora.

## 5. Preguntas para Irving (una sola lista)
1. ¿«Evitar cerrar» significa **bloquear** el cierre del técnico o solo dejar la orden en revisión (amarillo/rojo) hasta que un supervisor autorice? Hoy solo bloquean faltantes y dBm fuera de rango.
2. El pedido habla de residencial / negocio / empresarial; el sistema tiene `tipo_cliente` = residencial, negocio, pyme, dedicado. ¿«Empresarial» = pyme + dedicado?
3. Las `tasks` no tienen coordenadas: ¿la ubicación de referencia es la del cliente o la de su caja?
4. ¿Tope mensual inicial y moneda (USD, como el Hub)? ¿Qué pasa al llegar: solo aviso, o también a quién avisar?
5. ¿Quién autoriza «como supervisor»? Propuesta en §4; confirmar.
6. La app es solo cámara: ¿se acepta la subida desde galería en el portal web si se marca como tal (alerta amarilla)?
