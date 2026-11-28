# CRM empresarial — Fase 0: diagnóstico y plan técnico

Fecha: 2026-10-19. Auditoría de solo lectura sobre `main` y la base de dev. No se modificó código
ni datos de negocio, y producción no se tocó.

Épica en la Torre: **#554**. Sub-items **#555 a #569** (CRM-E 01 a 15). Hallazgo de seguridad
separado: **#570** (el detalle está en el item y no aquí, porque este repositorio es público).

**Objetivo:** que MegaISP lleve el ciclo completo para los segmentos Residencial (RES), Negocio
(NEG), PyME Best Effort (PYME) y Dedicado (DED):

> Prospecto → Expediente → Propuesta → Aprobación → Firma → Contrato → Cliente → Servicio →
> Instalación → Facturación → Renovación

El funcionamiento residencial actual no debe cambiar.

---

## 1. Lo que ya existe

| Área | Qué hay | Dónde |
|---|---|---|
| Formularios | Formularios definidos en BD, con campos condicionales `depend="campo=valor"` | `modules`, `field_modules`, `HelperController::getFieldsByModule`, `resources/js/helpers/camposCondicionales.js` |
| CRM | Alta, ficha (2 pestañas fijas), documentos y conversión a cliente | `app/Modules/Core/CRM/`, `resources/js/components/module/crm/` |
| Datos fiscales | `client_fiscal_data`, **fuente única** (una fila por cliente): RFC, razón social, régimen, CP, uso CFDI, correo fiscal y constancia. Incluye catálogos SAT y validador de RFC | `app/Models/ClientFiscalData.php`, `ClientFiscalDataController`, `ClientDatosFacturacionCard.vue` |
| Plazo y contrato | Plazos 6, 12, 18, 24, 36 meses y Especial; capa de contrato | `app/Support/PlazoContrato.php`, `duration_contracts`, `app/Services/Finance/Billing/CapaContrato.php` |
| Auditoría | Historial de campos del cliente, `activity_log` y `log_activities` del CRM | `app/Services/Clientes/HistorialCliente.php` |
| Plantillas HTML | `document_templates` con `${data.x}` → dompdf. Es el motor del residencial | `app/Services/DocumentTemplateService.php`, `ContractClientService`, `ContractCrmService` |
| Firmas internas | Ranuras (slots) de firma, imagen de firma y metadatos del dispositivo | `app/Modules/Addons/Talento/` (`SignatureImageInput`, `SignatureMetadata`, `SignatureSlotStatus`), `FirmaCanvas.vue` |
| Archivo documental | Archivo con uuid y sha256, versiones que solo se agregan, disco privado servido por controlador con bitácora de acceso | `app/Modules/Addons/DocumentacionCorporativa/` |
| Evidencia | Guarda los bytes exactos con sha256 y puede verificarlos | `app/Services/Finance/Billing/EvidenciaDocumentoService.php` |
| Enlaces con token | Token con caducidad que falla cerrado, con límite de intentos | `app/Modules/Addons/PortalPago/Services/PortalPagoLinkService.php` |
| Correo y WhatsApp | Envío por clave de servicio; en dev el correo se intercepta | `app/Modules/Addons/Hub/Services/Correo.php`, `Servicios.php` |
| Alertas con dedupe | Avisos por umbral con registro que evita duplicados | Flotas `CheckDocumentExpirationsCommand`, `DocumentAlertDispatcher` |
| Datos de MEGANET | Razón social, RFC, IVA, banco y logo (el representante legal está vacío) | `company_information` |

## 2. Lo que se reutiliza

- **Formularios definidos en BD + `depend`:** para el selector de segmento y los campos de cada
  segmento en Crear Prospecto.
- **`client_fiscal_data`:** el expediente escribe ahí con `ClientFiscalData::upsert`. No se crea
  una segunda fuente fiscal.
- **Plazos y capa de contrato:** `PlazoContrato`, `duration_contracts` y `CapaContrato`.
- **Auditoría:** `HistorialCliente`.
- **Documentos y firma:** el patrón de archivo de DocumentacionCorporativa,
  `EvidenciaDocumentoService`, `PortalPagoLinkService` y las piezas de firma de Talento.
- **Avisos:** Hub `Correo`/`Servicios` y el patrón de alertas de Flotas.
- **Datos de MEGANET:** `company_information`.

## 3. Lo que hay que construir

