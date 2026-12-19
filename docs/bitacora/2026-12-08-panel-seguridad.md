## 2026-12-08 — Panel de Seguridad (addon-seguridad)

**Pedido (Irving):** un panel de seguridad en Administración porque atacan el servidor todo el tiempo,
sobre todo la central (VoIP): historial, tráfico, IPs, qué servicio atacan, cuántas peticiones, y poder
bloquear por un tiempo o para siempre.

**Decisiones de Irving (8-dic):**
1. Vigilar VoIP (SIP/Asterisk), SSH, web y cualquier servicio que exponga puertos (tráfico).
2. Los bloqueos los aplica un servicio root instalado una vez con «Instalar dependencias»; después, sin
   contraseña por acción.
3. Reincidentes: bloqueada 3 veces en 7 días → para siempre (nunca la red local ni los proveedores), y se
   puede desbloquear desde el panel.
4. Se instala también en dev (con la contraseña de root en la página).

**Qué se hizo:** módulo nuevo `app/Modules/Addons/Seguridad` (detalle en `docs/modulos/seguridad-panel.md`):
- Agente root aislado (`system/agente/agente.php`, sin Laravel, copiado a `/usr/local/lib`) con tabla
  propia de nftables `inet megaisp_seguridad`: bloqueos permanentes y temporales (IPv4/IPv6, redes hasta
  /16 o /48), conteo de tráfico por IP y puerto, SSH desde el journal, fail2ban (lee sus bloqueos, suelta
  los que se desbloquean desde el panel y no bloquea a las confiables).
- Recolector cada minuto (temporizador de systemd como www-data): Asterisk, nginx/Apache, SSH, tráfico;
  reglas automáticas (VoIP 20/1 min, SSH 10/10 min, web 30/5 min → 24 h) y reincidentes.
- Pantalla en Administración → Seguridad: indicadores, gráfica por servicio, atacantes, detalle por IP,
  bloqueos con «aplicado en el firewall», puertos y tráfico, reglas e IPs confiables.

**Hallazgos de paso:**
- Asterisk deja dos líneas por una misma petición cuando la cuenta no existe («No matching endpoint found»
  + «Failed to authenticate», mismo callid). Se cuenta una (con el log real de dev: 97,841 líneas →
  64,626 peticiones).
- `messages.log` de dev pesa 1.6 GB, pero NO es una rotación rota (se rota cada noche: hay
  `messages.log-20261208.gz`): es lo que escribió el ataque de hoy de una sola IP (~100 MB por hora).
  Bloquearla desde el panel lo corta. (Antes se anotó como «rotación rota desde el 26-nov»: era un error.)
- La ejecución de comandos del agente daba por colgado a un programa que ya había cerrado su salida pero
  aún no terminaba (nft devolvía «se acabó el tiempo» sin error). Lo encontró la prueba con nftables real;
  corregido antes de publicar nada.

**Pruebas:** ver la sección «Pruebas» de `docs/modulos/seguridad-panel.md`. Resultados abajo.

## 2026-12-08 19:30 — Auditoría de la pantalla (impeccable: diseño y bugs)

Pedido de Irving: «cuando termines usa impeccable para auditar diseño y también bugs». Se revisó con
capturas en claro, oscuro y celular, el detector de impeccable sobre la página renderizada y una página
de prueba en Chromium que ejercita cada bug corregido (16 comprobaciones, todas bien).

**Bugs encontrados y corregidos en la pantalla:**
1. Modo oscuro: las etiquetas de estado perdían el color (todas con la misma línea gris) y los textos
   tenues salían blancos, por las reglas globales del modo oscuro. La pantalla se excluye del reinicio
   de texto blanco (como Campañas) y sus etiquetas usan los colores de estado del sistema.
2. Al salir y volver a la pantalla por la navegación SPA antes de un minuto, el reloj viejo seguía vivo
   y repintaba con el periodo de la visita anterior (se veían datos de 7 días con «24 horas» marcado).
   El reloj y el redibujo ahora viven en `window` y se reemplazan al entrar.
