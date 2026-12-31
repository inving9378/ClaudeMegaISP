# Auditoría de completitud — Campañas / Blaster (item #3670, parte de #3609)

Fecha: 2026-12-30. Solo lectura del código; no se tocó la app. Módulo: `app/Modules/Addons/CobranzaBlaster/` (carpeta `CobranzaBlaster`, rutas `/cobranza/*`, permisos `cobranza.*`, tablas `cobranza_*`).

Este módulo hace llamadas reales y toca cobranza: por regla de la auditoría, los items nuevos son SOLO de documentación; todo lo demás va al item de decisiones de Irving.

## Inventario

- Rutas: 38 en `routes.php` (140 líneas). Pantallas con vista: dashboard (`/cobranza/dashboard`, ver campaña), campañas (lista, nueva/editar), sandbox, Config. VoIP. Endpoints JSON: data, kpis, voz, audiencia, conmutador, calificación, buscar clientes, fijos, llamadas, sandbox (contactos, campañas, llamadas, registro), voip (configuración, test).
- Controladores: `CampanaController`, `DashboardController`, `SandboxController`, `VoipConfiguracionController`. Jobs: `BlastCampanaJob`, `ProcessCallResultJob`, `ProbarCampanaJob`, `GuardarRegistroPruebaJob`. Comandos: `cobranza:ami-listener` (daemon), `LlamadaPruebaCommand`. Servicios: AMI, TTS, audiencia, calificación, conmutador, estadísticas, tablero, motivo, registro de llamada, canales SIP/UDP.
- Permisos (module.json): `cobranza.view`, `cobranza.manage`, `cobranza.configure`, `cobranza.corte.lanzar` (+ `voip.grabaciones.escuchar` para grabaciones).
- Schedule (`app/Console/Kernel.php` ~L323-354): `cobranza:blast-activas` (cada 5 min), `cobranza:sandbox-registros` (cada minuto), `cobranza:calificaciones` (cada minuto).
- Pruebas: 15 archivos en `tests/Feature/CobranzaBlaster/` (audiencia, calificación, canales, dashboard SQL, llamada de prueba, línea de campañas, migración, ocupado, originate sin respuesta, sandbox, auditoría de envío) y 10 en `tests/Unit/VoIP/` (audiencia, calificación, costo, estadísticas, intento, motivo, voz, grabación, etc.). En `tests/js`: `audienciaDeuda`, `avisoVoip`, `calificacionCampanas`, `erroresFormularioCampana`.
- Sin ninguna prueba que nombre: `CampanaController`, `SandboxController`, `VoipConfiguracionController` (parte cubierta indirecto por pruebas de servicio).
- Documentación: `docs/modulos/cobranzablaster.md` (138 líneas, secciones 0-8; al día hasta la calificación del 25-dic).
- Items previos en la Hoja de Ruta: #37, #48, #95, #199, #491 (completados); #67 (requiere_irving: desplegar y validar en producción con llamada real).

## Tabla de funciones

