# Asistente JARVIS (robotsito)

> Asistente del personal dentro del sistema: el robot flotante. `app/Services/Asistente/` + `app/Http/Controllers/IA/IAChatController.php` + `resources/js/components/ia/IaChatFloat.vue` · conocimiento en `resources/asistente/`. No es un addon con `module.json`; usa los proveedores del módulo IA (`docs/modulos/ia.md`).

## 0. En simple
Es el ayudante que aparece como robot en una esquina de la pantalla. Le preguntas por clientes, pagos o tickets, y contesta con datos reales del sistema. Si le pides un cambio, lo prepara y espera tu «sí» antes de hacerlo.

## 1. Qué es
Chat flotante con herramientas. Se llama JARVIS de cara al usuario y vive en código como `Asistente` para no confundirse con `JarvisService` de la Torre del circuito (son cosas distintas).

## 2. Para qué sirve
Orientar al personal (guías, manual), consultar información del sistema y hacer altas o cambios sencillos sin navegar pantalla por pantalla, con los mismos permisos que tendría esa persona en la pantalla equivalente.

## 3. Cómo funciona
- **Servicio:** `AsistenteService` arma la conversación y llama a la IA (claves `asistente.chat_flotante`, que exige herramientas, y `asistente.memoria`, en Integraciones → Módulos IA). Máximo 12 vueltas de herramientas por respuesta y 2,500 tokens de respuesta (`limites.json`).
- **Herramientas** (`Herramientas/`, registradas en `RegistroHerramientas::CLASES`): cada una exige el permiso de su pantalla.
  - Lectura: buscar/listar/ficha de clientes, prospectos, colonias, pagos, facturas, tickets, resúmenes, flota, guías y manual.
  - Cambios (piden confirmar): `actualizar_contacto_cliente`, `crear_ticket`, `crear_prospecto`, `crear_cliente`, `hacer_en_sistema`. Las altas usan el mismo FormRequest y `store()` de la pantalla (`Herramientas\Formulario`).
  - Todo el sistema: `explorar_datos`, `consultar_datos`, `exportar_excel` (permiso `ia-chat-consultar-todo`), `buscar_funciones`, `consultar_funcion`, `hacer_en_sistema`.
- **Límites** (`resources/asistente/limites.json`): por herramienta `permitida`, `confirmar` o `bloqueada`; sin entrada, lectura = permitida y cambio = confirmar. Confirmación vence a los 15 min; hasta 100 operaciones por «sí». `rutas_bloqueadas` excluye sesión, módulos, versiones, roles/permisos, edición de usuarios y circuito.
- **Lectura de la base** (`Datos\LectorBaseDatos`): una sola SELECT/WITH revisada por tokens, conexión propia en READ ONLY, secretos que no se pueden nombrar y se tapan, tablas de sesiones y llaves bloqueadas.
- **Funciones del sistema** (`Sistema\DespachadorInterno`): usa las rutas del personal, con su permiso, validación y controlador. `SoloLectura::esLectura` decide si es consulta o cambio.
- **Memoria** (BD): `asistente_conversaciones`, `asistente_mensajes`, `asistente_recuerdos`, `asistente_acciones`; más `resources/asistente/memoria.json` (autocompactado). Los cambios confirmados quedan en `activity_log` con `log_name='jarvis'`; lo que no pudo hacer, como `Pendiente:%`.
- **Adjuntos:** tabla `asistente_adjuntos`, bytes en `storage/app/asistente/adjuntos`. Suben en partes de 1 MB; `Adjuntos\ProcesadorAdjuntos` lee foto, PDF, Excel/CSV (como tablas `archivo_<id>`), Word/texto, video y audio. Se borran solos (`adjuntos.horas_de_vida`, «tema nuevo» y cada hora). ffmpeg y poppler-utils se instalan desde «Instalar dependencias» del add-on.
- **Conocimiento:** `system-prompt.md`, `guia/*.md`, `enlaces.json`, `entrenamiento.json`.

## 4. Qué EXPONE / qué CONSUME
**Expone** (grupo `can:usar-ia-chat`, prefijo `/ia/asistente`): `conversacion`, `nueva`, `acciones/{id}/confirmar|cancelar`, `adjuntos` (subir, ver, descargar). Además `POST /ia/chat` y `GET /ia/suggestions`.
**Consume:** proveedores del módulo IA, ClientRepository y modelos de clientes/pagos/tickets/flota, las rutas internas del personal y la tabla `activity_log`.

## 5. Permisos
- `usar-ia-chat`: acceso al robot.
- `ia-chat-consultar-todo`: leer cualquier tabla; solo super-administrator y DESARROLLADOR, a otros roles a mano.
- Cada herramienta, además, el permiso de su pantalla.

## 6. Comandos
- `asistente:aprender [módulo...]`: escribe `resources/asistente/guia/modulos/<módulo>.md` (+ `_temas.md`) desde `docs/modulos/*.md`, el menú y el manual, con la IA del sistema (clave `asistente.entrenamiento`). Solo regenera lo que cambió. Para corregir una guía se edita su doc o `entrenamiento.json`, nunca el `.md` generado.
- `asistente:evaluar [id...] [--tema=]`: corre `resources/asistente/pruebas.json` con la IA real dentro de una transacción que se deshace. Correrlo antes de mezclar cambios a instrucciones, guías o herramientas.
- `asistente:purgar-adjuntos`: cada hora.

## 7. Pruebas existentes
- `tests/Feature/Asistente/LectorBaseDatosTest.php`, `tests/Feature/Asistente/RegistroHerramientasTest.php`, `tests/Unit/Asistente/TopeGuiaTest.php`. Correr por nombre de archivo contra `megaisp_test`.
- `asistente:evaluar` usa la IA real (cuesta llamadas).

## 8. Pendientes
- Las guías de `ia` no se regeneraron: `asistente:aprender` llama a la IA. Correrlo cuando convenga y commitear las guías.

---
_Doc viva. Sin secretos._
