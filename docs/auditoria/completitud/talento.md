# Auditoría de completitud — Talento (#3653, parte de #3609)

Fecha: 2026-12-29. Solo lectura del código; fuera de alcance liquidaciones, compensación y pago (van en su propia auditoría).
Módulo: `app/Modules/Addons/Talento` (≈236 migraciones, 82 modelos, 48 controladores, 80 servicios, 16 comandos, 38 vistas Blade,
61 componentes Vue en `resources/js/components/module/talento`, ~298 rutas GET y 554 rutas en total, 67 permisos `talento.*`).
Pruebas: ~100 archivos en `tests/Feature/Talento`, 1 en `tests/js` (`mostradorCalificacion.test.mjs`). Doc: `docs/modulos/talento.md` (79 líneas, viva).
Hoja de Ruta: ~190 items del módulo (casi todos completados; los abiertos de #1200 D/F/G, #2114, #2250–#2253, #3469/#3472, #3534/#3563 ya existen y no se duplican).

## Tabla de funciones esperadas

| # | Función | Estado | Evidencia / hueco |
|---|---|---|---|
| 1 | Colaboradores: alta, ficha, jerarquía, puesto derivado del rol | hecha | `TalentoColaboradorController`, `AccesoAppPersonalTest` |
| 2 | Órdenes de trabajo (crear, editar, eliminar, reprogramar, equipo) | hecha | `OrdenesEliminarAbiertasTest`, `RepartoPuntosEquipoTest` |
| 3 | Evidencias de orden (fotos, firma, potencia, bloqueo de cierre) | hecha | `EvidenciaBloqueoCierreTest`, `PotenciaOnuCierreTest` |
| 4 | Revisión de evidencia con IA (solo alerta) | hecha | `EvidenciaIaTest`, `EvidenciaRevisionTest` |
| 5 | Supervisión por equipos y áreas | hecha | `AlcanceOrdenesSupervisorTest`, `AreasEquiposPlantaExternaTest` |
| 6 | App móvil: login, dispositivos, jornada, calendario | hecha | `AuthAppTalentoTest`, `JornadaComidaAppTest` |
| 7 | Asistencia (marcar, puntualidad, origen del aparato) | parcial | hay pruebas de puntualidad/origen, pero `AttendanceService` y `AsistenciaSemanaService` no tienen prueba propia |
| 8 | Mapa de campo, pines y carpetas de red | parcial | pruebas de pines/carpetas; `MapaCampoService` (650 líneas) sin prueba directa |
| 9 | Recorridos (importar GPX/KML, grabar sin conexión) | parcial | `RecorridoGrabadoAppTest`; `RecorridoImportService` y `GrabacionRecorridoService` sin prueba directa |
| 10 | Trayectos y tiempos de orden | parcial | `TrayectosPlantaExternaTest`, `TiempoEstimadoOrdenesTest`; `TrayectosService` (438) y `TiemposOrdenService` sin prueba directa |
| 11 | Desvíos de ruta y corredor | parcial | `RouteDeviationService`, `CorridorDeviationService` sin prueba |
| 12 | Encuesta de atención al cliente | parcial | `EncuestaAtencionTest`; comandos `EncuestasAtencionCommand` y `CerrarEncuestasCommand` sin prueba |
| 13 | Credenciales y alertas de vencimiento | parcial | `CheckCredentialExpirationsCommand` (cron) sin prueba; sin sección en la doc |
| 14 | Academia (cursos, exámenes, certificación práctica) | parcial | `ExamService`, `CertificationService` sin prueba; la doc la menciona en una línea |
| 15 | Escalafón / ranking | parcial | sin prueba de la ruta ni de `CompositeScoreService`; doc de una línea |
| 16 | Expediente de personal y paquetes de documentos por puesto | parcial | `EmployeeDocumentPackageService` (604) y `TemplateRenderService` sin prueba; `RegenerarDocumentosCommand` sin prueba |
| 17 | Firma electrónica de documentos | parcial | `SignatureService` sin prueba |
| 18 | Plantillas de orden (editor, versiones, exportar/importar) | hecha | #1274–#1278; `TemplateVersionService` solo cubierto indirecto |
| 19 | Reglas de desempeño y bonos de calidad | hecha | `BonoCalidadPorPuestoTest`, `ReglaDePagoPorPuestoTest` |
| 20 | Rendimiento de Mostrador y calificación de llamadas | hecha | `RendimientoMostradorTest`, `MostradorContraReglaTest` |
| 21 | Garantías de instalación (L1–L3) | hecha | `GarantiaEventoL1Test`, `GarantiaRevisionL2Test`, `GarantiaAjusteL3cTest` |
| 22 | Velocidad del cliente (avisos) | parcial | `AvisosSupervisorYVelocidadTest`; `VelocidadClienteService` (211) sin prueba directa |
| 23 | Custodia / Mi inventario | hecha | #2538, `DescuentoCustodiaTest` |
| 24 | Proyectos de planta externa y pool de actividades | parcial | `ProjectActivityService` sin prueba; fases D/F/G (#1384/#1385) abiertas |
| 25 | Portal personal en la ficha (Mi día, Mis tareas, Mis tickets) | hecha | `MisTareasPortalTest`, `MisTicketsPortalTest`, `ContratoPortalAgendaTest` |
| 26 | Mi equipo del supervisor | parcial | N4.1–N4.5 (#2255–#2259) sin cerrar |
| 27 | Tablero de dirección | parcial | N5.1/N5.2 (#2253/#2254) sin cerrar |
| 28 | Embajadores / vendedores en Talento (cross-link) | hecha | `TalentoEmbajadoresController`, ranking de ventas |
| 29 | Comandos de carpetas (exportar/importar/trasladar) | parcial | `TrasladoCarpetasTest`; `ExportarCarpetasCommand`/`ImportarCarpetasCommand` sin prueba |
| 30 | Normalización de departamentos | parcial | `NormalizarDepartamentosCommand`, `DepartamentoCatalogo` sin prueba |
| 31 | Pruebas de humo de rutas GET y permisos | hecha | `HumoRutasTalentoTest`, `RutasSinPermisoTalentoTest` |
| 32 | Pruebas JS del módulo | falta | solo 1 `.mjs` para 61 componentes (p. ej. `fechaAgenda.js`, `mostradorCalificacion.js`) |
| 33 | Documentación por pantalla (guía de uso) | parcial | `docs/modulos/talento.md` cubre el modelo; `docs/talento/` solo trae revisión de evidencia |
| 34 | Aviso de privacidad y consentimiento de ubicación | hecha | #1314 |
| 35 | Fotos: reducción, hora de captura, privacidad | parcial | F5/F5b/F9 (#1736/#1754/#1740) abiertas |
| 36 | Geolocalización de colaboradores | parcial | #2229 diagnóstico hecho; #2232 sin decidir |
| 37 | Avisos al instante (Firebase) | falta | #3114/#3129 esperan proyecto externo |
| 38 | Liquidaciones, compensación, préstamos, fondo, finiquito, penalizaciones | fuera de alcance | auditoría aparte |

Cuenta: 38 funciones dentro de alcance 37 (se excluye la 38). Hechas = 15; parciales = 20 (cuentan media); faltan = 2.
**Avance real = (15 + 20 × 0.5) / 37 = 25 / 37 ≈ 68 %.**

## Items nuevos (formato del registrador)

ITEM | Talento · Pruebas de asistencia (AttendanceService y AsistenciaSemanaService) | A | Crear tests/Feature/Talento/AsistenciaServiciosTest.php (base megaisp_test, colaboradores inventados) que cubra: entrada y salida el mismo día, doble marca rechazada, semana sábado→sábado en AsistenciaSemanaService (app/Modules/Addons/Talento/Services/AsistenciaSemanaService.php) y retardo según config. No cambia código de la app; si una prueba revela un fallo real, se anota como sub-item. Terminado cuando AsistenciaServiciosTest pasa en verde. Decisión recomendada: probar el comportamiento actual, no cambiarlo.
ITEM | Talento · Pruebas de recorridos (importación GPX/KML y grabación) | A | Crear tests/Feature/Talento/RecorridoServiciosTest.php sobre RecorridoImportService (283 líneas) y GrabacionRecorridoService (81) con archivos GPX y KML mínimos inventados dentro de la prueba: simplificación de la línea, tolerancia de hora, parada mínima y archivo inválido. Terminado cuando RecorridoServiciosTest pasa. Decisión recomendada: fixtures generados en la propia prueba, sin coordenadas reales.
ITEM | Talento · Pruebas de trayectos y tiempos de orden | A | Crear tests/Feature/Talento/TrayectosTiemposServiciosTest.php sobre TrayectosService (438 líneas) y TiemposOrdenService (172): trayecto del día, comida, tiempo estimado obligatorio y orden sin hora. Terminado cuando TrayectosTiemposServiciosTest pasa. Decisión recomendada: complementar TrayectosPlantaExternaTest sin tocarlo.
ITEM | Talento · Pruebas de desvío de ruta y de corredor | A | Crear tests/Feature/Talento/DesviosRutaTest.php sobre RouteDeviationService (149 líneas) y CorridorDeviationService (161): punto dentro, justo en el límite y fuera del corredor, ruta vacía. Terminado cuando DesviosRutaTest pasa. Decisión recomendada: geometrías inventadas de pocos puntos.
ITEM | Talento · Pruebas del mapa de campo (MapaCampoService) | A | Crear tests/Feature/Talento/MapaCampoServicioTest.php sobre MapaCampoService (650 líneas): cobertura de 300 m (config talento.mapa_campo.cobertura_m), carpetas de red y frenos, técnico sin órdenes. Terminado cuando MapaCampoServicioTest pasa. Decisión recomendada: probar solo funciones públicas; sin SmartOLT ni red real.
ITEM | Talento · Pruebas de comandos de encuestas y vencimiento de credenciales | A | Crear tests/Feature/Talento/ComandosProgramadosTalentoTest.php que ejecute con Artisan::call talento:check-credential-expirations (Console/CheckCredentialExpirationsCommand.php), EncuestasAtencionCommand y CerrarEncuestasCommand con datos inventados y TALENTO_ENCUESTA_CORREO apagado (no se manda correo). Verifica avisos de vencimiento a 30/15/7 días y cierre de encuestas tras talento_survey_autoclose_days. Terminado cuando ComandosProgramadosTalentoTest pasa. Decisión recomendada: Mail::fake() y Notification::fake().
ITEM | Talento · Pruebas de la academia (ExamService y CertificationService) | A | Crear tests/Feature/Talento/AcademiaServiciosTest.php: examen aprobado y reprobado, límite de intentos, certificación práctica vigente y vencida (ExamService 64 líneas, CertificationService 111). Terminado cuando AcademiaServiciosTest pasa. Decisión recomendada: sin cambiar reglas de aprobación.
ITEM | Talento · Pruebas del escalafón (CompositeScoreService) | A | Crear tests/Feature/Talento/EscalafonServicioTest.php sobre CompositeScoreService y GET /talento/escalafon (TalentoEscalafonController::ranking, routes.php:512): orden del ranking, empate y colaborador sin datos. Terminado cuando EscalafonServicioTest pasa. Decisión recomendada: solo lectura; sin tocar pesos.
ITEM | Talento · Pruebas del expediente de personal y paquetes de documentos | A | Crear tests/Feature/Talento/ExpedienteDocumentosTest.php sobre EmployeeDocumentPackageService (604 líneas), TemplateRenderService (317), TemplateVersionService (81) y SignatureService (71): render de una plantilla de resources/document-templates-personal con datos inventados, versión nueva al editar, firma que bloquea el documento firmado. Incluye RegenerarDocumentosCommand. Terminado cuando ExpedienteDocumentosTest pasa. Decisión recomendada: sin datos personales reales; HTML comparado por fragmentos.
ITEM | Talento · Pruebas de comandos de carpetas y de departamentos | A | Crear tests/Feature/Talento/ComandosCarpetasDepartamentosTest.php para ExportarCarpetasCommand, ImportarCarpetasCommand, NormalizarDepartamentosCommand y DepartamentoCatalogo: exportar luego importar da la misma estructura, importar dos veces no duplica, departamentos con acento o mayúsculas se normalizan, modo simulación no escribe. Terminado cuando ComandosCarpetasDepartamentosTest pasa. Decisión recomendada: usar CatalogoDeCarpetasDePrueba existente.
ITEM | Talento · Pruebas de velocidad del cliente y de actividad de proyectos | A | Crear tests/Feature/Talento/VelocidadYProyectosServiciosTest.php sobre VelocidadClienteService (211 líneas) y ProjectActivityService (sin prueba directa): aviso con velocidad por debajo del plan, sin datos, y reporte de producción de una actividad. Sin tocar puntos de pago. Terminado cuando VelocidadYProyectosServiciosTest pasa. Decisión recomendada: solo lectura de lo existente; los puntos de pago los cubre su auditoría.
ITEM | Talento · Pruebas JS de los ayudantes del módulo | A | Crear tests/js/talentoFechaAgenda.test.mjs para resources/js/components/module/talento/fechaAgenda.js y ampliar tests/js/mostradorCalificacion.test.mjs si falta un caso: fechas límite de semana, cambio de horario y entrada vacía. Correr con el mismo ejecutor que usan los demás .test.mjs. Terminado cuando ambos archivos pasan. Decisión recomendada: node --test directo, sin dependencias nuevas.
ITEM | Talento · Guía de uso por pantalla en docs/talento | A | Crear docs/talento/guia-pantallas.md con una sección corta por pantalla (colaboradores, órdenes, asistencia, credenciales, academia, escalafón, expediente, recorridos, mapa en vivo, sitios, calidad, equipos, plantillas de orden): ruta, permiso que la abre (de module.json), qué se ve, qué se puede hacer. Enlazarla desde docs/modulos/talento.md §4. Solo documentación; no cambia permisos. Terminado cuando el archivo existe, cubre las 13 pantallas y HumoRutasTalentoTest sigue en verde. Decisión recomendada: tomar rutas y permisos del código, no de memoria.
ITEM | Talento · Doc de credenciales, academia y escalafón en docs/modulos/talento.md | A | Ampliar docs/modulos/talento.md (§3) con un párrafo por cada tema que hoy ocupa una línea o ninguna: credenciales y avisos de vencimiento (talento:check-credential-expirations y su cron en app/Console/Kernel.php), academia y certificación, escalafón. Solo documentación. Terminado cuando git grep encuentra los tres temas con ruta y comando. Decisión recomendada: sin cifras de personas reales.

## Decisiones para Irving

Un solo item aparte («Talento · Decisiones de Irving (auditoría de completitud)», requiere_irving):
1. Pruebas de los servicios que mueven dinero (FundService, LoanService, SettlementService, PenaltyService, LiquidationService): recomendado SÍ, en una auditoría de pagos aparte y con su OK.
2. Geolocalización de colaboradores (#2232): confirmar mapa, interruptor y privacidad. Recomendado: interruptor apagado por defecto.
3. Avisos al instante con Firebase (#3114/#3129): crear el proyecto de Firebase y entregar credenciales. Recomendado: hacerlo cuando Irving lo decida.
4. Política de retención de fotos de evidencia (#1740). Recomendado: 24 meses, sin borrar nada hasta su OK.
5. Qué roles ven «Mi equipo» y el tablero de dirección (#2255, #2253). Recomendado: solo supervisores y dirección, sin permisos nuevos.
