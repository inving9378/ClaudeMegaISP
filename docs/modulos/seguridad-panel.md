# Módulo Seguridad (`addon-seguridad`)

**Administración → Seguridad** (`/admin/seguridad`). Quién ataca al servidor, a qué servicio, cuántas
veces y con cuánto tráfico, y bloquearlo por un tiempo o para siempre. Se pidió el 8-dic-2026 porque
la central recibe ataques todo el tiempo (ese día, en dev, una sola IP mandó más de 2 millones de
REGISTER fallidos). No confundir con `security.md`, que es otra cosa (cabeceras y sesión).

## Qué se ve
- **Indicadores**: intentos de ataque del periodo (24 h / 7 días / 30 días), IPs atacando ahora
  (con intentos en los últimos 5 minutos), IPs bloqueadas ahora y el servicio más atacado.
- **Gráfica** de intentos por hora (o por día) y servicio: VoIP (SIP), SSH, Web y otros. Al pasar el
  ratón sobre una barra dice cuántos de cada uno.
- **Atacantes**: por IP, servicios que atacó, intentos, tráfico (paquetes y datos), usuarios o
  extensiones que probó, última vez y si está bloqueada. Filtros por servicio, estado y orden.
  Clic en la IP: su detalle (gráfica, qué probó, qué pasó, rutas web, tráfico por puerto, historial de
  bloqueos, últimas líneas del log y un enlace al registro público de quién es la IP).
- **Bloqueos**: activos e historial, con por qué, desde, hasta, quién y si ya está **aplicado** en el
  firewall (o «pendiente», o «no se aplicó» con el motivo).
- **Puertos y tráfico**: los puertos donde el servidor escucha conexiones de fuera, si están expuestos a
  internet o solo a la red local, el tráfico que llegó a cada uno y las IPs que más mandan.
- **Reglas y confiables**: las reglas automáticas, las IPs confiables y las que el sistema protege solo.
  Cambiar un valor no guarda solo: el botón pasa a «Guardar» relleno y dice «Sin guardar».

Colores de estado: los del sistema (`--estado-*` de `css/app.css`), en claro y en oscuro: rojo = para
siempre o «entró por SSH», ámbar = temporal, azul = protegida, gris = privada o reincide. La pantalla
está excluida del reinicio de texto blanco del modo oscuro (`.seguridad-panel` en
`resources/sass/base/dark_mode/dark_mode.scss`, como Campañas y la ventana de permisos): ese cambio
llega al compilar el frontend.

## De dónde sale
| Servicio | Fuente | Qué cuenta como intento |
|---|---|---|
| VoIP | `/var/log/asterisk/messages.log` | REGISTER/INVITE/… rechazado (cuenta que no existe, contraseña, ACL) y llamadas a números que no existen. Una petición = un intento aunque Asterisk deje dos líneas. |
| SSH | journal de sshd (lo lee el agente root) | contraseña o llave rechazada, usuario que no existe, se fue sin entrar, escaneo. Las entradas buenas se marcan en rojo («entró por SSH»). |
| Web | `/var/log/nginx/*access.log` (o Apache) | rutas que solo pide quien busca huecos (`/.env`, `wp-login.php`, `phpmyadmin`…), scripts que aquí no existen, métodos raros, conexiones que no son HTTP. Las peticiones normales se cuentan aparte, no como ataque; tampoco las conexiones que el navegador abre por adelantado y no usa (Apache las anota con código 408). |
| Tráfico | contadores de nftables por IP y puerto | paquetes y bytes que llegaron a cada puerto expuesto (todos los servicios). |
| fail2ban | `fail2ban-client` (si está) | sus bloqueos aparecen en la lista con origen «fail2ban». |

## Cómo funciona
- **Recolector** (`php artisan seguridad:recolectar`, cada minuto, como el usuario web, por un
  temporizador de systemd — no depende de `schedule:run`): lee lo nuevo de cada log (recuerda dónde se
  quedó y sigue las rotaciones), lo suma por hora, IP y servicio (`seguridad_actividad`), aplica las
  reglas automáticas y deja la lista al agente. Borra lo de más de 90 días (el tráfico sin ataques, a
  los 30). El botón **Actualizar** hace una pasada en ese momento.
