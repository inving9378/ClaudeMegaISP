# Flujo

## Propuesta (`PropuestaService::TRANSICIONES`)
`borrador → en_revision → aprobada → enviada → vista / cambios_solicitados / aceptada / rechazada / vencida`.
- `en_revision` puede volver a `borrador`; `aprobada` puede pasar a `vencida`.
- Rechazar, pedir cambios o regresar a borrador exige motivo.
- Cada cambio queda en `crm_propuesta_historial`. Una versión nueva parte siempre de `borrador`.
- Las versiones aprobadas/enviadas/vistas con vigencia vencida pasan a `vencida`.

## Contrato
Se genera desde una propuesta aceptada (`POST /crm-empresarial/api/propuestas/{id}/contrato`).
`estado_firma`: `borrador → pendiente (a firma) → …` o `cancelado` (desde borrador/pendiente).
Se puede derivar una adenda. Historial en `crm_contrato_historial`.

## Conversión a cliente
`ConversionEmpresarialService`: convierte el prospecto en cliente administrativo **sin activar servicios**;
queda registro en `crm_conversiones`.

## Avisos comerciales
Comando `crm-empresarial:avisos` (programado 08:30 diario en `app/Console/Kernel.php`). Sale sin hacer
nada mientras `CRM_AVISOS_HABILITADO` sea falso. `--dry-run` reporta sin enviar. Avisos internos al
responsable; no tocan facturación ni notificaciones de cobranza.
