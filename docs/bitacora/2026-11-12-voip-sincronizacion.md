## 2026-11-12 — VoIP en test: teléfonos desde fuera, llamadas a la calle y sincronización con Asterisk

Pedidos de Irving en el chat: probar con Zoiper desde fuera de México; habilitar las llamadas hacia
afuera «100% funcionales»; y «todo debe estar sincronizado… en los grupos de timbrado los miembros
activos deberían salir en verde, prueba el módulo completo».

### 1. Zoiper desde fuera (transporte externo) — 1a6af95d1
- Síntoma: Zoiper desde internet → «408 Request Timeout». Con el historial SIP se vio que cada REGISTER
  llegaba y Asterisk contestaba 401, pero la respuesta nunca llegaba: el servidor de test tiene IP
  privada (192.168.105.11, sale a internet por el NAT del router como 38.123.192.150) y además una
  pública propia (38.123.192.199). Zoiper le habla a la .199 y Asterisk (transporte en 0.0.0.0)
  contestaba por la ruta normal con la .150; el router del teléfono la tiraba.
- Arreglo: `ASTERISK_BIND_EXTERNO="IP:puerto"` crea `[transport-externo]` en pjsip.conf; las
  extensiones con ese transporte amarran el audio a la misma IP (media_address +
  bind_rtp_to_media_address). Toda extensión no WebRTC lleva force_rport/rewrite_contact/rtp_symmetric.
  `voip:generar-config --solo=pjsip.conf` regenera solo los .conf (voip:provisionar re-publica todas
  las extensiones). En test: `.env` con `ASTERISK_BIND_EXTERNO=38.123.192.199:5080`, comando corrido
  por Irving con sudo; Zoiper (ext. de prueba 1800) registrado desde fuera y prueba de eco 1999 con
  ~50 paquetes/s en los dos sentidos.
- `extensions.conf` de test está editado a mano: el generador dejó `extensions.conf.nuevo` sin aplicar.

### 2. Llamadas a la calle — 2d267c551, 3e1a2a03b
- El plan generado reabre `[from-internal]` con `_[2-9]XXXXXXXXX` (solo 10 dígitos nacionales, nada
  internacional) por la primera troncal activa saliente/ambas sin propósito, marcando a la URI del
  proveedor (`PJSIP/trunk_N/sip:${EXTEN}@host:puerto`). El restringido no la tiene.
- `DialplanGeneratorService::regenerar()` escribía el archivo pero **nunca recargaba** el plan
  (reloadDialplan() no la llamaba nadie). Ahora recarga pbx_config por AMI.
- Efecto colateral detectado y corregido en el momento: el grupo «Atención a Clientes» estaba como
  grupo simple (`es_cola=false`) y el plan vivo era uno viejo con cola; al recargar quedó unos minutos
  como Dial simple sin grabación. Se volvió a marcar como cola desde la pantalla.
- Servnet responde **503, Q.850 cause 63 SERVICE_UNAVAILABLE** a 10 dígitos (autentica bien) y
  **cause 3 «No route»** con 52/+52. Con dominio de Servnet en From, igual 63 (se revirtió). Pendiente:
  probar a otro número para saber si es por llamarse a sí misma o si la cuenta no tiene salientes.
- Tres intentos de prueba con Originate aparecen en el historial como entrantes no atendidas (08:11–08:13).

### 3. Sincronización con Asterisk — 9e8b62a54, 399ddf532, 24c68da27, f4984c34c
Auditoría inicial: 60/63 extensiones con contraseña ilegible en MegaISP (cifrada con otra APP_KEY),
11 marcadas «provisionada» que no existían en Asterisk, troncal del conmutador UCM con id 4 en MegaISP
pero registrada como trunk_3 en Asterisk con contexto `inbound-trunk-3` inexistente (las llamadas del
conmutador no tenían a dónde ir), KPIs sin importar desde el 27-oct, grupos sin estado de conexión.
- `SincronizadorAsterisk` + botón «Sincronizar con Asterisk» (Extensiones, muestra antes lo que haría)
  + `voip:sincronizar [--aplicar]`.
- Grupos: miembros en verde si tienen teléfono conectado (ps_contacts), refresco cada 30 s.
- Extensiones: «No está en Asterisk» cuando aplica; reactivar ya vuelve a dar de alta; borrar quita
  también la gemela webNNNN y la saca de la cola y del plan.
