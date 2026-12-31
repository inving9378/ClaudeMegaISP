# Auditoría de completitud — Clientes potenciales (CRM)

Item #3647, parte de #3609 (orden de Irving vía Cowork, 29-dic-2026). Solo lectura del código; sin cambios en la app.

## 1. Inventario

- **Pantallas (GET con vista)**: `/crm` (dashboard), `/crm/listar`, `/crm/crear`, `/crm/editar/{id}`, `/crm/view-of-convert-crm-to-client/{id}`, `/crm/documentos-huerfanos` (`app/Modules/Core/CRM/routes.php`). Más la pestaña Expediente de `CrmEmpresarial` (`resources/js/components/module/crm/expediente/`).
- **Endpoints POST**: `add`, `update/{id}`, `convert-to-client/{id}`, `update-last-contacted/{id}`, `destroy/{id}`, `table`, `information/{crmId}/get-crm-main-information-id-and-crm-lead-information-id`, y `document/{add,update,table,destroy,generate_contract,show_content_template}`. Fuera del módulo: `routes/web.php:226` (`/crm/send-notification/{id}`) y `:233` (`/get-crm-client-if-exist`).
- **Permisos**: `crm_view_crm`, `crm_add_crm`, `crm_edit_crm`, `crm_delete_crm`, `crm_convert_crm`, `crm_document_*_crm`, `crm_document_view_huerfanos` (declarados en `app/Modules/Core/CRM/module.json`).
- **Pruebas existentes**: `tests/Feature/CRM/AlcancePorDuenoTest.php` (dueño del prospecto), `tests/Feature/Vendedores/ProspectosDuenoTest.php`, `RutasVendedoresCrmPermisoTest.php`, `tests/Feature/Facturacion/PlazoContratoFlujoCrmTest.php` (plazo al convertir), y 15 archivos en `tests/Feature/CrmEmpresarial/`. En `tests/js/` no hay ninguna del CRM (`helper.js` son 15 líneas).
- **Documentación**: `docs/modulos/crm.md` (45 líneas; no menciona `CrmEmpresarial`, `AlcancePorDueno` ni el reporte de huérfanos), `docs/crm-empresarial/`.
- **Hoja de Ruta**: épica #554 y sus CRM-E (555–605, 1792, 3475…), #2126/#2137 (dueño), #2132/#2134 (rutas sin uso/sin permiso), #3108–#3117 (diagnóstico y rediseño de potenciales), #1165 (PROD), #3591/#3611 (Embajadores, otro módulo).

## 2. Funciones esperadas y estado

