# CRM Empresarial — documentación

Addon `app/Modules/Addons/CrmEmpresarial` (slug `addon-crm-empresarial`, épica #554). Cubre el ciclo
Prospecto → Expediente → Propuesta → Aprobación → Firma → Contrato → Cliente para los segmentos
Residencial, Negocio, PyME y Dedicado. El repositorio es público: aquí no hay datos de clientes,
solo estructura, nombres de permisos y de interruptores.

| Documento | Contenido |
|---|---|
| [modelo-de-datos.md](modelo-de-datos.md) | Tablas del addon y para qué sirve cada una |
| [variables-y-plantillas.md](variables-y-plantillas.md) | Catálogo de variables `{{grupo.campo}}` de los documentos |
| [flujo.md](flujo.md) | Estados de propuesta y contrato, conversión a cliente, avisos |
| [firma.md](firma.md) | Envío a firma, firmantes y evidencias |
| [configuracion-y-permisos.md](configuracion-y-permisos.md) | Interruptores `.env`, archivos `config/`, permisos y rutas |
| [habilitacion-produccion.md](habilitacion-produccion.md) | Runbook para que Irving lo habilite en producción |
| [fase0-diagnostico.md](fase0-diagnostico.md) | Diagnóstico inicial (2026-10-19) |

Fuente de verdad: el código. Si algo difiere, manda `module.json`, `migrations/`, `routes.php` y `config/crm_*.php`.
