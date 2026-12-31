# Firma

Servicio: `Services/CrmFirmaService.php`; tabla `crm_firma_vinculos`; rutas bajo
`/crm-empresarial/api/…/firmas` (enviar, reenviar, cancelar).

- Firmantes del cliente: los del expediente/contrato.
- Firmantes de Meganet: `firmantes.meganet` del contrato, o `config('crm_empresarial.firmantes_meganet')`
  (vacío por defecto: **sin firmantes configurados no se envía a firma**, no se inventan).
- Copia del documento firmado por correo: `CRM_FIRMA_COPIA_CORREO` (apagado por defecto).
- Evidencias (identidad, huellas, transacción) solo con `crm-empresarial.firmas.evidencia.view`.
- Se pueden firmar propuestas, contratos, anexos y actas. Cancelar una firma en curso requiere `firmas.cancelar`.
