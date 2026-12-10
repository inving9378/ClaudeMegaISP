## 2026-12-10 08:32 — La revisión de fotos con IA, sin tope mensual

**Pedido (David, con conocimiento de Irving):** no limitar el uso de la IA de las fotos de campo.

**Antes:** `config('talento.evidencia_ia.tope_mensual_usd')` = 10 USD por default (env
`TALENTO_EVIDENCIA_IA_TOPE_USD`). Al llegar ahí, `EvidenciaIaService` dejaba de llamar a la IA el resto del mes.

**Ahora:** el default es 0 = sin tope (`tope_alcanzado` solo si el tope es mayor que 0). Si algún día se quiere
volver a poner, basta con `TALENTO_EVIDENCIA_IA_TOPE_USD=<monto>` en el .env. El interruptor
`TALENTO_EVIDENCIA_IA_ENABLED` sigue igual (apagado si falta) y el lote de 8 fotos por revisión no es un límite de
uso: la revisión corre en cada foto subida y en el cierre, y toma las que falten.

La lectura de serie/MAC/INE y la inspección de caja nunca tuvieron tope.

**Pruebas (megaisp_test, por archivo):** EvidenciaIaTest (8, nueva: `test_sin_tope_la_ia_sigue_aunque_se_haya_gastado`).