3. Respuestas que llegaban tarde (otro filtro, otro periodo) pisaban a las nuevas. Cada lectura lleva
   su turno.
4. Un error de lectura se quedaba en pantalla para siempre, o lo borraba otra lectura que sí salía bien.
   Ahora se quita solo cuando esa misma lectura vuelve a salir bien.
5. Gráfica con 1 o 2 intentos: el eje decía «0, 1, 1, 2, 2». Pasos redondos y enteros.
6. Gráfica del detalle de una IP angosta (800 px centrados) si el servidor contestaba en menos de
   150 ms: se dibujaba antes de que Bootstrap mostrara el diálogo. Se dibuja al mostrarse.
7. Guardar una regla borraba lo que se estaba editando en otra; y cambiar un valor no avisaba que
   faltaba guardar.
8. Los botones armaban el `onclick` con el texto escapado solo para HTML (hoy no explotable: las IPs se
   normalizan antes). Ahora van como literal de JS.
9. Fechas de primera/última vez sin zona horaria: el navegador las leía en su propia zona. Van en ISO.
10. (Backend, lo encontró la prueba de punta a punta) La lista de lo que nunca se bloquea se guardaba en
    memoria mientras viviera el objeto: un proceso largo (el recolector corre hasta 10 min) podía
    bloquear una IP que se acababa de marcar como confiable, o su red. Ahora la lista vence a los 30 s
    y los bloqueos a mano siempre revisan con la lista recién leída.

**Diseño y accesibilidad:** texto mínimo de 12 px (había de 9.6 y 10.2 px), gris tenue con 4.8:1
(el del tema da 4.4:1), indicadores de 2 en 2 en celular, pestañas con desplazamiento en celular,
pestañas y botones de periodo con ARIA, buscadores con etiqueta, Enter envía los diálogos, encabezados
en orden, icono girando mientras «Actualizar» lee los logs.

**Fuera de la pantalla (no se cambió aquí):**
- Contraste del tema de todo el sistema (botón rojo #fd625e 3.0:1, gris de contorno 4.4:1, texto de
  ejemplo 2.1:1): decisión de Irving, Hoja de Ruta #2741.
- Modo oscuro: desde el 17-sep (commit 9af386aad) todas las etiquetas del sistema salen con la línea
  gris en vez de verde/ámbar/rojo (especificidad). Arreglo con prueba listo, sin commit, en la rama
  `fix/badges-oscuro-color` (worktree `/home/meganet/wt-badges-oscuro`): Hoja de Ruta #2742.

**Pruebas de punta a punta:** la primera corrida dio 3 de 5; las dos fallas eran de la prueba:
- tráfico: escribía dos lecturas del agente con la misma hora y el recolector toma la segunda por
  repetida (el agente real siempre avanza la hora);
- pantalla: el layout real exige `public/js/app.js` compilado, que no existe en un worktree; se usa
  el layout mínimo, como `EquiposPantallaTest`.


**Resultados finales (8-dic, noche):**
- `tests/Feature/PanelSeguridad/PanelSeguridadTest.php`: 5 de 5 (antes 3 de 5; las 2 fallas eran de la
  prueba y, al corregirlas, la de pantallas encontró el bug 10).
- `tests/Unit/Seguridad/ParsersTest.php` 7/7, `tests/Unit/Seguridad/AgenteTest.php` 10/10.
- `system/tests/agente-nft.sh` y `system/tests/instalar.sh`: TODO BIEN.
- Pantalla en Chromium (copia con datos simulados): 17 comprobaciones de comportamiento, todas bien;
  detector de impeccable sin hallazgos propios del panel en claro, oscuro y celular.
- Nada commiteado ni mezclado: espera el OK de Irving. `dark_mode.scss` necesita compilar el frontend.
