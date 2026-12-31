# Talento — guía de uso por pantalla

Una sección corta por pantalla del panel web. Las rutas salen de `app/Modules/Addons/Talento/routes.php`
y el permiso que abre cada una, de `config/route_permission.php` (lo que aplica `CheckRoutePermission`)
y de `module.json` (menú). Si cambian, se actualiza esta guía desde el código, no de memoria.
Todas las pantallas se muestran solo a quien tiene su permiso; sin él, la URL directa responde 403.

| # | Pantalla | Ruta | Permiso que la abre |
|---|---|---|---|
| 1 | Colaboradores | `/talento` | `talento.view` |
| 2 | Órdenes de trabajo | `/talento/ordenes` | `talento.work_orders.view` |
| 3 | Asistencia | `/talento/asistencia` | `talento.attendance.view` |
| 4 | Credenciales | `/talento/credenciales` | `talento.credentials.view` |
| 5 | Academia | `/talento/academia` | `talento.academy.view` |
| 6 | Escalafón | `/talento/escalafon` | `talento.escalafon.view` |
| 7 | Expediente (paquetes de documentos) | `/talento/expediente/paquetes` | `talento.expediente.paquetes.manage` |
| 8 | Recorridos | `/talento/recorridos` | `talento.recorridos.view` |
| 9 | Mapa en vivo | `/talento/mapa-en-vivo` | `talento.attendance.view` (la ubicación en vivo también acepta `talento.location.view`) |
| 10 | Sitios | `/talento/sitios` | `talento.work_orders.view` (su API de datos pide `talento.work_sites.view`) |
| 11 | Calidad de caja | `/talento/calidad` | `talento.quality.view` |
| 12 | Equipos | `/talento/equipos` | `talento.teams.manage` |
| 13 | Plantillas de orden | `/talento/plantillas-orden` | `talento.work_order_templates.manage` |

## 1. Colaboradores — `/talento`
- **Se ve:** listado de colaboradores con puesto, departamento y estado; desde ahí se abre su ficha (`/talento/colaborador/{id}`).
- **Se puede:** buscar y filtrar; abrir la ficha (pestañas de custodia, dispositivos, documentos, regla de pago, avance). Crear, editar o eliminar perfiles pide además `talento.colaboradores.create`, `talento.manage` y `talento.colaboradores.delete`.

## 2. Órdenes de trabajo — `/talento/ordenes`
- **Se ve:** órdenes por estado, técnico, tipo y fecha, con carga por técnico y horario.
- **Se puede:** abrir el detalle y su evidencia; crear y asignar con `talento.work_orders.manage`; validar con `talento.work_orders.validate`; editar o eliminar (con motivo) una orden Pendiente con `talento.ordenes.editar` / `talento.ordenes.eliminar`; cerrar sin evidencias con `talento.ordenes.cierre_excepcion`.

## 3. Asistencia — `/talento/asistencia`
- **Se ve:** entradas y salidas del día, ausencias y semanas anteriores.
- **Se puede:** consultar por colaborador y fecha, y abrir el detalle de un registro. Es de consulta; las marcas las hace la app móvil.

## 4. Credenciales — `/talento/credenciales`
- **Se ve:** credenciales y certificados del personal con su vencimiento.
- **Se puede:** revisar quién vence pronto (el comando diario `talento:check-credential-expirations` avisa); registrar o editar con el permiso de gestión de credenciales.

## 5. Academia — `/talento/academia`
- **Se ve:** catálogo de cursos y material, con exámenes y certificaciones.
- **Se puede:** consultar cursos; crear cursos, materiales y exámenes con `talento.academy.manage`; registrar evaluaciones prácticas con `talento.academy.evaluate`.

## 6. Escalafón — `/talento/escalafon`
- **Se ve:** tabla de posiciones con puntaje compuesto por colaborador.
- **Se puede:** consultar; configurar los pesos del puntaje con `talento.escalafon.manage`.

## 7. Expediente (paquetes de documentos) — `/talento/expediente/paquetes`
- **Se ve:** los paquetes de documentos que se le piden a cada tipo de colaborador.
- **Se puede:** definir y editar paquetes. El seguimiento de documentos pendientes de firma está aparte, en `/talento/documentos-pendientes` (`talento.documentos.ver-todos`).

## 8. Recorridos — `/talento/recorridos`
- **Se ve:** recorridos de planta externa importados (Geo Tracker) con sus hallazgos, foto y pin.
- **Se puede:** consultar; importar y capturar hallazgos con `talento.recorridos.manage`; administrar categorías con `talento.recorridos.categorias.manage`.

## 9. Mapa en vivo — `/talento/mapa-en-vivo`
- **Se ve:** mapa con la última ubicación de los técnicos en turno.
- **Se puede:** seguir a un colaborador y ver su ruta del día.

## 10. Sitios — `/talento/sitios`
- **Se ve:** sitios de trabajo (oficinas, bodegas) con su radio de llegada.
- **Se puede:** consultar; crear y editar sitios y el radio por defecto con el permiso de gestión de sitios.

## 11. Calidad de caja — `/talento/calidad`
- **Se ve:** inspecciones de caja y el catálogo de estándares.
- **Se puede:** consultar; crear inspecciones, correr el análisis con IA y validar como supervisor con `talento.quality.manage`.

## 12. Equipos — `/talento/equipos`
- **Se ve:** los equipos fijos de un área (planta externa) y su supervisor.
- **Se puede:** crear, editar y desactivar equipos (todo con `talento.teams.manage`).

## 13. Plantillas de orden — `/talento/plantillas-orden`
- **Se ve:** tipos y plantillas de órdenes de planta externa, con sus campos y materiales.
- **Se puede:** crear y editar tipos y plantillas (todo con `talento.work_order_templates.manage`).

> Fuera de esta guía quedan compensación, liquidaciones, custodia, dispositivos, proyectos, penalizaciones, finiquito, ventas, comisiones y el Portal de Colaborador; ver `docs/modulos/talento.md`.
