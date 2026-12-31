<!-- Generada por `php artisan asistente:aprender scheduling` desde docs/modulos/scheduling.md, el menú y las pantallas de alta · huella 652fc34e943579e21d2876828f7ef0ee3ce27996 · 2026-12-30. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Scheduling (proyectos, tareas y calendario)
**En pocas palabras:** Es la lista de pendientes y el calendario donde el equipo organiza qué hay que hacer, quién lo hace y para cuándo.

## Para qué sirve
- Crear proyectos y desglosarlos en tareas que se asignan a una o varias personas.
- Ver las tareas en un calendario y reprogramarlas arrastrándolas.
- Dar seguimiento a cada tarea con notas, archivos adjuntos (imágenes, video, documentos) y una lista de verificación, hasta archivarla al terminar.
- Manejar tanto tareas internas de oficina como tareas de campo (instalaciones, mantenimientos, soporte). Las de campo son las que Talento usa como órdenes de trabajo.

## Pantallas
- [Tareas](/scheduling/task) — lista de tareas, con sus filtros, notas, adjuntos y archivado.
- [Proyectos](/scheduling/project) — proyectos que agrupan las tareas.
- [Calendario](/scheduling/task/calendar) — las tareas en calendario; al arrastrar una se reprograma su inicio y fin.
- [Plantillas](/scheduling/task-templates) — plantillas de tareas reutilizables.

## Cómo se hace
### Entrar al módulo
1. Inicia sesión con una cuenta que tenga acceso al módulo.
2. En el menú lateral, busca el grupo **Addons**.
3. Elige **Scheduling**.

Si no aparece en el menú, pide al administrador que revise tus permisos.

### Crear una tarea
Se hace en [Tareas](/scheduling/task). Los datos que pide están en la sección "Qué datos pide".

### Crear un proyecto
Se hace en [Proyectos](/scheduling/project).

### Reprogramar una tarea
1. Entra al [Calendario](/scheduling/task/calendar).
2. Arrastra la tarea a su nueva fecha u hora. Así cambian su inicio y su fin.

### Archivar una tarea
Se hace en [Tareas](/scheduling/task). Al archivar, la tarea queda en estado **Terminado**.

### Agregar notas, adjuntos o la lista de verificación
Se hace en [Tareas](/scheduling/task).

## Qué datos pide
### Nueva tarea
- **Obligatorios:** Título, Descripción, Proyecto, Asignado a, Prioridad (Alta / Media / Baja), Estado (Por Hacer / En Progreso / Terminado / Pospuesto por el Cliente)
- **Opcionales:** Selecciona Plantilla, Cliente, Socio, Dirección, Datos geográficos, Plantilla de la lista de Verificación, Fecha de Inicio, Fecha Fin, entre otros
- **Se llenan solos:** Tiempo estimado (ya viene puesto: 3), Tiempo dedicado (ya viene puesto: 1)

### Alta de proyecto (se hace dentro de otra pantalla, no tiene pantalla propia)
- **Obligatorios:** Título, Project Lead
- **Opcionales:** Descripción, Tipo, Socios, Flujo de Trabajo

## Quién lo usa
Técnicos, soporte y personal de oficina. Quien no tenga permiso para ver todas las tareas (y no sea administrador) solo ve las tareas que le asignaron. Los clientes no tienen acceso al calendario.

Cuando se crea o edita una tarea, las personas asignadas reciben un aviso.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