- Segmento, tipo de persona (física/moral) y nombre comercial.
- Representantes legales, contactos y varios sitios de instalación; un servicio ligado a un sitio.
- Datos fiscales en la etapa de prospecto. Además: forma y método de pago CFDI, orden de compra,
  día de recepción de facturas y crédito.
- Pestañas extensibles en la ficha del CRM (hoy son 2 fijas).
- Configurador de servicios dedicados con precio de lista y precio aprobado.
- Motor DOCX: no hay PHPWord, LibreOffice 7.4 está instalado pero nada lo usa, y dompdf no conserva
  el formato de Word.
- Versiones de plantillas (hoy `document_templates` se sobrescribe) y emisiones inmutables con hash.
- Propuestas. `quote_crms` y `deal_crms` existen, pero no tienen filas, rutas ni pantalla.
- Conversión controlada que deje la traza al prospecto.
- Contratos empresariales con folio, versiones, adendas e inmutabilidad.
- Firma electrónica para firmantes externos: no hay proveedor, firmantes externos, OTP ni webhooks.
- Avisos comerciales configurables.
- Fuera de esta épica: el timbrado CFDI, que no existe (`NullTimbradoService`).

## 4. Migraciones previstas

Todas son aditivas e idempotentes, y ninguna es destructiva.

| Item | Migración |
|---|---|
| 01 | Tablas `crm_segmentos`, `crm_expedientes`, `crm_expediente_representantes`, `crm_expediente_contactos`, `crm_expediente_sitios`, `crm_expediente_documentos` y sus versiones |
| 01 | Columnas nullable: `crm_main_information.segmento_id`, `.tipo_persona`, `.nombre_comercial`; `client_additional_information.segmento_id`; `sitio_id` en `client_internet_services` y `client_custom_services` |
| 02 | Columnas nullable en `client_fiscal_data`: domicilio fiscal completo, forma y método de pago CFDI, orden de compra requerida, día de recepción, crédito y contacto de facturación |
| 03 | Campos nuevos en `field_modules` del módulo `Crm`, con `firstOrCreate` |
| 05 | `crm_configuraciones_servicio` |
| 06 | `document_template_versions`, columnas nullable en `document_templates` y `documento_emisiones` |
| 08 | `crm_propuestas` y `crm_propuesta_versiones` |
| 09 | `crm_conversiones` |
| 10 | `crm_contratos` |
| 11 | `firma_solicitudes`, `firma_participantes`, `firma_eventos` y `firma_evidencias` |
| 13 | `crm_avisos_log` |
| Varios | Permisos `crm-empresarial.*`, creados por migración |

## 5. Riesgos de compatibilidad

1. **Crear Prospecto no acepta personas morales.** El nombre no admite dígitos, puntos ni `&`, y se
   exigen los dos apellidos. El cambio solo aplica cuando `tipo_persona=moral`.
2. **La conversión prospecto → cliente tiene varios problemas.** Borra el CRM, no guarda `crm_id`,
   no revisa el RFC y tiene un error en el `unique` del email. La conversión empresarial irá por un
   servicio aparte; en el flujo residencial solo se corrige ese error.
3. **Los estatus del CRM no coinciden** entre el alta y la edición. Es un hallazgo aparte, fuera
   de alcance.
4. **Fidelidad de los DOCX.** Faltan las fuentes Carlito y Caladea, compatibles con Calibri y
   Cambria. LibreOffice debe correr en cola, con un perfil por trabajo.
5. **Guardar un rol en Administración → Permisos reemplaza todos sus permisos.** Cualquier permiso
   nuevo puede perderse si alguien guarda el rol desde esa pantalla.
6. **Producción no corre `permissions:sync-roles`.** Los permisos se crean en migraciones.
7. **Facturación.** Las colas `billing_notifications`, `invoice_emails` y
   `config_finance_notifications` están pausadas y controladas por etapa. Ningún aviso comercial
   puede encolarse ahí.
8. **El repositorio es público.** Ningún dato de cliente real ni documento de referencia va a git.

## 6. Cómo se preservan los datos actuales

- Prospecto o cliente sin segmento = comportamiento residencial actual. No se migra ni se
  reinterpreta `client_additional_information.category`.
- `client_fiscal_data` conserva su contrato (`client_id` único y `upsert`): solo se le agregan
  campos opcionales.
- Las plantillas HTML existentes se siguen generando igual. Una plantilla sin versiones se comporta
  como hoy.
