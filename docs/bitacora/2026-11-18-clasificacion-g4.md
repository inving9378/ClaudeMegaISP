## 2026-11-18 23:00 — Clasificación G4 (Clientes, Facturación, CobranzaBlaster, Flotas, Marketing) — item #1786

Solo lectura en código; sin producción; sin datos de clientes reales. Conteo: **A=4 · B=10 · C=7** (21 items).

### A — dev-only (4)
- #1178 — Persistir solo parámetros de vista en tablas, con lista de exclusión de dinero/credenciales (opción recomendada). **DESTRABADO** (aprobado_revisor, excl_pool=false, sin bloqueo).
- #988 — Paraguas de monitoreo de dedicados, solo dev; lo único abierto es el hijo #1023 (espera merge). Sin cambio: no se toca.
- #1726 — Opciones recomendadas ya tomadas (auditoría solo lectura, observación antes de forzar); el trabajo vive en los hijos #1765/#1766. Sin cambio en el padre.
- #1727 — Opción recomendada (proteger con permiso existente + actualizar prueba); el trabajo vive en los hijos #1772/#1773. Sin cambio en el padre.

### C — obsoleto/duplicado/ya hecho: se propone cierre (7)
- #521 — Código de la CLABE virtual ya en main (merge 602f5223), apagado; la activación es #522.
- #1001 — Ya cancelado; absorbido por #988 (lista de IPs de monitoreo, Fase 3).
- #1165 — Ya mezclado a main (abfb3371); el seguimiento de contracción vive en #1173.
- #1716 — Revisión de calidad de Facturación ya mezclada (7f16e07b9); respuesta #1751 completada.
- #1717 — Revisión de calidad de Clientes ya mezclada (312f20214); hallazgos pasaron a #1726/#1727.
- #544 — Irving decidió el 13-nov (anclar al día original); lo implementa #1060, ya completado.
- #534 — Paraguas con todos sus hijos completados salvo #544 (C): cierra solo al cerrar #544.

### B — frontera dura: NO se destraban (10)
- #82 — Hardware: GPS Ruptela físico. (mensaje abajo)
- #522 — Activar CLABE virtual: dinero + OpenPay. (mensaje abajo)
- #1057 — Paraguas de Facturación; depende de #1059 y #1061, ambos de Irving.
- #1059 — Producción: cancelar cola y piloto de envíos. (mensaje abajo)
- #1061 — Insumos externos (Meta, OpenPay). (mensaje abajo)
- #1173 — DROP de columna segmento_id (borrado de datos, luego PROD).
- #1224 — Contracción de segmento_id con respaldo; Irving ya aprobó la opción 1 el 13-nov, falta su visto bueno final para ejecutar el DROP (borrado de datos).
- #46 — Cuentas externas de Meta (credenciales App ID/Secret).
- #67 — Producción: Asterisk/Servnet. (mensaje abajo)
- #101 — Push FCM: depende de Firebase (#72/#1133, credenciales) y vive en otro repo.

### Mensajes llanos para Irving (frontera dura de su lista; solo los de G4)

**#82 — GPS Ruptela real.** Pregunta: ¿ya tienes un GPS Ruptela físico para apuntarlo al servidor y comprobar que lee bien IMEI, coordenadas y velocidad? Pasos (los haces tú):
1. Seguir `deploy/README-gps-listener.md` para activar el listener TCP en el servidor.
2. Con Ruptela Configurator, apuntar el GPS a `<IP_PUBLICA>:5027`.
3. `tail -f /var/log/megaisp-gps-listener.log` y esperar el primer ping.
4. Verificar IMEI, lat/lng razonables y velocidad/rumbo/altitud coherentes; si algo sale raro, avisar con el log para ajustar `RuptelaDriver.php`.

**#522 — Encender la CLABE virtual en la proforma.** Pregunta: ¿OpenPay ya certificó el sitio y hay CLABE válida en producción para encender el gancho? Pasos:
1. Confirmar la certificación en dashboard.openpay.mx.
2. Escribir antes la entrada en `docs/bitacora/` (cambio en producción).
3. Encender el interruptor de la CLABE en el `.env` de PROD (el nombre exacto está en la bitácora de #521) y correr `php artisan config:clear && php artisan queue:restart`.
4. Generar una proforma de una cuenta de prueba y revisar que el PDF muestre la CLABE; apagado = PDF igual que hoy.

**#1059 — Cancelar cola vieja y piloto de envíos en producción.** Pregunta: ¿corres tú la Etapa 1 (cancelar la cola vieja) y luego el piloto de envíos con límites bajos? Pasos:
1. Escribir la bitácora previa en `docs/bitacora/` y tomar respaldo de la BD de PROD.
2. Seguir el runbook de #514/#515, Etapa 1.
3. Tras cada lote, correr el comando de estado (`reactivacion-estado`) y revisar rebotes y respuestas.
4. Para revertir: volver a poner la pausa o la etapa «cerrado» (runbook).

**#1061 — Insumos para WhatsApp (#517) y CLABE (#522).** Pregunta: ¿ya tienes la línea y plantillas aprobadas por Meta, y la certificación de OpenPay? Pasos:
1. Meta: línea de WhatsApp Business + plantillas aprobadas.
2. OpenPay: certificación completa y una CLABE válida de prueba.
3. Avisar cuando lleguen; se prueban con un número/cuenta de prueba, nunca de un cliente real. Los interruptores siguen apagados.

**#67 — CobranzaBlaster en producción.** Pregunta: ¿haces tú, con root, el despliegue de Asterisk/Servnet y una llamada de prueba real? Pasos (en el servidor de PROD, rutas absolutas):
1. Copiar `app/Modules/Addons/CobranzaBlaster/stubs/supervisor-ami-listener.conf` a `/etc/supervisor/conf.d/` y `sudo supervisorctl reread && sudo supervisorctl update`.
2. Incluir `stubs/extensions-cobranza-blaster.conf` en `/etc/asterisk/extensions.conf` y `asterisk -rx "dialplan reload"`.
3. Cargar credenciales de Servnet en `/cobranza/voip` y comprobar `asterisk -rx "sip show peers"` (peer servnet-trunk registrado).
4. Configurar sudoers de www-data para `sip reload` / `sip show peers`.
5. Campaña con 1 cliente de prueba: Asterisk origina, suena el TTS, el listener actualiza el estado.

(Los demás de la lista de 11 —#1133, #1279, #1206, #1180, #1593, #1762— caen en otros grupos.)
