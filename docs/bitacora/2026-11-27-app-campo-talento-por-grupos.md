## 2026-11-27 13:40 — Talento en la app de campo: secciones por grupos (app 1.47)

**Pedido:** comentario de Irving que pasó David: «sigue el banderines de arriba moviéndose de lado a lado y eso la
gente no lo entiende, debe estar más a la mano». David pidió poner las pestañas de Talento por grupos, uno encima del
otro, para que se vean todas.

**Qué ve Irving:** en producción la app registrada es la **1.32**, y ahí las secciones de Talento todavía son una tira
que se desliza. La cuadrícula de tres en tres salió en la 1.42, que solo está en dev. Mientras la app nueva no salga a
producción, allá se va a seguir viendo la tira.

**App** (TalentoEquipo master `f7b9ad2`; versión `31375d4`):
- Talento: la cuadrícula va por grupos con título, uno encima del otro: **General** (Información, Mi progreso,
  Asistencia), **Dinero** (Compensación, Liquidaciones, Penalizaciones y, con equipo, Penalizaciones de mi equipo),
  **Campo** (Cajas ODB, Rutas planta, Calidad de caja, Proyectos, Custodia) y **Ficha** (Credenciales, Documentos,
  Academia, Roles múltiples, Dispositivos). Un grupo sin secciones para la persona no sale (al vendedor no le sale
  Campo). `grupo` va en cada sección de `src/config/talentoSections.js` (`TALENTO_GRUPOS`).
- Compensación: las pestañas (Cuenta, Desglose, Fondo, Préstamos, Regla de pago) bajan a otro renglón; antes «Regla
  de pago» quedaba fuera de la pantalla.
- Academia: los filtros por departamento también bajan de renglón.
- Se queda igual: el selector de semanas de Liquidaciones (de quien calcula pagos; son 9 semanas).
- Vista previa con react-native-web a 360 px: un técnico ve las 16 sin deslizar; un supervisor que también es técnico
  (17) necesita deslizar hacia abajo el último renglón en un teléfono chico. eslint: 0 errores.
- Versión 1.47 (147): es un cambio a la vista de todos, así que lleva aviso de actualización.

**Servidor:** migración `2026_11_27_140000_registra_app_talento_147_para_descarga.php` (registra la 1.47 con sus
novedades; sin cambios de servidor). APK `public/downloads/meganetV147.apk` (56,774,602 B, MD5 57a474e5, firma 0fd4997e…, la misma de la 1.46), compilado por David con `!`; revisado que trae versionCode 147 y el código nuevo.
