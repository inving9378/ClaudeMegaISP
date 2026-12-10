## 2026-12-10 07:04 — IA de fotos de campo: asignada en dev y probada

**Pedido:** asignar en dev la IA de las fotos de campo y probarla con una foto. En producción el análisis nunca se
encendió: las tres funciones no tienen IA asignada y `TALENTO_EVIDENCIA_IA_ENABLED` no está en su `.env` (respuesta
de la sesión de producción, solo lectura). No era falta de crédito.

**Qué se hizo en dev (configuración en la base, no código):** la hija de fábrica «Revisora de campo» quedó con
Anthropic / Claude (principal) y `claude-haiku-5-5`, y atiende `talento.evidencia_ia`, `talento.lectura_serie` y
`talento.inspeccion_caja`. Se hizo por los mismos métodos que usa la pantalla (Asistente IA → Base de conocimiento →
Hijas). Las llaves de dev de Claude y de OpenAI tienen saldo (llamada mínima de prueba).

**Lo que encontró la prueba:** Haiku 5.5 razona antes de contestar y eso cuenta dentro de `max_tokens`. La inspección
de caja (512) devolvía el JSON cortado y el servicio decía «Análisis IA no disponible». Se subió el límite a 4096
(caja) y 2048 (evidencia y serie).

**Prueba final (fotos de prueba, sin guardar nada):**
- Leer serie: de una etiqueta de ONU generada con datos inventados leyó la serie y la MAC exactas.
- Revisar evidencia: la etiqueta, pedida como «Etiqueta de la ONU», corresponde con confianza alta; una foto de un
  escritorio no corresponde.
- Inspección de caja: con las dos fotos dice que no son una caja y no inventa calificación.
- `EvidenciaIaTest` 7/7, `FotosSoloCamaraTest` 4/4.

**Falta:** en dev, la revisión de evidencia sigue apagada por `TALENTO_EVIDENCIA_IA_ENABLED` (no está en el `.env`);
las otras dos ya corren. En producción: asignar la IA y el interruptor, con el visto bueno de Irving por el gasto. El
cambio de límites sale con la siguiente versión.
