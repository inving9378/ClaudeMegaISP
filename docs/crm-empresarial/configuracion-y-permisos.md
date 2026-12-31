# Configuración y permisos

## Interruptores (todos apagados por defecto; viven en `.env`)
| Variable | Efecto |
|---|---|
| `CRM_AVISOS_HABILITADO` | Interruptor general del comando `crm-empresarial:avisos` |
| `CRM_AVISO_PROPUESTA_POR_VENCER`, `CRM_AVISO_DOCUMENTO_POR_VENCER`, `CRM_AVISO_DOCUMENTO_PENDIENTE` | Avisos de #567 |
| `CRM_AVISO_CONTRATO_PENDIENTE_FIRMA`, `CRM_AVISO_CONTRATO_POR_VENCER`, `CRM_AVISO_CONTRATO_RENOVACION` | Avisos de contrato |
| `CRM_AVISO_FACTIBILIDAD_PENDIENTE`, `CRM_AVISO_PROSPECTO_SIN_SEGUIMIENTO` | Avisos de seguimiento |
| `CRM_AVISOS_CORREO_EXTERNO` | Reservado (correo externo) |
| `CRM_FIRMA_COPIA_CORREO` | Copia del firmado por correo |

Umbrales (días) en `config/crm_comercial.php`; firmantes en `config/crm_empresarial.php`.
Ambos archivos se leen con `config()`, nunca `env()` en runtime.

## Permisos (declarados en `module.json`, creados por migraciones aditivas)
`crm-empresarial.` + `expediente.view|manage`, `precios.aprobar`, `propuestas.view|create|aprobar|enviar`,
`contratos.view|generar|descargar`, `firmas.view|enviar|cancelar|evidencia.view`, `conversion.manage`,
`documentos.view|upload`.

Regla del proyecto: los permisos nuevos van a `super-administrator` + `DESARROLLADOR`; el resto de roles
solo `.view`, y a mano. No usar `syncRoles`/`syncPermissions`. Los de **aprobar, enviar, firmar y convertir**
los asigna Irving explícitamente.

## Rutas
Prefijo `/crm-empresarial`, middleware `web, auth, check_route_permission` (ver `routes.php`).
Pestaña «Expediente» en la ficha del CRM (`crm_tab` en `module.json`).
