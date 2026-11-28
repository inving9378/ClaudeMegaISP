## 2026-11-09 12:36 — WhatsApp: estado actual y plan para pasar todo a la API oficial de Meta y retirar Evolution

Sesión de solo lectura y planeación. **No se tocó código, base de datos ni servidores.** El usuario
informa que ya tiene en regla el uso de la API oficial de Meta y quiere quitar Evolution por
completo, conservando la interfaz propia del sistema como bandeja.

Antecedentes: `2026-10-05-whatsapp-api-oficial-meta.md`, `2026-10-06-whatsapp-meta-solo-entrada.md`,
`docs/integraciones/mapa-servicios-externos-2026-10-05.md`, `2026-11-04-evolution-prod.md`.

### 1. Estado actual (verificado en el código de `main` @ 62221d3ab y en la base de DEV)

**Lo que ya existe desde octubre:**
- Contrato común de proveedor, servicio de Meta (texto, archivo por liga, plantilla solo con
  parámetros de cuerpo, subir PDF + plantilla con documento, descargar archivo en 2 pasos, firma del
  webhook y verificación inicial), webhook `GET/POST /whatsapp/webhook/meta/{slug}`, fábrica que
  elige proveedor por línea (`whatsapp_instances.provider`), proveedor `whatsapp-oficial` en
  Integraciones, selector de proveedor en el panel de Líneas.
- En líneas marcadas como Meta, lo que entra por Evolution se ignora (para no contestar dos veces).

