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
