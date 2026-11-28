## 2026-11-11 — VoIP: ventana de llamada estilo teléfono y teléfonos web que no conectaban

### Pedido de Irving
«Hazlo más fluido, está muy tosco… que sea móvil como el de WhatsApp la pestaña de llamada, un poquito
más grande, que se pueda mover y poder seguir trabajando.»

### Qué se hizo (`resources/js/components/megavoz/MegaVozTelefono.vue`, c9d68ce6a)
- Fuera el modal con fondo que tapaba la pantalla. Ahora es una ventana flotante oscura tipo WhatsApp:
  avatar grande (iniciales si es cliente), nombre, número, estado/cronómetro, ondas mientras suena,
  botones redondos (contestar verde que brinca, colgar rojo, silenciar, minimizar) y la ficha del cliente.
- Se arrastra desde cualquier parte que no sea botón/liga, queda siempre dentro de la pantalla y recuerda
  la posición (`localStorage['megavoz.ventana']`). Al arrastrar no se selecciona el texto de la página.
- Minimizar: barra con nombre, tiempo y silenciar/colgar (o contestar/rechazar si suena). La burbuja del
  teléfono la vuelve a ampliar durante una llamada.
- Al colgar, «Llamada finalizada» y la tarjeta de Tickets/alta de cliente salen en la MISMA ventana (antes
  se cerraba y a los 100 ms se abría otra); la tarjeta trae la duración y una barra de cuenta regresiva.
- En celular (<576 px) ocupa la parte de abajo de la pantalla. Panel para marcar con el mismo estilo.
- La lógica SIP no cambió; solo `terminarConMensaje(mensaje, despues)` para encadenar la tarjeta.

### Verificado
- Playwright con cuenta de prueba (credenciales simuladas) sobre el bundle del worktree: entrante,
  en curso con cliente, minimizada, finalizada → tarjeta (la ventana no se desmonta entre las dos),
  arrastre (posición guardada y acotada a la pantalla), recarga (posición restaurada), interna
  («Ext. 1001»), panel para marcar y celular 390 px. Página de atrás clicable, sin errores de JS.
- Llamada real por la ruta de la troncal (inbound-trunk-2 → grupo-1 → cola_1) contestada por Irving con
  el teléfono web de Diana después de recargar con el build de producción de `main`.

### Teléfonos web que no conectaban (dev)
- Síntoma: el teléfono de Diana decía «Sin conexión» y Asterisk nunca recibía su registro.
- Causa: `voip_extensiones.secret` de las 31 extensiones WebRTC no se puede descifrar con la `APP_KEY`
  actual de dev («The MAC is invalid»); `secret_plain` devuelve null y el navegador se registra sin
  contraseña. Ya pasaba antes del 7-nov (ver `2026-11-07-errores-1185.md`, otros datos con otra llave).
- Arreglado solo `web1003` (Diana): se volvió a cifrar con la llave actual la contraseña que ya tiene
  Asterisk (`ps_auths.web1003_auth`), sin cambiar nada en Asterisk. Respaldo del valor anterior en el
  scratchpad de la sesión. Probado registrando por WS directo y con la llamada real.
- Pendiente (decisión de Irving): las otras 30 extensiones WebRTC están igual.

### Visto de paso (no se tocó)
- En la segunda llamada de prueba pasaron ~30 s entre que entró y que timbró: con nadie «listo» en
  cola_1, `grupo-1` brinca a `fallback` → `Goto(grupo-1,s,1)` y repite Answer/MixMonitor/beep en ciclo.
  Por eso esa llamada aparece en el historial con 42 s de duración y 0 de espera aunque se habló 8 s.
