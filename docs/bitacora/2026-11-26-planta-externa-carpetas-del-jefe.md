## 2026-11-26 15:40 — Carpetas del jefe de planta externa: con nombre, prender y apagar, ruta a seguir y «Mandar a mi gente» (app 1.45)

**Pedido del jefe de planta externa (plática pasada por David):**
1. Cerró una orden que se había asignado él mismo y el pin seguía verde («en espera de validación de tu supervisor»);
   otros pines que ya validó seguían en el mapa. Como no se borran, «traigo un montón».
2. Al crear la orden, las mismas carpetas que al poner el pin (implementación de red, mantenimiento…).
3. Carpetas con nombre («Revisión FO Tultitlán», «Troncal Zumpango»): todos los pines que ponga caen en la carpeta
   abierta, y un botón para prender una carpeta y ver solo sus pines.
4. Mandar la carpeta a su gente («chéquenme esta troncal»); al cerrar ellos, él valida, y lo validado desaparece del
   mapa o se queda dentro de la carpeta como prueba.
5. Quitar los pines que ya tenía puestos.
6. (David) En la carpeta, generar una ruta para que su gente la siga, p. ej. al tender fibra, y que se mida el tramo.

**Decisiones de David:** una orden por pin; prender ya «Mantenimiento preventivo y correctivo» (era borrador de
#1200 E6); borrar pines, carpetas y órdenes de prueba; la ruta es una línea libre punto por punto (no pegada a la red).

**Limpieza en dev (a pedido, 14:58):** órdenes #1725 y #1726 con `OrdenPendienteService::eliminar` (motivo «Otro»; el
aviso de campanita de #1725 no salió por correrse sin sesión) y #1727 (ya hecha) borrada lógicamente con el mismo
motivo; pines 10, 14 y 16 y carpetas 9 y 10 del jefe borrados lógicamente.

**Servidor** (rama `feat/carpetas-del-jefe`):
- `talento_recorridos.ruta_trazada` / `ruta_trazada_m` (migración `2026_11_26_150000`, aditiva) y
  `POST /talento/api/carpetas/{id}/ruta` (solo el dueño; se mide con `TrazaRecorrido::distancia`; [] la quita).
- `MapaCampoService::ordenesDe`: la orden validada sale del mapa (antes seguía 7 días); cada orden trae
  `carpeta_id` y la respuesta `rutas` con la ruta dibujada de esas carpetas.
- Orden desde un pin: el título lleva la actividad (`EsquemaCamposOrden::titulo`, también al editar), y
  `para-orden` y el resumen de la carpeta mandan `familia` (`EvaluacionHallazgosService::familiaDe`).
- `2026_11_26_150100_activa_mantenimiento_de_planta_externa`: el tipo se renombra sin «(borrador)», se activa con su
  plantilla (Modalidad Preventivo / Correctivo) y el proyecto de «Obra civil». Por nombre; down() lo regresa.
- Registro `2026_11_26_160000_registra_app_talento_145_para_descarga`.

**App 1.45** (TalentoEquipo, rama `feat/carpetas-del-jefe`):
- `MapaScreen`: «Nueva carpeta», «Los pines caen en…», interruptor por carpeta (lo cerrado sale; prendida a mano o
  «Ver solo esta» se ve todo, tenue y con palomita), detalle de la carpeta, dibujar/cambiar/quitar la ruta (deshacer,
  medida en vivo; al tocar un pin el punto cae en el pin), «Mandar a mi gente» para quien revisa y «Enviar al
  encargado» para el técnico. Al abrir encuadra órdenes y pines.
- `RevisarPinScreen` con `{carpetaId}`: una orden por pin sin orden con el mismo alta (`/pines/ordenes`), solo con
  día (a la misma hora chocarían en la agenda); si falla la primera se detiene, si falla otra sigue y dice cuáles
  faltaron. Tipos agrupados por familia y el de la familia del pin ya elegido si es uno solo.
- Vista previa react-native-web a 360 px (`scratchpad/rnw`, compila-145/cap145): todo lo anterior, sin errores.
- APK `public/downloads/meganetV145.apk`: 56,772,806 bytes, MD5 24e43a35…, versionCode 145, misma firma (0fd4997e…).

**Pruebas** (por archivo, contra `megaisp_test`; ahí solo se aplicaron las dos migraciones nuevas por `--path`):
- `CarpetasJefeAppTest` 5/5 (nueva).
- Regresión: PinesEncargadoAppTest 10/10, EvaluacionPinesTest 6/6, MapaCarpetasAppTest 9/9, RecorridoGrabadoAppTest
  5/5, CancelarOrdenTecnicoTest 1/1, PermisosAppProspectosTest 3/3, EsquemaCamposOrdenTest 18/18,
  PlantillasOrdenAdminTest 8/8, RecorridosImportarTest 6/6.
- `OrdenAsignacionAsistenciaTest` falla 1 de 2 igual en main (no es de este cambio).

**Nota para el jefe:** la orden que se asigna a sí mismo la valida su jefe directo, no él.

**Falta:** que el jefe y su gente actualicen a la 1.45 y lo prueben; publicar la versión (Irving). Sin cambios en la web.
