## 2026-11-25 06:13 — App de clientes «Mi Meganet» sobre el Portal Cliente, con promociones

**Pedido (plática Irving–David que pasó David, 24-nov):** una app para el cliente, aparte de la de técnicos, con sus
datos, su paquete y su información; pagar (OpenPay, transferencias o ligas a los bancos); y promociones: un aviso al
abrir la app que se puede cerrar, y abajo un carrusel con las promociones vigentes. David eligió la opción «App sobre
el portal» (la más rápida): una app aparte que abre el Portal Cliente que ya existe, con el aviso y el carrusel nativos.

**Servidor** (rama `feat/app-clientes-promociones`):
- Tabla `portal_app_promociones` (título, texto, imagen, enlace, desde/hasta, al_abrir, activa, orden) y permisos
  `portal-cliente.promociones.ver/editar` a los roles base (super-administrator + DESARROLLADOR), como los de Apariencia.
- Configuración → Portal Cliente → **Promociones de la app** (`PortalClientePromociones.vue`, tarjeta en Configuración):
  alta, cambio, apagar y borrar, con la imagen por el mismo servicio de Apariencia (tipo nuevo `promocion`, 3:1, mínimo
  900 × 300, se re-codifica a WebP). Cambiar la imagen borra la anterior. Se ve en la app al guardar, sin publicar.
- Enlace: una pantalla del portal (`/servicios`, se abre dentro de la app) o una liga `https://` (se abre en el
  navegador). No acepta `javascript:`, `http:` ni `//`.
- Públicas (sin sesión, sin datos de clientes): `GET /portal/app/promociones` (solo vigentes, en orden, caché 5 min) y
  `GET /portal/app/promociones/imagen/{uuid}` (404 si la promoción no está vigente). Montadas también en el dominio
  propio del portal.
- `PromocionesAppTest` 4/4 (permiso, validaciones, solo vigentes en orden con su imagen, cambiar y borrar imagen).
  `AparienciaPortalTest`: 16/17; la que falla (`seccion_en_configuracion_solo_para_autorizados`) ya fallaba en main.

**App** (`/home/meganet/MeganetClientes`, repo git propio, master `97d7cd9`): React Native 0.81.6, paquete
`com.meganet.clientes`, nombre «Mi Meganet», mismo ícono y llave de firma que la app de campo (keystore fuera de git).
- Abre `PORTAL_URL` (`src/config.ts`; esta compilación: el portal de dev) en un WebView: cookies y sesión del portal,
  atrás regresa dentro del portal, teléfono/correo/WhatsApp abren su app, las ventanas nuevas el navegador; el
  3-D Secure del pago con tarjeta se queda dentro para que regrese al portal.
- Al abrir: lee las promociones; la primera marcada «al abrir» sale como aviso (imagen, título, texto, «Aprovechar» si
  tiene enlace y «Cerrar»). Abajo, carrusel de las vigentes (pasa solo cada 5 s, se esconde con el teclado abierto).
- Sin señal: pantalla «No pudimos abrir tu portal» con Reintentar. En dev, desde fuera de la oficina el candado de
  nginx responde 401 y la app dice que el portal de prueba solo abre en la red de la oficina.

- APK \`public/downloads/mimeganet-v1.0.apk\` (https://dev.meganett.com.mx/downloads/mimeganet-v1.0.apk): 48,455,668 bytes,
  MD5 ea9c435d…, \`com.meganet.clientes\` 1.0 (1), firma 0fd4997e…. Vista previa con react-native-web (aviso, «Aprovechar»
  lleva a \`/servicios\` del portal, carrusel que pasa solo) sin errores. Franja de arriba en el azul marino del portal.

**Falta:** probar en un teléfono; ícono propio; para producción compilar con el dominio del portal de producción
(`portalcliente.domain`, pendiente de publicar) y darla de alta en Google Play como app aparte.

## 2026-11-25 07:20 — Guía de Google Play para «Mi Meganet» y aviso de privacidad de clientes

- Aviso de privacidad para clientes en `/legal/privacidad-clientes` (PortalCliente, público, como el de Talento): datos
  del portal y la app, OpenPay (el número de la tarjeta no llega al servidor; con cargo automático solo marca y últimos 4),
  PAC y autoridades, conservación fiscal, derechos y la sección `#eliminar-cuenta` que pide Google porque la app deja
  crear cuenta. Fecha fija de actualización (no `now()`). `PrivacidadClientesTest` 1/1. Main 10285f758. Hay que
  revisarlo con quien lleve lo legal.
- Guía `public/reportes/play-mimeganet.html`, con el mismo formato que `play-store.html`: antes de subir, lo listo,
  crear la app, configurar (privacidad, acceso en inglés, clasificación, público, seguridad de datos con la liga para
  borrar la cuenta, declaraciones), ficha (nombre, breve de 71 caracteres, completa), llave de firma (la crea Google, se
  sube con la de Meganet), primera versión y después de aprobada.
- Imágenes en `public/reportes/play/mimeganet/`: ícono 512 (el de la app de técnicos), gráfico destacado 1024×500 con
  el logo del portal, y 3 capturas de 1080×1920 (inicio de sesión, promoción al abrir, crear cuenta) con promociones
  genéricas y sin datos de clientes.
- El portal de producción ya responde en `https://v1megaisp.meganett.com.mx/portal`; `/portal/app/promociones` da 404
  allá hasta que se publique la versión.

