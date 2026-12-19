## 2026-12-18 — Extensiones conectadas: a veces sí, a veces no

**Reporte.** «A veces dice que están conectadas las extensiones y a veces no, cuando realmente sí están; hasta
que intenté marcar y lancé la verificación de la extensión, no se dio cuenta de que estaba conectada.»

**Qué se encontró (revisando la central de dev, sin tocarla).**

1. La causa principal es la del mismo día (`2026-12-18-voip-conectadas.md`): la lista de conectadas llegaba con
   números y no con texto, y Grupos y Extensiones nunca pintaban en verde a una extensión numérica. Arreglado en
   main 85eb96e48, sin publicar: en prod sigue hasta la siguiente versión. «Verificar» pregunta a Asterisk (ARI)
   por otro camino, por eso decía «online» mientras la lista decía «Desconectada».
2. Además, la pantalla tardaba en enterarse:
   - consultaba cada 30 s, y Extensiones guardaba la respuesta otros 10 s;
   - al cargar la página, la primera consulta sale antes de que el teléfono web de esa misma pestaña termine
     de registrarse (credenciales, WebSocket, REGISTER con su 401 y su 200), así que la propia extensión se
     veía sin teléfono hasta la siguiente vuelta;
   - «Verificar» no volvía a consultar la lista.
3. Lo que dice la central de dev (historial de pjsip, 08:23–09:30): la 2012 (teléfono web, JsSIP, registro de
   600 s) se registró por cuatro conexiones seguidas (cuatro recargas de página: 08:23, 09:00, 09:18, 09:19) y
   entre una y otra se renovó a tiempo, sin vencerse. Con una sola pestaña el registro no se cae. Cada recarga
   completa (F5, pestaña nueva, pantallas fuera de la navegación interna como Mapa de red) cierra el
   WebSocket y el teléfono vuelve a registrarse unos segundos después. nginx deja el WebSocket abierto hasta
   1 h sin tráfico (no se cae por inactividad).

**Cambio.**
- `resources/js/components/module/voip/estadoTelefonos.js` (nuevo): `vigilarEstados()` consulta al montar,
  cada 10 s con la pestaña visible, al volver a la pestaña y en cuanto el teléfono web de la pestaña avisa
  que cambió su registro (`avisarRegistro()`, evento `megavoz:registro`). Lo usan Extensiones y Grupos de
  timbrado; el teléfono web (`MegaVozTelefono.vue`) avisa en `registered`, `unregistered` y
  `registrationFailed`.
- «Verificar» (Extensiones) vuelve a consultar la lista al terminar, para que digan lo mismo.
- `ExtensionController::estados()` sin los 10 s de caché (si no, la consulta que dispara el registro recibía la
  respuesta vieja). Se quitó también el `Cache::forget('voip_ext_estados')` de la sincronización, que ya no
  tenía qué borrar.

**Pruebas.**
- `tests/Unit/VoIP/EstadoTelefonosJsTest.php` (3, Node con el código real): consulta al empezar, al
  registrarse, cada vuelta y al volver a la pestaña; con la pestaña oculta no consulta; al salir de la
  pantalla deja de consultar; «Verificar» vuelve a consultar la lista; las dos pantallas y el teléfono web lo
  usan.
- `tests/Feature/VoIP/ConexionesTelefonosTest.php` (+1): un teléfono recién registrado sale en la consulta
  siguiente, sin esperar.

**Queda como riesgo (no se cambió).** Cada extensión acepta un solo contacto y el nuevo reemplaza al anterior
(`max_contacts=1`, `remove_existing=yes`), y el plan de marcado llama `PJSIP/<extensión>`, que usa un solo
contacto. Con dos pestañas abiertas con la misma extensión, cada una le quita el registro a la otra; si se
cierra o recarga la que quedó registrada, la extensión se queda sin contacto hasta que la otra renueve (hasta
unos 10 min) aunque esa pestaña siga mostrando el teléfono como registrado, y en ese rato no le timbra. En dev
no se vio (solo había una pestaña). Arreglarlo es decisión aparte: que timbren todas las pestañas (varios
contactos y marcar a todos) o que solo una pestaña tenga el teléfono.

## 2026-12-18 — Revisión independiente

Sin bugs graves. Dos arreglos:
- **Una respuesta vieja podía pisar a una nueva.** Al cargar, la consulta del arranque y la que dispara el
  registro del teléfono web salían juntas; si la primera tardaba más, volvía a pintar «Desconectada». Y con
  10 s y la central lenta, las consultas se apilaban. Ahora `vigilarEstados()` hace una sola a la vez: si llega
  un aviso con otra en vuelo, se repite una vez al terminar; al salir de la pantalla no empieza ninguna nueva.
- **Grupos dejaba el verde viejo sin aviso** si una consulta fallaba después de otra buena (ya pasaba antes):
  ahora borra el verde y muestra «no se pudo consultar Asterisk».

Pruebas: `EstadoTelefonosJsTest` (+2: una sola a la vez y la del aviso al terminar; el aviso de Grupos al
fallar). Mutaciones atrapadas: dos a la vez, sin repetir al terminar, sigue tras salir, verde viejo, sin aviso.

Sin cambiar, anotado por la revisión (ya pasaba antes): un teléfono físico desconectado de golpe sigue en verde
hasta que vence su registro (con Grandstream o Yealink suele ser 1 h), porque la lista cuenta el registro y no
si Asterisk lo alcanza; «Verificar» sí lo ve (ARI). Y el riesgo de dos pestañas con la misma extensión, arriba.
