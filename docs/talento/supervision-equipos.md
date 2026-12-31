# Supervisión de equipos

Cierre S6 de #1862 (item #1869). Todo el contenido usa datos genéricos.

## Qué es

El administrador marca desde el sistema quién es **supervisor**, de qué **área** y quiénes quedan a su cargo.
Talento usa ese equipo como alcance en órdenes y cierres. La asignación es entre **usuarios** (`users.id`).
El colaborador de Talento se resuelve por su usuario (`talento_colaboradores.user_id`).

El servicio único es `App\Services\Supervision\AlcanceSupervisionService`. Nadie consulta
`supervision_asignaciones` por su cuenta.

## Cómo se configura, paso a paso

1. **Áreas** (permiso `supervision.areas.editar`): `POST /supervision/areas` con `nombre`. Un nombre repetido da 422.
   Desactivar un área (`activo=false`) no la borra.
2. **Marcar supervisor** (`supervision.asignar`): pantalla `/supervision/equipos`, «+ Marcar como supervisor…»
   (`POST /supervision/api/supervisores/{id}/marcar`). Da el rol «Supervisor de área», de forma aditiva.
3. **Asignar áreas al supervisor**: `POST /supervision/areas/supervisor/{id}/asignar` con `area_id`.
4. **Asignar subalternos**: «+ Elegir persona» (`POST /supervision/api/asignar`). Si la persona ya tiene
   otro supervisor, responde 409 `requiere_confirmar` y hay que repetir con `confirmar_mover=true`.
5. **Mover equipo**: `POST /supervision/api/mover` pasa a varias personas de un supervisor a otro en una
   sola transacción (todo o nada).
6. **Capacidades** (casillas en la ficha del usuario, pestaña Supervisión): cada una es un permiso directo.

## Reglas

- **Un supervisor directo** por colaborador.
- **Sin ciclos**: nadie se supervisa a sí mismo ni a su propia cadena de supervisores.
- **Roles altos ven todo** (`esRolAlto`): `super-administrator` y `DESARROLLADOR`.
- Quitar la marca de supervisor se rechaza mientras tenga gente a cargo (422).
- Quien no tiene equipo ve la lista de órdenes vacía; una orden ajena por id da 403.
- Todo cambio de asignación queda en `supervision_asignaciones_historial`: quién (`cambiado_por`),
  cuándo (`created_at`) y de quién a quién (`de_supervisor_user_id` → `a_supervisor_user_id`).

## Permisos por acción

| Permiso | Qué permite |
|---|---|
| `supervision.ver` | Ver la pantalla Equipos y sus datos |
| `supervision.asignar` | Marcar, asignar, mover y quitar; capacidades |
| `supervision.areas.editar` | Crear y editar áreas |
| `supervision.ordenes.ver_equipo` | Ver las órdenes de su equipo |
| `supervision.ordenes.reprogramar` | Reprogramar o cancelar órdenes |
| `supervision.ordenes.eliminar_sin_seguimiento` | Eliminar órdenes sin seguimiento |
| `supervision.cierres.autorizar_alerta_roja` | Autorizar cierres con alerta roja |
| `supervision.reportes.ver` | Reportes y KPIs |

Los permisos se dan siempre con `givePermissionTo` (aditivo), nunca con `syncRoles`/`syncPermissions`.

## Flujos que cubre la prueba de punta a punta

- Cancelar una orden sin permiso de eliminar: queda «cancelada, pendiente de supervisor» y aparece solo en la
  bandeja del supervisor directo del técnico (y de roles altos), que la elimina o la regresa.
- Cierre con alerta roja: lo autoriza el supervisor directo del técnico (`talento.evidencia_cierre.autorizar_equipo`);
  otro supervisor o quien no tiene el permiso recibe 403.

## Cómo revertir

- Un cambio de asignación: volver a asignar a la persona al supervisor anterior (queda en el historial) o
  quitarla (`POST /supervision/api/subalternos/{id}/quitar`).
- Quitar a alguien como supervisor: mover antes a su gente y usar «quitar marca».
- Una capacidad: desmarcar la casilla (hace `revokePermissionTo` del permiso directo).
- Un área: desactivarla (`activo=false`); no hay borrado físico.
- Las migraciones son aditivas y están sin aprobar para producción; su SQL va en la bitácora y lo corre Irving con respaldo.

## Contrato de vista

### Pantalla «Equipos» (`/supervision/equipos`, `SupervisionEquipos.vue`, datos de `GET /supervision/api/equipos`)

Forma de la respuesta: `{ ok, equipos[], sin_supervisor[], candidatos[] }`.

| Dato | Contenido |
|---|---|
| `equipos[]` | `{id, nombre, areas[{id,nombre}], subalternos[{id,nombre,activo,puesto,supervisor_id}]}` por cada usuario con rol «Supervisor de área» |
| `sin_supervisor[]` | Personal activo, no supervisor, sin asignación |
| `candidatos[]` | Personal activo no supervisor, con `supervisor_nombre` (hoy con quién está; «se moverá») |

Estados:

| Estado | Qué se ve |
|---|---|
| Cargando | Sin tarjetas ni mensaje de vacío |
| Sin supervisores | «Aún no hay supervisores marcados.» |
| Supervisor sin gente | Tarjeta con 0 «a su cargo» y «Sin personas a su cargo.» |
| Subalterno inactivo | Sigue en el equipo (para poder quitarlo); no aparece en `sin_supervisor` ni `candidatos` |
| Todos asignados | «Todos tienen supervisor.» |
| Solo `supervision.ver` | Solo lectura: sin selectores de marcar, asignar ni «Quitar» |
| Sin `supervision.ver` | 403 en la pantalla y en los datos |

Fixture: dos supervisores (uno con un área y dos subalternos, uno de ellos inactivo), un activo sin supervisor,
un inactivo sin supervisor. Es el de `EquiposPantallaTest`.

### Ficha «Supervisión» del usuario (`PerfilSupervision.vue`, `GET /supervision/api/ficha/{id}`)

Forma: `{ ok, es_supervisor, areas[], equipo[ids], capacidades[{permiso,etiqueta,activa}], supervisor_directo_id }`.
Muestra «Es supervisor» (Sí/No), supervisor directo (o «Sin supervisor»), áreas (o «Sin áreas»), tamaño del equipo
y las cinco capacidades con ✔/✖. En el perfil propio añade «Tu supervisor» (`GET /supervision/api/mi-supervisor`,
`{supervisor: {id,nombre}|null}`).

## Pruebas (correr por nombre, solo contra `megaisp_test`)

- `tests/Feature/Supervision/SupervisionEquiposPuntaAPuntaTest.php` — recorrido completo (este item).
- `tests/Feature/Supervision/EquiposPantallaTest.php`, `tests/Feature/AlcanceSupervisionServiceTest.php`,
  `tests/Feature/Talento/AlcanceOrdenesSupervisorTest.php`, `BandejaCanceladaSupervisorTest.php`,
  `AutorizarCierreSupervisorDirectoTest.php` — cada pieza por separado.
