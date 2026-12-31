# Auditoría de completitud — JARVIS, el asistente (parte de #3609, item #3667)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app. Sin llamadas a la IA con costo.

## 1. Inventario
- **Código:** `app/Services/Asistente/` (~7,700 líneas: `AsistenteService`, `MemoriaAsistente`, `AccionesAsistente`, `AdjuntosAsistente`, `PermisosAsistente`, `RegistroHerramientas`, `ConocimientoAsistente`; subcarpetas `Herramientas/` (29 herramientas), `Datos/LectorBaseDatos`, `Sistema/{CatalogoFunciones,DespachadorInterno}`, `Adjuntos/{ProcesadorAdjuntos,HojaDeCalculo}`, `Entrenamiento/{Evaluador,FuentesSistema,GeneradorGuias}`). Controlador: `app/Http/Controllers/IA/IAChatController.php` (`chat`, `conversacion`, `nueva`, `confirmar`, `cancelar`, `subirAdjunto`, `verAdjunto`, `descargarAdjunto`, `quitarAdjunto`, `suggestions`).
- **Conocimiento:** `resources/asistente/` (`system-prompt.md`, `limites.json`, `enlaces.json`, `memoria.json`, `entrenamiento.json`, `pruebas.json` con 36 casos, `guia/*.md` y `guia/modulos/*.md`).
- **Pantalla:** solo el widget flotante `resources/js/components/ia/IaChatFloat.vue` (772 líneas); no hay ruta GET propia. Rutas en `routes/web.php:263-283` bajo `/ia/asistente/*`.
- **Permisos:** `usar-ia-chat` (acceso), `ia-chat-consultar-todo` (consulta libre) y el permiso de cada herramienta (`PermisosAsistente`).
- **Comandos:** `asistente:aprender`, `asistente:evaluar`, `asistente:purgar-adjuntos` (cada hora, `Kernel.php:141`).
- **Pruebas:** `tests/Feature/Asistente/LectorBaseDatosTest.php`, `tests/Unit/Asistente/TopeGuiaTest.php`, `tests/Feature/IA/{BaseConocimientoTest,ModulosEnLaBaseTest}.php`. Cero pruebas JS del widget; ninguna del registro de herramientas, límites, confirmación de cambios, adjuntos ni purga.
- **Docs:** `docs/modulos/ia.md` solo aclara que `IaChatFloat` es «otra cosa» y lo describe como «read-only» y con ruta vieja (`components/IaChatFloat.vue`, `ClaudeApiClient`): **desactualizado**. No existe `docs/modulos/asistente.md`.
- **Hoja de Ruta existente:** #2363 (planes «no encontré»), #2372 (guía cuya ficha se borró), #2362 (conectar María/Campañas a la base de conocimiento), #2445 (colores a mano en el chat), #3756 y #3784 (regenerar guías de Inventario y Scheduling). Los de «Jarvis de la Torre» (#1106-#1118) son otra cosa.

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Chat flotante con historial y «tema nuevo» | hecha |
| 2 | Herramientas de lectura de clientes/pagos/tickets/flota | hecha |
| 3 | Altas por el mismo FormRequest (cliente, prospecto, ticket) | hecha |
| 4 | Confirmación «sí» validada en servidor + `activity_log` | hecha |
| 5 | Consulta libre de datos con lector READ ONLY | hecha |
| 6 | Hacer en el sistema por rutas internas con permisos | hecha |
| 7 | Adjuntos (foto, PDF, Excel, Word, video, audio) y purga | hecha |
| 8 | Memoria automática y recuerdos | hecha |
| 9 | Entrenamiento de guías y evaluación (`asistente:evaluar`) | hecha |
| 10 | Límites por herramienta y rutas bloqueadas | hecha |
| 11 | Pendientes anotados como `Pendiente:` | parcial: se anotan, no hay pantalla para verlos |
| 12 | Pruebas del lector de BD | hecha |
| 13 | Pruebas del registro de herramientas y límites | falta |
| 14 | Pruebas de confirmar/cancelar/caducar acciones | falta |
| 15 | Pruebas de adjuntos (límites, purga) | falta |
| 16 | Pruebas JS del widget | falta |
| 17 | Pruebas de `PermisosAsistente` (qué herramientas ve cada permiso) | falta |
| 18 | Cobertura de `pruebas.json` (36 casos; herramientas sin caso) | parcial |
| 19 | Guía por cada módulo activo | parcial (guías atrasadas: #3756, #3784) |
| 20 | Documentación del módulo | parcial (doc desactualizada, sin doc propia) |
| 21 | Calificar respuesta (👍/👎) | falta |
| 22 | Historial de conversaciones anteriores consultable | falta (solo la actual) |
| 23 | Copiar/exportar una respuesta o conversación | falta |
| 24 | Uso por usuario (mensajes, herramientas, errores) | falta |
| 25 | Tarjeta de cambio muestra resultado y enlace a lo creado | parcial |
| 26 | Aviso claro cuando la IA no está configurada o falla | parcial |
| 27 | Colores del tema (modo oscuro) | parcial (#2445) |
| 28 | Atajos de teclado y foco del chat | falta |

**Avance real: 10 hechas + 7 parciales×0.5 = 13.5 de 28 → ≈ 48 %.**

## 3. Items nuevos
ITEM | IA · Pruebas del registro de herramientas y límites de JARVIS | A | Crear `tests/Feature/Asistente/RegistroHerramientasTest.php` sobre `RegistroHerramientas` (`CLASES`, `disponiblesPara`) y `resources/asistente/limites.json`: toda herramienta de `CLASES` tiene entrada en `limites.json` o usa el valor por defecto (lectura permitida, cambio confirmar); una herramienta `bloqueada` no aparece; `consultar_conocimiento` solo con la IA padre activa; nombres únicos. Usuario inventado con permisos de la base de pruebas. Terminado = `RegistroHerramientasTest.php` en verde. Decisión recomendada: solo prueba, sin tocar el comportamiento.
ITEM | IA · Pruebas de PermisosAsistente | A | Crear `tests/Feature/Asistente/PermisosAsistenteTest.php`: un usuario sin `usar-ia-chat` no ve herramientas; sin `ia-chat-consultar-todo` no tiene `explorar_datos`/`consultar_datos`/`exportar_excel`; con el permiso de pantalla sí tiene la herramienta equivalente. Terminado = `PermisosAsistenteTest.php` en verde. Decisión recomendada: probar el mapa actual, sin cambiar a quién se le da qué.
ITEM | IA · Pruebas de confirmar, cancelar y caducar cambios | A | Crear `tests/Feature/Asistente/AccionesAsistenteTest.php` sobre `AccionesAsistente` y las rutas `ia.asistente.confirmar`/`ia.asistente.cancelar` (`routes/web.php:277-278`): una acción de otro usuario no se confirma, no se confirma dos veces, caduca tras `minutos_para_confirmar` (15), cancelar la deja sin efecto y confirmar deja `activity_log` con `log_name='jarvis'`. Se usa una herramienta falsa dentro de la prueba, sin llamar a la IA. Terminado = `AccionesAsistenteTest.php` en verde.
ITEM | IA · Pruebas de adjuntos del chat y su purga | A | Crear `tests/Feature/Asistente/AdjuntosAsistenteTest.php` sobre `AdjuntosAsistente`, `IAChatController::subirAdjunto/quitarAdjunto` y `AsistentePurgarAdjuntosCommand`: archivo mayor a `adjuntos.max_mb` rechazado, más de `max_por_mensaje` rechazado, un usuario no ve el adjunto de otro, la purga borra los vencidos (`horas_de_vida`) y deja los vigentes. Archivos de texto inventados en un disco falso. Terminado = `AdjuntosAsistenteTest.php` en verde.
ITEM | IA · Pruebas del Despachador interno (hacer en el sistema) | A | Crear `tests/Feature/Asistente/DespachadorInternoTest.php` sobre `Sistema/DespachadorInterno` y `CatalogoFunciones`: una ruta de `limites.json → rutas_bloqueadas` (`^/logout`, `^/ia/`, `^/devtools`, `password`) se rechaza aunque el usuario tenga permiso; una ruta permitida respeta su permiso; `SoloLectura::esLectura` clasifica GET como consulta y POST como cambio. Terminado = `DespachadorInternoTest.php` en verde.
ITEM | IA · Pruebas JS del widget IaChatFloat | A | Crear `tests/js/iaChatFloat.test.mjs` (mismo estilo que `tests/js/fichaPanelEstado.test.mjs`) para la lógica pura de `resources/js/components/ia/IaChatFloat.vue`: extraer a `resources/js/helpers/iaChatEstado.js` (sin cambiar lo que se ve) el armado de mensajes, el estado «esperando confirmación» y el recorte de adjuntos, y probarlos. Terminado = `iaChatFloat.test.mjs` en verde y `bash deploy/circuito/npm-build.sh` sin error. Decisión recomendada: extraer funciones sin tocar plantilla ni estilos.
ITEM | IA · Casos de evaluación para las herramientas sin caso | A | En `resources/asistente/pruebas.json` (36 casos) agregar un caso por cada herramienta de `RegistroHerramientas::CLASES` que hoy no tenga ninguno (`recordar`, `anotar_pendiente`, `consultar_flota`, `leer_archivo`, `exportar_excel`, `buscar_funciones`, etc.), con datos inventados, y `tests/Unit/Asistente/PruebasJsonTest.php` que verifique que el JSON es válido, ids únicos y que cada herramienta nombrada existe. No se corre la IA real. Terminado = `PruebasJsonTest.php` en verde. Decisión recomendada: el chequeo estructural corre en pruebas; `asistente:evaluar` lo corre una persona.
ITEM | IA · Documentación del módulo JARVIS y corrección de docs/modulos/ia.md | A | Crear `docs/modulos/asistente.md` (qué es, herramientas, límites, memoria, adjuntos, entrenamiento, comandos, permisos, pruebas) con el formato de `docs/modulos/planes.md`, y corregir en `docs/modulos/ia.md` el párrafo que llama «read-only» al widget y cita rutas viejas (`components/IaChatFloat.vue`, `ClaudeApiClient`). Después correr `php artisan asistente:aprender ia` solo si el comando no necesita llamar a la IA; si la necesita, dejarlo anotado en la bitácora. Terminado = ambos .md commiteados. Decisión recomendada: no regenerar guías si cuesta llamadas.
ITEM | IA · Lista de «Pendiente» de JARVIS visible para el equipo | B | JARVIS anota lo que no pudo hacer como `activity_log` `log_name='jarvis'` y `description LIKE 'Pendiente:%'` pero nadie lo ve. Agregar en `app/Services/Asistente/` un comando `asistente:pendientes [--dias=30]` que liste y agrupe por texto (solo lectura) y su prueba `tests/Feature/Asistente/PendientesAsistenteTest.php`. Sin pantalla nueva ni permisos. Terminado = la prueba en verde. Decisión recomendada: comando de consola; pantalla queda para después.
ITEM | IA · Calificar respuestas de JARVIS (👍/👎) | B | Migración aditiva con `down()`: columna `calificacion` (nullable, tinyint) en `asistente_mensajes`; ruta `POST /ia/asistente/mensajes/{id}/calificar` bajo el mismo grupo de `usar-ia-chat` (`routes/web.php:274`), dos botones en `IaChatFloat.vue` bajo cada respuesta. Solo guarda el voto del dueño de la conversación. Prueba: `tests/Feature/Asistente/CalificarRespuestaTest.php`. Decisión recomendada: reutilizar el permiso existente; sin tablero de resultados por ahora.
ITEM | IA · Historial de conversaciones de JARVIS | B | Hoy solo se retoma la conversación actual (`IAChatController::conversacion`, l.55). Agregar `GET /ia/asistente/historial` (últimas 30 del propio usuario, título y fecha, solo lectura) bajo `usar-ia-chat` y una lista desplegable en `IaChatFloat.vue` que carga una conversación al elegirla. Prueba: `tests/Feature/Asistente/HistorialAsistenteTest.php` (un usuario no ve las de otro). Decisión recomendada: solo conversaciones propias, sin buscador.
ITEM | IA · Copiar respuesta y exportar la conversación | A | En `IaChatFloat.vue` botón «Copiar» por respuesta (`navigator.clipboard`) y «Descargar conversación» (.txt generado en el navegador, sin endpoint). Lógica pura en `resources/js/helpers/iaChatExportar.js`. Prueba: `tests/js/iaChatExportar.test.mjs`. Terminado = prueba en verde y `bash deploy/circuito/npm-build.sh` sin error. Decisión recomendada: texto plano, sin adjuntos.
ITEM | IA · Mensajes claros cuando la IA falla o no está configurada | A | Revisar `AsistenteService` y `IAChatController::chat` (l.72): si la clave `asistente.chat_flotante` no tiene proveedor activo, hay un error de red, o se agotan `max_vueltas_herramientas`, devolver un texto en español llano distinto para cada caso (sin trazas ni datos de la clave) y mostrarlo en `IaChatFloat.vue` con botón «Reintentar». Prueba: `tests/Feature/Asistente/ErroresChatTest.php` con un proveedor falso (sin llamada real). Decisión recomendada: textos fijos en un arreglo del servicio.
ITEM | IA · Uso de JARVIS por persona (comando de reporte) | A | Comando `asistente:uso [--dias=30]` en `app/Console/Commands/Active/` que cuente por usuario mensajes, herramientas usadas, cambios confirmados y cancelados a partir de `asistente_mensajes`/`asistente_acciones` (solo lectura, sin texto de los mensajes). Prueba: `tests/Feature/Asistente/UsoAsistenteTest.php`. Decisión recomendada: salida en consola; sin pantalla ni tablero.
ITEM | IA · Tarjeta de cambio con resultado y enlace | B | Cuando el usuario confirma una acción (`IAChatController::confirmar`, l.100) devolver además de «hecho» el resultado: id creado y enlace a su pantalla (usando `resources/asistente/enlaces.json`); `IaChatFloat.vue` lo muestra como enlace dentro de la tarjeta. Prueba: ampliar `tests/Feature/Asistente/AccionesAsistenteTest.php` (item de pruebas de confirmar). Si ese archivo aún no existe, el item lo crea. Decisión recomendada: solo enlace, sin cambiar la confirmación.
ITEM | IA · Colores del widget con el tema (modo oscuro) | A | Revisar `IaChatFloat.vue` y su CSS: sustituir morados/grises escritos a mano por las variables del tema y comprobar contraste en modo oscuro (ya hay `tests/js/badgesOscuro.test.mjs` como modelo). Se coordina con #2445: si ya se cerró, solo se verifica. Prueba: `tests/js/iaChatColores.test.mjs` (lee el archivo y falla si hay colores hexadecimales fuera de variables). Decisión recomendada: variables existentes, sin paleta nueva.
ITEM | IA · Atajos de teclado y foco del chat de JARVIS | A | En `IaChatFloat.vue`: Esc cierra el panel, Enter envía y Shift+Enter hace salto de línea, el foco vuelve al campo al abrir y `aria-label` en botones de solo icono. Prueba: `tests/js/iaChatTeclado.test.mjs` sobre la función pura de decisión de tecla (en `resources/js/helpers/iaChatEstado.js`). Terminado = prueba en verde y `npm-build.sh` sin error. Decisión recomendada: nada de atajos globales fuera del panel.

## 4. Decisiones para Irving
Ninguna de estas es del módulo en sí; van en el item «IA · Decisiones de Irving (auditoría de completitud)»:
1. ¿JARVIS puede consultar también tablas de dinero y credenciales de integración? (hoy tapadas por `LectorBaseDatos`). Recomendada: mantener tapadas.
2. ¿Dar `ia-chat-consultar-todo` a más roles que super-administrator y DESARROLLADOR? Recomendada: no.
3. ¿Tablero visible de calificaciones y pendientes de JARVIS, y para quién? Recomendada: solo consola hasta decidir.
4. ¿Cuánto tiempo guardar conversaciones y recuerdos (hoy sin tope)? Recomendada: 12 meses.
5. ¿Regenerar todas las guías con la IA (cuesta llamadas)? Recomendada: solo las de módulos que cambiaron.
