## 2026-10-19 — CRM empresarial: Fase 0 (auditoría) y épica en la Torre

**Pedido:** extender el CRM a 4 segmentos (Residencial, Negocio, PyME Best Effort y Dedicado), con
expediente, propuestas, contratos con plantillas DOCX y firma electrónica.

**Forma acordada:** la auditoría (Fase 0) se hizo en sesión, en solo lectura. La construcción va
como épica en la Torre, para que la tomen las terminales.

**Qué se hizo**
- Se auditó, en solo lectura, el CRM, los clientes, los documentos y plantillas, la facturación
  y el CFDI, el correo, los permisos, las pruebas y las convenciones. El diagnóstico y el plan están
  en `docs/crm-empresarial/fase0-diagnostico.md`.
- En la BD de dev se crearon:
  - la épica **#554** (paraguas, nivel C);
  - los sub-items **#555 a #569** (CRM-E 01 a 15), con sus dependencias en `descomposicion`;
  - un item aparte **#570**: hallazgo de seguridad en el guardado de contratos, prioridad alta. El
    detalle está en el item y no aquí, porque el repositorio es público.
- Todos nacieron en `pendiente_revision`, para que pasen por el triaje.
- Se creó la carpeta `docs/referencias/contratos-empresariales/` en el checkout principal y se
  excluyó de git (`.git/info/exclude`). Ahí van los DOCX de referencia, que no deben llegar a
  GitHub.

**No se hizo**
- No se tocó código de la aplicación ni datos de negocio.
- No se tocó producción.

**Pendiente**
- Que lleguen los 2 DOCX de referencia (bloquean #561).
- Los insumos de Irving listados en el diagnóstico.