- Troncales: el interruptor ya registra/quita en Asterisk; provisionar no deja vacía la contraseña.
- KPIs: importan queue_log al consultar (sin cron; en test no hay cron de schedule:run).
- Respaldo previo de tablas voip_* y ps_* en el scratchpad de la sesión (JSON, 600).
- Aplicado desde la pantalla con la cuenta de prueba: 91 cambios, 0 fallas. Después: 62/63 extensiones
  sin diferencias, trunk_4 registrada con su contexto, trunk_3 quitada, cola igual a MegaISP, KPIs de
  noviembre con 15 entradas / 9 atendidas / 4 abandonadas.

### Incidente — extensión 1002 (Grandstream de Diseño) sin contraseña
A las 05:46 alguien guardó la 1002 en Extensiones; su contraseña en MegaISP era ilegible y el código
de entonces mandó contraseña vacía a Asterisk. El teléfono se cayó a las 06:01. El candado que lo
evita entró a las 06:15. La contraseña original no se pudo recuperar (los respaldos tienen datos
personales y no se revisaron). **Pendiente de Irving:** contraseña nueva en Extensiones y en el teléfono.

### Pruebas
- Unitarias: TelefonosExternosTest 8, LlamadasSalientesTest 4, SincronizadorAsteriskTest 3,
  HistorialLlamadasNormalizarTest 10 — todas OK.
- Navegador (cuenta de prueba admin), con revisión de Asterisk en cada paso: alta/desactivar/reactivar/
  a la cola/borrar de una extensión (y su gemela), alta/desactivar/reactivar/borrar de una troncal de
  prueba a 192.0.2.10, sincronización sin cambios pendientes, KPIs con datos: 16/16 OK.
- Llamada real a las 13:02 desde un número de cliente: entró por Servnet, la contestó Diana en el
  teléfono web (ya está en el grupo) y quedó grabada.

### Pendientes
1. 1002: contraseña nueva (Irving).
2. Extensiones que solo existen en Asterisk: 1000, web1000, web9001 (decidir alta o baja).
3. Servnet cause 63: probar salida a otro número / pedir a Servnet que active salientes.
4. Teléfono de escritorio 1001 desconectado desde antes de las 13:02 (no relacionado).
5. Extensión de prueba 1800 (Zoiper): borrar cuando terminen las pruebas.
6. Prod: llega con la próxima versión; ahí ASTERISK_BIND_EXTERNO solo si el servidor tiene el mismo
   tipo de red, `voip:generar-config` con sudo, y el botón «Sincronizar con Asterisk».
7. Puerto SIP de test abierto a internet con escaneo de bots (sipvicious), sin firewall ni fail2ban.

## 2026-11-12 14:30 — Asistente de voz «María»: por qué no atendía y qué quedó listo

Irving: «debe haber una opción para que se marque si es la IA quien atiende y toda esta parte debe
funcionar»; decisiones: habilitada = atiende todas las llamadas dentro del horario configurado
(09:00–20:00); si su línea está ocupada, la siguiente la atiende una persona.

Por qué no atendía nunca: (1) el servicio `voip:bot-voz-escuchar` no estaba instalado (el plan de
marcado se la brinca si no responde en 127.0.0.1:9099); (2) piloto en 0 %; (3) la clave de OpenAI de
Integraciones es ilegible en test (vino cifrada con la APP_KEY de prod en la copia de BD del 10-nov;
las 17 copias de .env del servidor tienen la misma llave que la actual) — JARVIS también falla en test
desde entonces (última respuesta 9-nov); (4) bug: la voz usaba la asignación de «Videos de Marketing».

Hecho (d1cb1a651, 2089f6ca1):
- Instalador de Asterisk, paso 50: instala/arranca `megaisp-bot-voz` con la ruta y el usuario web,
  netcat si falta, respaldo de la unit y deshacer si no queda escuchando; el desinstalador lo quita.
  Pruebas: test-50-bot-voz 22/22, flujo completo 37/37, 10-base 38/38, 40-proxy 40/40.
- María atiende una llamada a la vez (flock por línea, `MEGAVOZ_BOT_VOZ_MAX_SIMULTANEAS`=1); con la
  línea tomada la llamada sigue a la cola.
- Pantalla del asistente: «Servicio activo/detenido» y aviso de por qué no atiende.
- `VoiceTtsService` ya no recibe del contenedor un driver con la clave de Marketing (VozMariaTest).
- En test: servicio instalado con sudo (unit de `deploy/`), activo y habilitado al arranque.

Pendiente: Irving pega la clave de OpenAI en Integraciones → OpenAI; luego probar María completa
(voip:bot-voz-probar), prueba de dos llamadas simultáneas y subir el piloto a 100 %.
