## 2026-11-17 — VoIP en prod revisado con Logs de terceros

Con la V1.94 aplicada en prod, Irving dio de alta los logs de Asterisk en Logs de terceros y pegó
`/var/log/asterisk/messages.log` de prod mientras probaban llamadas.

### Lo que dijeron los logs
- `web1080: Call (WS:127.0.0.1:…) to extension '55XXXXXXXX' rejected because extension not found in
  context 'from-intermal'` (10:08 y 10:27) → errata escrita a mano en el campo Contexto
  (`from-intermal`, con **m**). Irving lo corrigió a `from-internal` desde VoIP → Extensiones y la
  llamada salió.
- Corregir la extensión no arreglaba su teléfono del navegador: la gemela `webNNNN` solo copiaba el
  contexto al crearse. Arreglado en main (6cbe372f7): al guardar una extensión, su gemela toma el
  mismo contexto y se reprovisiona. Probado en test con 1899/web1899 (borrada). **Falta publicarlo.**
- Diana (`web1003`): recibía llamadas (teléfono conectado y con audio); sus salidas no aparecían en
  `messages.log`. Se revisó con el Diagnóstico de VoIP; Irving confirmó que quedó funcionando.
- Ataques desde internet al puerto 5060 en prod y en test (INVITE en ráfaga de `179.43.153.250`
  para fraude telefónico, REGISTER adivinando contraseñas, escáneres `sipvicious`/`XmanV1`): todos
  rechazados (`No matching endpoint found`). Recomendado: fail2ban en el instalador de VoIP (no
  cerrar el puerto a Servnet: hay teléfonos externos por el transporte externo).
- `Auth object 'trunk_4_auth' could not be found` / `Failed to create authenticated REGISTER … 2005@192.168.105.9`
  (10:25:53), una sola vez durante una recarga; la siguiente recarga (10:26:09) sin error. Revisar que
  la troncal 4 siga «Registrada».
- `WebSocket connection … could not be accepted - did not request WebSocket` (10:07:16, una vez):
  una petición a /ws sin pedir WebSocket; no es un teléfono fallando (esos reintentan y llenan el log).

### Dónde está cada cosa en prod
- Asterisk: `/var/log/asterisk/messages.log` (solo NOTICE/WARNING/ERROR: no trae el recorrido de una
  llamada que sale bien o la rechaza el proveedor), rotados `messages.log-*.gz`, `queue_log`.
- Registro de llamadas: en prod **no hay** `cdr-csv/Master.csv` (eso es de test); va a la base
  (`voip_llamadas` vía cdr_adaptive_odbc) y se ve en el Diagnóstico («Registro de llamadas») y el tablero.
- Plan generado: `/etc/asterisk/megaisp.d/megaisp_dialplan.conf`, `megaisp_grupos.conf`,
  `megaisp_registrations.conf` (sin contraseñas; están en `ps_auths`).
- Lo que pasa en el navegador (número rechazado por el teléfono web, micrófono) no llega a ningún log
  del servidor: mensaje en pantalla o F12 → Consola.

### Pendiente
Publicar 6cbe372f7; propuestos: Contexto como lista cerrada (from-internal / from-internal-restringido)
y fail2ban para SIP.
