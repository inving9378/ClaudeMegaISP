# CONTEXTO MEGAISP — §4. OTROS MÓDULOS (mapa rápido — ampliar cuando se trabajen)

> Sección del mapa técnico que antes vivía en `CONTEXTO-MEGAISP.md` (dividido el 2026-11-12, #1372, sin cambiar el
> texto). Si algo aquí contradice el código, el código gana: corregirlo aquí. Índice: `CONTEXTO-MEGAISP.md`.

## 4. OTROS MÓDULOS (mapa rápido — ampliar cuando se trabajen)

- **Talento / Portal Colaborador:** `/talento/portal`, 5 bloques. Permiso
  `talento.portal_tecnico` / `portal.colaborador`. Tablas `talento_*`. OTs de campo
  viven en `tasks` (NO `talento_work_orders`, que está data-dead). Semana de pago:
  Sáb 18:00→Sáb 18:00, cutover 2026-07-11 18:00 (PayWeek helper, forward-only).
- **MegaFamilia:** control parental + app. Aislamiento por `BelongsToClientTenant`
  (fail-closed; NULL tenant = interno solo para Flotas). Portal con tabs anidados.
- **VoIP / CobranzaBlaster:** unificados vía `VoiceGateway` + `AmiClient` (AMI 5038,
  user megaisp). PJSIP Realtime (tablas `ps_*`, conexión `asterisk_rt`). Prod NO tiene
  Asterisk instalado (items 185/186 [INFRA]).
- **Servicios Contratables:** inyectado como bloque gated DESPUÉS del loop
  `ALL_CLIENT_SERVICE` (no dentro — expondría a SuspendService/PromotionService).
- **Portal SPEI nativo:** `CepValidatorService` (BanxicoCepDriver/ManualCepDriver),
  tablas `portal_pago_*`. Seam Medussa gated pendiente de revisión legal.
- **Inventario — `inventory_item_types.categoria`** (#572, 2026-08-08): clasificación de
  negocio, **varchar(20) nullable, NO enum** → agregar una categoría es datos + código, sin
  ALTER. Punto único de verdad = `InventoryItemType::CATEGORIAS`
  (`herramienta` · `material` · `equipo_cliente`). Es **distinta** de la columna legacy
  `type` (enum tool/material), que está mal poblada y la consume la lógica de inventario.
  El form y el listado de "Tipos de Artículo" son **DB-driven** (`field_modules` +
  `column_datatable_modules` sobre `modules.name='InventoryItemType'`): exponer un campo
  = agregar esas filas por migración, no tocar Blade. Consumidor final: "Mi material" del
  Portal de Colaborador (`public/talento-portal/app.js` espeja el mapa de etiquetas).
  ⚠️ Quedan **75 tipos sin clasificar A PROPÓSITO** (documentados en la migración
  `2026_08_08_150100`): 20 son **equipo de red** y sugieren una 4ª categoría, 3 son los
  dudosos de negocio de Irving (ELIMINADOR/POE/POWER) y 52 tienen nombre genérico o son
  erratas del catálogo. NO "resolverlos" adivinando.
- **Cómo consumir el MÓDULO IA para una extracción de una sola vez** (patrón nuevo, #580):
  `IAProveedor::where('activo',1)->where('soporta_imagenes',1)->first()` →
  `IAAdaptadorFactory::crear($p)` → `$adaptador->enviarMensaje([], $prompt, [['mime'=>…,
  'data'=>base64]], $system)`. **NO** se usa `IAProveedorService::enviarMensaje`: ése es el
  camino de CHAT (exige `IAConversacion`, persiste mensajes, inyecta el system prompt del
  proyecto y corre extracción de memoria). Así se cumple la convención de servicio único
  sin cliente HTTP ni key por módulo.
  ⚠️ **Solo `ClaudeAdaptador` manda `application/pdf` como bloque `document`**; los de
  OpenAI/Gemini empujan todo como imagen y el proveedor responde un error críptico → si un
  consumidor acepta PDF, tiene que cortar antes por `driver !== 'claude'`.
  ⚠️ `IAProveedorService::MIMES_VALIDOS` **no incluye PDF**, pero esa validación vive en el
  camino de chat, no en el adaptador: quien llame al adaptador directo valida por su cuenta.
- **Flotas — OCR de documentos** (#580, Fase 7, dev): `FleetDocumentOcrService` +
  `VehicleDocumentProfile`. `POST /flotas/api/documentos/ocr` **solo lee** (no crea nada) y
  deja fila en `fleet_document_ocr_runs` (append-only); `store` recibe `ocr_run_id` y copia
  el veredicto **desde la bitácora**, nunca desde el request. Columnas `ocr_*` de
  `fleet_documents` **fuera de `$fillable`** a propósito (`update()` hace mass assignment con
  `$request->except([...])`). El OCR jamás bloquea la subida: falla → se guarda igual con
  `ocr_needs_review=1`. El vencimiento confirmado lo levanta el cron ya existente
  `flotas:check-document-expirations` — no se tocó ese pipeline.
