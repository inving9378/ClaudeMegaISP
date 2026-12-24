## 2026-12-11 09:32 — Un técnico no puede cerrar: «potencia fuera» con la lectura en verde

**Reporte:** un técnico de planta externa no puede cerrar órdenes: la app dice que la potencia no está dentro de lo
permitido, pero su lectura sale bien y en verde.

**Causa (datos de producción del respaldo del 10-dic 02:01, cargado en dev):** el bloqueo no viene de la lectura
que toma el técnico, sino de la que el sistema le pide a SmartOLT al cerrar (`PotenciaOnuService`, desde el 30-nov).
Desde el 2-dic (cabad01e4) también revisa la **subida** (lo que la OLT recibe de la ONU, 1310 nm) con límite de
-28 dBm por defecto (`settings.talento_potencia_onu_limite_subida_dbm` no está puesta en producción).
- `talento_orden_potencia_onu`, 30-nov a 9-dic: 45 lecturas; 40 «fuera» y 5 «ok». De las 40, 30 son solo por la
  subida, 9 por bajada y subida y 1 solo por la bajada. Todas de la misma cuenta, en 12 órdenes; 7 seguían abiertas.
- La bajada estaba bien (-22.75 a -26.02 dBm en las bloqueadas solo por subida); la subida en -28.24 a -30.97 dBm,
  valores comunes en esta red con la bajada sana. El técnico no la mide ni la ve, y su medidor marca verde.
- Segundo desfase: la bajada se corta en -26.7 (`LIMITE_DEFECTO`), y los umbrales del medidor
  (`talento_dbm_thresholds`) marcan «cumplió» hasta -26.99 y bloquean desde -27. Una lectura de -26.8 sale verde
  en la app y la ONU la rechaza (orden con -26.77 el 9-dic).

**Arreglo propuesto (configuración, sin código):** en producción, Talento → `/talento/config/evidencias` →
«Potencia de la ONU al cerrar»: subida -31 dBm (pasan todas las subidas vistas, -30.97 la peor) y bajada -27 dBm
(igual que el medidor). Surte efecto al guardar; el técnico vuelve a cerrar o toca «Volver a medir». Decisión de
quien lleva planta externa; pendiente de confirmar que lo de hoy sea el mismo caso (el respaldo llega al 10-dic).
