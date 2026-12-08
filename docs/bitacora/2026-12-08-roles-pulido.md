# Roles: pulido de la ventana de permisos y la lista, y «Para qué es» de cada rol

## 2026-12-08 07:14 — Pulido (P3 de la revisión del 7-dic)

**Pedido** (David): «avanza con lo de roles», después de listar lo pendiente: pulido fino, descripción de cada rol y
subirlo a producción en una versión aparte.

**Qué cambia** (rama `feat/roles-pulido`, worktree `/var/www/megaisp-planta`):

- **«Para qué es» de cada rol** (F15): la tabla `roles` gana la columna `descripcion` (`2026_12_08_090000`,
  aditiva, con `hasColumn`). Se escribe desde el lápiz de la lista; en los roles del sistema el lápiz solo edita eso
  (el nombre queda fijo). La lista la muestra bajo el nombre. **No se escribió ninguna**: el texto lo pone quien sabe
  para qué es cada rol.
- **Lista de roles:**
  - alta y edición en un formulario: Enter guarda, el foco va al campo y el botón dice «Guardando…» (F48);
  - al crear un rol se abre su ventana de permisos (F49; `store` devuelve el `id`);
  - borrar dice qué rol, con «Sí, eliminarlo» en rojo y el foco en «No, dejarlo» (F47);
  - avisos cortos en la esquina en lugar de ventanas que hay que cerrar (F46);
  - «Sincronizar permisos» explicado en palabras llanas, con el aviso de que reparte permisos que se dejaron sin
    asignar a propósito (F21; sigue solo para super-administrator y la decisión de qué hacer con él sigue con Irving);
  - pantalla completa con nombre (F50), textos en oración (F42), grises legibles (F60) y candado a 3.3:1 (F17);
  - aire abajo para que las burbujas no tapen el último renglón (F24).
- **Ventana de permisos:**
  - Guardar se enciende solo con algo que guardar; Ctrl+Enter guarda y Esc cierra, con la misma pregunta si hay
    cambios; en el buscador, Esc primero borra la búsqueda (F31, F55, F57);
  - **arreglo:** cambiar el alcance («De todos» / «Solo los suyos») cuenta como cambio. Antes no encendía Guardar, no
    avisaba al cerrar y el selector del módulo cambiaba solo esa copia del permiso: si otra copia seguía en «Solo los
    suyos», eso era lo que se guardaba. Ahora cambia todas las copias y sale como «cambia el alcance»;
  - secciones y módulos con flechas del teclado, Inicio y Fin; Tab entra una sola vez a cada lista (F28);
  - la lista de módulos se desplaza sola al módulo abierto al cambiar filtro o sección (F44);
  - ayuda plegada «¿Cómo funcionan los permisos?» (F58);
  - «Escribe 2 letras o más» con una letra (F37); «También busca» en español y con acentos (F35);
  - «Ver en su módulo» tenue hasta pasar por el renglón (F36, F54); el pie solo dice lo pendiente (F38);
  - aviso al guardar con el resumen («3 agregados, 1 quitado») (F46);
  - teléfono: secciones «Web / Portal / App», el filtro como lista y un buscador con texto corto. La barra pasa de
    ~300 a 157 px (F27, F53);
  - gris tenue a 5.2:1 también sobre el renglón al pasar el ratón (F61);
  - acentos en 18 nombres de permisos de `constants.js` (Almacén, Operación, Información, Módulo, facturación),
    solo el texto visible (F34).
- **Sin cambio, con motivo:**
  - F52: los grises del modo oscuro (#313533, #363a38) son los del tema.
  - Ya resueltos el 7-dic: F29, F30, F40, F41, F43, F45.
  - Quedan fuera:
    - F33, la redacción de las descripciones del catálogo, que necesita saber qué hace cada permiso;
    - F42 en los 970 nombres de permisos;
    - F51, las migas globales;
    - F56, «Copiar de otro rol», que es función nueva.

**Pruebas** (por archivo, `megaisp_test`; la columna se aplicó ahí con `--path`):
- `RolesPantallaTest` 4/4: nueva prueba de la descripción y del `id` del alta.
- `GuardadoPermisosRolTest` 6/6 y `PermisosRutasUsuariosTest` 6/6.
- `buscarPermisos.test.mjs` y `permisosPorModulo.test.mjs` 9/9: nueva prueba de los sinónimos que se muestran.

**Navegador** (worktree en :8099, usuario temporal borrado al terminar; 1440 y 390, claro y oscuro):
- Todo lo de arriba se comprobó. Sin errores de consola; el único 404 es el logo, que no está en el worktree.
- Nunca se pulsó Guardar y no se guardó ningún rol: Mostrador sigue con 300 permisos.