| Función | Estado |
|---|---|
| Crear/editar/duplicar/eliminar campañas (tipos, periodo) | hecha |
| Carga de audiencia por saldo vencido / distrito / calificación | hecha (probada) |
| Activar, pausar, reanudar | hecha |
| Blast periódico con ventana horaria y canales libres | hecha (BlastCampanaJob probado) |
| Voz TTS (WAV 8 kHz) | hecha (probada) |
| Origen de llamadas por AMI + escucha de eventos (daemon) | hecha |
| Resultado y reintentos (`ProcessCallResultJob`) | hecha |
| Conmutador (teclas, promociones) | hecha |
| Calificación de atención | hecha |
| Dashboard de estadísticas y reproductor de grabaciones | hecha |
| Sandbox: llamada de prueba y registro | hecha |
| Config. VoIP/SIP + prueba de conexión | parcial — sin pruebas del controlador |
| Controlador de campañas (validación, permisos por ruta) | parcial — 0 pruebas directas |
| Controlador del Sandbox (límite de 10 contactos, permisos) | parcial — 0 pruebas directas |
| `GuardarRegistroPruebaJob` y comando `LlamadaPruebaCommand` | parcial — 1 prueba cada uno, sin casos de error |
| Campaña de corte de servicio (`cobranza.corte.lanzar`) | parcial — permiso declarado, no documentado |
| Documentación: permisos, cronograma y troncales SIP/UDP | parcial |
| Pruebas de JavaScript de la lista de campañas y el dashboard | parcial |
| Validación real en producción con llamada real (#67) | falta — decisión de Irving |
| Exportar resultados de campaña a CSV | falta |
| Lista de «no llamar» / baja del cliente | falta |
| Costo por campaña / presupuesto de minutos | falta |

Hechas 11 · parciales 7 · faltan 4 → 22 funciones. Avance real = (11 + 7×0.5) / 22 = **66 %**.

## Items nuevos (solo documentación)

ITEM | CobranzaBlaster · Documentar los 4 permisos del módulo y qué abre cada uno | A | En docs/modulos/cobranzablaster.md sección 4 (línea 42 dice «3 permisos») corregir a los 4 reales de app/Modules/Addons/CobranzaBlaster/module.json (cobranza.view, manage, configure, corte.lanzar) más voip.grabaciones.escuchar, con una tabla permiso → pantalla/endpoint (según middleware y can() de routes.php y de los controladores). Solo documentación, sin cambiar quién ve qué. Terminado: la sección corregida y la tabla; sin placeholders. Decisión recomendada: describir lo que el código hace hoy, y si algo no coincide con lo escrito, anotarlo en la bitácora sin cambiarlo.
ITEM | CobranzaBlaster · Documentar el cronograma y el daemon de eventos (blast, sandbox, calificaciones, ami-listener) | A | Agregar a docs/modulos/cobranzablaster.md una sección «Qué corre solo» con una tabla: cobranza:blast-activas (cada 5 min, withoutOverlapping 10), cobranza:sandbox-registros (cada minuto), cobranza:calificaciones (cada minuto) según app/Console/Kernel.php L323-354, y el servicio megaisp-campanas-ami (cobranza:ami-listener): qué hace, cola `cobranza`, qué pasa si se cae el daemon (las llamadas quedan en «marcando» hasta el siguiente evento) y cómo ver su estado. Solo leer código. Terminado: la sección con la tabla, sin secretos ni IPs reales. Decisión recomendada: texto en simple, mismo estilo del archivo.
ITEM | CobranzaBlaster · Documentar los canales SIP/UDP, el intento de llamada y la campaña de corte | A | Agregar a docs/modulos/cobranzablaster.md una sección con: Services/Sip/CanalSip.php y CanalUdp.php (cuándo se usa cada uno y cómo se elige el canal), Services/Sip/IntentoLlamada.php (qué es un intento y cómo se cuenta), y la campaña de corte de servicio protegida por cobranza.corte.lanzar (qué hace hoy según CampanaController y CobranzaCampanaService; recordar que agotar intentos no suspende el servicio, ver sección 2). Solo leer código. Terminado: sección escrita citando archivo y método reales. Decisión recomendada: si la campaña de corte ya no tiene código vivo, escribir «sin uso» y registrar el hallazgo en la bitácora.
ITEM | CobranzaBlaster · Documentar las pantallas y endpoints que faltan (Config. VoIP, prueba de conexión, sandbox) y la tabla de pruebas del módulo | A | En docs/modulos/cobranzablaster.md: (1) pantalla Config. VoIP (/cobranza/voip, /voip/configuracion, /voip/test) con qué campos guarda y qué muestra la prueba, sin valores reales; (2) tabla de endpoints de routes.php (38 rutas) con permiso y para qué sirve; (3) lista de pruebas existentes por archivo (tests/Feature/CobranzaBlaster, tests/Unit/VoIP, tests/js) y de lo que no tiene prueba directa (CampanaController, SandboxController, VoipConfiguracionController). Solo documentación. Terminado: las tres partes sin placeholders. Decisión recomendada: no listar contraseñas, hosts ni números reales; usar los nombres de columna.

## Decisiones para Irving (todo lo que no es documentación)

Va en UN item «CobranzaBlaster · Decisiones de Irving (auditoría de completitud)» (requiere_irving, fuera del pool automático):

1. Pruebas de CampanaController/SandboxController/VoipConfiguracionController: tocan llamadas reales; recomendado hacerlas con AMI y TTS simulados (`Apoyo/ConsolaFalsa.php`, `VozFalsa.php`), sin originar nada. Aprobar el alcance.
2. Lista de «no llamar»/baja del cliente y reglas de horario legal: decisión de producto y cumplimiento. Recomendado: tabla aditiva `cobranza_no_llamar` consultada por la audiencia.
3. Exportar resultados de campaña a CSV: recomendado, bajo `cobranza.view` existente, sin datos extra.
4. Costo/presupuesto de minutos por campaña: toca dinero; recomendado solo mostrar el costo ya calculado en estadísticas, sin tope duro.
5. #67 — validar en producción con llamada real (Servnet): queda con Irving; no se toca el servidor real.
6. Campaña de corte (`cobranza.corte.lanzar`): confirmar si sigue vigente o se retira.
