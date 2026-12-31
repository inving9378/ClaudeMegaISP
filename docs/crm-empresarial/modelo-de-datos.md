# Modelo de datos

Migraciones en `app/Modules/Addons/CrmEmpresarial/migrations/` (todas aditivas: `create table` o
columnas nuevas).

| Tabla | Para qué |
|---|---|
| `crm_segmentos` | Catálogo de segmentos (RES, NEG, PYME, DED) |
| `crm_expedientes` | Expediente empresarial de un prospecto/cliente (persona moral o física) |
| `crm_expediente_representantes` | Representantes legales del expediente |
| `crm_expediente_contactos` | Contactos (comercial, técnico, cobranza…) |
| `crm_expediente_sitios` | Sitios de instalación |
| `crm_expediente_documentos` | Documentos del expediente (uuid, tipo, validación) |
| `crm_expediente_documento_versiones` | Versiones de cada documento; solo se agregan, con sha256 |
| `crm_configuraciones_servicio` | Servicios configurados por expediente (configurador; precio distinto al de lista requiere aprobación) |
| `document_template_versions` | Versiones de plantillas de documento |
| `documento_emisiones` | Documentos emitidos (DOCX/PDF generados) |
| `crm_propuestas` | Propuesta comercial (cabecera) |
| `crm_propuesta_versiones` | Versiones con snapshot; la versión en `borrador` es la única editable |
| `crm_propuesta_historial` | Bitácora de transiciones de estado |
| `crm_contratos` | Contratos (estado de firma, emisión ligada) |
| `crm_contrato_historial` | Bitácora de transiciones del contrato |
| `crm_firma_vinculos` | Solicitudes de firma por documento y firmante |
| `crm_conversiones` | Registro de cada conversión prospecto → cliente |
| `crm_avisos_log` | Dedupe de avisos comerciales enviados |

Tablas existentes que el addon amplía: `crm_main_information` (segmento), `client_fiscal_data`
(facturación empresarial, fuente única fiscal), `document_templates`, `modules`/`field_modules`
(campo de segmento en el formulario de prospecto).

Los archivos van al disco privado, se sirven por controlador con permiso y dejan bitácora de acceso.