| # | Función | Estado | Evidencia |
|---|---|---|---|
| 1 | Alta de prospecto | hecha (sin prueba directa) | `CrmController::store` |
| 2 | Listado con filtros, búsqueda y orden | parcial | corte fijo `2024-06-01` en `CrmDatatableHelper.php:45-50,100,132,150` |
| 3 | Ficha / edición de datos | hecha | `CrmInformationController::update` |
| 4 | Vendedor ve solo lo suyo | hecha, probada | `Support/AlcancePorDueno.php` |
| 5 | Último contacto | hecha | `updateLastContacted` |
| 6 | Documentos del prospecto | hecha (sin pruebas) | `DocumentCrmController` |
| 7 | Contrato en PDF | hecha (sin pruebas) | `ContractCrmService` |
| 8 | Conversión a cliente | hecha (pruebas solo del plazo) | `convertToClient` |
| 9 | Eliminar prospecto | hecha (sin prueba) | `destroy`, FK en cascada `2026_06_29_150000` |
| 10 | Documentos huérfanos | hecha (sin pruebas) | `CrmOrphanDocumentController`, `CrmOrphanDocumentDetector` |
| 11 | Segmentos, expediente, propuestas, contratos, firma | hecha | `CrmEmpresarial` (#555–#605) |
| 12 | Aviso de nombre/correo duplicado | hecha (sin pruebas) | `app/Rules/ValidateSameNameInCrmOrClientTable.php`, `ValidateUniqueEmailForClientAndCrm.php` |
| 13 | Avisos de prospecto sin seguimiento | hecha | #1792 |
| 14 | Dashboard con cifras reales | parcial | `DashboardCrm.vue:5-25` trae 12, 137, 127, 11 escritos a mano y enlaces a `/internet`, `/voz` |
| 15 | Seguimiento (notas, próxima acción) | parcial | existe `tasks.crm_lead_id`; sin notas ni pantalla (Embajadores sí tiene `prospect_followups`) |
| 16 | Etapas del embudo | falta | — |
| 17 | Origen del prospecto | falta | — |
| 18 | Registro de conversiones (métrica) | falta | `convertToClient` borra el `Crm` y no deja registro |
| 19 | Reasignar dueño (uno o varios) | falta | — |
| 20 | Importar prospectos desde CSV | falta | — |
| 21 | Exportar el listado | falta | — |
| 22 | Pruebas automáticas del flujo | parcial | ver inventario |
| 23 | Documentación al día | parcial | `docs/modulos/crm.md` |

**Avance real = (12 hechas + 5 parciales × 0.5) / 23 = 14.5 / 23 ≈ 63 %.**

Hallazgo extra: `CrmInformationController.php:55` responde al fallar la edición «Error al eliminar el pago» (texto copiado de otro módulo) y, igual que `store`, devuelve un `redirect` a una llamada JSON. El evento `ProspectRegistered` solo tiene un oyente sin efecto (`CalculateProspectCommission`, cuerpo comentado, #897).

## 3. Items nuevos

ITEM | CRM · Dashboard de prospectos con cifras reales | A | Alcance: `app/Modules/Core/CRM/Controllers/DashboardController.php:index` calcula, con el mismo alcance de `AlcancePorDueno::limitar`, total de prospectos, propios, sin contacto en 7 días o más (`crm_lead_information.last_contacted`) y creados en el mes; los pasa a `app/Modules/Core/CRM/views/dashboard.blade.php` y de ahí a `resources/js/components/module/crm/dashboard/DashboardCrm.vue:5-25`, que hoy trae 12/137/127/11 fijos y enlaces a `/internet`, `/voz`, `/custom`; los enlaces pasan a `/crm/listar`. Se retiran las tarjetas «Mis citas» y «Mis ofertas», que no tienen fuente. Prueba que lo da por terminado: `tests/Feature/CRM/DashboardCifrasTest.php` (un vendedor ve solo sus cifras; un administrador ve todas). Decisión recomendada: sin ruta nueva, los números viajan en la vista.

ITEM | CRM · Errores de alta y edición de prospecto en JSON | A | Alcance: `CrmController.php:73-105` (`store`) y `CrmInformationController.php:25-57` (`update`): en el `catch`, si `request()->expectsJson()` responder `response()->json(['message'=>…], 422)` en vez de `back()`/`redirect()`, y cambiar el texto «Error al eliminar el pago» (`CrmInformationController.php:55`) por «No se pudo guardar el prospecto». Sin tocar el caso exitoso. Prueba: `tests/Feature/CRM/ErroresAltaEdicionJsonTest.php` (nombre repetido sin la casilla de excepción devuelve 422 con mensaje; el éxito sigue igual). Decisión recomendada: 422 con `message`, el formulario Vue ya muestra `error.response.data.message`.

ITEM | CRM · Pruebas del alta de prospecto | A | Alcance: solo pruebas, ningún cambio de app. `tests/Feature/CRM/AltaProspectoTest.php`: `POST /crm/add` crea `Crm`, `crm_main_information` y `crm_lead_information` en una sola transacción, dispara `ProspectRegistered` (con `Event::fake`), escribe el `log_activities` `create_crm`, y si falla un campo requerido no deja filas a medias. Se salta `check_route_permission` como en `AlcancePorDuenoTest`. Datos inventados en `megaisp_test`, `DatabaseTransactions`. Decisión recomendada: reutilizar el armado de `AlcancePorDuenoTest::setUp`.

ITEM | CRM · Pruebas de la conversión de prospecto a cliente | A | Alcance: solo pruebas. `tests/Feature/CRM/ConversionAClienteTest.php` sobre `CrmController::convertToClient` (líneas 203-253): crea `Client`, `ClientMainInformation` y `ClientAdditionalInformation` con los campos del catálogo, mueve los documentos (`addDocumentFromOlderCrm`), borra el `Crm`, deja el `activity()` con `client_id`; un fallo a la mitad (catálogo `ClientMainInformation` ausente → 500) revierte todo y el prospecto sigue existiendo; un vendedor no puede convertir un prospecto ajeno (404). Complementa, sin repetir, `PlazoContratoFlujoCrmTest`. Decisión recomendada: probar contra el controlador, no contra el servicio de empresarial.

ITEM | CRM · Pruebas de la tabla de prospectos (filtros, búsqueda, orden, paginación) | A | Alcance: solo pruebas. `tests/Feature/CRM/TablaProspectosTest.php` sobre `POST /crm/table` (`CrmDatatableHelper::fetch_datatable_data`): filtro por segmento, filtro por dueño, búsqueda por nombre, orden ascendente y descendente, `limits`/`start`, y total correcto. Documenta con un caso el corte `created_at >= 2024-06-01` (líneas 45-50, 100, 132, 150) para que quien lo cambie lo vea; no lo modifica. Decisión recomendada: el corte se prueba tal como está; cambiarlo es decisión de Irving (ver item de decisiones).

ITEM | CRM · Pruebas de documentos del prospecto y contrato PDF | A | Alcance: solo pruebas. `tests/Feature/CRM/DocumentosProspectoTest.php` sobre `DocumentCrmController` (alta con archivo, edición, borrado, `servirContrato`, `generateContract`): el archivo queda en el disco esperado (`CrmDocumentStorage`), un documento de otro prospecto de otro dueño da 404, `generateContract` crea el `DocumentCrm` (con `Storage::fake` y la plantilla sembrada por la propia prueba). Decisión recomendada: `Storage::fake`, nunca el disco real.

ITEM | CRM · Pruebas del reporte de documentos huérfanos | A | Alcance: solo pruebas. `tests/Feature/CRM/DocumentosHuerfanosTest.php` sobre `CrmOrphanDocumentDetector` y `CrmOrphanDocumentController` (`index`, `data`, `csv`): un `DocumentCrm` sin archivo en disco aparece; uno con archivo no; el CSV trae encabezado y una fila por huérfano y no incluye rutas absolutas del servidor. Hoy no hay ninguna prueba (grep en `tests/` vacío). Decisión recomendada: `Storage::fake`.

ITEM | CRM · Pruebas de las reglas de nombre y correo duplicado | A | Alcance: solo pruebas. `tests/Feature/CRM/ReglasDuplicadosProspectoTest.php` para `app/Rules/ValidateSameNameInCrmOrClientTable.php` y `ValidateUniqueEmailForClientAndCrm.php`: rechazan un nombre/correo que ya existe en `crm_main_information` o en el cliente; pasan con la casilla `enable_same_name_or_rfc`; no cuentan al propio prospecto al editar. Datos inventados. Decisión recomendada: probar las reglas directo con `Validator::make`, sin HTTP.

ITEM | CRM · Prueba de eliminar prospecto y su cascada | A | Alcance: solo pruebas. `tests/Feature/CRM/EliminarProspectoTest.php`: `POST /crm/destroy/{id}` elimina el `Crm` y, por la FK de `2026_06_29_150000_add_cascade_fk_to_crm_children.php`, sus filas en `crm_main_information`, `crm_lead_information` y `document_crms`; un vendedor no borra el de otro (404, ya cubierto en `AlcancePorDuenoTest` solo para la ficha). Decisión recomendada: si la cascada no borra algo, se anota en la bitácora y no se cambia la migración.

ITEM | CRM · Registro de conversiones de prospecto a cliente | A | Alcance: migración aditiva con `down()` `database/migrations/<fecha>_create_crm_conversiones_table.php` (`crm_id`, `client_id`, `owner_id` nullable, `segmento_id` nullable, `converted_at`, índices en `client_id` y `converted_at`; sin FK a `crms` porque ese registro se borra); `CrmController::convertToClient` inserta una fila dentro de su misma transacción (después de `stepNeededWhenNewClientIsCreated`, antes de `$crm->delete()`), con un modelo `CrmConversion` en `app/Modules/Core/CRM/Models/`. Hoy la conversión deja solo texto en `activity_log`, así que no se puede medir cuántos prospectos cierran. Sin pantalla nueva ni permiso nuevo. Prueba: `tests/Feature/CRM/RegistroConversionTest.php` (una conversión deja una fila; una conversión fallida no deja ninguna). Decisión recomendada: tabla propia y no una columna en `clients`.

ITEM | CRM · Actualizar docs/modulos/crm.md | A | Alcance: solo documentación. Agregar a `docs/modulos/crm.md` las secciones que hoy faltan: alcance por dueño (`Support/AlcancePorDueno.php`, #2137), reporte de huérfanos (`/crm/documentos-huerfanos`, permiso `crm_document_view_huerfanos`), relación con `CrmEmpresarial` (segmento, expediente, propuestas, contratos, firma; remite a `docs/crm-empresarial/`), el corte de fecha del listado, el evento `ProspectRegistered` sin efecto, y la diferencia con los prospectos de Embajadores (`app/Models/Referrals/ReferralProspect.php`). Sin cambios de código. Prueba: `git grep -n "AlcancePorDueno" docs/modulos/crm.md` devuelve resultado. Decisión recomendada: no tocar `module.json` en este item.

ITEM | CRM · Notas de seguimiento y próxima acción del prospecto | B | Alcance: migración aditiva con `down()` para `crm_seguimientos` (`crm_id`, `user_id`, `nota`, `proxima_accion_fecha` nullable, `created_at`; FK con cascada a `crms`); modelo, dos acciones en `CrmInformationController` (`seguimientos` lista, `seguimiento` crea) bajo el permiso existente `crm_edit_crm`, y una pestaña «Seguimiento» en `resources/js/components/module/crm/` registrada en `resources/js/registro/crm.js`. Al guardar una nota se actualiza `last_contacted`. Con alcance por dueño (`AlcancePorDueno::exigir`). Prueba: `tests/Feature/CRM/SeguimientoProspectoTest.php`. Va en B porque agrega pantalla y rutas; sin permiso nuevo. Decisión recomendada: tabla propia, no reusar `tasks`.

ITEM | CRM · Exportar el listado de prospectos a CSV | B | Alcance: acción `exportar` en `CrmController` con las mismas columnas y filtros que `table`, limitada por `AlcancePorDueno::limitar`, respuesta en streaming CSV con UTF-8 BOM; botón en `resources/js/components/module/crm/CrmDatatable.vue`. Sin teléfono completo para quien no tenga hoy esa columna en la tabla. Prueba: `tests/Feature/CRM/ExportarProspectosTest.php` (un vendedor solo exporta lo suyo). B porque expone datos fuera de pantalla; la ruta usa el permiso de listar existente `crm_view_crm`. Decisión recomendada: CSV, igual que `/crm/documentos-huerfanos/csv`.

ITEM | CRM · Importar prospectos desde CSV con vista previa | B | Alcance: servicio `app/Modules/Core/CRM/Services/ImportadorProspectos.php` que lee un CSV (nombre, teléfono, correo, dueño por `login_user`), valida con las mismas reglas de `CrmCreateRequest` y las de duplicado, y primero devuelve vista previa (filas válidas / rechazadas con el motivo) sin escribir; solo con confirmación crea con `store`. Reutiliza el criterio de `app/Http/Requests/Embajadores/ImportProspectsRequest.php` sin acoplarse a Embajadores. Ruta bajo el permiso existente `crm_add_crm`. Prueba: `tests/Feature/CRM/ImportarProspectosTest.php` (archivo con 3 filas buenas y 2 malas: vista previa lo dice, no escribe; confirmar crea 3). B porque escribe datos en lote. Decisión recomendada: tope de 500 filas por archivo.