**Lo que falta o está a medias:**
- Hay dos caminos de envío: uno registra el mensaje y respeta el interruptor `sender_enabled`
  (pasa por la clase de Evolution del módulo WhatsApp), el otro manda directo sin registro ni
  interruptor. Ambos mandan **texto libre**; nadie usa plantillas salvo el documento de facturación
  (#516, apagado y sin llamador).
- ~20 avisos proactivos (cobranza, domiciliación, OTP del portal, pausas de facturación, aviso de
  pago SPEI, Talento, Flotas, Monitoreo, WarRoom, referidos, resumen diario, alerta JARVIS) fallarían
  con Meta fuera de la ventana de 24 h y quedarían como «enviados» sin llegar.
- El webhook de Meta ignora los estados (entregado/leído/falló) y los errores; botones, ubicación,
  contactos y reacciones llegan como texto vacío. No hay manejo de códigos de error de Meta.
- Credenciales de Meta: **una sola por empresa** (un solo `phone_number_id`); no pueden convivir
  varios números. La línea se identifica por el slug de la URL, no por el `phone_number_id` del aviso.
- El bot de ventas de Marketing y su pantalla de conversaciones **solo reciben por el webhook de
  Evolution**; el modo `unified` del puente con el gateway está declarado pero no implementado.
- Unos 12 archivos usan funciones de formato de teléfono (`phoneToJid`/`jidToPhone`) de la clase de
  Evolution de Marketing; el panel de Líneas siempre consulta a Evolution (QR, reiniciar, desconectar).
- Historias de WhatsApp (`WhatsAppStatusDriver`) no tienen equivalente en Meta.

**Base de DEV:** una sola línea (`meganet-ventas`, proveedor Evolution, desconectada);
`whatsapp_messages` vacía; último mensaje de Marketing 2026-06-11. En Integraciones no hay fila de
`whatsapp-oficial`. PROD: el 2026-11-04 se intentó instalar Evolution dos veces (falló); no se sabe
desde aquí si quedó instalado.

### 2. Lo que dice Meta hoy (verificado contra documentación oficial salvo donde se indica)

- **Cobro por mensaje entregado.** Desde 2026-10-01 las respuestas de atención (dentro de las 24 h)
  solo tienen 1,000 gratis por número al mes; después se cobran. México (fuentes secundarias que
  citan la tabla de Meta): marketing ≈ 0.73 MXN, utilidad / autenticación / atención ≈ 0.16 MXN.
  Los mensajes que inicia el cliente desde un anuncio Click-to-WhatsApp abren 7 días gratis.
- **Ventana de 24 h** desde el último mensaje del cliente: dentro, texto libre; fuera, solo
  plantillas aprobadas (error 131047). Meta puede recategorizar una plantilla de utilidad a
  marketing y pausar plantillas de mala calidad.
- **Límites:** por portafolio, 250 → 2,000 (al verificar el negocio) → 10K → 100K → ilimitado
  usuarios únicos fuera de ventana en 24 h; 80 mensajes/s por número.
- **Marketing por Cloud API termina el 2027-10-13** (cuentas nuevas desde 2027-04-13 ya no pueden);
  el marketing debe ir por la Marketing Messages API. Verificado en la página oficial.
- **Coexistencia** (mismo número en la app Business y en la API): solo se da de alta por Embedded
  Signup y exige ser Solution Partner o Tech Provider (verificado). 20 msg/s, sin grupos ni
  llamadas, sincroniza hasta 180 días de historial.
- **Número en uso:** para API pura hay que borrar la cuenta de WhatsApp del teléfono; el historial
  de la app no pasa a la API.
- **Sin API:** historias (Status), «¿tiene WhatsApp?», fotos de perfil. Grupos solo con cuenta
  oficial y máximo 8 participantes.
- **Sí hay:** «escribiendo…» + leído, reacciones, ubicación, botones, listas, Flows, notas de voz.
  Archivos: la URL de descarga vence en 5 min y el id a los 7 días → descargar al recibir.
- **Webhooks:** firma HMAC con el secreto de la app sobre el cuerpo crudo, HTTPS válido, reintentos
  hasta 7 días (hay que deduplicar), sin orden garantizado; los estados traen la categoría cobrada.
- **Usuarios y BSUID (2026):** si el cliente adopta nombre de usuario, el teléfono puede no venir en
  el aviso; Meta manda `user_id` (BSUID). No usar el teléfono como única llave.
- **Política de IA (desde 2026-01-15):** prohibido cuando la IA general es el producto; permitido el
  bot propio de ventas/soporte. La política pide vía clara para pasar a una persona; los datos de
  WhatsApp no pueden usarse para entrenar modelos.
- Graph API vigente: v26.0. On-Premises ya no existe. No hay SDK oficial de PHP.

### 3. Plan propuesto (borrador, pendiente de decisiones del usuario)

- **F0 — Insumos (negocio):** portafolio verificado, WABA, número registrado con PIN, nombre visible
  aprobado, token permanente de usuario de sistema, secreto de la app, método de pago, número de
  prueba de Meta para DEV, plantillas sometidas.
- **F1 — Un solo camino de envío sin Evolution adentro:** servicio neutro con registro, interruptor,
  regla de ventana; formato de teléfono MX propio; credenciales y `phone_number_id` por línea;
  webhook que identifica la línea por `phone_number_id`.
- **F2 — Entrada de Meta completa:** estados, errores con significado, todos los tipos de mensaje,
  descarga inmediata, BSUID, «escribiendo…», avisos de plantillas/calidad, deduplicado, respuesta
  200 inmediata y proceso en cola.
- **F3 — Ventana de 24 h, plantillas y consentimiento:** reloj por contacto, catálogo de plantillas
  sincronizado con Meta, evento → plantilla, bloqueo con registro, altas/bajas por categoría.
- **F4 — Bot de ventas y conciliación por el gateway único** (Marketing deja su webhook propio;
  bandeja única).
- **F5 — Avisos proactivos módulo por módulo a plantillas** (cada uno tras su interruptor).
- **F6 — Pantallas:** Líneas sin QR (calidad, límite, nombre, plantillas); conversación con
  palomitas, reloj de ventana y selector de plantilla para reabrir.
- **F7 — Corte y retiro:** DEV con número de prueba → PROD; luego borrar código, configuración,
  columnas (en dos tiempos), instalador y desinstalar Evolution de los servidores (PROD con bitácora
  previa).

### 4. Decisiones abiertas (del usuario)

Número (API pura / coexistencia / número nuevo), cuántas líneas, qué bandeja queda, canal de los
avisos internos al personal, renunciar a historias, invitaciones de Embajadores a terceros, y si
PROD manda hoy WhatsApp por algún lado.

## 2026-11-09 13:20 — Decisiones de Irving y cambio de alcance

- **Evolution NO se retira.** Se queda para las demás líneas (las que se conectan por QR).
- **Un solo número oficial** (el de ventas) en **coexistencia** (app Business + API), con un agente
  que atiende todo: ventas, soporte, consultas y comprobantes de pago.
- **La línea oficial solo responde cuando el cliente escribe** (nunca inicia, nunca fuera de las
  24 h) → no necesita plantillas.
- Verificación del negocio en Meta: hecha. Pide URL de callback y verify token (el token se entregó
  solo en el chat; no se escribe en el repo).

Hallazgos de esta vuelta (solo lectura):
- DEV recibe ya en `https://dev.meganett.com.mx/whatsapp/webhook/meta/{slug}` (ruta viva, nginx sin
  contraseña para `/whatsapp/webhook`). Falta la línea y las credenciales en Integraciones.
- PROD (`https://megaisp.meganett.com.mx`): desde fuera, `/whatsapp/*`, `/integraciones` y
  `/portal/login` responden 404 de Laravel (no «Instance not found») → los add-ons WhatsApp,
  Integraciones y Portal parecen no estar instalados allá. El add-on WhatsApp está atado a instalar
  Evolution (`module.json` → `system.install`), que falló dos veces el 2026-11-04.
- Una línea sin funciones marcadas solo guarda lo que llega: los bots y la conciliación se gatean
  por función de línea, y `WHATSAPP_SENDER_ENABLED` / `WHATSAPP_AUTO_REPLY` van en `false` por omisión.
- Coexistencia: Meta solo la da de alta por Embedded Signup de un Tech Provider o Solution Partner;
  el historial (hasta 180 días) se manda UNA vez, al conectar, al webhook que esté configurado.