- **Agente** (servicio `megaisp-seguridad`, root): lo único con root. Aplica la lista en una tabla
  propia de nftables (`inet megaisp_seguridad`), cuenta el tráfico, lee SSH y fail2ban, y deja lo que ve
  en `/var/lib/megaisp-seguridad/estado/`. Se instala copiado en `/usr/local/lib/megaisp-seguridad`
  (no corre desde el código de MegaISP). Nunca bloquea al propio servidor ni a sus redes, aunque se lo
  pidan. No toca otras reglas del firewall (fail2ban, Docker, las que haya a mano).
- MegaISP le habla solo con un archivo: `pedido/deseado.json` (lo que debe estar bloqueado y las IPs
  confiables). El agente lo revisa (no sigue enlaces, valida cada IP) antes de usarlo.
- Si el servicio no está instalado, el panel funciona igual (se ven los ataques de VoIP y web) pero
  avisa que los bloqueos no se aplican.

## Bloquear
- A mano: **Bloquear IP** (arriba) o desde la fila del atacante: 1 hora, 24 horas, 7 días, 30 días o
  **para siempre**, con motivo. Acepta redes (lo más amplio: /16 en IPv4, /48 en IPv6).
- **Automático** (Reglas): VoIP 20 intentos en 1 minuto → 24 h; SSH 10 en 10 minutos → 24 h; Web 30
  en 5 minutos → 24 h. Se cambian en la pantalla.
- **Reincidentes**: la IP bloqueada 3 veces en 7 días queda bloqueada **para siempre** (decisión de
  Irving). Bloqueos con menos de 30 minutos entre sí cuentan como uno.
- **Nunca se bloquean**: direcciones reservadas, las IPs y redes del servidor, los proveedores de las
  troncales y la oficina (`voip:ips-confiables`), las **IPs confiables** y la IP de quien está
  bloqueando. Las redes privadas y de clientes (10/8, 172.16/12, 192.168/16, 100.64/10) no se
  bloquean solas; a mano sí.
- **Desbloquear**: quita todos los bloqueos de esa IP (también los de fail2ban: se le pide que la
  suelte). Con «Marcarla como confiable» ya no se vuelve a bloquear.
- Todo queda en la bitácora de actividad (`activity_log`, `log_name = seguridad`).

## Permisos
`seguridad.ver` (ver), `seguridad.bloquear` (bloquear y desbloquear), `seguridad.configurar` (reglas y
confiables). Solo super-administrator y DESARROLLADOR los reciben al instalar.

## Instalar
Al **aplicar una versión** que lo trae, producción lo registra sola como instalado y los permisos llegan
con la actualización (migración `2026_12_19_140000`): solo falta el paso 2. En una instalación donde no
esté registrado, los dos pasos:
1. Administración → Módulos → Seguridad → instalar (migraciones y permisos).
2. **Instalar dependencias** (pide la contraseña de root una vez): instala nftables si falta (sin
   habilitar `nftables.service`), el agente, el temporizador del recolector y el permiso de lectura de
   los logs que el usuario web no puede leer. Al final dice «Nada pendiente» o qué faltó. Se puede
   repetir; una versión nueva del agente solo llega al volver a correrlo.
3. Desinstalar sin conservar datos quita los servicios y la tabla de nftables (los bloqueos dejan de
   aplicarse). fail2ban y nftables se quedan.

## Pruebas
- `tests/Unit/Seguridad/ParsersTest.php`, `tests/Unit/Seguridad/AgenteTest.php`
- `tests/Feature/PanelSeguridad/PanelSeguridadTest.php` (recolector, reglas, reincidentes, fail2ban,
  pantallas y permisos)
- `bash app/Modules/Addons/Seguridad/system/tests/agente-nft.sh`: el agente con nftables de verdad en
  un espacio de red aislado (sin root): bloquea, cuenta, rechaza lo protegido, recrea la tabla.
- `bash app/Modules/Addons/Seguridad/system/tests/instalar.sh`: instalar y desinstalar con programas
  simulados.
- La pantalla se revisó con impeccable (8-dic): sin texto de menos de 12 px ni contraste bajo en lo
  propio del panel. Lo que queda es del tema de todo el sistema (botón rojo, gris de contorno,
  texto de ejemplo): Hoja de Ruta #2741.
