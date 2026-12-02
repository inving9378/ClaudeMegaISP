## 2026-11-30 07:43 — Potencia leída de la ONU al cerrar y fotos de evidencia revisadas en el teléfono (app 1.50)

**Pedido (Irving, por audios que pasó David):**
- **Fotos:** un técnico de planta interna sube fotos de mala calidad, algunas en negro o apuntando a cualquier lado.
  Irving quiere:
  - coordenadas al pie de la foto y el logo de Meganet chico arriba a la izquierda;
  - que solo se pueda usar la cámara en el momento;
  - que la foto sirva como evidencia.
- **Potencia:** la foto del medidor no cuadra con la potencia real del equipo. La orden debe leer la ONU del cliente
  y no cerrarse si recibe menos de -26.7 dBm. Al técnico no se le muestra el número; el supervisor y el administrador
  sí lo ven. El límite lo pone Irving.
- **Decisiones de David:**
  - si no se puede leer la ONU, la orden se cierra «sin verificar» y la revisa el supervisor;
  - el técnico no ve la potencia; el supervisor y el administrador sí;
  - primero esto en dev y después la versión grande para producción.

**Cómo estaba:**
- La potencia la escribía el técnico (`potencia_dbm` de la evidencia «Lectura dBm») y solo frenaba en -27 o peor.
- La app ya usaba solo su cámara (sin galería), pedía GPS y escribía arriba a la izquierda la fecha, el técnico, la
  orden y las coordenadas, con «[MOCK]» si el GPS era falso.
