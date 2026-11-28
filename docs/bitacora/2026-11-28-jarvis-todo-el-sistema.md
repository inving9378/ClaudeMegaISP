## 2026-11-28 — JARVIS: todo el sistema y archivos en el chat

Pedido de Irving: que el asistente flotante consulte y haga de todo en todos los módulos, y que
reciba fotos, videos, PDF y Excel (arrastrar y soltar), con borrado automático de los archivos.

Rama `jarvis/todo-el-sistema` (worktree `/home/meganet/megaisp-wt-jarvis`).

### Qué se hizo
1. Archivos: tabla `asistente_adjuntos`, subida en partes de 1 MB, lectura por tipo (foto, PDF,
   Excel/CSV, Word/texto, video, audio), contenido real contra la extensión, borrado automático
   (vencimiento, «tema nuevo», `asistente:purgar-adjuntos` cada hora).
2. Consulta de cualquier información: `explorar_datos`, `consultar_datos`, `exportar_excel`,
   `leer_archivo`; `LectorBaseDatos` en solo lectura y sin secretos; permiso nuevo
   `ia-chat-consultar-todo` (super-administrator y DESARROLLADOR).
3. Funciones del sistema: `buscar_funciones`, `consultar_funcion`, `hacer_en_sistema` (hasta 100
   cambios por confirmación) por `DespachadorInterno` con los permisos y validaciones de la pantalla.
4. Proveedores de IA: Claude, OpenAI (chat y responses) y Gemini reciben fotos y PDF en la
   conversación con herramientas.
5. Pantalla del chat (impeccable): clip, arrastrar y soltar, pegar, bandeja con progreso, archivos en
   los mensajes, tablas, descarga de Excel, confirmación con detalle, modo oscuro.
6. Add-on Asistente IA: «Instalar dependencias» deja ffmpeg y poppler-utils.

### Cómo se verificó
- Lector: 14 pruebas (`tests/Feature/Asistente/LectorBaseDatosTest.php`) + casos de ataque a mano.
- `tests/Feature/SoloLecturaTest.php` y `tests/Unit/FotoParaIaTest.php` siguen en verde.
- Archivos reales de los 7 tipos subidos en partes; el cruce de un Excel con `clients`/`balances`
  detecta los que no existen; el Excel exportado abre con sus filas.
- Ciclo completo con la IA simulada (Http::fake): el turno lleva `input_image`/`input_file`, la IA
  pide `consultar_datos` y recibe el resultado. Claude y Gemini arman sus bloques de imagen y PDF.
- Cambios: `hacer_en_sistema` prepara, se confirma y regresa los mensajes de validación por renglón;
  un vendedor sin permiso y las rutas bloqueadas se rechazan antes de confirmar.
- La prueba con la IA real no se pudo correr desde la terminal (sin salida a internet en ese
  entorno): queda para validarla en el navegador.

### Base de datos
- Migraciones `2026_11_28_120000` (tabla) y `2026_11_28_120100` (permiso) corridas en dev desde el
  worktree con `--force-uncommitted` (la rama aún no estaba en main; quedó auditado en
  `storage/logs/migration-guard.log`). Ambas aditivas e idempotentes.

### Producción
- Al aplicar la versión: corre las dos migraciones y compila el frontend.
- Después: «Instalar dependencias» del add-on Asistente IA y F5.
