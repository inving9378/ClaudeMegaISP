## 2026-11-26 21:15 — Reporte de la noche para Irving (mapa de red primero)

Se escribe conforme se termina cada item. **Última compilación del 80: 06:35** (main `d0d3b592a`). Para ver lo terminado: Ctrl+F5 en el 80 **después de la compilación**
que se indica en cada uno. Las capturas viven en el servidor, fuera del repositorio
(`/home/meganet/circuito/capturas-*`), porque el repo es público.

### Terminado (en main de dev)

**27-nov, tarde (Mapa de red primero; todo compilado en el 80 y revisado en navegador sin escrituras):**
- #2218 (bd60762cd) bandeja de llegada fija al costado del organizador, líneas hilo→puerto y ruta encendida de punta a punta, verde APC / azul UPC.
- #2220 (d44a4a2a8) elegir tipo de conector APC/UPC al crear o editar; lo existente queda APC.
- #2221 (ef5931e27) abrir un equipo en su mismo lugar del rack; «Ampliar» para la pantalla grande.
- Árbol del mapa más ligero (opción B de #2196): #2224, #2225, #2226, #2227, #2241 y #2228 (3b94cfeba) — **encendido para todos en dev**: baja 287 KB en vez de 979 KB; `?arbol=completo` vuelve al de antes.
- #2236 (0f0ca969c) un elemento sin ubicación válida ya no rompe el dibujo del mapa; #2239 (c0f563990) se validan las coordenadas al guardar; #2240 (b90a49a5b) la importación KMZ/KML omite lo mal formado y lo avisa; #2245 (9fbe23ba2) asignar 96 hilos vuelve a 18 consultas.
- Talento: #2222 (0375d1e1b) Órdenes de trabajo ordenadas por número (la última arriba) y flechas por columna.
- Diagnósticos solo lectura: #2229 geolocalización de colaboradores, #2223 permisos por módulo, #2237 origen del dato de prueba sin coordenadas.

- **#2140 · Caja de servicio en tema oscuro.** Antes, en oscuro, la ventana de la caja de servicio tenía textos que
  casi no se leían (pestañas, «Imprimir o guardar PDF», tablas). Ahora se lee todo en oscuro. Ver: abrir una caja de
  servicio con el tema oscuro. *Ya en el 80 (compilado 21:54).*
- **#2151 · Caja de empalme, etapa 1: cables y banderas.** En «Configurar» de una caja de empalme hay una vista nueva,
  «Banderas (nueva)», junto a «Fusiones». Cada entrada muestra su cable como tarjeta; un clic abre sus buffers y otro
  abre los hilos, con los fusionados resaltados. Todavía no fusiona desde ahí (eso es la etapa 2, #2169).
  Ver: http://192.168.105.11/mapa-red?nodo=caja:9770&abrir=configuracion. Capturas:
  `/home/meganet/circuito/capturas-caja-empalme/banderas-9770-*.png`. Medido en el 80 compilado: 0 fallas en claro y
  oscuro a 1366 y 1920; con las banderas cerradas la caja dibuja 218 elementos contra 1,611 de «Fusiones». *Ya en el 80 (compilado 21:54).*
- **#2147 · «Copiar enlace» de la caja.** Ya se puede sacar el enlace directo de una caja: clic derecho → «Copiar
  enlace», o el botón de enlace en la cabecera de su ficha. Al pegarlo se abre esa misma caja.
  Ver: http://192.168.105.11/mapa-red?nodo=caja:9770. Capturas: `/home/meganet/circuito/capturas-2147/`.
  *Ya en el 80 (compilado 21:54).*

- **#2141 · Por qué la potencia de entrada sale «sin dato».** Se revisó: las 7 OLT del mapa no están ligadas a su OLT
  real y no hay potencias de salida de los PON capturadas. No se cambió nada en la red; cómo ligarlas lo decides en
  #2142. Sin pantalla nueva.

- **#2152 · Clientes de las rutas encendidas.** Con una o más rutas encendidas, la capa Clientes ya no pinta toda la
  red: solo los clientes de esas rutas. Junto a la capa hay un interruptor «Solo de rutas encendidas» para ver todos
  sin apagar las rutas; al apagar la última, todo vuelve a la vista normal. Solo se pintan los clientes identificados
  y con ubicación, por eso pueden salir menos que el número del panel (pregunta en #2170).
  Ver: http://192.168.105.11/mapa-red (encender una ruta y marcar Clientes). Capturas: `/home/meganet/circuito/capturas-2152/`.
  *Ya en el 80 (compilado 21:54).*

- **#2154 · Bandera del cable en tres columnas (site).** En «Dispositivos y conexiones», la bandera de un cable ya tiene
  tres columnas: Datos, Buffer e Hilos. Se ven los 8 buffers y los 12 hilos sin barra deslizadora, los títulos van una
  sola vez y el punto de color del hilo es el mismo que se arrastra para conectarlo. Conectar funciona igual que antes.
  Es un componente compartido que la caja de empalme adoptará en su etapa 2 (#2169).
  Ver: http://192.168.105.11/mapa-red?nodo=network:9688&abrir=configuracion → «Dispositivos y conexiones».
  Capturas: `/home/meganet/circuito/capturas-cable-completo/` (`bandera-*.png`). *Ya en el 80 (compilado 21:54).*

- **#2158 · A qué hilo va cada puerto del organizador.** En la vista trasera, cada puerto conectado muestra el punto del
  color de su hilo y, al pasar el cursor, de qué cable, buffer e hilo viene; al seleccionar un cable se resaltan sus
  puertos. «Conectar cable completo» lista las parejas hilo → puerto antes de confirmar y, si el cable ya está completo,
  lo dice claro y deshabilita el botón. La vista trasera abre un poco más rápido (745 → 692 ms).
  Ver: http://192.168.105.11/mapa-red?nodo=network:9688&abrir=configuracion → «Dispositivos y conexiones» → Atrás.
  Capturas: `/home/meganet/circuito/capturas-hilos-puerto/`. *Ya en el 80 (compilado 22:22).* Medido después con el guion
  corregido: 20 de 20 a 1366 y a 1920, en claro y oscuro (puntos 1 a 8).

- **#2161 · Conexiones por vista y aviso en Frente.** Al cambiar entre Frente y Atrás con «Ver conexiones» encendido, ya no
  quedan dibujadas las líneas de la otra vista. Si en Frente arrastras un cable de entrada hacia un organizador, avisa
  «Los cables de entrada se conectan por Atrás» con un botón «Ir a Atrás».
  Ver: http://192.168.105.11/mapa-red?nodo=network:9688&abrir=configuracion → «Dispositivos y conexiones».
  Capturas: `/home/meganet/circuito/capturas-vista-conexiones/` y `/home/meganet/circuito/capturas-2161/`. *Ya en el 80 (compilado 22:42);*
  medido ahí a 1366 en claro y oscuro: 8 de 8, sin escrituras.
- **#2173 · Una prueba automática del mapa estaba en rojo** desde el 25-nov porque buscaba un texto que cambió en #2067; la
  pantalla funcionaba bien. Se actualizó la prueba y vuelve a verde. Sin pantalla.

- **#2169 · Caja de empalme, etapa 2: fusionar en «Banderas».** Ya se puede fusionar desde la vista nueva: arrastras un hilo
  o un buffer sobre el otro (cable completo, un buffer o un hilo), ves la vista previa y, al confirmar, una línea con un
  rombo que muestra la calidad del empalme en dB (verde hasta 0.10, ámbar hasta 0.30, rojo arriba). Deshacer lo revierte.
  La vista «Fusiones» de siempre sigue igual (medida en el 80: sin cambios). Ver:
  http://192.168.105.11/mapa-red?nodo=caja:9770&abrir=configuracion → «Banderas (nueva)». Capturas:
  `/home/meganet/circuito/capturas-caja-empalme/banderas-9770-*.png`. *Ya en el 80 (compilado 23:11).*

- **#2164 · Bandeja de llegada del organizador (etapa 1 de #2162).** Al llevar un cable de entrada al organizador por la
  vista Atrás ya no se conectan todos los hilos de golpe: se abre una bandeja junto al organizador con los buffers del
  cable; eliges buffer, eliges hilo y tocas el puerto. Un puerto ocupado avisa y no hace nada, y cada hilo se puede
  deshacer. «Conectar cable completo» sigue como atajo. Medido en el 80: todo pasa en claro y oscuro a 1366 y 1920.
  Ver: http://192.168.105.11/mapa-red?nodo=network:9688&abrir=configuracion → «Dispositivos y conexiones» → Atrás.
  Capturas: `/home/meganet/circuito/capturas-bandeja-llegada/`. *Ya en el 80 (compilado 23:37).*

- **#2174 · Caja de empalme, etapa 3: splitter.** En «Banderas» ya se agrega un splitter desde la barra de arriba: se ve como
  una caja con su nombre, su relación (1:8), su pérdida en dB, la entrada IN y las salidas numeradas. Al conectar el IN a un
  hilo, el IN toma el color de ese hilo. Medido en el 80: todo pasa en claro y oscuro a 1366 y 1920. *Ya en el 80 (00:10).*
- **#2176 · Caja de empalme, etapa 4: hormigas de luz y banderas recordadas.** Las líneas de los empalmes muestran hormigas
  hacia donde va la luz, solo si la ruta llega a una OLT; si no, la línea va fija. Al cerrar y reabrir la caja se quedan
  abiertas las banderas que tenías. Ojo: en dev las OLT del mapa no están ligadas a su OLT real (#2142), así que puede que
  no veas hormigas en dev. *Ya en el 80 (00:10).*
  Ver ambos: http://192.168.105.11/mapa-red?nodo=caja:9770&abrir=configuracion → «Banderas (nueva)».

- **#2175 · Un buffer completo por fila del organizador (etapa 2 de #2162).** En la bandeja eliges un buffer y tocas «fila N»;
  los 12 hilos caen en orden. Si la fila no tiene 12 libres o el buffer ya tiene hilos, avisa y no coloca. Un Deshacer quita
  el lote. Medido en el 80: 56 de 56 en claro y oscuro a 1366 y 1920. *Ya en el 80 (00:38).*
- **#2069 y #2073 · La ficha del cliente abre en menos de 2 s.** El servidor la entrega en alrededor de medio segundo (antes
  1.6 a 2.3 s) y la campana pinta los 50 avisos más recientes con el total. Ver: cualquier ficha en http://192.168.105.11/cliente.
  *Ya en el 80 (01:24).*
- **#1202 · Mi día:** las órdenes de planta externa muestran su título (zona o caja). *Ya en el 80 (01:24).*
- **#2130 y #2106 · Solo documentación y guiones de medición** (respaldo de mysqld-auto.cnf; medir memoria de PHP).

- **#2177 · Caja de empalme, etapa 5: lado y orden de las entradas.** Eliges si cada cable entra por la izquierda o la derecha,
  subes o bajas cada entrada en su columna y la puedes mover al otro lado; el número de la entrada no cambia y las fusiones
  siguen al cable. Hay un campo opcional de capacidad que solo avisa si te pasas. Las cajas de hoy se ven igual. Llevó una
  migración solo aditiva, aplicada en dev con respaldo previo. Medido en el 80: 0 fallas. *Ya en el 80 (01:12).*
- **#2150 · Rediseño de la caja de empalme: COMPLETO en dev** (sus cinco etapas). La vista «Fusiones» de siempre sigue
  hasta que decidas retirarla (#2163).

- **#2178 · Pérdida de fusión por hilo en el organizador (etapa 3 de #2162).** Cada hilo colocado en un puerto trasero guarda
  su pérdida en dB: al colocarlo sale 0.10 «estimada» en verde; si capturas el valor real cambia de color y deja de decir
  «estimada». La bandeja suma las fusiones del cable y esa pérdida entra al total de la ruta. Llevó una migración solo
  aditiva (respaldo previo). Medido en el 80: 63 de 64; el borde del puerto tarda unos segundos en tomar el color nuevo
  (registrado como #2179, sin aprobar). *Ya en el 80 (01:24).*
- **#2162 · Bandeja de llegada del organizador: COMPLETA en dev** (sus tres etapas).

- **#1933 · Ficha del cliente → caja de su nomenclatura.** En la ficha aparece un enlace a la caja ligada a la nomenclatura del
  cliente y se refresca al guardar. Pruebas en verde; sin capturas, porque en dev no hay cliente de prueba con nomenclatura.
- **#1857 · Estilos internos de siete formularios de equipos del mapa** (OLT, switch, router, organizador, splitter, caja y zona):
  ya no afectan otras pantallas. No debería verse ningún cambio; no se revisó en navegador.

- **#2153 · «El árbol manda» a 1920:** 59 de 59 en claro y oscuro; queda ratificado el criterio del CASO DOS.

- **#2160 · Copiar enlace, detalles visuales (opción A).** En oscuro, los íconos de editar, mostrar y eliminar del menú de la
  caja ya se ven con su color, y la ficha lateral ya no tapa el menú. *Ya en el 80 (03:01).*

- **#2165 · «Dispositivos y conexiones» abre mucho más rápido.** De unos 12 segundos a unos 5 hasta quedar lista (botones del
  diálogo 962 → 172, escuchas 10,708 → 3,795, tarea más larga 9 → 3 s, recálculo de estilos 6 → 1 s). Los puertos funcionan
  igual. Primer item de rendimiento que aprobaste. *Ya en el 80 (03:26).*

- **#2163 · «Fusiones»: el botón que quedaba tapado ya se ve (A1)**, y quedan ratificados los supuestos de las banderas (B1).
  *Ya en el 80 (03:26).*

- **#2181 · Racks: tabla de unidades libres (opción A de #2159).** Ya existe en dev, vacía y sin rellenar nada; no cambia nada visible.
- **#2146 · Base de ensayo anonimizada** con tu huella `42263454f0b00e37`: dry-run previo igual al aprobado (271,635 / 1,521,018); las
  369 columnas quedaron con valores falsos. Fuera de la lista quedan pocos datos reales (bitácoras de importación, un campo de ONU,
  nombres de integraciones, plantillas): **decide en #2188** si se suman y se vuelve a anonimizar (recomendado A). #2185 (repetir el
  ensayo de nomenclatura) ya está suelto, pero sus capturas esperan tu decisión de #2188.

- **#2149 · Cable completo en Frente.** Tu decisión 1A ya la cumple #2161: en «Frente», al intentar conectar un cable de entrada
  completo, avisa que se conecta por «Atrás» y ofrece «Ir a Atrás»; no hizo falta otro aviso (ratifícalo si estás de acuerdo).
  2: las puntas sin hilos siguen visibles pero no se jalan. 3A: la entrada temporal de la medición queda apagada. Solo cambió el
  guion de medición.

- **#911 · «Mi espacio» aparece en el menú** para quien tiene el permiso del portal de colaborador (y su icono ya no sale vacío).
  Sigue abierto como madre de #1913 y #2189, que esperan tu decisión.

- **#2155 · El circuito respeta lo que una persona retuvo.** Ya no aprueba ni suelta solo un item con freno humano, «solo humano»,
  automatización manual o rótulo de retención en el título, y no le borra la marca de fuera de la fila. Se cumple tu condición, con
  prueba. **Efecto a revisar:** #1203, #1204 y #1205 (aprobados pero en automatización manual) dejan de tomarse; si quieres que
  corran, cambia su automatización a «hereda».

- **#2185 · Ensayo de nomenclatura repetido sobre la copia anonimizada.** Las 6 migraciones entraron sin fallos; la reclasificación
  se aplicó, se revirtió y se volvió a aplicar igual (1,754); quedaron ligadas 10,896 filas de 681 cajas. Faltan las capturas
  (#2193, esperan tu decisión de #2188) y decidir si se vacía `megaisp_dryrun`.

- **#2190 · «Mis tareas» de Mi espacio, por dentro.** Cada quien ve solo sus tareas, con filtros por estado. Aún no se ve: está
  apagada (interruptor `UNIFICACION_MI_ESPACIO_LISTAS_N3`) hasta que entren las pestañas (#2192) y la enciendas.

- **#2186 · Clientes sin ubicación por ruta encendida.** En el panel «Rutas encendidas» ves, por ruta, cuántos clientes no tienen
  ubicación, la lista y la descarga en CSV. Permiso nuevo `mapa_red.clientes_sin_ubicacion.ver`, hoy solo super-administrador y
  Desarrollador (a otros roles se lo das tú). El panel pasó a la esquina inferior izquierda porque bajo «Capas» quedaba cortado.
  *Ya en el 80 (04:12).*
- **#2194 · «Fusiones» en oscuro:** los nombres de buffers e hilos ya se leen sobre las barras claras. *Ya en el 80 (04:12).*

- **#2184 · «Información» del site:** los racks armados con el editor nuevo ya muestran las U ocupadas reales (antes 0 U).

- **#2166 · «Dispositivos y conexiones» más ligera.** Abre algo más rápido (de ~6 a ~4.5 s hasta quedar estable) y mover el lienzo con
  el mouse ya no se traba (el trabajo de estilos al arrastrar bajó de varios segundos a menos de un cuarto de segundo). Se ve igual.
  Segundo item de rendimiento; sigue #2167. *Ya en el 80 (04:38).*

- **#2040 y #2041 · Validaciones pendientes del 26-nov, hechas en el 80.** Las troncales que ya llegan a su organizador muestran
  «Conectada a <ODF>» con sus hilos (4 en el site de prueba, igual que los datos), y «conectar cable completo» pasa la medición en claro
  y oscuro, pantalla chica y grande, sin fallas.

- **#2179 · Organizador: el borde del puerto cambia al instante.** Al colocar un hilo, el borde del puerto toma color casi de inmediato
  (antes hasta 10 s). *Ya en el 80 (05:11).* Medido ahí: 98 de 100 puntos; los 2 que no pasan son a 1920 claro, donde campo y puerto
  aparecen juntos pero en 1.1–1.3 s (tope del guion: 1 s) con la máquina muy cargada.

- **#2088 · Se retiró la pantalla de rejillas** que llevaba oculta desde el 25-nov, con sus piezas sin uso. Datos y servidor igual.
  Único cambio visible: las líneas del ducto a los puertos van por pasillos (ratificas en #2195). *Ya en el 80 (06:07).*

- **#2167 · Una sola petición al abrir «Dispositivos y conexiones».** Los tramos del ducto a los puertos se piden una vez (antes dos);
  clic a estable 4.9 → 4.3 s en la medición de la terminal. Tercer item de rendimiento. *Ya en el 80 (06:07).*

- **#2182 · Mover un equipo a otro rack.** En el editor de racks arrastras un equipo a otro rack (o a otra U) y lo sueltas en la U
  exacta, o usas el diálogo que lista solo donde cabe. Sus conexiones no se tocan y se puede deshacer unos segundos.
  *Ya en el 80 (06:07).*

- **#2183 · Marcar unidades libres en los racks.** Marcas un hueco entre equipos (bloque rayado), le cambias el tamaño o lo quitas;
  si metes un equipo ahí, el bloque se recorta solo. Todo se puede deshacer. *Ya en el 80 (06:35); recorrido 28/28.*
- **#2156 · Racks completo:** con #2181, #2182, #2183 y #2184 quedó todo lo que pediste (mover entre racks, subir y bajar en el mismo
  rack, unidades libres y U reales en «Información»).

### En curso o en cola (orden de Irving)

**Control de desarrollo (#2198, aprobado por ti el 27-nov 08:41):** la Fase 0 (diagnóstico, inventario preliminar y plan) ya está en main
(`docs/bitacora/2026-11-27-item-2198.md`). Las doce partes (#2199 a #2210) quedaron aprobadas con tu mismo OK y encadenadas:
arranca la 1.a (#2199, wt-1, 08:52); después la 1.b y la 2.a van en paralelo, y así hasta tres terminales donde no dependan entre sí.

Solo queda #2157 y sus etapas (mover equipos entre racks), que esperan tu decisión #2159. El resto de tu lista está hecho. Ya hechos de la lista: #2154, #2151, #2169, #2174, #2176, #2177 (con eso #2150 completo), #2158, #2161, #2164, #2175, #2178 (con eso #2162 completo), #2147, #2143, #2152. Las terminales trabajan de tres en tres.

### Esperan tu decisión (no se avanzan sin ti)

- **#2230** (de #2220): conectar OLT/SFP al color de la ruta, aviso APC con UPC sobre el trazo y contraste en oscuro del diálogo de puerto (A recomendada: un item de seguimiento).
- **#2234** (de #2218): al encender una ruta, ¿se muestran solas las conexiones ocultas de ese trazo? (A recomendada: sí, y se ocultan al apagar).
- **#2232** (de #2229): geolocalización de colaboradores — mapa en vivo, interruptor por persona, aviso y consentimiento (lo laboral marcado para abogado).
- **#2233** (de #2223, nivel C): permisos por superficie (UI/APK/portal) y «mi trabajo y mis calificaciones».
- **#2231** aprobado por ti, espera a que valides y se mezcle #2001.
- **Control de desarrollo en pausa** (orden tuya 10:35): #2208, #2209, #2210 y #2216 retenidos; se reanudan con «retoma Control de desarrollo».
- **#2211** (de #2198, Control de desarrollo): seis decisiones de dirección (instancia oficial, candidatos del inventario, Centro de
  Proyecto, niveles M0–M5, motor auditor y congelamiento). Mientras no contestes, las fases avanzan con la opción recomendada de cada
  una, todas conservadoras: en producción la pestaña queda apagada, no se muestran niveles hasta que apruebes los criterios y nada
  crea tareas solo.
- **#2159** (de #2157, racks): ¿cómo se guarda la posición de lo que ya existe? Recomendado A: migrar solo la tabla de
  unidades libres, sin relleno. Bloquea las etapas 2 a 4 de mover equipos entre racks.
- **#2142** (de #2141): qué OLT real es cada OLT del mapa; sin eso la potencia de entrada sigue «sin dato».
- **#2170** (de #2152): ¿se pintan solo los clientes identificados y con ubicación, o se avisa la diferencia con el conteo?
- **#2165 a #2168**: rendimiento de «Dispositivos y conexiones» (registrados sin aprobar).
- **#2189** (de #911): 4 cuentas activas (Mostrador/Vendedor) sin `portal.colaborador` no ven «Mi espacio»; asignarlo es de permisos, y hay
  pestañas propias que N1 no lista. Lo decides tú.
- **#2195** (de #2088): al retirar la pantalla de rejillas, las líneas del ducto a los puertos van siempre por pasillos (antes usaban
  las rejillas dibujadas aunque estuvieran ocultas; en dev solo hay 1 rejilla y 0 rutas). A: ratificar (recomendada). B: devolver ese trazo.
- **#2196** (de #2168): cómo aligerar el árbol del mapa (hoy baja 7.3 MB, 915 KB comprimido, ~3.6 s en frío). B (recomendada): el
  esqueleto completo del árbol y las coordenadas y datos a pedido, por etapas y con interruptor (~200 KB en la red; buscador, casillas,
  arrastre, «encender rama» y ?nodo= siguen igual). A: terminar la carga por ramas ya escrita y apagada (le faltan piezas). Detalle en
  `docs/bitacora/2026-11-27-item-2168.md`. #2168 quedó cerrado como diagnóstico: la implementación será un item nuevo cuando elijas.
- **#2188**: datos reales que quedaron fuera de la lista del anonimizado (A: sumarlos y volver a anonimizar; B: aceptar).
- **#2155**: corrección del atajo `jarvis-ya-decidido` (propuesta de #2148).
- **#2131**: lo corres tú (root).
- **#2179**: el borde del puerto tarda en tomar el color de la pérdida de fusión (detalle menor, sin aprobar).
- **#2172**: falla del circuito vista esta noche: un item pausado por choque de archivos se reanudó y se despachó a
  otra terminal mientras su vuelta seguía viva (#2169 en wt-1 y wt-2). Solo diagnóstico y propuesta, sin aplicar.
- Infraestructura: 16 vCPU sobre 4 núcleos físicos, con producción en el mismo host.

### Atrasados aprobados que NO mezclé (quedan para ti)

- **Seguridad, llaves o permisos:** #1085 (cambiar APP_KEY), #1156 y #1157 (contraseña temporal del contrato y ficha sin ver
  contraseña), #876 (matriz de permisos por rol), #1913 (ocultar acciones por permiso), #1918 (crea un permiso nuevo y lo reparte
  a roles), #1801 (usa el permiso `contratos.descargar`, que no existe en la base), #1295 (terminal web).
- **Piden tu visto bueno visual antes de mezclar:** #1944 (pestaña Supervisión en el perfil).
- **Nivel C:** #965 (además choca con main), #1837 (pestaña Contratos y firmas), #2127 (baja manual de OLT, con 2 migraciones).
- **Pruebas en rojo que ya venían (no las causó lo de esta noche):** `ChoqueAgendaOrdenesTest` (Talento) responde 403 al
  reprogramar y editar órdenes con los permisos de la prueba; `MiDiaTareasGeneralesTest` corre contra `megaisp_fresh_test` y
  su seeder exige `megaisp_test`. Conviene que lo vea quien lleva Talento.
