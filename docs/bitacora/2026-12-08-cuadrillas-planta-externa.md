## 2026-12-08 08:28 — «Varias personas» en las órdenes de planta externa

**Pedido (David):** que «Varias personas» funcione al menos en planta externa. El encargado manda a una persona si es
algo sencillo, a dos, o a una cuadrilla completa con su encargado. El pago no se modifica: lo único en que debe influir
es en las bonificaciones y demás.

**Paso 0, lo que se encontró:**
- Las órdenes de planta externa valen 0 puntos y no se cobran (el editor de tipos rechaza `is_billable`), así que
  `LiquidationService::countBillableUnits` nunca las cuenta. Tener a varias personas no puede cambiar el pago.
- Los tres interruptores generales (`ordenes_equipo`, `participantes_d8` y `porcentajes_rol_d8b`) sí tocan el pago de
  instalaciones y garantías: encendidos sin el reparto, cada integrante cobraría la orden completa
  (`docs/bitacora/2026-11-12-item-1200-fase-e.md`). Siguen apagados en producción.
- La app 1.57 ya tiene «Varias personas» y «Equipo»: solo depende de `varias_personas` del catálogo. No hace falta una
  versión nueva de la app.
- Tiempos y eficiencia ya son por persona (cada integrante tiene su propio reloj en `talento_orden_tiempos`).
- La calificación se guarda una vez por orden, a nombre del responsable, y solo contaba para él.
- El bono de potencia tomaba al primero que devolviera la base en `task_user` (hallazgo de #1387).

**Qué se hizo** (rama `feat/cuadrillas-planta-externa`):
- Interruptor nuevo `ordenes_equipo_planta_externa` (`config/unificacion.d/`), **encendido por omisión**: no toca dinero.
  Lo apaga `UNIFICACION_ORDENES_EQUIPO_PLANTA_EXTERNA=false`.
- `OrdenEquipo::activo($orden o $tipo)`: con los generales apagados, deja poner auxiliares solo en órdenes y tipos de
  planta externa. Sin argumento sigue siendo el general.
- `OrderParticipantsService::activoPara()` guarda y lee la cuadrilla de esas órdenes. `activo()` sigue siendo el general,
  y es el que mira el pago (`ReconocimientoPorRolService`): el reparto 70/30 no se enciende.
- Lo usan: alta desde el pin y desde la web, edición, equipos fijos, «se sumó / tomó la orden», «Mi día» y el detalle
  en la app, y el catálogo de la app (`varias_personas`).
- Web, «Nueva orden»: en planta externa sale «Auxiliares» y el texto dice que el pago no cambia.
- **Calificación:** la nota de la orden cuenta para todos los de la cuadrilla
  (`CalificacionTrabajoService::notasDe`). Lo usan el bono de calidad (que hoy ninguna regla trae) y «Tiempos de mi gente».
- **Bono de potencia:** va al responsable (`OrdenEquipo::responsableUserId`), para que tener auxiliares no lo cambie de persona.

**Pruebas** (contra `megaisp_test`, por archivo):
- `CuadrillaPlantaExternaTest` 5/5. Con los tres generales apagados, como en producción:
  - el jefe manda una cuadrilla de 3;
  - cada uno la ve con su líder;
  - nadie suma puntos;
  - la nota cuenta para los 3 y no para un ajeno;
  - sin su interruptor se rechazan los auxiliares;
  - una instalación sigue siendo de una persona.

- Las demás, por archivo y con su ruta completa (verdes):
  - `AsignacionEquipoOrdenesTest`, `EquipoOrdenAppTest`, `RepartoPuntosEquipoTest`, `ParticipantesOrdenD8Test`;
  - `CarpetasArchivarYVariosAppTest`, `CarpetasCompletadasAppTest`, `CarpetasJefeAppTest`, `CarpetaVariasRutasTest`,
    `MapaCarpetasAppTest`, `RutaComoOrdenTest`, `OrdenesDelAreaPlantaExternaTest`, `PlantaExternaJefeAppTest`,
    `TrayectosPlantaExternaTest`;
  - `CalificacionTrabajoTest`, `BonoCalidadPorPuestoTest`, `BonoSaludIdempotenteTest`, `CastigoPotenciaTest`.
- **Pruebas viejas que se corrigieron:**
  - `AsignacionEquipoOrdenesTest` y `EquipoOrdenAppTest` apagaban solo `ordenes_equipo` en una orden de planta externa
    y esperaban que no hubiera equipo. Ahora apagan también el interruptor de planta externa.
  - `AreasEquiposPlantaExternaTest`, `OrdenesEditarEliminarTest`, `OrdenPlantaExternaEditarTest` y `OrdenEquipoTest`
    ya fallaban igual en main, antes de este cambio:
    - la de áreas buscaba el borrador de «Mantenimiento», que se encendió y se renombró el 26-nov;
    - las de editar daban 403 desde #1915 (20-nov: cada quien ve las órdenes de su equipo). Ahí quien gestiona ve
      todas; el alcance lo prueba `AlcanceAccionesOrdenesSupervisorTest`.
- **Incidente sin daño:** un bucle de pruebas armó mal la ruta de dos archivos de `tests/Feature/Modules/Talento/` y
  `phpunit` corrió sin archivo, es decir, la suite completa contra `megaisp_test`. Se cortó a mano. La base quedó
  intacta: ninguna tabla se recreó y cada prueba deshace lo suyo.

**Para usarlo en producción:**
- Después de publicarlo, que la gente del jefe sea del área «Planta externa»: con esa área en su ficha de Talento o,
  sin área, con el departamento «Planta externa» (`AreaColaborador::pertenece`). La app solo ofrece «Varias personas»
  con al menos dos personas del área.
- Una cuadrilla lleva hasta 6 personas: el líder y 5 auxiliares.

## 2026-12-08 10:07 — «Iniciar» arranca el reloj de toda la cuadrilla

- **Hueco:** al tocar «Iniciar» solo corría el reloj de quien la iniciaba. Los auxiliares no contaban tiempo hasta
  tocar «Continuar» en su app, así que en «Tiempos de mi gente» salían sin horas en esa orden.
- **Decisión de David:** que «Iniciar» arranque el reloj de toda la cuadrilla, y que quien se separe lo pause.
- **Qué se hizo** (`OrdenTrabajoUnifiedService::arrancarRelojes`, rama `feat/reloj-cuadrilla`):
  - Al iniciar (o al arrancar sola con la primera foto) corre el reloj de quien la inicia y el de sus compañeros.
  - A un compañero solo se le arranca si ya inició su día y no tiene el reloj corriendo en otra orden: no se le mueve
    de donde está.
  - Quien llega después toca «Continuar» y quien se separa, «Pausar». Las dos ya están en la app 1.57.
  - Sin cuadrilla no cambia nada. Si el jefe la inicia a nombre de su gente, tampoco corre ningún reloj, como antes.
- **Pruebas:**
  - `CuadrillaPlantaExternaTest` 6/6. La nueva revisa que corra el reloj del líder y del compañero que ya inició
    su día, que no corra el de quien no inició ni el de quien está en otra orden, que «Pausar» detenga solo el
    suyo y que «Continuar» lo arranque a quien llega.
  - En verde: `TiempoEstimadoOrdenesTest`, `TrayectosPlantaExternaTest`, `PlantaExternaJefeAppTest`,
    `EquipoOrdenAppTest`, `CarpetasArchivarYVariosAppTest`, `RutaComoOrdenTest`, `RecorridoGrabadoAppTest`,
    `OrdenesDelAreaPlantaExternaTest`, `AsignacionEquipoOrdenesTest`, `OrdenEquipoTest` y `JornadaUbicacionAppTest`.
