## 2026-11-18 23:00 — #1783 Clasificación en paralelo G1 (Talento)

Lectura de título, descripción, log, bloqueo, espera y dependencias de los 28 items del grupo.
Conteo: **A = 16 · B = 9 · C = 3**.

### A — dev-only, destrabados («opción recomendada tomada por la regla permanente»)
Se limpia motivo_bloqueo / motivo_espera y `excluir_pool_automatico=false`. Los que ya estaban en `aprobado_irving` conservan ese estado (es más fuerte que `aprobado_revisor`); los demás quedan `aprobado_revisor`. `solo_humano` NO se toca (orden de Irving: sesión supervisada).
- #1288 — crear órdenes desde la app; código de app, sin dinero ni producción (depende de #1310).
- #1303 — unificar los dos buscadores de clientes del formulario de órdenes; refactor de UI en dev.
- #1310 — cola «sin conexión primero» en la app; arquitectura local, sin tocar producción.
- #1312 — hallazgos en la app y evaluación del supervisor; dev.
- #1323 — confirmar tipos de planta externa; «Obra civil» ya agregado, se toma la lista actual como recomendada.
- #1328 — consumo promedio de material por tipo de orden; decisión ya tomada, sin dinero (inventario de custodia).
- #1379, #1380, #1381, #1382, #1383 — Fases E2–E6 de #1200 (equipos, asignación, visibilidad, familias); dev.
- #1384, #1385 — Fases D+F y G de #1200; dev (siguen con `solo_humano`, no las despacha el pool).
- #1422 — comprobar en dev que la importación de plantillas es repetible; solo dev.
- #1742 — serial/client_uuid en la app; se excluye la parte FCM (credenciales), que no es de este item.
- #1754 — reducir foto a 1600 px en la app; código, la compilación la hace una persona.

### B — frontera dura (NO se destraban)
- #862 — proyecto paraguas UNI-T, nivel C, abarca cálculos de pago; decide Irving si arranca.
- #1206 — quitar TYPE_PROJECT_MAP; toca resolución por nombre en prod (ver mensaje).
- #1279 — importar plantillas en producción (ver mensaje).
- #1313 — grabar ruta con pantalla apagada: consentimiento, privacidad y declaración en Google Play.
- #1314 — aviso de privacidad y consentimiento de ubicación: decisión legal.
- #1387 — bono de salud de red a una sola persona: cambia a quién se paga (dinero).
- #1708 — paraguas de revisión de evidencia con IA: gasto de IA y fotos de instalaciones; no se despacha.
- #1731 — paraguas de privacidad de fotos (incluye INE/fachadas); no se despacha.
- #1740 — retención de fotos: implica borrar datos; es pregunta de Irving.

### C — a cerrar (la guardia cierra)
- #1200 — Fases A, B, C integradas a main el 12-nov con autorización; lo pendiente en prod vive en #1279, y D/F/G/E en sus propios items.
- #1718 — revisión de calidad de solo lectura; ya mezclada a main (18:12).
- #1736 — F5 (reducción de foto en el servidor/app); log con «merge_a_main» del 18-nov 21:24.

### Mensajes llanos de los 11 de frontera dura (Irving 22:25)

**#82 Flotas · GPS Ruptela real.** ¿Cuándo conectas un GPS Ruptela físico a dev para confirmar 4 supuestos del protocolo? Pasos: 1) apunta el GPS al host/puerto de dev; 2) `tail -f storage/logs/laravel.log | grep -i ruptela`; 3) si el parseo falla avisa y se ajusta el CRC. Sin el equipo no se avanza.

**#522 CLABE virtual en la proforma.** ¿OpenPay ya certificó el sitio y quieres encender la CLABE en producción? Pasos (en .108, tú): 1) bitácora previa en `docs/bitacora/`; 2) respaldo de la base; 3) en `.env` poner el interruptor de CLABE a `true`; 4) `php artisan config:clear && php artisan queue:restart`. Para revertir, poner `false`.

**#1059 Cancelar colas y piloto de envíos.** ¿Autorizas ejecutar en producción la cancelación de la cola vieja y un piloto de envíos con lotes chicos? Pasos (tú, en .108): 1) bitácora previa; 2) respaldo; 3) seguir el runbook de #514 (etapa 1) y luego #515 con límites bajos; 4) revisar `reactivacion-estado` tras cada lote; 5) revertir poniendo la pausa o la etapa «cerrado».

**#1061 Insumos de WhatsApp y CLABE.** ¿Tienes ya la línea de WhatsApp con plantillas aprobadas por Meta y la certificación de OpenPay? Pasos: 1) entrega esos datos por canal seguro (no en el repo); 2) se cargan en el Hub/`.env`; 3) se prueba con un número tuyo. Sin ellos, #517 y #522 siguen apagados.

**#1133 Firebase de MegaFamilia.** ¿Creas el proyecto Firebase de `com.meganet.megafamilia`? Pasos: 1) consola Firebase → nuevo proyecto; 2) descarga el service account JSON y ponlo fuera del repo; 3) en `.env`: `FIREBASE_CREDENTIALS_PATH=<ruta>` y `FIREBASE_PROJECT_ID=<id>`; 4) entrega `google-services.json` por canal seguro; 5) `php artisan config:clear`.

**#67 Desplegar CobranzaBlaster en producción.** ¿Autorizas instalar el supervisor del listener AMI y hacer una llamada real con Servnet? Pasos (root en el servidor): 1) bitácora previa; 2) `sudo cp app/Modules/Addons/CobranzaBlaster/stubs/supervisor-ami-listener.conf /etc/supervisor/conf.d/`; 3) `sudo supervisorctl reread && sudo supervisorctl update`; 4) llamada de prueba a un número tuyo; 5) revertir con `supervisorctl stop` y quitar el .conf.

**#1279 Importar plantillas en producción.** ¿Importas tú las plantillas validadas de planta externa? Pasos: 1) esperar #1422 (prueba en dev de importar dos veces sin duplicar); 2) bitácora previa; 3) respaldo; 4) en la pantalla de producción importar cada JSON (queda inactiva); 5) revisar y activar. Revertir: desactivar o borrar la plantilla importada.

**#1206 Quitar TYPE_PROJECT_MAP.** ¿Confirmas que en producción todos los tipos de orden ya tienen `project_id` resuelto por nombre? Pasos de verificación (solo lectura, en .108): `php artisan tinker --execute='echo \App\Modules\Addons\Talento\Models\TalentoWorkOrderType::whereNull("project_id")->count();'` — si da 0, se retira el mapa; si no, indica cuáles.

**#1180 Rotar APP_KEY en dev.** ¿Abrimos la ventana supervisada? Pasos en orden: 1) respaldo de `olt_onus`; 2) `php artisan olt:cifrar-password-onus` en ensayo y luego real; 3) ensayo `php artisan seguridad:recifrar`; 4) respaldo de la base; 5) rotación con `--apply` contigo presente.

**#1593 Retiro del módulo Mapas viejo.** ¿Retiramos `/maps/*` y las tablas `map_*` a favor de Mapa de Red? Recomendación: no hasta que Mapa de Red abra en menos de 500 KB (hoy ~12 MB) y se decidan los faltantes de F2b. Respóndelo en el item con la opción elegida.

**#1762 Seguimiento de #1743 (UserController).** ¿Dejamos los marcadores TODO/FIXME de `UserController.php` como están o los cerramos? Toca credenciales/roles. Recomendación: dejarlos y registrar cada uno como item con su decisión; no tocar `syncRoles` sin tu visto bueno.
