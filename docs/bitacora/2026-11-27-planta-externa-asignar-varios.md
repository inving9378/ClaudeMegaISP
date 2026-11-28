## 2026-11-27 15:09 — Planta externa: asignar a varias personas, a quién se asignó, el supervisor ve la orden y carpetas archivadas (app 1.48)

**Pedido:** plática del jefe de planta externa con David, después de probar la 1.45–1.47:
1. «En vez de "Mandar a mi gente", "Asignar orden de trabajo"».
2. Al asignar solo deja elegir a una persona; quiere elegir a varios, o «planta externa» y que salgan todos. Todos ven
   la orden; la cierra quien esté cerca y queda registrado quién la cerró (para contar al final de la semana).
3. Al tocar el pin de su carpeta no ve a quién se le asignó la orden.
4. «Ver orden» le dice «No se pudo cargar la orden de trabajo»: como supervisor debe ver las de su gente y cómo van.
5. Carpetas: no se pueden borrar ni cambiar; no quiere borrarlas (pierde las evidencias): «que quede inactiva pero en
   el historial», archivada en otro lado.
6. Pines de órdenes que él no puso: eran órdenes de prueba.

Fuera de esta entrega: la bonificación de planta externa (por carpeta y según la jerarquía: auxiliar novato, auxiliar
avanzado, líder de cuadrilla) todavía no va; David dice que se define más adelante. Dar de alta colaboradores desde la
app lo platica David con Irving.

**Cómo estaba:** el servidor ya aceptaba una orden con responsable y auxiliares (#1325 / #1200 E3, modo «personas»),
pero la app solo ofrecía «Una persona» o «Un equipo», y el único equipo del área era uno de prueba; por eso todas las
órdenes de su carpeta quedaron a una sola persona. El detalle de la orden (`GET /ots/{id}`) solo abría para quien la
tiene asignada. `completed_by` solo se escribía con las transiciones D2, apagadas en dev y en producción.

**Servidor** (main de dev `10c4e9431`, rama `feat/planta-externa-asignar-varios`, commit `5ea250ee7`):
- Migración `2026_11_27_150000_carpetas_campo_archivadas` (aditiva: `archivada_at`, `archivada_por` en
  `talento_recorridos`). Corrida en dev y en `megaisp_test`.
- Carpetas: `POST /carpetas/{id}/archivar` y `/desarchivar`, `GET /carpetas/archivadas` (ruta aparte para que el modo
  sin señal no le sume las carpetas por subir), `PATCH /carpetas/{id}` para el nombre. Solo las propias. Archivada no
  recibe pines; `GET /carpetas` ya no la trae.
- El pin trae en `orden` a quién se asignó (`asignados`) y quién la cerró (`cerro`).
- `completar()` guarda `completed_by` siempre.
- `GET /ots/{id}`: si no es suya, la orden sale con `solo_ver` por el alcance de la revisión del supervisor
  (`RevisionOrdenesAppService`: quien gestiona órdenes, todas; un supervisor, las de su gente), con responsable,
  auxiliares y `cerro`.
- `GET /pines/catalogo-orden` dice `varias_personas` (las órdenes en equipo prendidas).
- Pruebas (por archivo, `megaisp_test`): `CarpetasArchivarYVariosAppTest` 4/4 (varias personas y quién la cerró, el
  supervisor solo ve, archivar y regresar, cambiar el nombre). Sin cambios: `CarpetasJefeAppTest` 5/5,
  `PinesEncargadoAppTest` 10/10, `RecorridoGrabadoAppTest` 5/5, `EvaluacionPinesTest` 6/6, `RevisionSupervisorAppTest`
  6/6, `EquipoOrdenAppTest` 4/4, `DatosCierrePlantillaTest` 3/3, `EvidenciaBloqueoCierreTest` 3/3.
  `MapaCarpetasAppTest` 9/9 después de ajustar una comparación (el pin trae dos datos más).
- Revisado en dev, solo lectura, con la cuenta del jefe: abre una orden de su carpeta que no es suya y cada pin dice a
  quién se asignó.

**App** (TalentoEquipo master `9403945`; versión 1.48 `2153f97`):
- El botón se llama «Asignar orden de trabajo».
- «Varias personas»: la gente de planta externa con «Todos los de planta externa», y «Quién encabeza». Se manda como
  responsable + auxiliares (`modo_asignacion: personas`). En la carpeta, se aplica a cada pin.
- El pin de la carpeta dice «Asignada a …» y «La cerró …».
- El encargado abre las órdenes de su gente: aviso «Solo para ver» con a quién se asignó y quién la cerró, sin botones
  para trabajarla; si espera su revisión, «Revisar y validar».
- Carpetas: «Cambiar el nombre», «Archivar» (con aviso de que no se borra nada), «Ver archivadas» y «Sacar del
  archivo».
- Vista previa con react-native-web a 360 px: «Varias personas» con «Todos» y quién encabeza; el detalle «Solo para
  ver». eslint: 0 errores.

**Pruebas borradas en dev:** las órdenes #1720 y #1734 (de `prueba_admin`), eliminadas con «Eliminar orden»; se pueden
restaurar desde «Ver eliminadas». La «Cuadrilla de prueba» (#2) quedó desactivada. Las órdenes viejas reales que
también salen en su mapa (2024–2025) no se tocaron.

**Registro:** migración `2026_11_27_160000_registra_app_talento_148_para_descarga`. APK `public/downloads/meganetV148.apk` (56,784,870 B, MD5 a8fa1ccc, firma 0fd4997e…, la misma de siempre), compilado por David con `!`; revisado que trae versionCode 148 y el código nuevo.