**Falta para subirla:** publicar la versión en producción; decidir la dirección que abre la app y compilar el `.aab`;
una cuenta de cliente de prueba en producción para el revisor; revisar el aviso; ícono propio (recomendado).

## 2026-11-25 07:43 — «Mi Meganet» abre el portal de producción; paquete para Play

- David: «usa v1megaisp.meganett.com.mx/portal y compila el aab». `src/config.ts` → `PORTAL_URL =
  'https://v1megaisp.meganett.com.mx/portal'`; el aviso de «solo abre en la red de la oficina» queda solo para una
  compilación contra dev (`ES_DEV`). MeganetClientes master `ead5d1a`.
- `public/downloads/mimeganet-v1.0.aab`: 34,317,250 bytes, MD5 583c9cb1…, firma 0fd4997e… (llave de subida de Meganet),
  ABIs arm64-v8a/armeabi-v7a/x86/x86_64; el JS trae la dirección de producción y no la de dev. Gradle detenido al terminar.
- Guía `play-mimeganet.html`: el paso 0 ya no pide decidir la dirección; «Lo listo» trae el `.aab` y el paso 6 lo sube.
- `mimeganet-v1.0.apk` sigue apuntando a dev, para probar las promociones antes de que estén en producción.

## 2026-11-25 09:29 — Prueba de «Mi Meganet» con un cliente nuevo (dev)

- David: «crea un usuario nuevo en el portal y prueba la app». En dev (desde aquí no se escribe en producción).
- **Cliente de prueba 7779** (`clients.is_test_data=1`, creado por prueba_admin): «CLIENTE PRUEBA APP», teléfono
  `11 0000 0025` (no existe en México), correo `@example.com`, paquete GAMER 100 sin router ni IP, facturas 165495
  («Atrasado», 01/11) y 165496 («impagado», 25/11) de $599 con nota «Factura de prueba de la app Mi Meganet».
  La cuenta del portal se abrió con «Crear cuenta» del propio portal; la contraseña se dio en el chat.
- **Promociones de prueba** dadas de alta desde Configuración → Portal Cliente → Promociones de la app: «Promociones para
  ti» (aviso al abrir, lleva a `/servicios`) y «Paga en línea» (lleva a `/facturas`).
- **Recorrido**: el código real de la app (`App.tsx` con react-native-web) con el portal de dev dentro, en un teléfono
  de 412×915 y el agente `MiMeganet/1.0`. No hay emulador: el servidor no tiene KVM. Pasó todo:
  - aviso al abrir y «Cerrar»;
  - crear cuenta con número de cliente y teléfono;
  - inicio, Mi plan y Facturas;
  - el formulario de pago con tarjeta (no se cobró);
  - la promoción del carrusel abre `/servicios` dentro de la app;
  - salir y volver a entrar con la cuenta nueva.

  Sin errores de la app; solo el aviso de que BackHandler no existe en web y un 404 del antifraude de OpenPay sandbox.
- **Error encontrado → #2034** (retenido, decide Irving): una factura «impagado» se ve «Pagada» y no se puede pagar, porque
  el portal busca «pagado» dentro del estado. Pasa lo mismo con «Partially paid». En la copia de prod hay 16,151 y 22.
- **Para Irving antes de publicar la app**: el botón «Pagar con tarjeta» solo aparece con `OPENPAY_SANDBOX=true`. Con
  OpenPay en pruebas, un pago con tarjeta de prueba deja la factura «Pagado» sin dinero real; en producción el botón
  no aparece. Revisar el `.env` de prod.

## 2026-11-27 07:00 — Revisión de pendientes de «Mi Meganet»; item #2197

- Nada del servidor de la app salió en V1.99, V1.100 ni V1.101: producción da 404 en `/portal/app/promociones` y en
  `/legal/privacidad-clientes`. En main de dev pasan PromocionesAppTest 4/4, PrivacidadClientesTest 1/1 y
  FacturasImpagadasTest 4/4.
- Pendientes registrados en el item **#2197**, retenido para Irving (`requiere_irving`, nivel B, `manual`, fuera del
  pool, solo humano y sin rama):
  1. en la próxima versión, incluir 9fef79d52 (promociones), 10285f758 (privacidad) y 2d9eec735 (#2034);
  2. Irving revisa `OPENPAY_SANDBOX` en el `.env` de producción;
  3. para Google Play: cliente de prueba en producción para el revisor, revisión legal del aviso, promociones reales
     en producción y subir el `.aab`;
  4. recomendado: probar en un teléfono e ícono propio.

## 2026-11-27 08:26 — APK de «Mi Meganet» contra producción, para probarla fuera de la oficina

- David no estaba en la oficina. Eligió compilar contra producción en lugar de meter la contraseña de nginx en el APK o
  quitarle el candado a `/portal` de dev.
- El código ya abría producción desde master `ead5d1a`, así que no se tocó. David compiló con
  `npm run build:apk` en `/home/meganet/MeganetClientes`, porque a la sesión no la dejan compilar APKs.
- `public/downloads/mimeganet-v1.0.apk` es ahora la de producción: 48,455,760 bytes, MD5 e8169dd9…, 1.0 (1), misma
  firma (0fd4997e…). El JS solo trae `https://v1megaisp.meganett.com.mx/portal`.
- La de dev quedó como `mimeganet-v1.0-dev.apk`. La guía `play-mimeganet.html` ya nombra las dos.
- En producción no existe el cliente de prueba 7779 y `/portal/app/promociones` da 404 (la app sigue sin promociones),
  así que se prueba con una cuenta real. El arreglo #2034 no está en producción todavía.
