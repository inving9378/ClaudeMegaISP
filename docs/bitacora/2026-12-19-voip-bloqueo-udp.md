# 2026-12-19 · El bloqueo de ataques SIP no cortaba UDP, y el log de Asterisk de 9.9 GB

## Qué pasó
El usuario intentó una llamada en producción y en el log de mensajes de Asterisk solo veía ataques.
El log pegado (12:25–12:47, 1 319 líneas de ataque) dice:

- A las 12:40 se corrió «Instalar dependencias» de VoIP (Asterisk reinicia y el instalador revisa `/ws`).
- Aun así la IP que más atacaba siguió entrando hasta el final, con hasta 72 intentos por minuto. El
  límite de la protección es 20 por minuto.
- De la llamada no hay ni una línea. Es normal: cuando el proveedor rechaza una llamada, Asterisk no
  lo escribe en ese log (en dev, las tres pruebas rechazadas del 16-dic tampoco dejaron nada).
- El archivo medía 9.9 GB.

## Causa
1. **fail2ban solo cortaba TCP.** La jaula del paso 45 ponía `banaction = nftables[type=allports]` sin
   `protocol`, y lo que fail2ban usa entonces es `tcp`. «Todos los puertos» era todos los puertos TCP.
   El SIP de los ataques entra por UDP: la IP salía en la lista de bloqueadas y seguía pasando.
2. **Nadie rotaba el log.** Asterisk se compila desde el código y su instalación no trae logrotate.
3. **El Diagnóstico se tapaba.** Enseña las 8 llamadas más nuevas; con unas 16 llamadas falsas por
   minuto, la de prueba quedaba fuera en medio minuto.

## Arreglo
- Paso 45: `protocol = tcp,udp` (o `all` con iptables). `fail2ban-client reload` no cambia la regla que
  ya está en el firewall, así que se reinicia la jaula; los bloqueos se conservan. Al final revisa la
  regla puesta: si sigue cortando solo TCP, lo dice y no presume que protege.
- Paso 46 (nuevo): logrotate a diario, 14 días, comprimido, solo para ese log. Si otra regla ya lo
  rota, no pone la suya.
- Diagnóstico: de la más nueva a la más vieja, y al final las de IPs con intentos fallidos.
- Ahora que el bloqueo sí corta el SIP, equivocarse de IP cuesta 24 h sin llamadas. Por eso
  (revisión independiente): si `voip:ips-confiables` falla o un proveedor no resuelve por DNS, se avisa
  y se conservan las IPs que la jaula ya tenía; entran a la lista el proxy de salida de Campañas y los DNS
  del servidor; y tras un reinicio de fail2ban se vuelve a preguntar si la jaula está arriba.

## Cómo se comprobó
Con fail2ban 1.0.2 (el paquete de Debian 12) y nftables reales, en un espacio de red aparte
(`unshare -rn`), sin instalar nada en el servidor: instalador viejo → ataque → instalador nuevo encima.

| | paquetes UDP del atacante que entran |
|---|---|
| jaula vieja, IP ya bloqueada | 10 de 10 |
| después del paso nuevo | 0 de 10 |
| otro teléfono, después del paso nuevo | 10 de 10 |

Pruebas: `test-45-proteccion-sip.sh`, `test-46-rotacion-log.sh` (rota de verdad un log temporal),
`test-flujo-completo.sh`, `DiagnosticoLlamadasTest`, `IpsConfiablesTest`, `EstadoTroncalesTest`,
`DiagnosticoPlanEntradaTest`.

## Qué falta
- En producción: aplicar la versión que lo traiga y correr «Instalar dependencias» de VoIP.
- Los ataques lentos (13–15 intentos por minuto) quedan por debajo del límite. Se pueden bloquear a mano
  desde el panel de Seguridad, que todavía no está en ninguna versión publicada.
