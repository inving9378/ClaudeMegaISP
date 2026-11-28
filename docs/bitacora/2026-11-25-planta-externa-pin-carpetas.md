## 2026-11-25 15:36 — Pin de planta externa: cuatro carpetas de actividades y el color de su orden (app 1.43)

**Pedido del jefe de planta externa (por WhatsApp, lo pasó David):**
1. Al poner un pin en el Mapa de la app, «¿Qué encontraste?» debe mostrar solo cuatro carpetas y dentro sus
   actividades:
   - Implementación de red: patrullaje, halar fibra, realizar 8, realizar raqueta / loop, tejer y enrafiar FO, flejar,
     controlar carrete, rematar FO.
   - Implementación de cierres de empalme / NAP: sangrar FO, preparar cierre / NAP, sangrar buffer, fusionar,
     ordenamiento de FO en charola, subir cajas hechas raqueta.
   - Mantenimiento preventivo y correctivo: vigilancia, corte de FO, cambio de poste, corrección de potencias,
     reforzamiento, garantías de servicios dedicados, cableado estructurado, migraciones, depuraciones.
   - Obra civil: excavación / canalización, relleno y compactación, instalación de ductos, colocación de registros,
     instalación de disparos, colocación de postería, reposición de banqueta / pavimento.
2. No sabe cómo revisar los pines que manda al personal ni cómo cerrar los que ya se hicieron.

David pidió no quitar «¿Qué está mal?», para que siga describiendo lo encontrado.

**Cómo se revisa y se cierra (ya existía, se le explicó):** Mapa → «Por revisar» (pines con «!»: crear orden o
descartar con motivo); «Órdenes» con su color; pestaña Hoy → «Por validar» cuando el técnico cierra la orden (validar o
devolver con nota). En la web: Talento → Recorridos y Talento → Órdenes. Su cuenta en dev ya revisa pines y valida
órdenes (su alcance de «Por validar» es todo el personal); tenía una carpeta enviada con 2 pines vivos, los dos ya con
orden pendiente (#1725 y #1726); otros 3 los quitó él.

**Hallazgo:** en «Mis pines» el pin se pintaba verde (como «hecha») en cuanto tenía orden, aunque siguiera pendiente.
Por eso no se distinguía lo hecho de lo que falta.

**Servidor** (rama `feat/pin-carpetas-actividades`):
- `talento_hallazgo_categorias.grupo` (la carpeta). Migración `2026_11_25_150000_pin_de_planta_externa_en_cuatro_carpetas`:
  da de alta las 30 actividades con su carpeta y desactiva las nueve de #1311 (no se borran; los pines viejos
  conservan la suya). `down()` las regresa.
- `GET /talento/api/carpetas/categorias` manda `grupo`. Con una app anterior las 30 salen juntas, sin carpetas.
- `CarpetasCampoService::resumen`: cada pin lleva `orden` = {estado ToDo/InProgress/Done/Eliminada, prioridad,
  validada}. «Done» solo si todas sus órdenes están hechas o archivadas.
- Talento → Recorridos (web): la categoría del hallazgo sale agrupada por carpeta y el catálogo tiene la columna
  «Carpeta».

**App 1.43** (TalentoEquipo):
- `NuevoPinModal`: las carpetas en filas; al tocar una se abren sus actividades. Sin elegir avisa «Elige la carpeta y
  la actividad». «¿Qué está mal?» y la foto no cambian. Si el catálogo no trae carpetas, salen todas juntas como antes.
- `mapaHtml`: el pin con orden lleva el color de la orden (pendiente por prioridad, amarillo en proceso, verde hecha);
  gris si se descartó o se eliminó la orden.
- `MapaScreen`: al tocar el pin dice «Orden #N: pendiente / en proceso / hecha, falta validarla / hecha y validada».
- Vista previa con react-native-web a 360 px: carpetas, «Mantenimiento» abierto con «Corte de FO» elegido, guardado con
  la actividad correcta, sin errores en consola.
- APK `public/downloads/meganetV143.apk`: 56,742,866 bytes, MD5 645dabe7…, versionCode 143, misma firma (0fd4997e…).
- Registro `2026_11_25_160000_registra_app_talento_143_para_descarga`: deja activa la 1.43 con sus dos novedades.

**Pruebas** (por archivo, contra `megaisp_test`):
- `MapaCarpetasAppTest` 9/9, con dos nuevas: las cuatro carpetas con 8, 6, 9 y 7 actividades (las nueve de antes ya
  no se ofrecen) y el pin que sigue a su orden (pendiente → en proceso → hecha → validada).
- `RecorridosImportarTest` 6/6 (se cambió a las actividades nuevas: «Otro» y «Poste dañado…» ya están desactivadas).
- Regresión: `PinesEncargadoAppTest` 8/8, `EvaluacionPinesTest` 5/5, `RecorridoGrabadoAppTest` 5/5.

**Falta:** que el jefe de planta externa lo pruebe en su teléfono con la 1.43; publicar la versión (Irving). En
producción las nueve categorías de antes quedarán desactivadas al migrar.