- Los contratos, propuestas y emisiones nuevos nunca se sobrescriben ni se borran.
- Los addons nuevos llevan `keep_data=true`.

## 7. Orden de ejecución

```
01 Modelo de datos ──┬─ 02 Fiscal ────┐
                     ├─ 03 Alta CRM ──┼─ 04 Ficha + Expediente ─┐
                     └─ 05 Configurador ────────────────────────┼─ 08 Propuestas ─ 09 Conversión ─┐
06 Motor DOCX ───────┬─ 07 Plantillas (necesita las referencias) ─────────────────────────────────┼─ 10 Contratos ─┐
                     └─ 11 Firma (sandbox) ─────────────────────────────────────────────────────────────────────────┴─ 12 Firma en expediente
13 Avisos (08, 10) · 14 Roles (decisión de Irving) · 15 Pruebas integrales y documentación (al final)
```

01 y 06 pueden avanzar en paralelo desde el inicio.

## 8. Pruebas y reversión

- Las pruebas van en `tests/Feature/CrmEmpresarial/` y `tests/Feature/FirmaElectronica/`. Extienden
  `Illuminate\Foundation\Testing\TestCase` + `CreatesApplication` + `DatabaseTransactions` y usan
  datos ficticios.
- Cada item toca el CRM o Clientes trae su prueba de regresión del flujo residencial.
- Los 25 escenarios del pedido se cubren en el item 15.
- **Reversión de código:** cada item va en su propia rama.
- **Reversión de una migración:** su `down()` solo borra lo que ella creó.
- **Reversión funcional:**
  - Desactivar el addon (`module_registry`) deja el CRM como hoy.
  - Los avisos y el envío de correos están apagados por defecto en su configuración.
  - El proveedor de firma por defecto es `sandbox`.

## Decisiones de arquitectura

1. **Addon nuevo `addon-crm-empresarial`** (`keep_data`) para el expediente, el configurador, las
   propuestas y los contratos. El residencial sigue en Core CRM.
2. **Addon `addon-firma-electronica`**, independiente del proveedor (interfaz + driver `sandbox`) y
   reutilizable por otros módulos.
3. **El segmento es un catálogo administrable.** Va en la contratación y como segmento principal del
   prospecto o cliente. `tipo_persona` va en un campo aparte.
4. **El expediente es una entidad propia** con `crm_id` y `client_id` nullable. Conserva la traza
   aunque el CRM se borre.
5. **Datos fiscales.** En el prospecto viven en el expediente. Al convertir se escriben en
   `client_fiscal_data`, y los campos nuevos se agregan a esa misma tabla.
6. **Plantillas.**
   - Versiones que solo se agregan, en formato `html` o `docx`, con el archivo fuente y su sha256.
   - Variables `{{dominio.campo}}` con un registro central de tipos.
   - DOCX con PHPWord TemplateProcessor y PDF con LibreOffice headless en cola.
   - El motor `${data.x}` sigue igual.
7. **Cada documento emitido es una emisión inmutable** (folio, versión de plantilla, copia de los
   datos, DOCX + PDF con sha256), guardada en disco privado.
8. **Las propuestas van en tablas nuevas.** `quote_crms` es un legado sin uso.
9. **Avisos.** `config/crm_comercial.php` con todos los interruptores en `false`, un registro con
   llave de dedupe y Hub `Correo`.
10. **Permisos `crm-empresarial.*`.** Los crean las migraciones; el reparto a roles lo decide Irving
    (#568).

## Insumos pendientes

| Insumo | Quién | Bloquea |
|---|---|---|
| DOCX de referencia en `/var/www/megaisp/docs/referencias/contratos-empresariales/` (carpeta excluida de git) | Irving | #561 |
| Fuentes Carlito y Caladea (requiere root) | Irving | Fidelidad del PDF en #560 y #561 |
| Revisión jurídica antes de publicar plantillas de contrato | Irving / jurídico | Publicación en #561 |
| Formatos de Anexo técnico, Anexo SLA, Acta de entrega-recepción y plantillas de Negocio y PyME | Irving | No se inventan |
| Proveedor de firma y sus credenciales | Irving | Firma real (sin esto, queda en sandbox) |
| Representante legal de MEGANET en `company_information` | Irving | Variable `meganet.representante` |
| Reparto de permisos a roles | Irving | #568 |
