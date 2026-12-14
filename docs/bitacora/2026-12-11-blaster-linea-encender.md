## 2026-12-11 — Campañas: botón para activar y desactivar la línea (Config. VoIP)

Pedido de Irving: «agrégame un botón en la config de Blaster que me permita desvincular esa troncal,
o sea activar y desactivar, y verifica con 3 pasadas que funcione bien».

**Qué hace**
- Botón en la cabecera de Config. VoIP de Campañas: «Desactivar línea» (pide confirmación) o
  «Activar línea». Estado «Desactivada» en la etiqueta.
- `POST /cobranza/voip/linea {activa}` (permiso `cobranza.configure`): recibe el estado deseado.
  - Desactivar: estado `inactiva` primero (el marcador y el Sandbox dejan de llamar; las campañas
    esperan sin gastar intento) y luego `VoiceGateway::removeTrunk()` quita endpoint, auth, AOR e
    identify de la línea de Campañas. Las troncales de VoIP (aunque usen la misma cuenta) tienen
    otros ids y no se tocan.
  - Activar: la da de alta otra vez con los datos guardados (pide contraseña legible) y regenera el
    plan de marcado, igual que «Guardar y aplicar».
- «Guardar» con la línea apagada guarda los datos y no la prende (el botón dice «Guardar»).
- «Probar conexión» con la línea apagada dice «Línea desactivada».
- Sandbox, sus llamadas y el marcador dicen «desactivada: actívala» en vez de «no está aplicada».
- La sincronización con Asterisk (Revisar Asterisk / Instalar dependencias) no toca la línea de
  Campañas, así que no deshace el apagado.

**Revisión (3 pasadas + cacería de bugs) — lo que encontró y se corrigió**
1. El marcador y el Sandbox revisaban la línea solo al empezar la pasada: si la apagaban a la mitad,
   las que faltaban salían sin línea y gastaban intento. Ahora se revisa antes de cada llamada
   (prueba que falla sin el cambio).
2. Activar y desactivar al mismo tiempo (o guardar mientras se apaga) podían dejarla «activa» en
   MegaISP y fuera de Asterisk. Guardar y el botón comparten el candado `cobranza-voip-linea`; el
   segundo recibe 409. Queda en el log quién la prende o la apaga.

**Pruebas**
- `tests/Feature/CobranzaBlaster/LineaCampanasEncenderTest.php`: 18 pruebas. La conexión de
  Asterisk apunta a nada; el borrado real se prueba con tablas TEMPORARY de la base de pruebas
  (la central de dev no se toca). Más las de Campañas/VoIP relacionadas, todas en verde.
- Punta a punta en dev por HTTP (login real, CSRF real): apagar → Asterisk sin la línea, troncal
  «Prueba» sigue registrada → probar dice «desactivada» → guardar apagada no la prende → apagar dos
  veces no truena → prender → «Probar conexión»: Lista para llamar (4/4), transporte transport-udp
  (sale por la IP privada). Sin llamadas.
- La línea quedó **prendida** en dev.

Commits: a52806df5, 43ff41752, 9bd4770bc; merge a main e516f6ce2. Sin publicar.
