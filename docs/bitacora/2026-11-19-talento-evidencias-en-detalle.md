## 2026-11-19 06:35 — Talento: evidencias en el detalle de la orden (app 1.35 recompilada)

**Pedido (David, al revisar la app):** «cuando entre a los detalles debería poder cambiar desde ahí las
evidencias, no entrar directamente a agregar evidencia; eso muy intuitivo no es».

**Antes:** en el detalle de una orden en curso las fotos solo se veían; para tomar, quitar o cambiar una
había que entrar a «Agregar evidencia», otra pantalla con la lista de todos los tipos.

**Ahora (app, TalentoEquipo master `24ffc3d`):**
- Con la orden en curso, el detalle muestra cada evidencia que pide la orden con su foto o como
  «Falta la foto / Falta la firma» (y las que ya se tomaron aunque no se pidan), con «Faltan N de M» o
  «Completas» arriba (`src/components/EvidenciasDeLaOrden.js`).
- Tocar una foto la abre en grande con «Quitar o cambiar esta foto» (Solo quitar / Quitar y tomar otra).
- «Tomar» o «Firmar» en el renglón de la que falta; «Otra» en los tipos que aceptan varias;
  «Tomar las que faltan (N)» encadena las fotos; «Agregar otra evidencia» abre la lista completa.
- Se quitó el botón «Agregar evidencia». Con la orden terminada el detalle queda como antes (solo ver).
- La cámara sigue en la pantalla de Evidencia (ahí vive la subida por detrás): desde el detalle entra
  directo a esa foto o firma (`desdeDetalle`) y regresa al detalle al terminar o al salir, en cuanto no
  queda nada subiéndose. Un tipo preseleccionado que es firma ahora abre el panel de firma.

**Fotos #1734/#1735:** su parte de la app estaba en la copia de trabajo de TalentoEquipo sin commit (el
servidor ya estaba en main). Con el OK de David se guardó tal cual (`dff8a59`) y va en este APK: hora de
captura del teléfono y foto reducida a 1600 px calidad 80 antes de la marca.

**APK:** misma versión 1.35 (135), decisión de David. `public/downloads/meganetV135.apk` reemplazado
(56,609,074 bytes, misma firma 0fd4997e…). El anterior quedó en el scratchpad de la sesión. Migración
`2026_11_19_090000_actualiza_app_talento_135_evidencias_en_detalle` pone el tamaño nuevo y suma dos
líneas a la lista de cambios; probada en megaisp_test (aplicar, deshacer, aplicar).

**Verificación:** vista previa web del detalle con datos sintéticos (tomar, firmar, otra, quitar y
tomar otra, tomar las que faltan, orden terminada en solo ver); lint igual que master. Falta probarlo en
el teléfono (cámara, firma y regreso al detalle tras subir no se ven en web).