- El revisor de evidencias del servidor (#1710–#1713, 18-nov) ya marca, solo en dev:
  - fotos oscuras, borrosas o recortadas;
  - fotos repetidas;
  - fotos lejos del cliente.
  Ninguna pantalla mostraba todavía esos avisos. Su parte con IA (#1712) está apagada.

**Servidor** (rama `feat/potencia-onu-evidencias`):
- `PotenciaOnuService`: al cerrar una orden cuyo tipo pide la lectura de potencia (misma regla que la lectura
  escrita), le pide a SmartOLT la potencia de la ONU del cliente (`onu_signal_1490`, lo que recibe la ONU).
  - La ONU se toma de la orden (`olt_onu_id`), de su servicio o, si no, de la única ONU del cliente.
  - Hoy ninguna orden trae la ONU ni el servicio: sale por el cliente. 10 clientes tienen varias ONU.
  - **Peor que el límite o de -8 en adelante** (sobrepotencia): 422 `POTENCIA_ONU_FUERA` con
    «La potencia de la ONU no está dentro de lo permitido…», sin números.
  - **Sin lectura:** la orden se cierra «sin verificar» y no se valida sola aunque la revisión del supervisor esté
    apagada. Sin lectura es cuando:
    - SmartOLT no contesta en 15 s;
    - la ONU no da lectura;
    - no hay ONU, o hay varias;
    - se acabó la cuota de consultas a SmartOLT;
    - hubo un error.
  - Cada intento queda en la tabla nueva `talento_orden_potencia_onu`, migración
    `2026_11_30_100000_create_talento_orden_potencia_onu_table` (solo agrega una tabla).
- El supervisor ve la lectura, el límite y los intentos en el detalle de su revisión, que también sirve para «Solo
  para ver». La lista «Por validar» trae el resultado sin números. El administrador lo ve en el detalle web de la orden.
- Límite e interruptor: `settings` `talento_potencia_onu_activa` (por defecto encendida) y
  `talento_potencia_onu_limite_dbm` (por defecto -26.7). Se cambian en Talento → Configuración de evidencias, con
  `GET/PUT /talento/api/config/potencia-onu` y el permiso `talento.config.evidencias`.
- `OLTsService::makeRequest` y `getSignalByExternalId` aceptan opciones de Guzzle. Así el cierre espera 15 s y no
  los 120 s del cliente compartido. Es un cambio aditivo: los demás llamadores siguen igual.
- **Pruebas** (por archivo, `megaisp_test`):
  - `PotenciaOnuCierreTest` 8/8: dentro del límite, fuera, sobrepotencia, SmartOLT sin respuesta, ONU sin lectura,
    cliente sin ONU o con varias, tipo que no pide potencia, límite y apagado, y quién ve qué.
  - Sin cambios: `RevisionSupervisorAppTest` 6/6, `DatosCierrePlantillaTest` 3/3, `DescuentoCustodiaTest` 6/6,
    `CarpetasArchivarYVariosAppTest` 4/4, `ContratoApiTalentoMobileTest` 5/5, `EvidenciaBloqueoCierreTest` 3/3,
    `EvidenciaRevisionTest` 7/7, `SmartOltFrenoBorradoTest` 6/6, `SmartOltSyncCriticalTest` 6/6,
    `SmartOltSyncOltsNoBorraTest` 4/4, `PotenciaCajaServiceTest` 2/2 y `SmartOltDriverTest` 8/8.
  - `CorreccionEvidenciasTest` falla 5 de 7 igual en main sin el cambio.

**Web:**
- Talento → Configuración de evidencias: tarjeta «Potencia de la ONU al cerrar» con el interruptor y el límite.
- Detalle de la orden: «Potencia de la ONU», en verde si está dentro, rojo si está fuera y ámbar si está sin
  verificar.

**App 1.50** (TalentoEquipo master `ec3d421`):
- **Foto:**
  - Recién tomada, se revisa en el teléfono con el módulo nativo nuevo `FotoCalidad` (Kotlin), con la misma cuenta
    que el servidor: brillo 40 y nitidez 40 sobre la foto a 128 px.
  - Si sale oscura o borrosa, pide otra. A la tercera mala seguida deja «Usarla así», y el servidor la marca para el
    supervisor.
  - El logo de Meganet va arriba a la izquierda, al 16 % del ancho.
  - La fecha, el técnico, la orden y las coordenadas van al pie, en una franja oscura.
  - Calidad: modo «balanced» (antes «speed»), 1920 px (antes 1600) y 85 %. Botón de linterna en la cámara.
- **Cierre:** si la ONU está fuera, el aviso es «Potencia fuera de lo permitido», sin números.
- **Supervisor:** tarjeta «Potencia de la ONU» en «Revisar» y en «Solo para ver», y la marca «Potencia sin
  verificar» en «Por validar». El técnico no recibe estos datos del servidor.
- **Revisión antes de compilar:**
  - Vista previa con react-native-web a 360 px, en claro y oscuro: la tarjeta en sus tres estados, sin errores.
  - eslint: sin errores nuevos. El de `useEffect` en EvidenciaScreen ya estaba en master.
  - El Kotlin no se compila en el servidor: lo compila David.

**Pendiente:**
1. Compilar la 1.50, copiarla a `public/downloads/meganetV150.apk` y registrarla.
2. Probarla en un teléfono:
   - una foto tapada o a oscuras debe pedir otra;
   - el logo y el pie deben verse bien;
   - cerrar una orden con la ONU real.
3. Pendiente de decidir (David e Irving):
   - comparar la potencia del cliente contra la de los demás clientes de su caja, con 3 dB de tolerancia, y si solo
     avisa o también frena;
   - la velocidad;
   - encender la IA de fotos y con qué tope de gasto;
   - si los avisos de foto del servidor frenan el cierre.
4. La versión grande para producción.

## 2026-11-30 08:07 — App 1.50 compilada y registrada en dev

- David compiló el APK con `npm run build:apk` en `/home/meganet/TalentoEquipo`, master `ec3d421` (BUILD SUCCESSFUL,
  6 min).
- `public/downloads/meganetV150.apk`: 56,829,446 bytes, MD5 abf7eed7…, versionCode 150, la misma firma de siempre
  (0fd4997e…). Revisado dentro del APK:
  - el módulo nativo `com.talentoequipo.foto.FotoCalidadModule`;
  - en el JS: «Toma la foto otra vez», `FotoCalidad` y «Potencia sin verificar»;
  - ya no queda «1.49».
  - La descarga en dev.meganett.com.mx responde.
- Registro: migración `2026_11_30_110000_registra_app_talento_150_para_descarga`.
- La web se compiló en dev (`npm run prod`, 07:59). Revisado en el navegador con un usuario temporal, ya borrado:
  - la tarjeta «Potencia de la ONU al cerrar» carga encendida con -26.7;
  - el detalle de una orden muestra «Potencia de la ONU: sin verificar» con el motivo y los intentos. Se probó con la
    respuesta simulada en el navegador; en la base no se guardó nada.
- En dev SmartOLT no está configurado (sin dominio): ahí todas las órdenes que piden potencia se cierran «sin
  verificar», con el motivo «SmartOLT no está configurado en este sistema.». Es normal de dev; con ONU reales se
  prueba en producción.

## 2026-11-30 09:12 — Primera prueba de la 1.50 en un teléfono: dos sellos encimados y una mano que pasa

David probó la 1.50 poniendo la mano delante de la cámara (orden 1714 de dev, foto 80). La app no pidió otra.
- **La mano pasa la revisión, y está bien que pase:** la foto salió nítida y con luz (brillo 124, nitidez 118 sin
  el sello; los mínimos son 40 y 40). El brillo y la nitidez solo atrapan fotos oscuras, tapadas o movidas. Que la
  foto no muestre lo que se pide (una mano en vez del equipo) solo lo puede ver la IA (#1712, apagada). Queda en las
  decisiones pendientes.
- **Dos sellos encimados al pie:**
  - el de la app 1.50: fecha del teléfono, técnico, orden y coordenadas;
  - el del servidor, que existe desde el 18-nov (#1733, `FotoComunService`): «Meganet ISP · hora · coordenadas».
- **Arreglo, un solo sello, el del servidor:**
  - `FotoComunService::marcar` admite varios renglones (con uno queda igual que antes);
  - la evidencia de Talento sella «OT #N · técnico» y «Meganet ISP · hora de la toma · coordenadas». La hora es la del
    teléfono (`captured_at`, en la zona del sistema), salvo que sea sospechosa; así una foto tomada sin señal no
    lleva la hora en que se subió;
  - la app 1.50 ya solo pone el logo, a 1600 px y 90 % (TalentoEquipo master; hay que recompilar la 1.50 con la misma
    versión y reemplazar el APK).
- Pruebas: `SelloDosRenglonesTest` 1/1 (nueva), `FotoComunServiceTest` 2/2.

## 2026-11-30 09:18 — El mapa de la app para todo encargado que ve a su gente

David aclaró lo que Irving llama «uniformar»: el mapa de la app para ver dónde andan los técnicos en tiempo real, no
solo para planta externa.
- **Cómo estaba:**
  - La ubicación del día ya existe desde la 1.49: el técnico pulsa «Iniciar mi día» y el encargado ve la capa
    «Mi gente».
  - Pero la pestaña Mapa solo salía a planta externa, a quien revisa carpetas o al rol con «App de campo → Mapa».
  - Un encargado de planta interna podía ver a su gente (`ve_gente`), pero no tenía la pestaña, y la red le daba
    403.
- **Ahora:** `MapaCampoService::veMapa` también es verdadero para quien puede ver la ubicación de su gente
  (`TalentoMobileUbicacionController::alcance`). Eso incluye a los encargados con personal a cargo (`supervisor_id`)
  y a quien ve a todo el personal (`talento.employees.view` o `talento.attendance.manage`: super-administrator,
  Administrador, DESARROLLADOR). Un técnico sin gente a cargo sigue sin mapa. Es solo de servidor: no hay que
  recompilar la app.
- **Pruebas:**
  - `MapaCarpetasAppTest` 10/10, con una nueva: el encargado de planta interna tiene mapa, red y «Mi gente», y su
    técnico no.
  - Sin cambios: `JornadaUbicacionAppTest` 3/3, `PinesEncargadoAppTest` 10/10, `PermisosAppProspectosTest` 3/3,
    `CarpetasJefeAppTest` 5/5 y `SeccionesAppTest` 4/4.
- **Para que un técnico salga en «Mi gente»:**
  - tiene que tener la app 1.49 o más nueva y pulsar «Iniciar mi día»;
  - su encargado debe estar puesto en su ficha de Talento (Supervisor). Super-administrator y Administrador ven a
    todos.

## 2026-11-30 09:18 — App 1.50 recompilada (solo el logo) y reemplazada

- Compilada a pedido de David (TalentoEquipo master `681c551`, 1 min 51 s).
- `public/downloads/meganetV150.apk`: 56,828,522 bytes, MD5 a78025b6…, versionCode 150, la misma firma (0fd4997e…).
- Ya no trae el sello de texto de la app («[MOCK]» y la franja negra desaparecieron del JS). Sigue con el revisor de
  la foto, el logo y el aviso de potencia.
- Migración `2026_11_30_120000_corrige_tamano_app_talento_150`: solo corrige el tamaño registrado.
- Se instala encima de la 1.50 anterior (misma versión).

## 2026-11-30 09:28 — «No le pude asignar trabajo a un técnico: no me sale en la lista»

Mensaje de Irving que pasó David.
- **Por qué no salía**, en la web, en «Nueva orden», campo Colaborador:
  - Sin escribir nada, la lista solo enseña a quien marcó asistencia hoy (#1324). Si el técnico no ha marcado, no
    aparece. En dev hoy nadie ha marcado.
  - Al escribir, el buscador (`/talento/api/colaboradores` y la lista «Mi equipo») solo comparaba contra el nombre
    de pila y el correo. El nombre de pila lo encuentra; el apellido o el nombre completo no encontraban a nadie.
  - En dev el técnico existe, con ficha activa y rol TECNICO; buscando por su nombre de pila como super-administrator sí sale.
- **Arreglo:**
  - El buscador encuentra por nombre completo, apellidos, usuario o correo (`buscarPorNombre`, en las dos listas). Un
    «%» escrito ya no trae a todos.
  - En «Nueva orden», sin escribir, salen primero «Marcaron asistencia hoy» y abajo «Los demás», con todos los
    colaboradores activos en orden alfabético. Así nadie falta aunque no haya marcado.
- **Pruebas:**
  - `BuscarColaboradorNombreCompletoTest` 1/1 (nueva).
  - Sin cambios: `ReglaDePagoPorPuestoTest` 8/8, `RutasSinPermisoTalentoTest` 6/6 y
    `AsignacionEquipoOrdenesTest` 10/10.

## 2026-11-30 10:08 — La foto tapada, oscura o movida no se guarda: la revisa el servidor al subirla

**Lo que pasó:** David volvió a probar con la mano tapando la cámara (foto 81 de la orden 1714) y la app la guardó.
- La 1.50 corregida ya sale bien: el logo arriba y un solo sello de dos renglones.
- La foto no servía: en el centro mide nitidez 7 contra un mínimo de 40. El revisor del teléfono (`FotoCalidad`) no
  la paró. No se sabe si no corrió, falló en silencio o midió distinto (reduce en otro orden que el servidor). Sin
  registros del teléfono no hay cómo saberlo.

**Arreglo, que no depende del teléfono:** el servidor revisa la foto al subirla (`OrdenTrabajoUnifiedService::fotoNoSirve`).
- **Qué mide:** el centro de la foto (`EvidenciaFotoCalidad::analizarCentro`, del 5 al 95 % de ancho y del 12 al
  82 % de alto). Así no cuentan el logo ni el sello, que dan bordes nítidos.
- **Mínimos:** los de la regla «foto_calidad», 40 de brillo y 40 de nitidez, configurables por tipo de orden.
- **Si no sirve:** responde 422 `FOTO_NO_SIRVE` con el motivo. La app instalada, desde antes de la 1.50, ya muestra
  «No se subió: … » con el motivo y los botones «Tomar otra» y «Descartar». No hay que recompilar.
- **No aplica a:**
  - la firma;
  - una foto con `forzar_foto` (para una app futura con «Dejarla así»);
  - con el interruptor apagado: `settings` `talento_fotos_rechazar_malas`, encendido si no hay fila. Se cambia en
    Talento → Configuración de evidencias.
- **Revisado con fotos reales de dev:** de 45 fotos, rechazaría solo 3:
  - la mano tapando la cámara (nitidez 7);
  - dos fotos movidas de una pantalla (33 y 35).
  La foto real más baja que pasa mide 60.

**Pruebas:**
- `FotoNoSirveAlSubirTest` 3/3 (nueva): tapada, oscura, una con detalle, la firma, «dejarla así» y el interruptor
  apagado.
- Las 5 pruebas que suben una imagen negra de mentira apagan la revisión en su `setUp`.
- A `megaisp_test` le faltaba la columna `serial` (migración `2026_11_18_230000`). Se le aplicó, y
  `EvidenciaFirmaAppTest` (4/4), `EvidenciaFotoAppTest` (3/3) y `EvidenciaEliminarAppTest` (4/4), que fallaban
  también en main, ya pasan.
- `CorreccionEvidenciasTest` sigue 2/7, igual que en main.

## 2026-11-30 10:45 — Avisos de la evidencia para el supervisor y velocidad medida en el MikroTik (app 1.51)

**Pedido de David:** «haz la parte de los avisos al supervisor, y la medición de velocidad… mira las conf de MikroTik,
que es de donde se leen todos los datos».

**Avisos al supervisor.** El revisor de evidencias (#1710–#1713) ya abría avisos al subir cada foto y al cerrar, pero
ninguna pantalla los enseñaba.
- **Servidor:**
  - `EvidenciaRevisionService::avisos()` da los abiertos, el rojo primero, con un título en palabras, y cuántos ya se
    resolvieron;
  - `resumenAvisos()` da, para la lista, cuántos tiene cada orden y el peor color;
  - van en el detalle de la revisión de la app (también «Solo para ver»), en «Por validar» y en el detalle web.
- **Avisos externos:** `REGLAS_EXTERNAS` (`velocidad` y `potencia_onu`) los abren otros servicios, y la revisión
  de fotos ya no los da por corregidos. La potencia «sin verificar» ahora también abre un aviso ámbar.
- **Web:** el detalle de la orden lista los avisos con «Autorizar» y «Descartar». Piden el motivo, usan el endpoint de
  #1713 y quedan en la bitácora de la orden.
- **App 1.51:** tarjeta «Avisos de la evidencia» en Revisar y «Solo para ver», y la marca «N avisos» en Por validar.
  Solo se leen ahí; se resuelven en la web.

**Velocidad desde el MikroTik.** Lo que se encontró, leyendo en solo lectura desde dev:
- El router principal (ADMIN2) autentica PPPoE por RADIUS. Sus 5,754 usuarios están en el perfil «default», sin
  límite propio, y no hay una cola por cliente: sus 9 colas son de dedicados y de administración. O sea, la
  velocidad del plan no se lee de ahí.
- La base RADIUS no se puede leer desde dev: falla el método de autenticación de MySQL.
- Lo que sí da el router es el tráfico real de cada cliente: su sesión PPPoE crea la interfaz
  `<pppoe-usuario>`, y `/interface/monitor-traffic once` da los bits por segundo. Se probó con clientes en
  línea, en solo lectura.

Cómo funciona:
- **Servidor:** `VelocidadClienteService` con el lector `MikrotikLectorTrafico`, que se puede simular.
  - En la orden, «Medir velocidad» manda `POST /talento/api/ots/{id}/velocidad` (`fase` = bajada o subida).
  - El servidor revisa que el PPPoE esté en línea y lee 8 segundos, una vez por segundo. Guarda el pico y el
    promedio contra la velocidad del plan (`internets`, kbps) en la tabla nueva `talento_orden_velocidad`,
    migración `2026_11_30_140000`.
  - Si la bajada o la subida quedan por debajo del umbral (`settings` `talento_velocidad_umbral_pct`, 70 % por
    defecto), abre o actualiza el aviso «Velocidad medida». Una medición buena lo da por corregido.
  - El supervisor y el administrador ven la medición en la revisión y en el detalle web.
- **App 1.51:** sección «Velocidad del cliente» en el cierre, solo en órdenes con cliente.
  - Pide estar en WiFi.
  - Genera tráfico de bajada y luego de subida contra el servidor público de pruebas de Cloudflare (sin datos del
    cliente), mientras el servidor lee el router.
  - Al técnico le muestra el resultado, por ejemplo «Bajada 98 Mbps de 100 (98 %)».

**Lo que pidió verificar David:**
- **«Medir la intensidad desde el MikroTik»:** no se puede. La potencia óptica (dBm) solo la ven la ONU y la OLT; el
  MikroTik ve tráfico y sesión.
- **Lo de Irving en el Mapa de Red:**
  - La potencia esperada de cada caja, calculada desde la OLT y la ruta, está terminada (#2087, #2141). Pero en dev
    ninguna de 150 cajas revisadas tiene completa la ruta hasta la OLT, así que todavía no da números.
  - La lectura directa de la OLT sin SmartOLT no está: el rediseño de OLTs (#2074) va en la etapa 2 de 5, en una rama
    sin mezclar, todavía con SmartOLT. El conector nativo quedó «para después».

**Pruebas:**
- `AvisosSupervisorYVelocidadTest` 5/5 (nueva), con el MikroTik simulado:
  - avisos con el rojo primero y en la lista;
  - la revisión de fotos no cierra los avisos de velocidad ni de potencia;
  - la medición contra el plan y lo que ve el supervisor;
  - el aviso por debajo del umbral y su corrección;
  - sin conexión, y quien no tiene la orden.
- Sin cambios: `RevisionSupervisorAppTest` 6/6, `PotenciaOnuCierreTest` 9/9, `EvidenciaRevisionTest` 7/7,
  `EvidenciaBloqueoCierreTest` 3/3, `ContratoApiTalentoMobileTest` 5/5, `FotoNoSirveAlSubirTest` 3/3,
  `DatosCierrePlantillaTest` 3/3 y `EvidenciaFotoAppTest` 3/3.
- **App:** vista previa con react-native-web a 360 px, en claro y oscuro, de las tres tarjetas, sin errores. eslint
  sin errores. TalentoEquipo master `dce1e61`, versión 1.51 (151).
- **Falta:** compilar el APK. La sesión no puede, por la regla de CLAUDE.md; lo compila David.

## 2026-11-30 10:59 — La potencia de la ONU contra su caja del Mapa de Red

David: «no importa que las cajas no den en dev, toma el valor de ahí, al final la app debe estar contra producción».
- **`ReferenciaCajaService`:** la caja del cliente es la de su puerto en el Mapa de Red
  (`mapared_devices_ports.client_id` = `client_main_information.id`; en dev, 1,643 de 1,645 puertos). La referencia
  es:
  1. la potencia esperada de sus salidas, desde la OLT y la ruta (`PotenciaEsperadaCajaService`, #1696/#2087);
  2. si la caja no la tiene, la mediana de la última lectura de los demás clientes de la caja (al menos 2).
  Sin caja o sin referencia, no se compara.
- **Al cerrar** (`PotenciaOnuService`), con lectura de la ONU:
  - se guarda la diferencia en las columnas nuevas `caja_*` de `talento_orden_potencia_onu` (migración
    `2026_11_30_150000`);
  - si se aleja más de 3 dB (`PotenciaEsperadaCajaService::DESVIACION_ALERTA_DB`, la misma tolerancia del Mapa de
    Red), se abre el aviso «Potencia contra su caja» para el supervisor. Solo avisa: el límite fijo de -26.7 sigue
    siendo lo que frena el cierre.
- **El supervisor lo ve:** «Su caja: −21.50 dBm (esperada en el Mapa de Red) · diferencia 4.4 dB», en la tarjeta de
  potencia de la app (1.51) y en el detalle web.
- **Pruebas:**
  - `PotenciaContraCajaTest` 3/3 (nueva): contra la esperada avisa, contra los vecinos no avisa dentro de la
    tolerancia, y sin caja no compara.
  - Sin cambios: `PotenciaOnuCierreTest` 9/9, `AvisosSupervisorYVelocidadTest` 5/5, `EvidenciaRevisionTest` 7/7 y
    `RevisionSupervisorAppTest` 6/6.
- **En dev** las cajas todavía no tienen la ruta completa hasta la OLT: ahí se usará la referencia de los vecinos.
  En producción, la esperada, en cuanto el Mapa de Red tenga la ruta.

## 2026-11-30 11:19 — App 1.51 compilada y registrada en dev

- Compilada a pedido de David (TalentoEquipo master `55565a8`, 2 min 54 s).
- `public/downloads/meganetV151.apk`: 56,836,966 bytes, MD5 bb05100a…, versionCode 151, la misma firma (0fd4997e…).
- Trae en el JS «Medir velocidad», el servidor de pruebas, «Avisos de la evidencia», «Velocidad medida en el MikroTik»,
  «Su caja:» y la revisión de la foto.
- Registro: migración `2026_11_30_160000_registra_app_talento_151_para_descarga`.

## 2026-11-30 11:22 — Las listas de técnicos y la de Agendamiento ya no dejan fuera a nadie

David: «eso debe haber sido por los cambios que se hicieron en Talento, verifica y si es así corrige». Lo que se
encontró:
- **Sí viene de Talento:** el 17-nov (a62a11fe8) se crearon los roles «Técnico de planta interna»
  (`TECNICO_INSTALADOR`) y «Técnico de planta externa» (`TECNICO_PLANTA`). La idea era que a cada técnico se le
  pusiera el suyo para su regla de pago por puesto.
- **Las listas afectadas buscaban solo el rol `TECNICO`** (`User::scopeTechnicalRole`, `isTechnical()`, el panel
  de WhatsApp y el soporte de MegaFamilia). Quien ya tiene su rol nuevo desaparece de:
  - el campo «Tecnico» del formulario de prospectos del CRM (`field_modules` 141, scope `technicalRole`);
  - el técnico de la instalación en la caja de vendedores (`BoxController`) y en la de Talento;
  - «agendar instalación» del panel de WhatsApp.
- **No viene de Talento, existe desde junio:** en Agendamiento → «Crear tarea» («Asignado a», «Seleccionar
  técnico…»), al elegir el proyecto solo salen los de sus equipos de Administración. En dev, que es copia del 10-nov,
  ese técnico solo está en «Planta Interna»: no sale en TENDIDO, DEPURACION, Garantías ni Habilitación de caja.
- No se pudo ver en producción qué rol tiene hoy ni qué pantalla usó Irving. Desde dev no se lee producción.

**Arreglo:**
- `ComunConstantsController::TECHNICAL_ROLES` = los tres roles. `scopeTechnicalRole` e `isTechnical()` los usan, y
  también el panel de WhatsApp (que además pide usuario activo) y el soporte de MegaFamilia.
- **Agendamiento:** `usersForProject` devuelve a todo el personal activo, con `en_equipo`, los del equipo primero.
  «Crear tarea» los muestra en dos grupos, «Del equipo del proyecto» y «Otras personas». Así se le puede asignar a
  técnicos y a los demás roles.

**Pruebas:**
- `TecnicosConRolesNuevosTest` 2/2 (nueva).
- `AgendaMediasHorasTest` 6/6, `NombreAsignadoCalendarioTest` 4/4 y `AccesoTareasPorIdTest` 7/7.
- `ReprogramacionOrdenesTest` (1 falla) y `PermisosEscrituraTareasB3cTest` (3 fallas) fallan igual en main sin el
  cambio.
